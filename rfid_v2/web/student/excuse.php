<?php
require_once __DIR__ . '/../includes/config.php';
requireLogin();
if ($_SESSION['role'] !== 'student') {
    header('Location: ' . APP_URL . '/unauthorized.php'); exit;
}

$db = getDB();
$pageTitle  = 'Excuse Requests';
$activePage = 'Excuse Requests';

$activeSyId = getActiveSchoolYearId();

// Get student record joined with academic records
$stmt = $db->prepare("
    SELECT s.*, ar.year_level, ar.section, ar.student_type 
    FROM students s 
    LEFT JOIN student_academic_records ar ON ar.student_id = s.id AND ar.school_year_id = ?
    WHERE s.user_id=?
");
$stmt->execute([$activeSyId, $_SESSION['user_id']]);
$student = $stmt->fetch();
if (!$student) die('Student profile not found.');
$sid = $student['id'];

$msg = $err = '';

// Check excuse evidence column support
$hasEvidenceColumn = false;
try {
    $colCheck = $db->query("SHOW COLUMNS FROM excuse_requests LIKE 'evidence_file'");
    $hasEvidenceColumn = (bool)$colCheck->fetch();
} catch (Exception $e) {
    $hasEvidenceColumn = false;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verifyCsrfToken($_POST['csrf_token'] ?? null)) {
        $err = "Invalid request token. Please refresh the page and try again.";
    }
    $action = $_POST['action'] ?? '';
    $allowedActions = ['file', 'cancel'];
    if (!in_array($action, $allowedActions, true) && $err === '') {
        $err = "Invalid action.";
    }

    if ($action === 'file' && $err === '') {
        $scheduleId  = (int)($_POST['schedule_id']  ?? 0);
        $requestDate = clean($_POST['request_date'] ?? '');
        $reasonType  = clean($_POST['reason_type']  ?? '');
        $reasonText  = clean($_POST['reason_text']  ?? '');
        $evidencePath = null;

        $errors = [];

        // 1 — Required fields
        if (!$scheduleId || !$requestDate || !$reasonType || !$reasonText) {
            $errors[] = "Please fill in all required fields.";
        }

        // FIX: Replaced undefined function with native array check
        $validReasons = ['sick', 'emergency', 'family', 'school_event', 'other'];
        if ($reasonType && !in_array($reasonType, $validReasons, true)) {
            $errors[] = "Invalid reason type selected.";
        }
        
        if ($requestDate && !validateDate($requestDate)) {
            $errors[] = "Invalid request date.";
        }

        // 2 — Valid reason text
        if (strlen($reasonText) < 10) {
            $errors[] = "Please provide a more detailed reason (minimum 10 characters).";
        }

        // 3 — Date limits
        if ($requestDate) {
            $diffDays = (strtotime(date('Y-m-d')) - strtotime($requestDate)) / 86400;
            if ($diffDays > 3) {
                $errors[] = "You can only file an excuse request within 3 days of the missed class.";
            }
            if ($diffDays < 0) {
                $errors[] = "You cannot file an excuse request for a future date.";
            }
        }

        // 4 — Check if schedule belongs to student
        if ($scheduleId) {
            $checkSched = $db->prepare("
                SELECT sc.id FROM schedules sc
                WHERE sc.id = ? AND sc.is_active = 1 AND sc.school_year_id = ?
                AND (
                    (? IN (SELECT s2.id FROM students s2 
                           JOIN student_academic_records ar ON s2.id = ar.student_id 
                           WHERE ar.school_year_id = ? AND ar.student_type='regular'
                           AND ar.year_level=sc.year_level AND LOWER(TRIM(ar.section))=LOWER(TRIM(sc.section))
                           AND s2.id=?))
                    OR
                    (? IN (SELECT e.student_id FROM enrollments e WHERE e.schedule_id=sc.id AND e.student_id=?))
                )
            ");
            $checkSched->execute([$scheduleId, $activeSyId, $sid, $activeSyId, $sid, $sid, $sid]);
            if (!$checkSched->fetch()) {
                $errors[] = "Invalid schedule selected.";
            }
        }

        // 5 — Duplicate request
        if (!$errors) {
            $dupCheck = $db->prepare("SELECT id FROM excuse_requests WHERE student_id=? AND schedule_id=? AND request_date=?");
            $dupCheck->execute([$sid, $scheduleId, $requestDate]);
            if ($dupCheck->fetch()) {
                $errors[] = "You already filed an excuse request for this subject on this date.";
            }
        }

        // 6 — Check if already present
        if (!$errors) {
            $attCheck = $db->prepare("SELECT status FROM attendance_logs WHERE student_id=? AND schedule_id=? AND scan_date=?");
            $attCheck->execute([$sid, $scheduleId, $requestDate]);
            $attRecord = $attCheck->fetch();
            if ($attRecord && $attRecord['status'] === 'present') {
                $errors[] = "You were already marked Present on this date. No need to file an excuse.";
            }
            if ($attRecord && $attRecord['status'] === 'excused') {
                $errors[] = "Your attendance is already marked as Excused on this date.";
            }
        }

        // 7 — FIX: Native file upload handler (Replaced undefined handleValidatedUpload)
        if (!$errors && isset($_FILES['evidence']) && $_FILES['evidence']['error'] !== UPLOAD_ERR_NO_FILE) {
            if (!$hasEvidenceColumn) {
                $errors[] = "Supporting document upload is currently unavailable (database column missing).";
            } else {
                $file = $_FILES['evidence'];
                if ($file['error'] !== UPLOAD_ERR_OK) {
                    $errors[] = "Failed to upload the supporting document.";
                } else {
                    $ext = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
                    $allowedExts = ['jpg', 'jpeg', 'png', 'webp', 'pdf'];
                    
                    if (!in_array($ext, $allowedExts)) {
                        $errors[] = "Invalid file format. Only JPG, PNG, WEBP, and PDF are allowed.";
                    } elseif ($file['size'] > 5 * 1024 * 1024) { // 5MB limit
                        $errors[] = "File is too large. Maximum size is 5MB.";
                    } else {
                        $uploadDir = __DIR__ . '/../uploads/excuse_evidence/';
                        if (!is_dir($uploadDir)) {
                            @mkdir($uploadDir, 0777, true);
                        }
                        
                        // Generate a safe, random filename
                        $fileName = 'excuse_' . $sid . '_' . time() . '_' . substr(md5(mt_rand()), 0, 8) . '.' . $ext;
                        
                        if (move_uploaded_file($file['tmp_name'], $uploadDir . $fileName)) {
                            $evidencePath = 'uploads/excuse_evidence/' . $fileName;
                        } else {
                            $errors[] = "Server error: Failed to save the uploaded file.";
                        }
                    }
                }
            }
        }

        if ($errors) {
            $err = implode('<br>', $errors);
        } else {
            try {
                if ($hasEvidenceColumn) {
                    $db->prepare("
                        INSERT INTO excuse_requests
                        (student_id, schedule_id, request_date, reason_type, reason_text, evidence_file, status)
                        VALUES (?,?,?,?,?,?,'pending')
                    ")->execute([$sid, $scheduleId, $requestDate, $reasonType, $reasonText, $evidencePath]);
                } else {
                    $db->prepare("
                        INSERT INTO excuse_requests
                        (student_id, schedule_id, request_date, reason_type, reason_text, status)
                        VALUES (?,?,?,?,?,'pending')
                    ")->execute([$sid, $scheduleId, $requestDate, $reasonType, $reasonText]);
                }
                $msg = "Excuse request filed successfully! Your faculty will review it soon.";
            } catch (Exception $e) {
                $err = "Error: " . $e->getMessage();
            }
        }

    } elseif ($action === 'cancel' && $err === '') {
        $id = (int)($_POST['request_id'] ?? 0);
        if ($id <= 0) {
            $err = "Invalid request.";
        }
        if ($err === '') {
            $check = $db->prepare("SELECT id FROM excuse_requests WHERE id=? AND student_id=? AND status='pending'");
            $check->execute([$id, $sid]);
            if ($check->fetch()) {
                $db->prepare("DELETE FROM excuse_requests WHERE id=?")->execute([$id]);
                $msg = "Excuse request cancelled.";
            } else {
                $err = "Cannot cancel this request.";
            }
        }
    }
}

// Get my enrolled schedules
$mySchedules = $db->prepare("
    SELECT DISTINCT sc.id, subj.code AS subject_code, subj.name AS subject_name,
           sc.section, sc.year_level, sc.day_of_week, sc.time_start, sc.time_end,
           CONCAT(f.first_name,' ',f.last_name) AS faculty_name
    FROM schedules sc
    JOIN subjects subj ON sc.subject_id = subj.id
    JOIN faculty  f    ON sc.faculty_id  = f.id
    WHERE sc.is_active = 1 AND sc.school_year_id = ?
    AND (
        (sc.year_level = ? AND LOWER(TRIM(sc.section)) = LOWER(TRIM(?)))
        OR
        (sc.id IN (SELECT schedule_id FROM enrollments WHERE student_id = ?))
    )
    ORDER BY subj.name
");
$mySchedules->execute([$activeSyId, $student['year_level'] ?? 0, $student['section'] ?? '', $sid]);
$schedules = $mySchedules->fetchAll();

// Get my excuse requests
$perPage = 10;
$page = max(1, (int)($_GET['p'] ?? 1));
$offset = ($page - 1) * $perPage;
$countReq = $db->prepare("SELECT COUNT(*) FROM excuse_requests WHERE student_id=?");
$countReq->execute([$sid]);
$totalRequests = (int)$countReq->fetchColumn();
$totalPages = max(1, (int)ceil($totalRequests / $perPage));
if ($page > $totalPages) {
    $page = $totalPages;
    $offset = ($page - 1) * $perPage;
}

$requests = $db->prepare("
    SELECT er.*,
           subj.code AS subject_code, subj.name AS subject_name,
           CONCAT(f.first_name,' ',f.last_name) AS faculty_name,
           u.username AS reviewer_name
    FROM excuse_requests er
    JOIN schedules sc   ON er.schedule_id = sc.id
    JOIN subjects  subj ON sc.subject_id  = subj.id
    JOIN faculty   f    ON sc.faculty_id  = f.id
    LEFT JOIN users u   ON er.reviewed_by = u.id
    WHERE er.student_id = ?
    ORDER BY er.created_at DESC
    LIMIT $perPage OFFSET $offset
");
$requests->execute([$sid]);
$myRequests = $requests->fetchAll();

include __DIR__ . '/../includes/header.php';
?>

<?php if ($msg): ?><div class="alert alert-success"><?php echo $msg; ?></div><?php endif; ?>
<?php if ($err): ?><div class="alert alert-danger"><?php echo $err; ?></div><?php endif; ?>

<div class="section-header">
  <h2>&#x1F4CB; Excuse Requests</h2>
</div>

<div style="display:grid;grid-template-columns:380px 1fr;gap:20px;">

  <div class="card" style="height:fit-content;">
    <div class="card-header">
      <span class="card-title">+ File Excuse Request</span>
    </div>
    <div class="card-body">
      <form method="POST" enctype="multipart/form-data">
        <input type="hidden" name="action" value="file">
        <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars(csrfToken()); ?>">

        <div class="form-group" style="margin-bottom:14px;">
          <label>Subject *</label>
          <select name="schedule_id" class="form-control" required>
            <option value="">Select subject...</option>
            <?php foreach ($schedules as $sc): ?>
            <option value="<?php echo $sc['id']; ?>">
              <?php echo htmlspecialchars($sc['subject_code'].' - '.$sc['subject_name']); ?>
              (<?php echo htmlspecialchars($sc['section']); ?>)
            </option>
            <?php endforeach; ?>
          </select>
        </div>

        <div class="form-group" style="margin-bottom:14px;">
          <label>Date of Absence *</label>
          <input type="date" name="request_date" class="form-control" required
                 max="<?php echo date('Y-m-d'); ?>"
                 min="<?php echo date('Y-m-d', strtotime('-3 days')); ?>"
                 value="<?php echo date('Y-m-d'); ?>">
          <small class="text-muted" style="font-size:11px;">
            You can file within 3 days of the missed class.
          </small>
        </div>

        <div class="form-group" style="margin-bottom:14px;">
          <label>Reason Type *</label>
          <select name="reason_type" class="form-control" required>
            <option value="">Select reason...</option>
            <option value="sick">&#x1F912; Sick / Medical</option>
            <option value="emergency">&#x1F6A8; Emergency</option>
            <option value="family">&#x1F46A; Family Matter</option>
            <option value="school_event">&#x1F3EB; School Event</option>
            <option value="other">&#x1F4AC; Other</option>
          </select>
        </div>

        <div class="form-group" style="margin-bottom:16px;">
          <label>Explanation *</label>
          <textarea name="reason_text" class="form-control" rows="4" required
                    placeholder="Please provide a detailed explanation of your absence (minimum 10 characters)..."
                    minlength="10"></textarea>
        </div>

        <div class="form-group" style="margin-bottom:16px;">
          <label>Supporting document (optional)</label>
          <input type="file" name="evidence" class="form-control" accept=".jpg,.jpeg,.png,.webp,.pdf,image/*,application/pdf">
          <small class="text-muted" style="font-size:11px;">
            Pwede mag-upload ng medical certificate o larawan bilang patunay. JPG, PNG, WEBP, o PDF (hanggang 5MB).
          </small>
        </div>

        <div style="background:rgba(59,130,246,0.08);border:1px solid rgba(59,130,246,0.2);border-radius:8px;padding:12px;margin-bottom:16px;font-size:12px;color:#93c5fd;">
          <strong>&#x2139; Note:</strong><br>
          • File within 3 days of missed class<br>
          • One request per subject per day<br>
          • Supporting document is optional<br>
          • Faculty will review your request<br>
          • Approval changes status to Excused
        </div>

        <button type="submit" class="btn btn-primary" style="width:100%;">
          &#x1F4E8; Submit Request
        </button>
      </form>
    </div>
  </div>

  <div class="card">
    <div class="card-header">
      <span class="card-title">My Requests</span>
      <span class="text-muted" style="font-size:12px;"><?php echo number_format($totalRequests); ?> request(s)</span>
    </div>

    <?php if ($myRequests): ?>
    <div style="display:flex;flex-direction:column;gap:12px;padding:16px;">
      <?php foreach ($myRequests as $r):
        $statusColor = match($r['status']) {
          'pending_admin' => '#3b82f6',
          'approved' => '#22c55e',
          'rejected' => '#ef4444',
          default    => '#f59e0b'
        };
        $statusIcon = match($r['status']) {
          'pending_admin' => '📤',
          'approved' => '✅',
          'rejected' => '❌',
          default    => '⏳'
        };
        $reasonIcons = [
          'sick'         => '🤒 Sick / Medical',
          'emergency'    => '🚨 Emergency',
          'family'       => '👨‍👩‍👧 Family Matter',
          'school_event' => '🏫 School Event',
          'other'        => '💬 Other',
        ];
      ?>
      <div style="background:rgba(255,255,255,0.04);border:1px solid rgba(255,255,255,0.08);border-radius:10px;padding:16px;">
        <div style="display:flex;justify-content:space-between;align-items:flex-start;margin-bottom:10px;">
          <div>
            <span style="color:#93c5fd;font-weight:700;"><?php echo htmlspecialchars($r['subject_code']); ?></span>
            <span class="text-muted" style="font-size:12px;margin-left:6px;"><?php echo htmlspecialchars($r['subject_name']); ?></span>
            <div class="text-muted" style="font-size:11px;margin-top:2px;">
              &#x1F464; <?php echo htmlspecialchars($r['faculty_name']); ?>
            </div>
          </div>
          <div style="text-align:right;">
            <span style="background:<?php echo $statusColor; ?>22;color:<?php echo $statusColor; ?>;border:1px solid <?php echo $statusColor; ?>44;padding:3px 10px;border-radius:20px;font-size:12px;font-weight:600;">
              <?php echo $statusIcon; ?> <?php echo $r['status'] === 'pending_admin' ? 'For Admin Approval' : ucfirst($r['status']); ?>
            </span>
            <div class="mono text-muted" style="font-size:10px;margin-top:4px;">
              <?php echo date('M j, Y', strtotime($r['request_date'])); ?>
            </div>
          </div>
        </div>

        <div style="font-size:12px;color:#f59e0b;margin-bottom:6px;">
          <?php echo $reasonIcons[$r['reason_type']] ?? $r['reason_type']; ?>
        </div>

        <p style="color:var(--text);font-size:13px;margin:0 0 8px;line-height:1.5;">
          <?php echo htmlspecialchars($r['reason_text']); ?>
        </p>

        <?php if (!empty($r['evidence_file'])): ?>
        <div style="margin-top:6px;">
          <a href="<?php echo APP_URL . '/' . ltrim($r['evidence_file'], '/'); ?>" target="_blank" class="btn btn-ghost btn-sm" style="font-size:11px;">
            &#x1F4CE; View attachment
          </a>
        </div>
        <?php endif; ?>

        <?php if ($r['review_comment']): ?>
        <div style="background:rgba(255,255,255,0.04);border-left:3px solid <?php echo $statusColor; ?>;padding:8px 12px;border-radius:0 6px 6px 0;margin-top:8px;">
          <div style="font-size:11px;color:var(--muted);margin-bottom:2px;">
            Faculty comment:
          </div>
          <p style="font-size:12px;color:var(--text);margin:0;">
            <?php echo htmlspecialchars($r['review_comment']); ?>
          </p>
        </div>
        <?php endif; ?>

        <div style="display:flex;justify-content:space-between;align-items:center;margin-top:10px;">
          <div class="text-muted" style="font-size:10px;">
            Filed: <?php echo date('M j, Y h:i A', strtotime($r['created_at'])); ?>
            <?php if ($r['reviewed_at']): ?>
            | Reviewed: <?php echo date('M j, Y', strtotime($r['reviewed_at'])); ?>
            <?php endif; ?>
          </div>
          <?php if ($r['status'] === 'pending'): ?>
          <form method="POST" onsubmit="return confirm('Cancel this request?');" style="display:inline;">
            <input type="hidden" name="action" value="cancel">
            <input type="hidden" name="request_id" value="<?php echo $r['id']; ?>">
            <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars(csrfToken()); ?>">
            <button class="btn btn-ghost btn-sm" style="font-size:11px;">Cancel</button>
          </form>
          <?php endif; ?>
        </div>
      </div>
      <?php endforeach; ?>
    </div>

    <?php else: ?>
    <div class="card-body">
      <div class="empty-state">
        <div class="empty-icon">&#x1F4CB;</div>
        <p>No excuse requests yet.</p>
        <p class="text-muted" style="font-size:12px;margin-top:8px;">
          File a request if you missed a class due to an emergency or illness.
        </p>
      </div>
    </div>
    <?php endif; ?>
  </div>
</div>

<?php if ($totalPages > 1): ?>
<div class="pagination" style="margin-top:14px;">
  <?php for ($i = 1; $i <= $totalPages; $i++): ?>
    <a href="?p=<?php echo $i; ?>" class="page-btn <?php echo $i === $page ? 'active' : ''; ?>"><?php echo $i; ?></a>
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