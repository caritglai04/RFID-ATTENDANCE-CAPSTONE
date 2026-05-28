<?php
require_once __DIR__ . '/../includes/config.php';
requireLogin('admin');

$db = getDB();
$pageTitle  = 'Excuse Requests';
$activePage = 'Excuse Requests';

// GET ACTIVE SCHOOL YEAR
$syStmt = $db->query("SELECT id FROM school_years WHERE is_active = 1 LIMIT 1");
$activeSyId = (int)$syStmt->fetchColumn();

$msg = $err = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verifyCsrfToken($_POST['csrf_token'] ?? null)) {
        $err = "Invalid request token. Please refresh the page and try again.";
    }
    $action    = $_POST['action']           ?? '';
    $requestId = (int)($_POST['request_id'] ?? 0);
    $comment   = clean($_POST['comment']    ?? '');

    if ($err === '' && in_array($action, ['approve', 'reject'], true) && $requestId) {
        if ($action === 'reject' && mb_strlen(trim($comment)) < 10) {
            $err = "Rejection reason must be at least 10 characters.";
        }
    }

    if ($err === '' && in_array($action, ['approve', 'reject'], true) && $requestId) {
        $verify = $db->prepare("SELECT * FROM excuse_requests WHERE id=? AND status IN ('pending','pending_admin')");
        $verify->execute([$requestId]);
        $request = $verify->fetch();

        if (!$request) {
            $err = "Request not found or already reviewed.";
        } else {
            try {
                $db->beginTransaction();
                $newStatus = ($action === 'approve') ? 'approved' : 'rejected';

                $db->prepare("
                    UPDATE excuse_requests
                    SET status=?, reviewed_by=?, reviewer_role='admin',
                        review_comment=?, reviewed_at=NOW()
                    WHERE id=?
                ")->execute([$newStatus, $_SESSION['user_id'], $comment, $requestId]);
                try {
                    $db->prepare("INSERT INTO audit_logs (user_id, actor_role, event_type, entity_type, entity_id, before_state, after_state, reason) VALUES (?, 'admin', 'excuse_review', 'excuse_requests', ?, ?, ?, ?)")
                       ->execute([
                           $_SESSION['user_id'],
                           $requestId,
                           json_encode(['status' => $request['status']]),
                           json_encode(['status' => $newStatus]),
                           $comment
                       ]);
                } catch (Exception $e) {}

                if ($action === 'approve') {
                    $attCheck = $db->prepare("SELECT id FROM attendance_logs WHERE student_id=? AND schedule_id=? AND scan_date=?");
                    $attCheck->execute([$request['student_id'], $request['schedule_id'], $request['request_date']]);
                    if ($attCheck->fetch()) {
                        $db->prepare("UPDATE attendance_logs SET status='excused', marked_by='manual' WHERE student_id=? AND schedule_id=? AND scan_date=?")
                           ->execute([$request['student_id'], $request['schedule_id'], $request['request_date']]);
                    } else {
                        $db->prepare("INSERT INTO attendance_logs (student_id,schedule_id,rfid_uid,scan_time,scan_date,status,marked_by,device_ip) VALUES (?,?,'EXCUSE',?,?,'excused','manual','system')")
                           ->execute([$request['student_id'], $request['schedule_id'], $request['request_date'].' 00:00:00', $request['request_date']]);
                    }
                }

                $db->commit();
                $msg = "Request " . ucfirst($newStatus) . " successfully.";
            } catch (Exception $e) {
                $db->rollBack();
                $err = "Error: " . $e->getMessage();
            }
        }
    }
}

// Filters
$fStatus  = clean($_GET['status']  ?? 'pending');
$fSection = clean($_GET['section'] ?? '');
$allowedStatuses = ['pending', 'pending_admin', 'approved', 'rejected', 'all'];
if (!in_array($fStatus, $allowedStatuses, true)) {
    $fStatus = 'pending';
}

$where  = $fStatus !== 'all' ? "WHERE er.status = ?" : "WHERE 1=1";
$params = $fStatus !== 'all' ? [$fStatus] : [];
if ($fSection) { $where .= " AND ar.section = ?"; $params[] = $fSection; }

