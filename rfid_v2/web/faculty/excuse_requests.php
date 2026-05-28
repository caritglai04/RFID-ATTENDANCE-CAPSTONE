<?php
require_once __DIR__ . '/../includes/config.php';
requireLogin();
if (!in_array($_SESSION['role'], ['faculty','admin'])) {
    header('Location: ' . APP_URL . '/unauthorized.php'); exit;
}

$db = getDB();
$pageTitle  = 'Excuse Requests';
$activePage = 'Excuse Requests';

$activeSyId = getActiveSchoolYearId();

$stmt = $db->prepare("SELECT * FROM faculty WHERE user_id=?");
$stmt->execute([$_SESSION['user_id']]);
$faculty = $stmt->fetch();
if (!$faculty) die('Faculty profile not found.');
$fid = $faculty['id'];

$msg = $err = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verifyCsrfToken($_POST['csrf_token'] ?? null)) {
        $err = "Invalid request token. Please refresh the page and try again.";
    }
    $action    = $_POST['action']          ?? '';
    $requestId = (int)($_POST['request_id'] ?? 0);
    $comment   = clean($_POST['comment']   ?? '');

    if ($err === '' && in_array($action, ['approve', 'reject'], true) && $requestId) {
        if ($action === 'reject' && mb_strlen(trim($comment)) < 10) {
            $err = "Rejection reason must be at least 10 characters.";
        }
    }

    if ($err === '' && in_array($action, ['approve', 'reject'], true) && $requestId) {
        $verify = $db->prepare("
            SELECT er.*, sc.faculty_id
            FROM excuse_requests er
            JOIN schedules sc ON er.schedule_id = sc.id
            WHERE er.id = ?
              AND EXISTS (SELECT 1 FROM schedule_teachers st WHERE st.schedule_id=sc.id AND st.faculty_id=?)
              AND er.status = 'pending'
        ");
        $verify->execute([$requestId, $fid]);
        $request = $verify->fetch();

        if (!$request) {
            $err = "Request not found or already reviewed.";
        } else {
            try {
                $db->beginTransaction();

                $newStatus = ($action === 'approve') ? 'pending_admin' : 'rejected';

                $db->prepare("
                    UPDATE excuse_requests
                    SET status=?, reviewed_by=?, reviewer_role='faculty',
                        review_comment=?, reviewed_at=NOW()
                    WHERE id=?
                ")->execute([$newStatus, $_SESSION['user_id'], $comment, $requestId]);
                try {
                    $db->prepare("INSERT INTO audit_logs (user_id, actor_role, event_type, entity_type, entity_id, before_state, after_state, reason) VALUES (?, 'faculty', 'excuse_review', 'excuse_requests', ?, ?, ?, ?)")
                       ->execute([
                           $_SESSION['user_id'],
                           $requestId,
                           json_encode(['status' => $request['status']]),
                           json_encode(['status' => $newStatus]),
                           $comment
                       ]);
                } catch (Exception $e) {}

                $db->commit();
                $msg = $action === 'approve'
                    ? "Request endorsed to admin for final approval."
                    : "Request rejected successfully.";
            } catch (Exception $e) {
                $db->rollBack();
                $err = "Error: " . $e->getMessage();
            }
        }
    }
}

$fStatus = clean($_GET['status'] ?? 'pending');
$allowedStatuses = ['pending', 'pending_admin', 'approved', 'rejected', 'all'];
if (!in_array($fStatus, $allowedStatuses, true)) {
    $fStatus = 'pending';
}
$perPage = 12;
$page = max(1, (int)($_GET['p'] ?? 1));
$offset = ($page - 1) * $perPage;

$requests = $db->prepare("
    SELECT er.*,
           CONCAT(s.first_name,' ',s.last_name) AS student_name,
           s.student_id AS student_no, ar.section, ar.year_level,
           subj.code AS subject_code, subj.name AS subject_name,
           sc.time_start, sc.time_end
    FROM excuse_requests er
    JOIN students  s    ON er.student_id  = s.id
    LEFT JOIN student_academic_records ar ON s.id = ar.student_id AND ar.school_year_id = $activeSyId
    JOIN schedules sc   ON er.schedule_id = sc.id
    JOIN subjects  subj ON sc.subject_id  = subj.id
    WHERE EXISTS (SELECT 1 FROM schedule_teachers st WHERE st.schedule_id=sc.id AND st.faculty_id=?)
    " . ($fStatus !== 'all' ? "AND er.status = ?" : "") . "
    ORDER BY er.created_at DESC
    LIMIT $perPage OFFSET $offset
");

if ($fStatus !== 'all') {
    $requests->execute([$fid, $fStatus]);
} else {
    $requests->execute([$fid]);
}
$requestList = $requests->fetchAll();

$counts = $db->prepare("
    SELECT er.status, COUNT(*) AS cnt
    FROM excuse_requests er
    JOIN schedules sc ON er.schedule_id = sc.id
    WHERE EXISTS (SELECT 1 FROM schedule_teachers st WHERE st.schedule_id=sc.id AND st.faculty_id=?)
    GROUP BY er.status
");
$counts->execute([$fid]);
$statusCounts = ['pending' => 0, 'pending_admin' => 0, 'approved' => 0, 'rejected' => 0];
foreach ($counts->fetchAll() as $c) {
    $statusCounts[$c['status']] = $c['cnt'];
}
$totalRequests = $fStatus === 'all' ? array_sum($statusCounts) : (int)($statusCounts[$fStatus] ?? 0);
$totalPages = max(1, (int)ceil($totalRequests / $perPage));

$reasonLabels = [
    'sick'         => '🤒 Sick / Medical',
    'emergency'    => '🚨 Emergency',
    'family'       => '👨‍👩‍👧 Family Matter',
    'school_event' => '🏫 School Event',
    'other'        => '💬 Other',
];

function getEvidenceMimeType(string $relativePath): ?string {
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
  <h2>&#x1F4CB; Excuse Requests</h2>
</div>

<div style="display:flex;gap:8px;margin-bottom:20px;">
  <?php
  $tabs = ['pending' => '⏳ Pending', 'pending_admin' => '📤 For Admin', 'approved' => '✅ Approved', 'rejected' => '❌ Rejected', 'all' => '📋 All'];
  foreach ($tabs as $val => $label):
    $count = $val === 'all' ? array_sum($statusCounts) : ($statusCounts[$val] ?? 0);
    $active = $fStatus === $val;
  ?>
  <a href="?status=<?php echo $val; ?>"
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

<?php if ($requestList): ?>
<div style="display:flex;flex-direction:column;gap:14px;">
  <?php foreach ($requestList as $r):
    $statusColor = match($r['status']) {
      'pending_admin' => '#3b82f6',
      'approved' => '#22c55e',
      'rejected' => '#ef4444',
      default    => '#f59e0b'
    };
  ?>
  <div class="card" style="margin-bottom:0;border-color:<?php echo $r['status']==='pending'?'rgba(245,158,11,0.3)':'rgba(255,255,255,0.08)'; ?>">
    <div style="padding:16px 20px;">
      <div style="display:flex;justify-content:space-between;align-items:flex-start;margin-bottom:12px;">
        <div>
          <div class="fw-bold text-white" style="font-size:15px;">
            <?php echo htmlspecialchars($r['student_name']); ?>
          </div>
          <div class="text-muted" style="font-size:12px;">
            <?php echo htmlspecialchars($r['student_no']); ?> —
            Yr <?php echo (int)($r['year_level'] ?? 0); ?> <?php echo htmlspecialchars($r['section'] ?? 'Unassigned'); ?>
          </div>
        </div>
        <div style="text-align:right;">
          <span style="background:<?php echo $statusColor; ?>22;color:<?php echo $statusColor; ?>;border:1px solid <?php echo $statusColor; ?>44;padding:3px 12px;border-radius:20px;font-size:12px;font-weight:600;">
            <?php echo ucfirst($r['status']); ?>
          </span>
          <div class="mono text-muted" style="font-size:11px;margin-top:4px;">
            <?php echo date('M j, Y', strtotime($r['request_date'])); ?>
          </div>
        </div>
      </div>

      <div style="display:flex;gap:12px;margin-bottom:12px;flex-wrap:wrap;">
        <span style="background:rgba(147,197,253,0.1);color:#93c5fd;padding:4px 10px;border-radius:6px;font-size:12px;font-weight:600;">
          <?php echo htmlspecialchars($r['subject_code']); ?> — <?php echo htmlspecialchars($r['subject_name']); ?>
        </span>
        <span style="background:rgba(245,158,11,0.1);color:#f59e0b;padding:4px 10px;border-radius:6px;font-size:12px;">
          <?php echo $reasonLabels[$r['reason_type']] ?? $r['reason_type']; ?>
        </span>
        <span class="text-muted" style="font-size:12px;padding:4px 0;">
          Class time: <?php echo date('h:i A', strtotime($r['time_start'])); ?> - <?php echo date('h:i A', strtotime($r['time_end'])); ?>
        </span>
      </div>

      <div style="background:rgba(255,255,255,0.04);border-radius:8px;padding:12px;margin-bottom:12px;">
        <div class="text-muted" style="font-size:11px;margin-bottom:4px;">Student's explanation:</div>
        <p style="color:var(--text);font-size:13px;margin:0;line-height:1.6;">
          <?php echo htmlspecialchars($r['reason_text']); ?>
        </p>
      </div>

      <?php if (!empty($r['evidence_file'])): ?>
      <?php $mimeType = getEvidenceMimeType((string)$r['evidence_file']); ?>
      <div style="background:rgba(59,130,246,0.08);border:1px solid rgba(59,130,246,0.2);border-radius:8px;padding:10px 12px;margin-bottom:12px;">
        <div style="display:flex;justify-content:space-between;align-items:center;gap:10px;flex-wrap:wrap;">
          <a href="<?php echo APP_URL . '/' . ltrim($r['evidence_file'], '/'); ?>" target="_blank" class="btn btn-ghost btn-sm">
            📎 View attachment
          </a>
          <span class="mono text-muted" style="font-size:11px;">
            MIME: <?php echo htmlspecialchars($mimeType ?? 'unknown / missing file'); ?>
          </span>
        </div>
      </div>
      <?php endif; ?>

      <?php if ($r['status'] === 'pending'): ?>
      <div style="display:flex;gap:10px;flex-wrap:wrap;">
        <form method="POST" style="display:flex;gap:8px;flex:1;min-width:200px;">
          <input type="hidden" name="action" value="approve">
          <input type="hidden" name="request_id" value="<?php echo $r['id']; ?>">
          <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars(csrfToken()); ?>">
          <input type="text" name="comment" class="form-control"
                 placeholder="Approval comment (optional)..."
                 style="font-size:12px;padding:6px 10px;">
          <button type="submit" class="btn btn-success btn-sm"
            onclick="return confirm('Approve this excuse request? Attendance will be updated to Excused.')">
            ✅ Approve
          </button>
        </form>

        <form method="POST" style="display:flex;gap:8px;flex:1;min-width:200px;">
          <input type="hidden" name="action" value="reject">
          <input type="hidden" name="request_id" value="<?php echo $r['id']; ?>">
          <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars(csrfToken()); ?>">
          <input type="text" name="comment" class="form-control"
                 placeholder="Reason for rejection (required)..."
                 style="font-size:12px;padding:6px 10px;"
                 minlength="10"
                 required>
          <button type="submit" class="btn btn-danger btn-sm"
            onclick="return confirm('Reject this excuse request?')">
            ❌ Reject
          </button>
        </form>
      </div>

      <?php elseif ($r['review_comment']): ?>
      <div style="background:rgba(255,255,255,0.04);border-left:3px solid <?php echo $statusColor; ?>;padding:8px 12px;border-radius:0 6px 6px 0;">
        <div style="font-size:11px;color:var(--muted);margin-bottom:2px;">
          Your comment — <?php echo $r['reviewed_at'] ? date('M j, Y', strtotime($r['reviewed_at'])) : ''; ?>
        </div>
        <p style="font-size:12px;color:var(--text);margin:0;">
          <?php echo htmlspecialchars($r['review_comment']); ?>
        </p>
      </div>
      <?php endif; ?>

      <div class="text-muted" style="font-size:10px;margin-top:8px;">
        Filed: <?php echo date('M j, Y h:i A', strtotime($r['created_at'])); ?>
      </div>
    </div>
  </div>
  <?php endforeach; ?>
</div>

<?php else: ?>
<div class="card">
  <div class="card-body">
    <div class="empty-state">
      <div class="empty-icon">&#x1F4CB;</div>
      <p>No <?php echo $fStatus !== 'all' ? $fStatus : ''; ?> excuse requests.</p>
    </div>
  </div>
</div>
<?php endif; ?>

<?php if ($totalPages > 1): ?>
<div class="pagination" style="margin-top:14px;">
  <?php for ($i = 1; $i <= $totalPages; $i++): ?>
  <a href="?status=<?php echo urlencode($fStatus); ?>&p=<?php echo $i; ?>"
     class="page-btn <?php echo $i === $page ? 'active' : ''; ?>"><?php echo $i; ?></a>
  <?php endfor; ?>
</div>
<?php endif; ?>

<script>
function toggleSidebar() { document.getElementById('sidebar').classList.toggle('open'); }
function updateClock() {
  var el = document.getElementById('topbar-clock');
  if (el) el.textContent = new Date().toLocaleTimeString('en-PH',{hour:'2-digit',minute:'2-digit',second:'2-digit'});
}
setInterval(updateClock, 1000); updateClock();
</script>

<?php include __DIR__ . '/../includes/footer.php'; ?>