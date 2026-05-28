<?php
require_once __DIR__ . '/../includes/config.php';
requireLogin();
if ($_SESSION['role'] !== 'student' && $_SESSION['role'] !== 'admin') {
    header('Location: ' . APP_URL . '/unauthorized.php'); exit;
}

$db = getDB();
$pageTitle  = 'My Attendance';
$activePage = 'Dashboard';

$activeSyId = getActiveSchoolYearId();

// Get student record joined with current academic records
$stmt = $db->prepare("
    SELECT s.*, u.email, u.phone, ar.course, ar.year_level, ar.section 
    FROM students s 
    JOIN users u ON s.user_id=u.id 
    LEFT JOIN student_academic_records ar ON ar.student_id = s.id AND ar.school_year_id = ?
    WHERE s.user_id=?
");
$stmt->execute([$activeSyId, $_SESSION['user_id']]);
$student = $stmt->fetch();
if (!$student) die('Student profile not found.');
$sid = $student['id'];

// Overall stats
$stats = $db->prepare("
    SELECT
      COUNT(*) AS total_classes,
      SUM(al.status='present') AS total_present,
      SUM(al.status='late')    AS total_late,
      SUM(al.status='absent')  AS total_absent,
      SUM(al.status='excused') AS total_excused
    FROM attendance_logs al
    WHERE al.student_id = ?
");
$stats->execute([$sid]);
$overall = $stats->fetch();

// Per subject breakdown
$perSubject = $db->prepare("
    SELECT subj.code, subj.name AS subject_name,
           sc.section, sc.time_start, sc.time_end,
           CONCAT(f.first_name,' ',f.last_name) AS faculty_name,
           COUNT(*) AS total,
           SUM(al.status='present') AS present,
           SUM(al.status='late')    AS late,
           SUM(al.status='absent')  AS absent,
           SUM(al.status='excused') AS excused
    FROM attendance_logs al
    JOIN schedules sc   ON al.schedule_id = sc.id
    JOIN subjects  subj ON sc.subject_id  = subj.id
    JOIN faculty   f    ON sc.faculty_id  = f.id
    WHERE al.student_id = ?
    GROUP BY sc.id
    ORDER BY subj.name
");
$perSubject->execute([$sid]);
$subjects = $perSubject->fetchAll();

// Recent records
$recent = $db->prepare("
    SELECT al.scan_time, al.status,
           subj.code AS subject_code, subj.name AS subject_name,
           sc.time_start, sc.time_end
    FROM attendance_logs al
    JOIN schedules sc   ON al.schedule_id = sc.id
    JOIN subjects  subj ON sc.subject_id  = subj.id
    WHERE al.student_id = ?
    ORDER BY al.scan_time DESC
    LIMIT 10
");
$recent->execute([$sid]);
$recentLogs = $recent->fetchAll();

// Remarks
$remarks = $db->prepare("
    SELECT r.remark_date, r.remark_text,
           subj.name AS subject_name,
           CONCAT(f.first_name,' ',f.last_name) AS faculty_name
    FROM remarks r
    JOIN schedules sc   ON r.schedule_id = sc.id
    JOIN subjects  subj ON sc.subject_id = subj.id
    JOIN faculty   f    ON r.faculty_id  = f.id
    WHERE r.student_id = ?
    ORDER BY r.created_at DESC
    LIMIT 10
");
$remarks->execute([$sid]);
$studentRemarks = $remarks->fetchAll();

$attendanceRate = $overall['total_classes'] > 0
  ? round(($overall['total_present'] + $overall['total_late']) / $overall['total_classes'] * 100)
  : 0;

include __DIR__ . '/../includes/header.php';
?>

<div class="section-header">
  <div>
    <h2>👋 <?= htmlspecialchars($student['first_name'] . ' ' . $student['last_name']) ?></h2>
    <p class="text-muted" style="margin-top:4px;">
      <?= htmlspecialchars($student['course'] ?? 'Student') ?> — Year <?= (int)($student['year_level'] ?? 0) ?>, <?= htmlspecialchars($student['section'] ?? 'Unassigned') ?>
    </p>
  </div>
  <div style="text-align:right;">
    <div style="font-size:32px;font-weight:700;color:<?=$attendanceRate>=75?'#4ade80':'#f87171'?>;"><?= $attendanceRate ?>%</div>
    <div class="text-muted" style="font-size:12px;">Overall Attendance Rate</div>
  </div>
</div>

<div class="stats-grid" style="margin-bottom:24px;">
  <div class="stat-card blue">
    <div class="stat-icon">📚</div>
    <div class="stat-label">Total Classes</div>
    <div class="stat-value"><?= $overall['total_classes'] ?></div>
  </div>
  <div class="stat-card green">
    <div class="stat-icon">✅</div>
    <div class="stat-label">Present</div>
    <div class="stat-value"><?= $overall['total_present'] ?></div>
  </div>
  <div class="stat-card amber">
    <div class="stat-icon">⏱</div>
    <div class="stat-label">Late</div>
    <div class="stat-value"><?= $overall['total_late'] ?></div>
  </div>
  <div class="stat-card red">
    <div class="stat-icon">❌</div>
    <div class="stat-label">Absent</div>
    <div class="stat-value"><?= $overall['total_absent'] ?></div>
  </div>
  <div class="stat-card purple">
    <div class="stat-icon">📋</div>
    <div class="stat-label">Excused</div>
    <div class="stat-value"><?= $overall['total_excused'] ?></div>
  </div>
</div>

<div class="card" style="margin-bottom:20px;">
  <div class="card-header"><span class="card-title">📚 Attendance per Subject</span></div>
  <?php if ($subjects): ?>
  <div class="table-wrap">
    <table>
      <thead>
        <tr><th>Subject</th><th>Faculty</th><th>Present</th><th>Late</th><th>Absent</th><th>Excused</th><th>Rate</th></tr>
      </thead>
      <tbody>
        <?php foreach ($subjects as $s):
          $total = $s['total'];
          $rate  = $total > 0 ? round(($s['present']+$s['late'])/$total*100) : 0;
        ?>
        <tr>
          <td>
            <div class="fw-bold" style="color:#93c5fd;"><?= htmlspecialchars($s['code']) ?></div>
            <div style="font-size:11px;color:var(--muted);"><?= htmlspecialchars($s['subject_name']) ?></div>
          </td>
          <td><?= htmlspecialchars($s['faculty_name']) ?></td>
          <td><span class="badge badge-present"><?= $s['present'] ?></span></td>
          <td><span class="badge badge-late"><?= $s['late'] ?></span></td>
          <td><span class="badge badge-absent"><?= $s['absent'] ?></span></td>
          <td><span class="badge badge-excused"><?= $s['excused'] ?></span></td>
          <td>
            <div class="flex gap-2">
              <span style="font-size:12px;color:<?=$rate>=75?'#4ade80':'#f87171'?>;font-weight:600;"><?=$rate?>%</span>
              <div class="progress-bar" style="width:80px;">
                <div class="progress-fill" style="width:<?=$rate?>%;background:<?=$rate>=75?'#22c55e':'#ef4444'?>;"></div>
              </div>
            </div>
          </td>
        </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
  <?php else: ?>
  <div class="card-body"><div class="empty-state"><div class="empty-icon">📚</div><p>No attendance records yet.</p></div></div>
  <?php endif; ?>
</div>

<div style="display:grid;grid-template-columns:1fr 1fr;gap:20px;">
  <div class="card">
    <div class="card-header"><span class="card-title">🕐 Recent Attendance</span></div>
    <?php if ($recentLogs): ?>
    <div class="table-wrap">
      <table>
        <thead><tr><th>Date / Time</th><th>Subject</th><th>Status</th></tr></thead>
        <tbody>
          <?php foreach ($recentLogs as $r): ?>
          <tr>
            <td>
              <div class="fw-bold text-white"><?= date('M j, Y', strtotime($r['scan_time'])) ?></div>
              <div class="mono text-muted" style="font-size:11px;"><?= date('h:i A', strtotime($r['scan_time'])) ?></div>
            </td>
            <td class="mono" style="font-size:12px;"><?= htmlspecialchars($r['subject_code']) ?></td>
            <td><span class="badge badge-<?= $r['status'] ?>"><?= ucfirst($r['status']) ?></span></td>
          </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
    <?php else: ?>
    <div class="card-body"><div class="empty-state"><div class="empty-icon">🕐</div><p>No records yet.</p></div></div>
    <?php endif; ?>
  </div>

  <div class="card">
    <div class="card-header"><span class="card-title">📝 Teacher Remarks</span></div>
    <?php if ($studentRemarks): ?>
    <div style="padding:8px 16px; display:flex; flex-direction:column; gap:10px; max-height:400px; overflow-y:auto;">
      <?php foreach ($studentRemarks as $r): ?>
      <div style="background:rgba(255,255,255,0.04);border:1px solid rgba(255,255,255,0.07);border-radius:8px;padding:12px 14px;">
        <div class="flex gap-2 mb-1" style="justify-content:space-between;">
          <span style="font-size:12px;color:#93c5fd;font-weight:600;"><?= htmlspecialchars($r['subject_name']) ?></span>
          <span class="text-muted mono" style="font-size:11px;"><?= date('M j, Y', strtotime($r['remark_date'])) ?></span>
        </div>
        <p style="color:var(--text);font-size:13px;margin:0;"><?= htmlspecialchars($r['remark_text']) ?></p>
        <p class="text-muted" style="font-size:11px;margin-top:4px;">— <?= htmlspecialchars($r['faculty_name']) ?></p>
      </div>
      <?php endforeach; ?>
    </div>
    <?php else: ?>
    <div class="card-body"><div class="empty-state"><div class="empty-icon">📝</div><p>No remarks from teachers yet.</p></div></div>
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
</script>
<?php include __DIR__ . '/../includes/footer.php'; ?>