$perPage = 15;
$page = max(1, (int)($_GET['p'] ?? 1));
$offset = ($page - 1) * $perPage;

$countSql = "SELECT COUNT(*) FROM excuse_requests er JOIN students s ON er.student_id=s.id LEFT JOIN student_academic_records ar ON s.id = ar.student_id AND ar.school_year_id = $activeSyId " . ($fStatus !== 'all' ? "WHERE er.status=?" : "WHERE 1=1");
$countParams = $fStatus !== 'all' ? [$fStatus] : [];
if ($fSection) {
    $countSql .= " AND ar.section=?";
    $countParams[] = $fSection;
}
$countQuery = $db->prepare($countSql);
$countQuery->execute($countParams);
$totalRequests = (int)$countQuery->fetchColumn();
$totalPages = max(1, (int)ceil($totalRequests / $perPage));
if ($page > $totalPages) {
    $page = $totalPages;
    $offset = ($page - 1) * $perPage;
}

$requests = $db->prepare("
    SELECT er.*,
           CONCAT(s.first_name,' ',s.last_name) AS student_name,
           s.student_id AS student_no, ar.section, ar.year_level,
           subj.code AS subject_code, subj.name AS subject_name,
           CONCAT(f.first_name,' ',f.last_name) AS faculty_name,
           sc.time_start, sc.time_end
    FROM excuse_requests er
    JOIN students  s    ON er.student_id  = s.id
    LEFT JOIN student_academic_records ar ON s.id = ar.student_id AND ar.school_year_id = $activeSyId
    JOIN schedules sc   ON er.schedule_id = sc.id
    JOIN subjects  subj ON sc.subject_id  = subj.id
    JOIN faculty   f    ON sc.faculty_id  = f.id
    $where
    ORDER BY er.created_at DESC
    LIMIT $perPage OFFSET $offset
");
$requests->execute($params);
$requestList = $requests->fetchAll();

// Counts
$countStmt = $db->query("SELECT status, COUNT(*) AS cnt FROM excuse_requests GROUP BY status");
$statusCounts = ['pending' => 0, 'pending_admin' => 0, 'approved' => 0, 'rejected' => 0];
foreach ($countStmt->fetchAll() as $c) $statusCounts[$c['status']] = $c['cnt'];

$sections = $db->query("SELECT DISTINCT section FROM student_academic_records WHERE school_year_id = $activeSyId ORDER BY section")->fetchAll(PDO::FETCH_COLUMN);

$reasonLabels = [
    'sick'         => '🤒 Sick / Medical',
    'emergency'    => '🚨 Emergency',
    'family'       => '👨‍👩‍👧 Family Matter',
    'school_event' => '🏫 School Event',
    'other'        => '💬 Other',
];

function getAttachmentMimeType(string $relativePath): ?string {
    $relativePath = ltrim(str_replace('\\', '/', $relativePath), '/');
    if ($relativePath === '') {
        return null;
    }
    $fullPath = realpath(__DIR__ . '/../' . $relativePath);
    $uploadsRoot = realpath(__DIR__ . '/../uploads');
    if (!$fullPath || !$uploadsRoot) {
        return null;
    }
    if (strpos($fullPath, $uploadsRoot) !== 0 || !is_file($fullPath)) {
        return null;
    }
    $finfo = new finfo(FILEINFO_MIME_TYPE);
    $mime = $finfo->file($fullPath);
    return is_string($mime) ? $mime : null;
}

include __DIR__ . '/../includes/header.php';
?>

<?php if ($msg): ?><div class="alert alert-success"><?php echo $msg; ?></div><?php endif; ?>
<?php if ($err): ?><div class="alert alert-danger"><?php echo htmlspecialchars($err); ?></div><?php endif; ?>

<div class="section-header">
  <h2>&#x1F4CB; Excuse Requests — Admin View</h2>
  <form method="GET" class="flex gap-2">
    <input type="hidden" name="status" value="<?php echo $fStatus; ?>">
    <select name="section" class="form-control" style="width:160px;" onchange="this.form.submit()">
      <option value="">All Sections</option>
      <?php foreach ($sections as $sec): ?>
      <option value="<?php echo htmlspecialchars($sec); ?>" <?php echo $fSection===$sec?'selected':''; ?>>
        <?php echo htmlspecialchars($sec); ?>
      </option>
      <?php endforeach; ?>
    </select>
  </form>
</div>

<div class="stats-grid" style="margin-bottom:20px;">
  <div class="stat-card amber">
    <div class="stat-label">⏳ Pending</div>
    <div class="stat-value"><?php echo $statusCounts['pending']; ?></div>
  </div>
  <div class="stat-card green">
    <div class="stat-label">✅ Approved</div>
    <div class="stat-value"><?php echo $statusCounts['approved']; ?></div>
  </div>
  <div class="stat-card red">
    <div class="stat-label">❌ Rejected</div>
    <div class="stat-value"><?php echo $statusCounts['rejected']; ?></div>
  </div>
  <div class="stat-card blue">
    <div class="stat-label">📋 Total</div>
    <div class="stat-value"><?php echo array_sum($statusCounts); ?></div>
  </div>
</div>

<div style="display:flex;gap:8px;margin-bottom:20px;">
  <?php
  $tabs = ['pending' => '⏳ New', 'pending_admin' => '📤 Endorsed', 'approved' => '✅ Approved', 'rejected' => '❌ Rejected', 'all' => '📋 All'];
  foreach ($tabs as $val => $label):
    $count = $val === 'all' ? array_sum($statusCounts) : ($statusCounts[$val] ?? 0);
    $active = $fStatus === $val;
  ?>
  <a href="?status=<?php echo $val; ?>&section=<?php echo urlencode($fSection); ?>"
     class="btn <?php echo $active ? 'btn-primary' : 'btn-ghost'; ?> btn-sm">
    <?php echo $label; ?>
    <?php if ($count > 0): ?>
    <span style="background:rgba(255,255,255,0.2);padding:1px 7px;border-radius:10px;font-size:11px;margin-left:4px;">
      <?php echo $count; ?>
    </span>
    <?php endif; ?>
  </a>
  <?php endforeach; ?>
</div>

<div class="card">
  <div class="card-header">
    <span class="card-title">Requests (<?php echo number_format($totalRequests); ?>)</span>
  </div>

  <?php if ($requestList): ?>
  <div class="table-wrap">
    <table>
      <thead>
        <tr><th>Date</th><th>Student</th><th>Subject</th><th>Faculty</th><th>Reason</th><th>Status</th><th>Actions</th></tr>
      </thead>
      <tbody>
        <?php foreach ($requestList as $r):
          $statusColor = match($r['status']) {
            'pending_admin' => '#3b82f6',
            'approved' => '#22c55e', 'rejected' => '#ef4444', default => '#f59e0b'
          };
        ?>
        <tr>
          <td class="mono" style="font-size:11px;"><?php echo date('M j, Y', strtotime($r['request_date'])); ?></td>
          <td>
            <div class="fw-bold text-white"><?php echo htmlspecialchars($r['student_name']); ?></div>
            <div class="text-muted" style="font-size:11px;"><?php echo htmlspecialchars($r['student_no']); ?> — <?php echo htmlspecialchars($r['section'] ?? 'Unassigned'); ?></div>
          </td>
          <td style="color:#93c5fd;font-size:12px;"><?php echo htmlspecialchars($r['subject_code']); ?></td>
          <td class="text-muted" style="font-size:12px;"><?php echo htmlspecialchars($r['faculty_name']); ?></td>
          <td>
            <div style="font-size:11px;color:#f59e0b;"><?php echo $reasonLabels[$r['reason_type']] ?? $r['reason_type']; ?></div>
            <div class="text-muted" style="font-size:11px;max-width:200px;white-space:nowrap;overflow:hidden;text-overflow:ellipsis;">
              <?php echo htmlspecialchars($r['reason_text']); ?>
            </div>
            <?php if (!empty($r['evidence_file'])): ?>
            <?php $mimeType = getAttachmentMimeType((string)$r['evidence_file']); ?>
            <div style="margin-top:6px;display:flex;gap:8px;align-items:center;flex-wrap:wrap;">
              <a href="<?php echo APP_URL . '/' . ltrim($r['evidence_file'], '/'); ?>" target="_blank" class="btn btn-ghost btn-sm">📎 View attachment</a>
              <span class="mono text-muted" style="font-size:10px;">MIME: <?php echo htmlspecialchars($mimeType ?? 'unknown'); ?></span>
            </div>
            <?php endif; ?>
          </td>
          <td>
            <span style="background:<?php echo $statusColor; ?>22;color:<?php echo $statusColor; ?>;border:1px solid <?php echo $statusColor; ?>44;padding:3px 10px;border-radius:20px;font-size:11px;font-weight:600;">
              <?php echo ucfirst($r['status']); ?>
            </span>
          </td>
          <td>
            <?php if (in_array($r['status'], ['pending', 'pending_admin'], true)): ?>
            <div class="flex gap-2">
              <form method="POST" style="display:inline;">
                <input type="hidden" name="action" value="approve">
                <input type="hidden" name="request_id" value="<?php echo $r['id']; ?>">
                <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars(csrfToken()); ?>">
                <input type="hidden" name="comment" value="Approved by admin.">
                <button class="btn btn-success btn-sm" onclick="return confirm('Approve?')">✅</button>
              </form>
              <button class="btn btn-danger btn-sm" onclick="rejectModal(<?php echo $r['id']; ?>)">❌</button>
            </div>
            <?php else: ?>
            <span class="text-muted" style="font-size:11px;">
              <?php echo $r['reviewed_at'] ? date('M j', strtotime($r['reviewed_at'])) : '-'; ?>
            </span>
            <?php endif; ?>
          </td>
        </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>

  <?php else: ?>
  <div class="card-body">
    <div class="empty-state">
      <div class="empty-icon">&#x1F4CB;</div>
      <p>No <?php echo $fStatus !== 'all' ? $fStatus : ''; ?> excuse requests.</p>
    </div>
  </div>
  <?php endif; ?>
</div>

<?php if ($totalPages > 1): ?>
<div class="pagination" style="margin-top:14px;">
  <?php for ($i = 1; $i <= $totalPages; $i++): ?>
  <a href="?status=<?php echo urlencode($fStatus); ?>&section=<?php echo urlencode($fSection); ?>&p=<?php echo $i; ?>"
     class="page-btn <?php echo $i === $page ? 'active' : ''; ?>"><?php echo $i; ?></a>
  <?php endfor; ?>
</div>
<?php endif; ?>

<div class="modal-overlay" id="rejectModal">
  <div class="modal">
    <div class="modal-header">
      <span class="modal-title">❌ Reject Request</span>
      <button class="modal-close" onclick="closeModal('rejectModal')">×</button>
    </div>
    <form method="POST">
      <input type="hidden" name="action" value="reject">
      <input type="hidden" name="request_id" id="reject_id">
      <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars(csrfToken()); ?>">
      <div class="form-group" style="margin-bottom:16px;">
        <label>Reason for rejection *</label>
        <textarea name="comment" class="form-control" rows="3" required
                  minlength="10"
                  placeholder="Please provide a reason for rejection..."></textarea>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-ghost" onclick="closeModal('rejectModal')">Cancel</button>
        <button type="submit" class="btn btn-danger">Reject Request</button>
      </div>
    </form>
  </div>
</div>

<script>
function openModal(id) { document.getElementById(id).classList.add('open'); }
function closeModal(id) { document.getElementById(id).classList.remove('open'); }
function toggleSidebar() { document.getElementById('sidebar').classList.toggle('open'); }
function updateClock() {
  var el = document.getElementById('topbar-clock');
  if (el) el.textContent = new Date().toLocaleTimeString('en-PH',{hour:'2-digit',minute:'2-digit',second:'2-digit'});
}
setInterval(updateClock, 1000); updateClock();

function rejectModal(id) {
  document.getElementById('reject_id').value = id;
  openModal('rejectModal');
}
</script>

<?php include __DIR__ . '/../includes/footer.php'; ?>