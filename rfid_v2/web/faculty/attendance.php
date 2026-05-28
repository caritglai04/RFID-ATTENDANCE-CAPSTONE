<?php
require_once __DIR__ . '/../includes/config.php';
requireLogin();
if (!in_array($_SESSION['role'], ['faculty','admin'])) {
    header('Location: '.APP_URL.'/unauthorized.php'); exit;
}

$db = getDB();
$pageTitle  = 'Class Attendance';
$activePage = 'Attendance';

$activeSyId = getActiveSchoolYearId();

$stmt = $db->prepare("SELECT * FROM faculty WHERE user_id=?");
$stmt->execute([$_SESSION['user_id']]);
$faculty = $stmt->fetch();
if (!$faculty) die('Faculty profile not found.');
$fid = $faculty['id'];

$msg = $err = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verifyCsrfToken($_POST['csrf_token'] ?? null)) {
        $err = "Invalid request token. Please refresh and try again.";
    }
    $action     = $_POST['action']      ?? '';
    $scheduleId = (int)($_POST['schedule_id'] ?? 0);
    $date       = clean($_POST['date']  ?? date('Y-m-d'));
    $studentId  = (int)($_POST['student_id']  ?? 0);

    $statusMap = [
        'mark_present' => 'present',
        'mark_absent'  => 'absent',
        'mark_late'    => 'late',
        'mark_excused' => 'excused',
    ];

    if ($err === '' && isset($statusMap[$action]) && $studentId && $scheduleId) {
        $newStatus = $statusMap[$action];
        $markedBy  = 'manual';
        try {
            $check = $db->prepare("SELECT id FROM attendance_logs WHERE student_id=? AND schedule_id=? AND scan_date=?");
            $check->execute([$studentId, $scheduleId, $date]);
            if ($check->fetch()) {
                $db->prepare("UPDATE attendance_logs SET status=?, marked_by=? WHERE student_id=? AND schedule_id=? AND scan_date=?")
                   ->execute([$newStatus, $markedBy, $studentId, $scheduleId, $date]);
            } else {
                $db->prepare("INSERT INTO attendance_logs (student_id,schedule_id,rfid_uid,scan_time,scan_date,status,marked_by,device_ip) VALUES (?,?,'MANUAL',?,?,?,'manual','manual')")
                   ->execute([$studentId, $scheduleId, $date.' 00:00:00', $date, $newStatus]);
            }
            if ($newStatus === 'excused' && !empty($_POST['remark'])) {
                $db->prepare("INSERT INTO remarks (student_id,schedule_id,faculty_id,remark_date,remark_text) VALUES (?,?,?,?,?)")
                   ->execute([$studentId, $scheduleId, $fid, $date, clean($_POST['remark'])]);
            }
            $msg = "Student marked as " . ucfirst($newStatus) . ".";
        } catch (Exception $e) { $err = $e->getMessage(); }

    } elseif ($err === '' && $action === 'mark_all_absent' && $scheduleId) {
        try {
            $schInfo = $db->prepare("SELECT * FROM schedules WHERE id=?");
            $schInfo->execute([$scheduleId]);
            $sch = $schInfo->fetch();
            if ($sch) {
                $allStudents = $db->prepare("
                    SELECT DISTINCT s.id FROM students s
                    JOIN student_academic_records ar ON s.id = ar.student_id AND ar.school_year_id = ?
                    WHERE (
                        (ar.student_type='regular' AND ar.year_level=? AND LOWER(TRIM(ar.section))=LOWER(TRIM(?)))
                        OR
                        (ar.student_type='irregular' AND s.id IN (SELECT student_id FROM enrollments WHERE schedule_id=?))
                    )
                ");
                $allStudents->execute([$activeSyId, $sch['year_level'], $sch['section'], $scheduleId]);
                $count = 0;
                foreach ($allStudents->fetchAll() as $s) {
                    $check = $db->prepare("SELECT id FROM attendance_logs WHERE student_id=? AND schedule_id=? AND scan_date=?");
                    $check->execute([$s['id'], $scheduleId, $date]);
                    if (!$check->fetch()) {
                        $db->prepare("INSERT INTO attendance_logs (student_id,schedule_id,rfid_uid,scan_time,scan_date,status,marked_by,device_ip) VALUES (?,?,'MANUAL',?,?,'absent','manual','manual')")
                           ->execute([$s['id'], $scheduleId, $date.' 00:00:00', $date]);
                        $count++;
                    }
                }
                $msg = "$count student(s) marked as absent.";
            }
        } catch (Exception $e) { $err = $e->getMessage(); }
    }
}

