<?php
require_once __DIR__ . '/../includes/config.php';
requireLogin();
if (!in_array($_SESSION['role'], ['faculty', 'admin'], true)) {
    header('Location: ' . APP_URL . '/unauthorized.php');
    exit;
}

$db = getDB();
$pageTitle = 'Session Controls';
$activePage = 'Session Controls';
$msg = $err = '';

$activeSyId = getActiveSchoolYearId();

$stmt = $db->prepare("SELECT * FROM faculty WHERE user_id=?");
$stmt->execute([$_SESSION['user_id']]);
$faculty = $stmt->fetch();
if (!$faculty) {
    die('Faculty profile not found.');
}
$fid = (int)$faculty['id'];

$hasColumns = true;
try {
    $col1 = $db->query("SHOW COLUMNS FROM schedules LIKE 'attendance_open'")->fetch();
    $col2 = $db->query("SHOW COLUMNS FROM schedules LIKE 'late_grace_minutes'")->fetch();
    $hasColumns = (bool)$col1 && (bool)$col2;
} catch (Exception $e) {
    $hasColumns = false;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verifyCsrfToken($_POST['csrf_token'] ?? null)) {
        $err = 'Invalid request token.';
    } elseif (!$hasColumns) {
        $err = 'Session control columns are missing. Run migration first.';
    } else {
        $scheduleId = (int)($_POST['schedule_id'] ?? 0);
        $attendanceOpen = isset($_POST['attendance_open']) ? 1 : 0;
        $grace = max(0, min(60, (int)($_POST['late_grace_minutes'] ?? 5)));
        if ($scheduleId <= 0) {
            $err = 'Invalid schedule.';
        } else {
            $verify = $db->prepare("SELECT id FROM schedules WHERE id=? AND EXISTS (SELECT 1 FROM schedule_teachers st WHERE st.schedule_id=schedules.id AND st.faculty_id=?)");
            $verify->execute([$scheduleId, $fid]);
            if (!$verify->fetch()) {
                $err = 'Schedule not found.';
            } else {
                $upd = $db->prepare("UPDATE schedules SET attendance_open=?, late_grace_minutes=? WHERE id=?");
                $upd->execute([$attendanceOpen, $grace, $scheduleId]);
                $msg = 'Session controls updated.';
            }
        }
    }
}

$schedules = $db->prepare("
    SELECT sc.id, sc.day_of_week, sc.time_start, sc.time_end, sc.section, sc.year_level,
           sc.attendance_open, sc.late_grace_minutes,
           subj.code AS subject_code, subj.name AS subject_name
    FROM schedules sc
    JOIN schedule_teachers st ON st.schedule_id = sc.id
    JOIN subjects subj ON sc.subject_id=subj.id
    WHERE st.faculty_id=? AND sc.is_active=1 AND sc.school_year_id=?
    ORDER BY sc.day_of_week, sc.time_start
");
$schedules->execute([$fid, $activeSyId]);
$rows = $schedules->fetchAll();

include __DIR__ . '/../includes/header.php';
?>
<?php if ($msg): ?><div class="alert alert-success"><?php echo htmlspecialchars($msg); ?></div><?php endif; ?>
<?php if ($err): ?><div class="alert alert-danger"><?php echo htmlspecialchars($err); ?></div><?php endif; ?>

<div class="section-header">
  <h2>⏱ Class / Session Controls</h2>
</div>

<?php if (!$hasColumns): ?>
<div class="card"><div class="card-body">Run the migration to enable this page (`attendance_open`, `late_grace_minutes`).</div></div>
<?php else: ?>
<div class="card">
  <div class="table-wrap">
    <table>
      <thead>
        <tr><th>Subject</th><th>Section</th><th>Schedule</th><th>Attendance Window</th><th>Grace (mins)</th><th>Action</th></tr>
      </thead>
      <tbody>
      <?php foreach ($rows as $r): ?>
        <tr>
          <td><div class="fw-bold text-white"><?php echo htmlspecialchars($r['subject_code']); ?></div><div class="text-muted" style="font-size:11px;"><?php echo htmlspecialchars($r['subject_name']); ?></div></td>
          <td>Yr <?php echo (int)$r['year_level']; ?> - <?php echo htmlspecialchars($r['section']); ?></td>
          <td class="mono"><?php echo htmlspecialchars($r['day_of_week']); ?> <?php echo date('h:i A', strtotime($r['time_start'])); ?> - <?php echo date('h:i A', strtotime($r['time_end'])); ?></td>
          <td><?php echo ((int)$r['attendance_open'] === 1) ? 'Open' : 'Closed'; ?></td>
          <td><?php echo (int)$r['late_grace_minutes']; ?></td>
          <td>
            <form method="POST" style="display:flex;gap:8px;align-items:center;">
              <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars(csrfToken()); ?>">
              <input type="hidden" name="schedule_id" value="<?php echo (int)$r['id']; ?>">
              <label style="display:flex;align-items:center;gap:6px;font-size:11px;color:var(--muted);text-transform:none;letter-spacing:0;">
                <input type="checkbox" name="attendance_open" value="1" <?php echo ((int)$r['attendance_open'] === 1) ? 'checked' : ''; ?>>
                Open
              </label>
              <input type="number" name="late_grace_minutes" min="0" max="60" value="<?php echo (int)$r['late_grace_minutes']; ?>" class="form-control" style="width:90px;">
              <button class="btn btn-primary btn-sm" type="submit">Save</button>
            </form>
          </td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  </div>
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