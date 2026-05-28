<?php
require_once __DIR__ . '/../includes/config.php';
requireLogin();
if (!in_array($_SESSION['role'], ['faculty','admin'])) {
    header('Location: ' . APP_URL . '/unauthorized.php'); exit;
}

$db = getDB();
$pageTitle  = 'Reports';
$activePage = 'Reports';
$activeSyId = getActiveSchoolYearId();

$stmt = $db->prepare("SELECT * FROM faculty WHERE user_id=?");
$stmt->execute([$_SESSION['user_id']]);
$faculty = $stmt->fetch();
if (!$faculty) die('Faculty profile not found.');
$fid = $faculty['id'];

$fSchedule = (int)($_GET['schedule'] ?? 0);
$fMonth    = (int)($_GET['month']    ?? date('m'));
$fYear     = (int)($_GET['year']     ?? date('Y'));

$mySchedules = $db->prepare("
    SELECT sc.id, subj.code, subj.name AS subject_name, sc.section
    FROM schedules sc
    JOIN schedule_teachers st ON st.schedule_id = sc.id
    JOIN subjects subj ON sc.subject_id=subj.id
    WHERE st.faculty_id=? AND sc.is_active=1 AND sc.school_year_id=?
    ORDER BY subj.name
");
$mySchedules->execute([$fid, $activeSyId]);
$schedules = $mySchedules->fetchAll();

$monthlySummary = $db->prepare("
    SELECT subj.code, sc.section,
           COUNT(*) AS total, SUM(al.status='present') AS present, SUM(al.status='late') AS late, SUM(al.status='absent') AS absent
    FROM attendance_logs al
    JOIN schedules sc ON al.schedule_id = sc.id
    JOIN subjects subj ON sc.subject_id = subj.id
    WHERE EXISTS (SELECT 1 FROM schedule_teachers st WHERE st.schedule_id=sc.id AND st.faculty_id=?)
      AND MONTH(al.scan_time) = ? AND YEAR(al.scan_time) = ? AND sc.school_year_id = ?
    GROUP BY sc.id
    ORDER BY subj.name
");
$monthlySummary->execute([$fid, $fMonth, $fYear, $activeSyId]);
$summary = $monthlySummary->fetchAll();

$studentReport = [];
if ($fSchedule) {
    $schInfo = $db->prepare("SELECT sc.*, subj.code AS subject_code FROM schedules sc JOIN subjects subj ON sc.subject_id=subj.id WHERE sc.id=? AND EXISTS (SELECT 1 FROM schedule_teachers st WHERE st.schedule_id=sc.id AND st.faculty_id=?)");
    $schInfo->execute([$fSchedule, $fid]);
    $selectedSched = $schInfo->fetch();

    if ($selectedSched) {
        $studReport = $db->prepare("
            SELECT s.student_id, CONCAT(s.first_name,' ',s.last_name) AS student_name,
                   COUNT(al.id) AS total_classes, SUM(al.status='present') AS present, SUM(al.status='late') AS late, SUM(al.status='absent') AS absent
            FROM students s
            JOIN student_academic_records ar ON s.id = ar.student_id AND ar.school_year_id = ?
            LEFT JOIN attendance_logs al ON al.student_id=s.id AND al.schedule_id=? AND MONTH(al.scan_time)=? AND YEAR(al.scan_time)=?
            WHERE ((ar.student_type='regular' AND ar.year_level=? AND LOWER(TRIM(ar.section))=LOWER(TRIM(?)))
                OR (ar.student_type='irregular' AND s.id IN (SELECT student_id FROM enrollments WHERE schedule_id=?)))
            GROUP BY s.id ORDER BY s.last_name, s.first_name
        ");
        $studReport->execute([$activeSyId, $fSchedule, $fMonth, $fYear, $selectedSched['year_level'], $selectedSched['section'], $fSchedule]);
        $studentReport = $studReport->fetchAll();
    }
}

include __DIR__ . '/../includes/header.php';
?>

<style>
  .card { border: 1px solid rgba(255,255,255,0.05); background: rgba(255,255,255,0.02); box-shadow: none; margin-bottom: 24px; }
  .table-wrap table th { color: #9ca3af; font-weight: 500; font-size: 12px; border-bottom: 1px solid rgba(255,255,255,0.05); }
  .table-wrap table td { border-bottom: 1px solid rgba(255,255,255,0.02); padding: 12px 10px; }
  .text-subtle { color: #6b7280; font-size: 12px; }
  .filters .form-control { background: rgba(255,255,255,0.03); border: 1px solid rgba(255,255,255,0.1); color: #d1d5db; padding: 6px 12px; border-radius: 4px; }
</style>

<div class="section-header" style="margin-bottom: 30px; display: flex; justify-content: space-between; align-items: flex-end;">
  <h2 style="font-weight: 400;">Analytics</h2>
  <form method="GET" class="filters" style="display: flex; gap: 8px;">
    <?php if ($fSchedule): ?><input type="hidden" name="schedule" value="<?php echo $fSchedule; ?>"><?php endif; ?>
    <select name="month" class="form-control" onchange="this.form.submit()">
      <?php for($m=1;$m<=12;$m++): ?><option value="<?php echo $m; ?>" <?php echo $fMonth==$m?'selected':''; ?>><?php echo date('F', mktime(0,0,0,$m,1)); ?></option><?php endfor; ?>
    </select>
    <select name="year" class="form-control" onchange="this.form.submit()">
      <?php for($y=date('Y');$y>=date('Y')-2;$y--): ?><option value="<?php echo $y; ?>" <?php echo $fYear==$y?'selected':''; ?>><?php echo $y; ?></option><?php endfor; ?>
    </select>
  </form>
</div>

<div class="card">
  <div class="card-header" style="border-bottom:none;"><span style="font-weight: 500; font-size: 14px;">Course Aggregates</span></div>
  <?php if ($summary): ?>
  <div class="table-wrap">
    <table>
      <thead><tr><th>Course</th><th>Present</th><th>Late</th><th>Absent</th><th>Overall Rate</th></tr></thead>
      <tbody>
        <?php foreach ($summary as $s): $r = $s['total']>0 ? round(($s['present']+$s['late'])/$s['total']*100) : 0; ?>
        <tr>
          <td style="color:#d1d5db;"><?php echo htmlspecialchars($s['code'] . ' - ' . $s['section']); ?></td>
          <td class="text-subtle"><?php echo $s['present']; ?></td>
          <td class="text-subtle"><?php echo $s['late']; ?></td>
          <td class="text-subtle"><?php echo $s['absent']; ?></td>
          <td style="color: <?php echo $r>=75?'#4ade80':'#fbbf24'; ?>;"><?php echo $r; ?>%</td>
        </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
  <?php else: ?>
  <div class="card-body"><p class="text-subtle" style="text-align: center;">No aggregate data for this period.</p></div>
  <?php endif; ?>
</div>

<div class="card">
  <div class="card-header" style="border-bottom:none; display: flex; justify-content: space-between; align-items: center;">
    <span style="font-weight: 500; font-size: 14px;">Student Detail Report</span>
    <form method="GET" class="filters">
      <input type="hidden" name="month" value="<?php echo $fMonth; ?>">
      <input type="hidden" name="year"  value="<?php echo $fYear; ?>">
      <select name="schedule" class="form-control" onchange="this.form.submit()" style="width: 250px;">
        <option value="">Select subject...</option>
        <?php foreach ($schedules as $sc): ?>
        <option value="<?php echo $sc['id']; ?>" <?php echo $fSchedule==$sc['id']?'selected':''; ?>><?php echo htmlspecialchars($sc['code'].' - '.$sc['section']); ?></option>
        <?php endforeach; ?>
      </select>
    </form>
  </div>

  <?php if ($fSchedule && !empty($studentReport)): ?>
  <div class="table-wrap">
    <table>
      <thead><tr><th>ID</th><th>Student</th><th>Present</th><th>Late</th><th>Absent</th><th>Rate</th></tr></thead>
      <tbody>
        <?php foreach ($studentReport as $s): $total = $s['total_classes'] ?: 0; $rate = $total>0 ? round(($s['present']+$s['late'])/$total*100) : 0; ?>
        <tr>
          <td class="mono text-subtle"><?php echo htmlspecialchars($s['student_id']); ?></td>
          <td style="color:#d1d5db; font-size: 13px;"><?php echo htmlspecialchars($s['student_name']); ?></td>
          <td class="text-subtle"><?php echo $s['present']; ?></td>
          <td class="text-subtle"><?php echo $s['late']; ?></td>
          <td class="text-subtle"><?php echo $s['absent']; ?></td>
          <td style="color: <?php echo $rate>=75?'#4ade80':'#fbbf24'; ?>;"><?php echo $rate; ?>%</td>
        </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
  <?php else: ?>
  <div class="card-body"><p class="text-subtle" style="text-align: center; padding: 20px 0;">Select a subject to view student details.</p></div>
  <?php endif; ?>
</div>

<script>function toggleSidebar() { document.getElementById('sidebar').classList.toggle('open'); }</script>
<?php include __DIR__ . '/../includes/footer.php'; ?>