<?php
require_once __DIR__ . '/../includes/config.php';
requireLogin();
if (!in_array($_SESSION['role'], ['faculty','admin'])) {
    header('Location: ' . APP_URL . '/unauthorized.php'); exit;
}

$db = getDB();
$pageTitle  = 'My Schedule';
$activePage = 'My Schedule';

$activeSyId = getActiveSchoolYearId();

$stmt = $db->prepare("SELECT * FROM faculty WHERE user_id=?");
$stmt->execute([$_SESSION['user_id']]);
$faculty = $stmt->fetch();
if (!$faculty) die('Faculty profile not found.');
$fid = $faculty['id'];

// Get all active schedules for this faculty
$schedules = $db->prepare("
    SELECT sc.*,
           subj.code AS subject_code, subj.name AS subject_name, subj.units,
           sy.year_label
    FROM schedules sc
    JOIN schedule_teachers st ON st.schedule_id = sc.id
    JOIN subjects     subj ON sc.subject_id     = subj.id
    JOIN school_years sy   ON sc.school_year_id = sy.id
    WHERE st.faculty_id = ? AND sc.is_active = 1 AND sc.school_year_id = ?
    ORDER BY sc.day_of_week, sc.time_start
");
$schedules->execute([$fid, $activeSyId]);
$allSchedules = $schedules->fetchAll();

// Group by day
$byDay = [];
$dayOrder = ['Mon','Tue','Wed','Thu','Fri','Sat','Sun'];
foreach ($allSchedules as $sc) {
    $days = explode(',', $sc['day_of_week']);
    foreach ($days as $day) {
        $day = trim($day);
        if (!isset($byDay[$day])) $byDay[$day] = [];
        $byDay[$day][] = $sc;
    }
}

$today = date('D');

// Count students per schedule using new academic records table
function getStudentCount($db, $sc) {
    $activeSyId = getActiveSchoolYearId();
    $stmt = $db->prepare("
        SELECT COUNT(DISTINCT s.id) FROM students s
        JOIN student_academic_records ar ON s.id = ar.student_id AND ar.school_year_id = ?
        WHERE (
            (ar.student_type='regular' AND ar.year_level=? AND LOWER(TRIM(ar.section))=LOWER(TRIM(?)))
            OR
            (ar.student_type='irregular' AND s.id IN (SELECT student_id FROM enrollments WHERE schedule_id=?))
        )
    ");
    $stmt->execute([$activeSyId, $sc['year_level'], $sc['section'], $sc['id']]);
    return $stmt->fetchColumn();
}

include __DIR__ . '/../includes/header.php';
?>

<div class="section-header">
  <h2>&#x1F4C5; My Schedule</h2>
  <div class="text-muted" style="font-size:13px;">
    <?php echo date('l, F j, Y'); ?> — Today is <strong style="color:#93c5fd;"><?php echo $today; ?></strong>
  </div>
</div>

<?php if (empty($allSchedules)): ?>
<div class="card">
  <div class="card-body">
    <div class="empty-state">
      <div class="empty-icon">&#x1F4C5;</div>
      <p>No schedules assigned yet.</p>
      <p class="text-muted" style="font-size:12px;margin-top:8px;">
        Contact the admin to assign subjects to your account.
      </p>
    </div>
  </div>
</div>

<?php else: ?>

<div class="stats-grid" style="margin-bottom:24px;">
  <div class="stat-card blue">
    <div class="stat-label">Total Subjects</div>
    <div class="stat-value"><?php echo count($allSchedules); ?></div>
  </div>
  <div class="stat-card green">
    <div class="stat-label">Today's Classes</div>
    <div class="stat-value"><?php echo isset($byDay[$today]) ? count($byDay[$today]) : 0; ?></div>
  </div>
  <div class="stat-card amber">
    <div class="stat-label">Days with Class</div>
    <div class="stat-value"><?php echo count($byDay); ?></div>
  </div>
</div>

<?php if (isset($byDay[$today]) && count($byDay[$today]) > 0): ?>
<div class="card" style="margin-bottom:20px;border-color:rgba(59,130,246,0.4);">
  <div class="card-header" style="background:rgba(59,130,246,0.08);">
    <span class="card-title">
      <span class="live-dot"></span>
      Today's Classes (<?php echo $today; ?>)
    </span>
  </div>
  <div class="table-wrap">
    <table>
      <thead>
        <tr><th>Subject</th><th>Section</th><th>Time</th><th>Room</th><th>Students</th><th>Action</th></tr>
      </thead>
      <tbody>
        <?php foreach ($byDay[$today] as $sc):
          $count = getStudentCount($db, $sc);
          $now   = date('H:i:s');
          $isNow = ($now >= $sc['time_start'] && $now <= $sc['time_end']);
        ?>
        <tr style="<?php echo $isNow ? 'background:rgba(34,197,94,0.06);' : ''; ?>">
          <td>
            <div class="fw-bold" style="color:#93c5fd;"><?php echo htmlspecialchars($sc['subject_code']); ?></div>
            <div class="text-muted" style="font-size:11px;"><?php echo htmlspecialchars($sc['subject_name']); ?></div>
            <?php if ($isNow): ?>
            <span style="font-size:10px;color:#4ade80;font-weight:600;">&#x25CF; ONGOING</span>
            <?php endif; ?>
          </td>
          <td>Yr <?php echo $sc['year_level']; ?> — <?php echo htmlspecialchars($sc['section']); ?></td>
          <td class="mono" style="font-size:12px;">
            <?php echo date('h:i A', strtotime($sc['time_start'])); ?><br>
            <?php echo date('h:i A', strtotime($sc['time_end'])); ?>
          </td>
          <td class="text-muted"><?php echo htmlspecialchars($sc['room'] ?? '-'); ?></td>
          <td>
            <span class="fw-bold text-white"><?php echo $count; ?></span>
            <span class="text-muted" style="font-size:11px;"> enrolled</span>
          </td>
          <td>
            <a href="<?php echo APP_URL; ?>/faculty/attendance.php?schedule=<?php echo $sc['id']; ?>"
               class="btn btn-primary btn-sm">View Attendance</a>
          </td>
        </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</div>
<?php endif; ?>

<div class="card">
  <div class="card-header">
    <span class="card-title">&#x1F4CB; Full Weekly Schedule</span>
  </div>
  <div class="table-wrap">
    <table>
      <thead>
        <tr><th>Day</th><th>Subject</th><th>Year / Section</th><th>Time</th><th>Room</th><th>Students</th><th>SY / Sem</th></tr>
      </thead>
      <tbody>
        <?php
        $displayed = [];
        foreach ($dayOrder as $day):
          if (!isset($byDay[$day])) continue;
          $daySchedules = $byDay[$day];
          $first = true;
          foreach ($daySchedules as $sc):
            $key = $sc['id'] . '_' . $day;
            if (in_array($key, $displayed)) continue;
            $displayed[] = $key;
            $count = getStudentCount($db, $sc);
            $isToday = ($day === $today);
        ?>
        <tr style="<?php echo $isToday ? 'background:rgba(59,130,246,0.04);' : ''; ?>">
          <?php if ($first): ?>
          <td rowspan="<?php echo count($daySchedules); ?>"
              style="border-right:1px solid rgba(255,255,255,0.08);vertical-align:top;padding-top:14px;">
            <div class="fw-bold" style="color:<?php echo $isToday ? '#93c5fd' : 'var(--text)'; ?>;">
              <?php echo $day; ?>
            </div>
            <?php if ($isToday): ?>
            <div style="font-size:10px;color:#4ade80;">Today</div>
            <?php endif; ?>
          </td>
          <?php $first = false; endif; ?>
          <td>
            <div style="color:#93c5fd;font-weight:600;"><?php echo htmlspecialchars($sc['subject_code']); ?></div>
            <div class="text-muted" style="font-size:11px;"><?php echo htmlspecialchars($sc['subject_name']); ?></div>
          </td>
          <td>Yr <?php echo $sc['year_level']; ?> — <?php echo htmlspecialchars($sc['section']); ?></td>
          <td class="mono" style="font-size:11px;">
            <?php echo date('h:i A', strtotime($sc['time_start'])); ?> -
            <?php echo date('h:i A', strtotime($sc['time_end'])); ?>
          </td>
          <td class="text-muted"><?php echo htmlspecialchars($sc['room'] ?? '-'); ?></td>
          <td>
            <span class="fw-bold text-white"><?php echo $count; ?></span>
          </td>
          <td style="font-size:11px;color:var(--muted);">
            <?php echo htmlspecialchars($sc['year_label']); ?><br>
            <?php echo $sc['semester']; ?> Sem
          </td>
        </tr>
        <?php endforeach; endforeach; ?>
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