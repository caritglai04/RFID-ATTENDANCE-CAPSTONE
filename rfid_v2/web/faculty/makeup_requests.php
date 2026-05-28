<?php
require_once __DIR__ . '/../includes/config.php';
requireLogin();
if (!in_array($_SESSION['role'], ['faculty', 'admin'], true)) {
    header('Location: ' . APP_URL . '/unauthorized.php');
    exit;
}

$db = getDB();
$pageTitle = 'Make-up Class Requests';
$activePage = 'Make-up Requests';
$msg = $err = '';

$activeSyId = getActiveSchoolYearId();

$hasMakeupTable = (bool)$db->query("SHOW TABLES LIKE 'make_up_class_requests'")->fetch();
if (!$hasMakeupTable) {
    include __DIR__ . '/../includes/header.php';
    echo '<div class="alert alert-danger">Run migration first: make_up_class_requests table is missing.</div>';
    include __DIR__ . '/../includes/footer.php';
    exit;
}

// Ensure the new floating table exists
$hasFloatingTable = (bool)$db->query("SHOW TABLES LIKE 'floating_attendance_logs'")->fetch();

$facultyStmt = $db->prepare("SELECT id FROM faculty WHERE user_id=? LIMIT 1");
$facultyStmt->execute([$_SESSION['user_id']]);
$faculty = $facultyStmt->fetch();
if (!$faculty) {
    die('Faculty profile not found.');
}
$facultyId = (int)$faculty['id'];

function timeRangesOverlap(string $aStart, string $aEnd, string $bStart, string $bEnd): bool {
    return (strtotime($aStart) < strtotime($bEnd)) && (strtotime($bStart) < strtotime($aEnd));
}

// --- NEW LOGIC: Handle Claiming a Floating Session ---
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'claim_floating') {
    if (!verifyCsrfToken($_POST['csrf_token'] ?? null)) {
        $err = 'Invalid request token.';
    } else {
        $facLogId = (int)($_POST['faculty_log_id'] ?? 0);
        $scheduleId = (int)($_POST['schedule_id'] ?? 0);

        // Fetch the metadata from the faculty log
        $logInfo = $db->prepare("SELECT scan_date, scan_time, time_out, device_ip FROM faculty_attendance_logs WHERE id=? AND faculty_id=?");
        $logInfo->execute([$facLogId, $facultyId]);
        $session = $logInfo->fetch();

        if ($session && $scheduleId > 0) {
            // --- NEW: ROOM NAME LOOKUP START ---
            $roomName = $session['device_ip']; // Default to IP if not found
            $roomLookup = $db->prepare("SELECT device_id FROM room_assignments WHERE device_ip = ? LIMIT 1");
            $roomLookup->execute([$session['device_ip']]);
            $roomData = $roomLookup->fetch();
            
            if ($roomData && !empty($roomData['device_id'])) {
                $roomName = $roomData['device_id'];
            }
            // --- NEW: ROOM NAME LOOKUP END ---

            $reason = "Ad-hoc makeup class captured via RFID in " . $roomName;

            try {
                $db->prepare("
                    INSERT INTO make_up_class_requests 
                    (schedule_id, class_date, class_time_start, class_time_end, room, reason, status, requested_by, floating_log_id) 
                    VALUES (?, ?, ?, ?, ?, ?, 'pending', ?, ?)
                ")->execute([
                    $scheduleId,
                    $session['scan_date'],
                    date('H:i:s', strtotime($session['scan_time'])),
                    $session['time_out'] ? date('H:i:s', strtotime($session['time_out'])) : date('H:i:s'),
                    $roomName, // Now inserting the Room Name instead of the IP
                    $reason,
                    $_SESSION['user_id'],
                    $facLogId
                ]);
                $msg = 'Floating session successfully claimed and sent for Admin approval.';
            } catch (Exception $e) { 
                $err = 'Error claiming session: ' . $e->getMessage(); 
            }
        } else {
            $err = 'Invalid session or schedule selection.';
        }
    }
}

