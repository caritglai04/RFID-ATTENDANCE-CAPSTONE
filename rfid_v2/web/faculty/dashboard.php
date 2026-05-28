<?php
require_once __DIR__ . '/../includes/config.php';
requireLogin();
if ($_SESSION['role'] !== 'faculty' && $_SESSION['role'] !== 'admin') {
    header('Location: ' . APP_URL . '/unauthorized.php'); exit;
}

$db = getDB();
$pageTitle  = 'Faculty Dashboard';
$activePage = 'Dashboard';

$activeSyId = getActiveSchoolYearId();

$stmt = $db->prepare("SELECT f.* FROM faculty f WHERE f.user_id = ?");
$stmt->execute([$_SESSION['user_id']]);
$faculty = $stmt->fetch();
if (!$faculty) { die('Faculty profile not found.'); }
$fid = $faculty['id'];

$today = date('D'); // e.g. Mon
$schedules = $db->prepare("
    SELECT sc.*, subj.name AS subject_name, subj.code AS subject_code
    FROM schedules sc
    JOIN schedule_teachers st ON st.schedule_id = sc.id
    JOIN subjects subj ON sc.subject_id = subj.id
    WHERE st.faculty_id = ? AND sc.is_active = 1 AND sc.school_year_id = ?
      AND FIND_IN_SET(?, sc.day_of_week) > 0
    ORDER BY sc.time_start
");
$schedules->execute([$fid, $activeSyId, $today]);
$todaySchedules = $schedules->fetchAll();

$dateToday = date('Y-m-d');

$summary = $db->prepare("
    SELECT subj.name AS subject_name, subj.code,
           COUNT(DISTINCT al.student_id) AS attended,
           sc.section, sc.year_level,
           (SELECT COUNT(*) FROM student_academic_records ar WHERE ar.school_year_id=? AND ar.year_level=sc.year_level AND ar.section=sc.section) AS enrolled
    FROM attendance_logs al
    JOIN schedules sc ON al.schedule_id = sc.id
    JOIN subjects subj ON sc.subject_id = subj.id
    WHERE EXISTS (SELECT 1 FROM schedule_teachers st WHERE st.schedule_id=sc.id AND st.faculty_id=?)
      AND MONTH(al.scan_time) = MONTH(CURDATE())
    GROUP BY sc.id
    ORDER BY subj.name
");
$summary->execute([$activeSyId, $fid]);
$subjectSummary = $summary->fetchAll();

$recent = $db->prepare("
    SELECT al.scan_time, al.status,
           CONCAT(s.first_name,' ',s.last_name) AS student_name,
           subj.code AS subject_code
    FROM attendance_logs al
    JOIN students  s    ON al.student_id  = s.id
    JOIN schedules sc   ON al.schedule_id = sc.id
    JOIN subjects  subj ON sc.subject_id  = subj.id
    WHERE EXISTS (SELECT 1 FROM schedule_teachers st WHERE st.schedule_id=sc.id AND st.faculty_id=?)
      AND DATE(al.scan_time) = ?
    ORDER BY al.scan_time DESC
    LIMIT 10
");
$recent->execute([$fid, $dateToday]);
$recentLogs = $recent->fetchAll();

include __DIR__ . '/../includes/header.php';
?>

<div class="section-header">
  <div>
    <h2>👋 Hello, <?= htmlspecialchars($faculty['first_name']) ?>!</h2>
    <p class="text-muted" style="margin-top:4px;"><?= date('l, F j, Y') ?> — Your attendance overview</p>
  </div>
</div>

<div class="card" style="margin-bottom:20px;">
  <div class="card-header">
    <span class="card-title">📅 Today's Schedule (<?= $today ?>)</span>
  </div>
  <?php if ($todaySchedules): ?>
  <div class="table-wrap">
    <table>
      <thead><tr><th>Subject</th><th>Section</th><th>Time</th><th>Room</th><th>Present Today</th><th>Action</th></tr></thead>
      <tbody>
        <?php foreach ($todaySchedules as $sc):
          $cnt = $db->prepare("SELECT COUNT(*) FROM attendance_logs WHERE schedule_id=? AND DATE(scan_time)=?");
          $cnt->execute([$sc['id'], $dateToday]);
          $presentCnt = $cnt->fetchColumn();
          $enrolled = $db->prepare("SELECT COUNT(*) FROM student_academic_records WHERE school_year_id=? AND year_level=? AND section=?");
          $enrolled->execute([$activeSyId, $sc['year_level'], $sc['section']]);
          $total = $enrolled->fetchColumn();
        ?>
        <tr>
          <td>
            <div class="fw-bold text-white"><?= htmlspecialchars($sc['subject_name']) ?></div>
            <div class="text-muted mono" style="font-size:11px;"><?= htmlspecialchars($sc['subject_code']) ?></div>
          </td>
          <td>Yr <?= $sc['year_level'] ?> — <?= htmlspecialchars($sc['section']) ?></td>
          <td class="mono"><?= date('h:i A', strtotime($sc['time_start'])) ?> – <?= date('h:i A', strtotime($sc['time_end'])) ?></td>
          <td><?= htmlspecialchars($sc['room'] ?? '—') ?></td>
          <td>
            <div class="flex gap-2">
              <span class="fw-bold text-white"><?= $presentCnt ?>/<?= $total ?></span>
              <div class="progress-bar" style="width:80px;flex-shrink:0;">
                <div class="progress-fill progress-green" style="width:<?= $total>0?round($presentCnt/$total*100):0 ?>%"></div>
              </div>
            </div>
          </td>
          <td>
            <a href="<?= APP_URL ?>/faculty/attendance.php?schedule=<?= $sc['id'] ?>" class="btn btn-primary btn-sm">View</a>
          </td>
        </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
  <?php else: ?>
  <div class="card-body"><div class="empty-state"><div class="empty-icon">📅</div><p>No classes scheduled for today.</p></div></div>
  <?php endif; ?>
</div>

<div style="display:grid;grid-template-columns:1fr 1fr;gap:20px;">
  <div class="card">
    <div class="card-header"><span class="card-title">📚 My Subjects (This Month)</span></div>
    <?php if ($subjectSummary): ?>
    <div class="table-wrap">
      <table>
        <thead><tr><th>Subject</th><th>Section</th><th>Attended</th><th>Rate</th></tr></thead>
        <tbody>
          <?php foreach ($subjectSummary as $s): ?>
          <?php $rate = $s['enrolled']>0 ? round($s['attended']/$s['enrolled']*100) : 0; ?>
          <tr>
            <td>
              <div class="fw-bold" style="color:#93c5fd;"><?= htmlspecialchars($s['code']) ?></div>
              <div style="font-size:11px;color:var(--muted);"><?= htmlspecialchars($s['subject_name']) ?></div>
            </td>
            <td><?= htmlspecialchars($s['section']) ?></td>
            <td><span class="fw-bold text-white"><?=$s['attended']?>/<?=$s['enrolled']?></span></td>
            <td>
              <div class="flex gap-2">
                <span style="font-size:12px;"><?=$rate?>%</span>
                <div class="progress-bar" style="width:60px;">
                  <div class="progress-fill <?= $rate>=75?'progress-green':($rate>=50?'progress-amber':'') ?>"
                       style="width:<?=$rate?>%;<?= $rate<50 ? 'background:#ef4444;' : '' ?>"></div>
                </div>
              </div>
            </td>
          </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
    <?php else: ?>
    <div class="card-body"><div class="empty-state"><div class="empty-icon">📚</div><p>No data for this month yet.</p></div></div>
    <?php endif; ?>
  </div>

  <div class="card">
    <div class="card-header">
      <span class="card-title"><span class="live-dot"></span>Live Scans — Today</span>
    </div>
    <?php if ($recentLogs): ?>
    <div class="table-wrap">
      <table>
        <thead><tr><th>Time</th><th>Student</th><th>Subject</th><th>Status</th></tr></thead>
        <tbody>
          <?php foreach ($recentLogs as $r): ?>
          <tr>
            <td class="mono"><?= date('h:i A', strtotime($r['scan_time'])) ?></td>
            <td class="text-white"><?= htmlspecialchars($r['student_name']) ?></td>
            <td class="mono" style="font-size:11px;"><?= htmlspecialchars($r['subject_code']) ?></td>
            <td><span class="badge badge-<?= $r['status'] ?>"><?= ucfirst($r['status']) ?></span></td>
          </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
    <?php else: ?>
    <div class="card-body"><div class="empty-state"><div class="empty-icon">📋</div><p>No scans recorded today.</p></div></div>
    <?php endif; ?>
  </div>
</div>

<script>
function toggleSidebar() { document.getElementById('sidebar').classList.toggle('open'); }
function updateClock() {
  const el = document.getElementById('topbar-clock');
  if (el) el.textContent = new Date().toLocaleTimeString('en-PH',{hour:'2-digit',minute:'2-digit',second:'2-digit'});
}
setInterval(updateClock, 1000); updateClock();
setInterval(() => location.reload(), 30000);
</script>
<?php include __DIR__ . '/../includes/footer.php'; ?>