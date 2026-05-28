<?php
require_once __DIR__ . '/../includes/config.php';
requireLogin('admin');

$db = getDB();
$pageTitle  = 'Attendance Reports';
$activePage = 'Reports';

// GET ACTIVE SCHOOL YEAR
$syStmt = $db->query("SELECT id FROM school_years WHERE is_active = 1 LIMIT 1");
$activeSyId = (int)$syStmt->fetchColumn();

// Month/Year filter
$month = (int)($_GET['month'] ?? date('m'));
$year  = (int)($_GET['year']  ?? date('Y'));
$sy    = "$year-" . str_pad($month, 2, '0', STR_PAD_LEFT);

// FIXED: Calculate precise date boundaries for rapid indexed database lookups
$startDate = "$year-" . str_pad($month, 2, '0', STR_PAD_LEFT) . "-01 00:00:00";
$endDate   = date('Y-m-d H:i:s', strtotime("$startDate +1 month"));

// Monthly overview per day (Index Optimized)
$dailyData = $db->prepare("
    SELECT DATE(scan_time) AS day,
           COUNT(*) AS total,
           SUM(status='present') AS present,
           SUM(status='late')    AS late,
           SUM(status='absent')  AS absent
    FROM attendance_logs
    WHERE scan_time >= ? AND scan_time < ?
    GROUP BY DATE(scan_time)
    ORDER BY day
");
$dailyData->execute([$startDate, $endDate]);
$daily = $dailyData->fetchAll();

// Per-subject this month (Index Optimized & SY Locked)
$bySubjectStmt = $db->prepare("
    SELECT subj.code, subj.name,
           COUNT(*) AS total,
           SUM(al.status='present') AS present,
           SUM(al.status='late')    AS late,
           SUM(al.status='absent')  AS absent
    FROM attendance_logs al
    JOIN schedules sc ON al.schedule_id = sc.id
    JOIN subjects subj ON sc.subject_id = subj.id
    WHERE al.scan_time >= ? AND al.scan_time < ?
      AND sc.school_year_id = ?
    GROUP BY subj.id
    ORDER BY total DESC
");
$bySubjectStmt->execute([$startDate, $endDate, $activeSyId]);
$bySubject = $bySubjectStmt->fetchAll();

// Frequent absentees this month (Index Optimized & SY Locked)
$absenteesStmt = $db->prepare("
    SELECT CONCAT(s.first_name,' ',s.last_name) AS name,
           s.student_id, ar.section, ar.year_level,
           SUM(al.status='absent') AS absences,
           SUM(al.status='late')   AS lates,
           COUNT(*) AS total
    FROM attendance_logs al
    JOIN students s ON al.student_id = s.id
    JOIN student_academic_records ar ON s.id = ar.student_id AND ar.school_year_id = ?
    WHERE al.scan_time >= ? AND al.scan_time < ?
    GROUP BY al.student_id
    HAVING absences > 0
    ORDER BY absences DESC
    LIMIT 15
");
$absenteesStmt->execute([$activeSyId, $startDate, $endDate]);
$absentees = $absenteesStmt->fetchAll();

// Overall summary (Index Optimized)
$totalsStmt = $db->prepare("
    SELECT COUNT(*) AS total,
           SUM(status='present') AS present,
           SUM(status='late')    AS late,
           SUM(status='absent')  AS absent,
           SUM(status='excused') AS excused
    FROM attendance_logs
    WHERE scan_time >= ? AND scan_time < ?
");
$totalsStmt->execute([$startDate, $endDate]);
$totals = $totalsStmt->fetch();

include __DIR__ . '/../includes/header.php';
?>

<div class="section-header">
  <h2>📅 Attendance Reports</h2>
  <form method="GET" class="flex gap-2">
    <select name="month" class="form-control" style="width:140px;">
      <?php for($m=1;$m<=12;$m++): ?>
      <option value="<?=$m?>" <?=$month==$m?'selected':''?>><?= date('F', mktime(0,0,0,$m,1)) ?></option>
      <?php endfor; ?>
    </select>
    <select name="year" class="form-control" style="width:100px;">
      <?php for($y=date('Y');$y>=date('Y')-3;$y--): ?>
      <option value="<?=$y?>" <?=$year==$y?'selected':''?>><?=$y?></option>
      <?php endfor; ?>
    </select>
    <button type="submit" class="btn btn-primary">View</button>
    <a href="<?= APP_URL ?>/api/export.php?type=attendance&date=<?= date('Y-m-d') ?>" class="btn btn-ghost">⬇ Export CSV</a>
  </form>
</div>

<div class="stats-grid" style="margin-bottom:24px;">
  <?php $rate = $totals['total']>0?round(($totals['present']+$totals['late'])/$totals['total']*100):0; ?>
  <div class="stat-card blue">
    <div class="stat-label">Total Logs</div>
    <div class="stat-value"><?= number_format($totals['total']) ?></div>
  </div>
  <div class="stat-card green">
    <div class="stat-label">Present</div>
    <div class="stat-value"><?= number_format($totals['present']) ?></div>
    <div class="stat-sub"><?= $totals['total']>0?round($totals['present']/$totals['total']*100):0 ?>%</div>
  </div>
  <div class="stat-card amber">
    <div class="stat-label">Late</div>
    <div class="stat-value"><?= number_format($totals['late']) ?></div>
  </div>
  <div class="stat-card red">
    <div class="stat-label">Absent</div>
    <div class="stat-value"><?= number_format($totals['absent']) ?></div>
  </div>
  <div class="stat-card blue">
    <div class="stat-label">Attendance Rate</div>
    <div class="stat-value" style="color:<?=$rate>=75?'#4ade80':'#f87171'?>"><?= $rate ?>%</div>
  </div>
</div>

<div style="display:grid;grid-template-columns:2fr 1fr;gap:20px;margin-bottom:24px;">
  <div class="card">
    <div class="card-header"><span class="card-title">🗓 Daily Attendance — <?= date('F Y', mktime(0,0,0,$month,1,$year)) ?></span></div>
    <div class="card-body"><canvas id="dailyChart" height="160"></canvas></div>
  </div>
  <div class="card">
    <div class="card-header"><span class="card-title">📊 Status Breakdown</span></div>
    <div class="card-body" style="display:flex;align-items:center;justify-content:center;">
      <canvas id="donutChart" height="180" width="180"></canvas>
    </div>
  </div>
</div>

<div style="display:grid;grid-template-columns:1fr 1fr;gap:20px;margin-bottom:24px;">
  <div class="card">
    <div class="card-header"><span class="card-title">📚 Attendance by Subject</span></div>
    <div class="table-wrap">
      <table>
        <thead><tr><th>Subject</th><th>Total</th><th>Present</th><th>Late</th><th>Absent</th><th>Rate</th></tr></thead>
        <tbody>
          <?php foreach ($bySubject as $s):
            $r = $s['total']>0?round(($s['present']+$s['late'])/$s['total']*100):0; ?>
          <tr>
            <td><span style="color:#93c5fd;font-weight:600;"><?=htmlspecialchars($s['code'])?></span><br>
                <span style="font-size:11px;color:var(--muted);"><?=htmlspecialchars($s['name'])?></span></td>
            <td><?=$s['total']?></td>
            <td><span class="badge badge-present"><?=$s['present']?></span></td>
            <td><span class="badge badge-late"><?=$s['late']?></span></td>
            <td><span class="badge badge-absent"><?=$s['absent']?></span></td>
            <td><span style="color:<?=$r>=75?'#4ade80':'#f87171'?>;font-weight:600;"><?=$r?>%</span></td>
          </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  </div>

  <div class="card">
    <div class="card-header"><span class="card-title">⚠️ Students with Absences</span></div>
    <div class="table-wrap">
      <table>
        <thead><tr><th>Student</th><th>Section</th><th>Absences</th><th>Lates</th></tr></thead>
        <tbody>
          <?php foreach ($absentees as $a): ?>
          <tr>
            <td>
              <div class="fw-bold text-white"><?=htmlspecialchars($a['name'])?></div>
              <div class="mono text-muted" style="font-size:11px;"><?=htmlspecialchars($a['student_id'])?></div>
            </td>
            <td>Yr<?=(int)($a['year_level']??0)?> <?=htmlspecialchars($a['section']??'Unassigned')?></td>
            <td><span class="badge badge-absent"><?=$a['absences']?></span></td>
            <td><span class="badge badge-late"><?=$a['lates']?></span></td>
          </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  </div>
</div>

<script src="https://cdnjs.cloudflare.com/ajax/libs/Chart.js/4.4.1/chart.umd.min.js"></script>
<script>
function toggleSidebar() { document.getElementById('sidebar').classList.toggle('open'); }
function updateClock() {
  const el = document.getElementById('topbar-clock');
  if (el) el.textContent = new Date().toLocaleTimeString('en-PH',{hour:'2-digit',minute:'2-digit',second:'2-digit'});
}
setInterval(updateClock, 1000); updateClock();

const daily   = <?= json_encode(array_values($daily)) ?>;
const labels  = daily.map(d => d.day.substring(5)); // MM-DD
const totals  = <?= json_encode($totals) ?>;

// Daily chart
new Chart(document.getElementById('dailyChart'), {
  type: 'line',
  data: {
    labels,
    datasets: [
      { label:'Present', data:daily.map(d=>+d.present), borderColor:'#22c55e', backgroundColor:'rgba(34,197,94,0.1)', tension:0.4, fill:true },
      { label:'Late',    data:daily.map(d=>+d.late),    borderColor:'#f59e0b', backgroundColor:'rgba(245,158,11,0.1)', tension:0.4, fill:false },
      { label:'Absent',  data:daily.map(d=>+d.absent),  borderColor:'#ef4444', backgroundColor:'rgba(239,68,68,0.1)',  tension:0.4, fill:false },
    ]
  },
  options:{
    responsive:true,
    plugins:{legend:{labels:{color:'#94a3b8',font:{size:11}}}},
    scales:{
      x:{ticks:{color:'#64748b'},grid:{color:'rgba(255,255,255,0.04)'}},
      y:{ticks:{color:'#64748b'},grid:{color:'rgba(255,255,255,0.05)'},beginAtZero:true}
    }
  }
});

// Donut chart
new Chart(document.getElementById('donutChart'), {
  type: 'doughnut',
  data:{
    labels:['Present','Late','Absent','Excused'],
    datasets:[{
      data:[+totals.present,+totals.late,+totals.absent,+totals.excused],
      backgroundColor:['#22c55e','#f59e0b','#ef4444','#a855f7'],
      borderWidth:0, hoverOffset:6
    }]
  },
  options:{
    responsive:true,
    plugins:{
      legend:{position:'bottom',labels:{color:'#94a3b8',font:{size:11},padding:12}},
    },
    cutout:'65%'
  }
});
</script>
<?php include __DIR__ . '/../includes/footer.php'; ?>