// Standard Request Logic
if ($_SERVER['REQUEST_METHOD'] === 'POST' && !isset($_POST['action'])) {
    if (!verifyCsrfToken($_POST['csrf_token'] ?? null)) {
        $err = 'Invalid request token.';
    } else {
        $scheduleId = (int)($_POST['schedule_id'] ?? 0);
        $classDate = clean($_POST['class_date'] ?? '');
        $classStart = clean($_POST['class_time_start'] ?? '');
        $classEnd = clean($_POST['class_time_end'] ?? '');
        $room = clean($_POST['room'] ?? '');
        $reason = trim(clean($_POST['reason'] ?? ''));

        if ($scheduleId <= 0 || !validateDate($classDate) || !$classStart || !$classEnd) {
            $err = 'Please complete all required fields.';
        } elseif (strtotime($classDate) < strtotime(date('Y-m-d'))) {
            $err = 'Class date cannot be in the past.';
        } elseif (strtotime($classEnd) <= strtotime($classStart)) {
            $err = 'End time must be after start time.';
        } else {
            try {
                $ownSchedule = $db->prepare("
                    SELECT sc.id
                    FROM schedules sc
                    JOIN schedule_teachers st ON st.schedule_id = sc.id
                    WHERE sc.id=? AND st.faculty_id=?
                    LIMIT 1
                ");
                $ownSchedule->execute([$scheduleId, $facultyId]);
                if (!$ownSchedule->fetch()) {
                    throw new Exception('Selected schedule is not assigned to your account.');
                }

                $day = date('D', strtotime($classDate));
                $schedConflicts = $db->prepare("
                    SELECT sc.time_start, sc.time_end
                    FROM schedule_teachers st
                    JOIN schedules sc ON sc.id = st.schedule_id
                    WHERE st.faculty_id=?
                      AND sc.is_active=1 AND sc.school_year_id=?
                      AND FIND_IN_SET(?, sc.day_of_week) > 0
                ");
                $schedConflicts->execute([$facultyId, $activeSyId, $day]);
                foreach ($schedConflicts->fetchAll() as $c) {
                    if (timeRangesOverlap($classStart, $classEnd, $c['time_start'], $c['time_end'])) {
                        throw new Exception('Requested time conflicts with your current schedule.');
                    }
                }

                $approvedMakeup = $db->prepare("
                    SELECT mr.class_time_start, mr.class_time_end
                    FROM make_up_class_requests mr
                    JOIN schedule_teachers st ON st.schedule_id = mr.schedule_id
                    WHERE st.faculty_id=?
                      AND mr.class_date=?
                      AND mr.status IN ('pending','approved')
                ");
                $approvedMakeup->execute([$facultyId, $classDate]);
                foreach ($approvedMakeup->fetchAll() as $c) {
                    if (timeRangesOverlap($classStart, $classEnd, $c['class_time_start'], $c['class_time_end'])) {
                        throw new Exception('Requested time conflicts with another make-up request.');
                    }
                }

                if ($room !== '') {
                    $roomConflicts = $db->prepare("
                        SELECT mr.class_time_start, mr.class_time_end
                        FROM make_up_class_requests mr
                        WHERE mr.class_date=?
                          AND mr.room=?
                          AND mr.status IN ('pending','approved')
                    ");
                    $roomConflicts->execute([$classDate, $room]);
                    foreach ($roomConflicts->fetchAll() as $c) {
                        if (timeRangesOverlap($classStart, $classEnd, $c['class_time_start'], $c['class_time_end'])) {
                            throw new Exception('Selected room is not available for the requested time.');
                        }
                    }
                }

                $db->prepare("
                    INSERT INTO make_up_class_requests
                    (schedule_id, class_date, class_time_start, class_time_end, room, reason, status, requested_by)
                    VALUES (?, ?, ?, ?, ?, ?, 'pending', ?)
                ")->execute([
                    $scheduleId,
                    $classDate,
                    $classStart,
                    $classEnd,
                    $room !== '' ? $room : null,
                    $reason !== '' ? $reason : null,
                    $_SESSION['user_id']
                ]);
                $msg = 'Make-up class request submitted for admin approval.';
            } catch (Exception $e) {
                $err = $e->getMessage();
            }
        }
    }
}

// FETCH DATA
$mySchedules = $db->prepare("
    SELECT sc.id, subj.code, subj.name AS subject_name, sc.section, sc.year_level
    FROM schedules sc
    JOIN schedule_teachers st ON st.schedule_id = sc.id
    JOIN subjects subj ON subj.id = sc.subject_id
    WHERE st.faculty_id=? AND sc.is_active=1 AND sc.school_year_id=?
    ORDER BY subj.code, sc.section
");
$mySchedules->execute([$facultyId, $activeSyId]);
$schedules = $mySchedules->fetchAll();

// NEW DATA FETCHING: Find unassigned floating sessions for this professor
$floatingSessions = [];
if ($hasFloatingTable) {
    $floatStmt = $db->prepare("
        SELECT fal.id, fal.scan_date, fal.scan_time, fal.time_out, fal.device_ip,
               ra.device_id AS room_name,
               (SELECT COUNT(*) FROM floating_attendance_logs WHERE faculty_log_id = fal.id) as student_count
        FROM faculty_attendance_logs fal
        LEFT JOIN room_assignments ra ON fal.device_ip = ra.device_ip
        WHERE fal.faculty_id = ? 
          AND fal.status = 'off_schedule'
          AND EXISTS (SELECT 1 FROM floating_attendance_logs WHERE faculty_log_id = fal.id)
          AND NOT EXISTS (SELECT 1 FROM make_up_class_requests WHERE floating_log_id = fal.id)
        ORDER BY fal.scan_date DESC
    ");
    $floatStmt->execute([$facultyId]);
    $floatingSessions = $floatStmt->fetchAll();
}

$rooms = [];
if (hasRoomsTable()) {
    $rooms = $db->query("SELECT name FROM rooms WHERE is_active=1 ORDER BY name")->fetchAll(PDO::FETCH_COLUMN);
}

$requestsStmt = $db->prepare("
    SELECT mr.*, subj.code AS subject_code, subj.name AS subject_name, sc.section, sc.year_level
    FROM make_up_class_requests mr
    JOIN schedules sc ON sc.id = mr.schedule_id
    JOIN subjects subj ON subj.id = sc.subject_id
    JOIN schedule_teachers st ON st.schedule_id = sc.id
    WHERE st.faculty_id=? AND sc.school_year_id=?
    ORDER BY mr.created_at DESC
    LIMIT 100
");
$requestsStmt->execute([$facultyId, $activeSyId]);
$requests = $requestsStmt->fetchAll();

include __DIR__ . '/../includes/header.php';
?>

<?php if ($msg): ?><div class="alert alert-success"><?php echo htmlspecialchars($msg); ?></div><?php endif; ?>
<?php if ($err): ?><div class="alert alert-danger"><?php echo htmlspecialchars($err); ?></div><?php endif; ?>

<div class="section-header">
  <h2>🗓 Make-up Class Management</h2>
</div>

<?php if ($floatingSessions): ?>
<div class="card" style="margin-bottom:20px; border-left: 5px solid #007bff;">
  <div class="card-header"><span class="card-title">🚨 Captured Floating Sessions (Action Required)</span></div>
  <div class="card-body">
    <p style="font-size: 0.9em; color: #6c757d; margin-bottom: 15px;">The following sessions were captured via RFID but haven't been assigned to a subject yet.</p>
    <?php foreach ($floatingSessions as $fs): ?>
    <form method="POST" class="card" style="padding: 15px; background: #031d37; margin-bottom: 10px; display: flex; flex-wrap: wrap; gap: 15px; align-items: center; border: 1px solid #dee2e6;">
        <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars(csrfToken()); ?>">
        <input type="hidden" name="action" value="claim_floating">
        <input type="hidden" name="faculty_log_id" value="<?php echo (int)$fs['id']; ?>">
        
        <div style="flex: 1; min-width: 150px;">
            <strong><?php echo date('M d, Y', strtotime($fs['scan_date'])); ?></strong><br>
            <small><?php echo date('h:i A', strtotime($fs['scan_time'])); ?> - <?php echo $fs['time_out'] ? date('h:i A', strtotime($fs['time_out'])) : 'Active'; ?></small>
            <div style="margin-top: 5px; font-size: 0.85em; color: #007bff; font-weight: 500;">
                📍 <?php echo htmlspecialchars($fs['room_name'] ?? $fs['device_ip']); ?>
            </div>
        </div>
        
        <div style="flex: 1; min-width: 120px;">
            <span class="badge badge-present"><?php echo (int)$fs['student_count']; ?> Students Scanned</span>
        </div>

        <div style="flex: 2; min-width: 200px;">
            <select name="schedule_id" class="form-control" required>
                <option value="">Assign to Subject...</option>
                <?php foreach ($schedules as $s): ?>
                    <option value="<?php echo (int)$s['id']; ?>"><?php echo htmlspecialchars($s['code'] . ' - Yr ' . $s['year_level'] . ' ' . $s['section']); ?></option>
                <?php endforeach; ?>
            </select>
        </div>

        <button type="submit" class="btn btn-primary btn-sm">Claim Session</button>
    </form>
    <?php endforeach; ?>
  </div>
</div>
<?php endif; ?>

<div class="card" style="margin-bottom:20px;">
  <div class="card-header"><span class="card-title">Request Make-up Class</span></div>
  <div class="card-body">
    <form method="POST" style="display:grid;grid-template-columns:repeat(3,minmax(180px,1fr));gap:12px;align-items:end;">
      <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars(csrfToken()); ?>">
      <div class="form-group">
        <label>Schedule *</label>
        <select name="schedule_id" class="form-control" required>
          <option value="">Select...</option>
          <?php foreach ($schedules as $s): ?>
          <option value="<?php echo (int)$s['id']; ?>">
            <?php echo htmlspecialchars($s['code'] . ' - Yr ' . $s['year_level'] . ' ' . $s['section']); ?>
          </option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="form-group">
        <label>Date *</label>
        <input type="date" name="class_date" class="form-control" min="<?php echo date('Y-m-d'); ?>" required>
      </div>
      <div class="form-group">
        <label>Room</label>
        <?php if (!empty($rooms)): ?>
          <select name="room" class="form-control">
            <option value="">—</option>
            <?php foreach ($rooms as $r): ?>
              <option value="<?php echo htmlspecialchars($r); ?>"><?php echo htmlspecialchars($r); ?></option>
            <?php endforeach; ?>
          </select>
        <?php else: ?>
          <input type="text" name="room" class="form-control" placeholder="Optional room">
        <?php endif; ?>
      </div>
      <div class="form-group">
        <label>Start Time *</label>
        <input type="time" name="class_time_start" class="form-control" required>
      </div>
      <div class="form-group">
        <label>End Time *</label>
        <input type="time" name="class_time_end" class="form-control" required>
      </div>
      <div class="form-group" style="grid-column:1 / span 2;">
        <label>Reason</label>
        <input type="text" name="reason" class="form-control" placeholder="Why make-up class is needed">
      </div>
      <div>
        <button type="submit" class="btn btn-primary">Submit Request</button>
      </div>
    </form>
  </div>
</div>

<div class="card">
  <div class="card-header"><span class="card-title">My Requests</span></div>
  <div class="table-wrap">
    <table>
      <thead><tr><th>Subject</th><th>Date</th><th>Time</th><th>Room</th><th>Status</th><th>Admin Note</th></tr></thead>
      <tbody>
        <?php if ($requests): foreach ($requests as $r): ?>
        <tr>
          <td><?php echo htmlspecialchars($r['subject_code'] . ' - Yr ' . $r['year_level'] . ' ' . $r['section']); ?></td>
          <td class="mono"><?php echo htmlspecialchars($r['class_date']); ?></td>
          <td class="mono"><?php echo date('h:i A', strtotime($r['class_time_start'])); ?> - <?php echo date('h:i A', strtotime($r['class_time_end'])); ?></td>
          <td><?php echo htmlspecialchars($r['room'] ?? '-'); ?></td>
          <td><span class="badge badge-<?php echo $r['status'] === 'approved' ? 'present' : ($r['status'] === 'rejected' ? 'absent' : 'late'); ?>"><?php echo ucfirst($r['status']); ?></span></td>
          <td><?php echo htmlspecialchars($r['admin_note'] ?? '-'); ?></td>
        </tr>
        <?php endforeach; else: ?>
        <tr><td colspan="6"><div class="empty-state"><div class="empty-icon">📭</div><p>No make-up requests yet.</p></div></td></tr>
        <?php endif; ?>
      </tbody>
    </table>
  </div>
</div>

<script>
function toggleSidebar() { document.getElementById('sidebar').classList.toggle('open'); }
function updateClock() {
  var el = document.getElementById('topbar-clock');
  if (el) el.textContent = new Date().toLocaleTimeString('en-PH',{hour:'2-digit',minute:'2-digit',second:'2-digit'});
}
setInterval(updateClock, 1000); updateClock();
</script>

<?php include __DIR__ . '/../includes/footer.php'; ?>