$fSchedule = (int)($_GET['schedule'] ?? 0);
$fDate     = clean($_GET['date']     ?? date('Y-m-d'));

$mySchStmt = $db->prepare("
    SELECT sc.id, subj.code, subj.name AS subject_name,
           sc.section, sc.year_level, sc.day_of_week,
           sc.time_start, sc.time_end
    FROM schedules sc
    JOIN schedule_teachers st ON st.schedule_id = sc.id
    JOIN subjects subj ON sc.subject_id=subj.id
    WHERE st.faculty_id=? AND sc.is_active=1 AND sc.school_year_id=?
    ORDER BY subj.name
");
$mySchStmt->execute([$fid, $activeSyId]);
$mySchedules = $mySchStmt->fetchAll();

$students  = [];
$schedInfo = null;
$summary   = ['present'=>0,'late'=>0,'absent'=>0,'excused'=>0,'no_record'=>0,'total'=>0];

if ($fSchedule) {
    $schStmt = $db->prepare("SELECT sc.*, subj.name AS subject_name, subj.code AS subject_code FROM schedules sc JOIN subjects subj ON sc.subject_id=subj.id WHERE sc.id=?");
    $schStmt->execute([$fSchedule]);
    $schedInfo = $schStmt->fetch();

    if ($schedInfo) {
        $studStmt = $db->prepare("
            SELECT DISTINCT s.id, s.student_id, s.first_name, s.last_name, ar.student_type,
                   al.status, al.scan_time, al.rfid_uid, al.marked_by
            FROM students s
            LEFT JOIN student_academic_records ar ON s.id = ar.student_id AND ar.school_year_id = ?
            LEFT JOIN attendance_logs al ON al.student_id=s.id
                AND al.schedule_id=? AND al.scan_date=?
            WHERE (
                (ar.student_type='regular' AND ar.year_level=? AND LOWER(TRIM(ar.section))=LOWER(TRIM(?)))
                OR
                (ar.student_type='irregular' AND s.id IN (SELECT student_id FROM enrollments WHERE schedule_id=?))
            )
            ORDER BY s.last_name, s.first_name
        ");
        $studStmt->execute([$activeSyId, $fSchedule, $fDate, $schedInfo['year_level'], $schedInfo['section'], $fSchedule]);
        $students = $studStmt->fetchAll();

        foreach ($students as $s) {
            $summary['total']++;
            if ($s['status'] === null) $summary['no_record']++;
            else $summary[$s['status']]++;
        }
    }
}

include __DIR__ . '/../includes/header.php';
?>

<?php if ($msg): ?><div class="alert alert-success"><?php echo $msg; ?></div><?php endif; ?>
<?php if ($err): ?><div class="alert alert-danger"><?php echo htmlspecialchars($err); ?></div><?php endif; ?>

<div class="section-header">
  <h2>&#x2705; Class Attendance</h2>
</div>

<div class="filters-bar">
  <form method="GET" style="display:contents;">
    <div class="form-group">
      <label>Subject / Schedule</label>
      <select name="schedule" class="form-control" onchange="this.form.submit()">
        <option value="">Select subject...</option>
        <?php foreach ($mySchedules as $sc): ?>
        <option value="<?php echo $sc['id']; ?>" <?php echo $fSchedule==$sc['id']?'selected':''; ?>>
          <?php echo htmlspecialchars($sc['code'].' - '.$sc['subject_name'].' ('.$sc['section'].')'); ?>
        </option>
        <?php endforeach; ?>
      </select>
    </div>
    <div class="form-group">
      <label>Date</label>
      <input type="date" name="date" class="form-control" value="<?php echo $fDate; ?>" onchange="this.form.submit()">
    </div>
  </form>
</div>

<?php if ($fSchedule && $schedInfo): ?>

<div class="stats-grid" style="margin-bottom:20px;">
  <div class="stat-card blue"><div class="stat-label">Total</div><div class="stat-value"><?php echo $summary['total']; ?></div></div>
  <div class="stat-card green"><div class="stat-label">Present</div><div class="stat-value"><?php echo $summary['present']; ?></div></div>
  <div class="stat-card amber"><div class="stat-label">Late</div><div class="stat-value"><?php echo $summary['late']; ?></div></div>
  <div class="stat-card red"><div class="stat-label">Absent</div><div class="stat-value"><?php echo $summary['absent']; ?></div></div>
  <div class="stat-card purple"><div class="stat-label">Excused</div><div class="stat-value"><?php echo $summary['excused']; ?></div></div>
</div>

<div class="card">
  <div class="card-header">
    <div>
      <span class="card-title"><?php echo htmlspecialchars($schedInfo['subject_code'].' - '.$schedInfo['subject_name']); ?></span>
      <div class="text-muted" style="font-size:11px;margin-top:4px;">
        <?php echo htmlspecialchars($schedInfo['section']); ?> |
        <?php echo date('h:i A', strtotime($schedInfo['time_start'])); ?> -
        <?php echo date('h:i A', strtotime($schedInfo['time_end'])); ?> |
        <?php echo date('F j, Y', strtotime($fDate)); ?>
      </div>
    </div>
    <?php if ($summary['no_record'] > 0): ?>
    <form method="POST">
      <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars(csrfToken()); ?>">
      <input type="hidden" name="action" value="mark_all_absent">
      <input type="hidden" name="schedule_id" value="<?php echo $fSchedule; ?>">
      <input type="hidden" name="date" value="<?php echo $fDate; ?>">
      <button type="submit" class="btn btn-danger"
        onclick="return confirm('Mark all <?php echo $summary['no_record']; ?> students without record as ABSENT?')">
        &#x274C; Mark All Absent (<?php echo $summary['no_record']; ?>)
      </button>
    </form>
    <?php endif; ?>
  </div>
  <div class="table-wrap">
    <table>
      <thead>
        <tr><th>#</th><th>Student ID</th><th>Name</th><th>Type</th><th>Time</th><th>Method</th><th>Status</th><th>Actions</th></tr>
      </thead>
      <tbody>
        <?php if ($students): $n=1; foreach ($students as $s): ?>
        <tr>
          <td class="text-muted"><?php echo $n++; ?></td>
          <td class="mono"><?php echo htmlspecialchars($s['student_id']); ?></td>
          <td class="fw-bold text-white"><?php echo htmlspecialchars($s['first_name'].' '.$s['last_name']); ?></td>
          <td>
            <?php if ($s['student_type'] === 'irregular'): ?>
              <span class="badge badge-late" style="font-size:10px;">IRR</span>
            <?php else: ?>
              <span class="badge badge-present" style="font-size:10px;">REG</span>
            <?php endif; ?>
          </td>
          <td class="mono" style="font-size:11px;">
            <?php echo $s['scan_time'] ? date('h:i A', strtotime($s['scan_time'])) : '-'; ?>
          </td>
          <td style="font-size:11px;">
            <?php
            if ($s['marked_by'] === 'auto')   echo '<span style="color:#f59e0b;">Auto</span>';
            elseif ($s['marked_by'] === 'manual') echo '<span style="color:#a78bfa;">Manual</span>';
            elseif ($s['marked_by'] === 'rfid')   echo '<span style="color:#60a5fa;">RFID</span>';
            else echo '<span class="text-muted">-</span>';
            ?>
          </td>
          <td>
            <?php if ($s['status'] === null): ?>
              <span class="badge badge-absent">No Record</span>
            <?php else: ?>
              <span class="badge badge-<?php echo $s['status']; ?>"><?php echo ucfirst($s['status']); ?></span>
            <?php endif; ?>
          </td>
          <td>
            <div class="flex gap-2">
              <?php if ($s['status'] !== 'present'): ?>
              <form method="POST" style="display:inline;">
                <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars(csrfToken()); ?>">
                <input type="hidden" name="action" value="mark_present">
                <input type="hidden" name="schedule_id" value="<?php echo $fSchedule; ?>">
                <input type="hidden" name="student_id" value="<?php echo $s['id']; ?>">
                <input type="hidden" name="date" value="<?php echo $fDate; ?>">
                <button class="btn btn-success btn-sm" title="Present">P</button>
              </form>
              <?php endif; ?>
              <?php if ($s['status'] !== 'late'): ?>
              <form method="POST" style="display:inline;">
                <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars(csrfToken()); ?>">
                <input type="hidden" name="action" value="mark_late">
                <input type="hidden" name="schedule_id" value="<?php echo $fSchedule; ?>">
                <input type="hidden" name="student_id" value="<?php echo $s['id']; ?>">
                <input type="hidden" name="date" value="<?php echo $fDate; ?>">
                <button class="btn btn-warning btn-sm" title="Late">L</button>
              </form>
              <?php endif; ?>
              <?php if ($s['status'] !== 'absent'): ?>
              <form method="POST" style="display:inline;">
                <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars(csrfToken()); ?>">
                <input type="hidden" name="action" value="mark_absent">
                <input type="hidden" name="schedule_id" value="<?php echo $fSchedule; ?>">
                <input type="hidden" name="student_id" value="<?php echo $s['id']; ?>">
                <input type="hidden" name="date" value="<?php echo $fDate; ?>">
                <button class="btn btn-danger btn-sm" title="Absent">A</button>
              </form>
              <?php endif; ?>
              <?php if ($s['status'] !== 'excused'): ?>
              <button class="btn btn-ghost btn-sm" title="Excused"
                onclick="excuseStudent(<?php echo $s['id']; ?>,'<?php echo htmlspecialchars($s['first_name'].' '.$s['last_name']); ?>')">E</button>
              <?php endif; ?>
            </div>
          </td>
        </tr>
        <?php endforeach; else: ?>
        <tr><td colspan="8"><div class="empty-state"><div class="empty-icon">&#x1F393;</div><p>No students enrolled in this subject.</p></div></td></tr>
        <?php endif; ?>
      </tbody>
    </table>
  </div>
</div>

<?php else: ?>
<div class="card"><div class="card-body"><div class="empty-state"><div class="empty-icon">&#x2705;</div><p>Select a subject and date to view attendance.</p></div></div></div>
<?php endif; ?>

<div class="modal-overlay" id="excuseModal">
  <div class="modal">
    <div class="modal-header">
      <span class="modal-title">Mark as Excused</span>
      <button class="modal-close" onclick="closeModal('excuseModal')">&#x00D7;</button>
    </div>
    <form method="POST">
      <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars(csrfToken()); ?>">
      <input type="hidden" name="action" value="mark_excused">
      <input type="hidden" name="schedule_id" value="<?php echo $fSchedule; ?>">
      <input type="hidden" name="date" value="<?php echo $fDate; ?>">
      <input type="hidden" name="student_id" id="excuse_sid">
      <div class="form-group" style="margin-bottom:16px;">
        <label>Student</label>
        <input type="text" id="excuse_sname" class="form-control" readonly style="background:rgba(255,255,255,0.03);">
      </div>
      <div class="form-group" style="margin-bottom:20px;">
        <label>Reason</label>
        <textarea name="remark" class="form-control" rows="3" placeholder="Medical certificate, family emergency...">Excused absence</textarea>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-ghost" onclick="closeModal('excuseModal')">Cancel</button>
        <button type="submit" class="btn btn-warning">Mark Excused</button>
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

function excuseStudent(id, name) {
  document.getElementById('excuse_sid').value   = id;
  document.getElementById('excuse_sname').value = name;
  openModal('excuseModal');
}

setInterval(function() { location.reload(); }, 30000);
</script>

<?php include __DIR__ . '/../includes/footer.php'; ?>