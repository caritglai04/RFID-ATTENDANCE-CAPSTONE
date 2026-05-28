<?php
require_once __DIR__ . '/../includes/config.php';
requireLogin('admin');

$db = getDB();
$pageTitle = 'Analytics';
$activePage = 'Analytics';

// GET ACTIVE SCHOOL YEAR
$syStmt = $db->query("SELECT id FROM school_years WHERE is_active = 1 LIMIT 1");
$activeSyId = (int)$syStmt->fetchColumn();

$monthStart = date('Y-m-01');

$atRisk = $db->query("
    SELECT CONCAT(s.first_name,' ',s.last_name) AS student_name, ar.section,
           SUM(al.status='absent') AS absences,
           SUM(al.status='late') AS lates
    FROM attendance_logs al
    JOIN students s ON al.student_id=s.id
    JOIN student_academic_records ar ON s.id = ar.student_id AND ar.school_year_id = $activeSyId
    WHERE al.scan_date >= DATE_SUB(CURDATE(), INTERVAL 30 DAY)
    GROUP BY al.student_id
    HAVING absences >= 3 OR lates >= 5
    ORDER BY absences DESC, lates DESC
    LIMIT 10
")->fetchAll();

// FIXED: Filter out irregular students to prevent "Unassigned" section data spikes
$sectionHeat = $db->query("
    SELECT ar.section,
           COUNT(*) AS total,
           SUM(al.status='present') AS present,
           SUM(al.status='late') AS late,
           SUM(al.status='absent') AS absent,
           SUM(al.status='excused') AS excused
    FROM attendance_logs al
    JOIN students s ON al.student_id=s.id
    JOIN student_academic_records ar ON s.id = ar.student_id AND ar.school_year_id = $activeSyId
    WHERE al.scan_date >= DATE_SUB(CURDATE(), INTERVAL 30 DAY)
      AND ar.student_type = 'regular' 
    GROUP BY ar.section
    ORDER BY absent DESC, late DESC
")->fetchAll();

// FIXED: Forced the trend to only look at logs from schedules attached to the ACTIVE school year
$monthlyTrend = $db->query("
    SELECT DATE_FORMAT(al.scan_date, '%Y-%m') AS ym,
           COUNT(*) AS total,
           SUM(al.status='present') AS present,
           SUM(al.status='late') AS late,
           SUM(al.status='absent') AS absent,
           SUM(al.status='excused') AS excused
    FROM attendance_logs al
    JOIN schedules sc ON al.schedule_id = sc.id
    WHERE al.scan_date >= DATE_SUB(CURDATE(), INTERVAL 6 MONTH)
      AND sc.school_year_id = $activeSyId
    GROUP BY DATE_FORMAT(al.scan_date, '%Y-%m')
    ORDER BY ym
")->fetchAll();

include __DIR__ . '/../includes/header.php';
?>

<div class="section-header">
  <h2>📊 Smart Analytics</h2>
</div>

<div style="display:grid;grid-template-columns:1fr 1fr;gap:20px;margin-bottom:20px;">
  <div class="card">
    <div class="card-header"><span class="card-title">⚠ At-Risk Students (30 days)</span></div>
    <div class="table-wrap">
      <table>
        <thead><tr><th>Student</th><th>Section</th><th>Absences</th><th>Lates</th></tr></thead>
        <tbody>
        <?php if ($atRisk): foreach ($atRisk as $r): ?>
          <tr>
            <td class="fw-bold text-white"><?php echo htmlspecialchars($r['student_name']); ?></td>
            <td><?php echo htmlspecialchars($r['section'] ?? 'Unassigned'); ?></td>
            <td><span class="badge badge-absent"><?php echo (int)$r['absences']; ?></span></td>
            <td><span class="badge badge-late"><?php echo (int)$r['lates']; ?></span></td>
          </tr>
        <?php endforeach; else: ?>
          <tr><td colspan="4"><div class="empty-state"><div class="empty-icon">✅</div><p>No at-risk student detected.</p></div></td></tr>
        <?php endif; ?>
        </tbody>
      </table>
    </div>
  </div>

  <div class="card">
    <div class="card-header"><span class="card-title">🔥 Section Heatmap (Regular Students)</span></div>
    <div class="table-wrap">
      <table>
        <thead><tr><th>Section</th><th>Present</th><th>Late</th><th>Absent</th><th>Excused</th></tr></thead>
        <tbody>
        <?php if ($sectionHeat): foreach ($sectionHeat as $h): ?>
          <tr>
            <td class="fw-bold text-white"><?php echo htmlspecialchars($h['section'] ?? 'Unassigned'); ?></td>
            <td><?php echo (int)$h['present']; ?></td>
            <td><?php echo (int)$h['late']; ?></td>
            <td><span class="badge badge-absent"><?php echo (int)$h['absent']; ?></span></td>
            <td><?php echo (int)$h['excused']; ?></td>
          </tr>
        <?php endforeach; else: ?>
          <tr><td colspan="5"><div class="empty-state"><div class="empty-icon">📋</div><p>No data yet.</p></div></td></tr>
        <?php endif; ?>
        </tbody>
      </table>
    </div>
  </div>
</div>

<div class="card">
  <div class="card-header"><span class="card-title">📈 Monthly Trend (Current Academic Year)</span></div>
  <div class="table-wrap">
    <table>
      <thead><tr><th>Month</th><th>Total</th><th>Present</th><th>Late</th><th>Absent</th><th>Excused</th></tr></thead>
      <tbody>
      <?php if ($monthlyTrend): foreach ($monthlyTrend as $m): ?>
        <tr>
          <td class="mono"><?php echo htmlspecialchars($m['ym']); ?></td>
          <td><?php echo (int)$m['total']; ?></td>
          <td><?php echo (int)$m['present']; ?></td>
          <td><?php echo (int)$m['late']; ?></td>
          <td><?php echo (int)$m['absent']; ?></td>
          <td><?php echo (int)$m['excused']; ?></td>
        </tr>
      <?php endforeach; else: ?>
        <tr><td colspan="6"><div class="empty-state"><div class="empty-icon">📋</div><p>No trend data available.</p></div></td></tr>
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