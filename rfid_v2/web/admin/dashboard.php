<?php
require_once __DIR__ . '/../includes/config.php';
requireLogin('admin');

$db = getDB();
$pageTitle  = 'Admin Dashboard';
$activePage = 'Dashboard';

// GET ACTIVE SCHOOL YEAR DEFAULT
$syStmt = $db->query("SELECT id FROM school_years WHERE is_active = 1 LIMIT 1");
$activeSyId = (int)$syStmt->fetchColumn();

// ─── FILTER PARAMETERS ────────────────────────────────────────────────
$f_sy    = (int)($_GET['sy'] ?? $activeSyId);
$f_sem   = clean($_GET['sem'] ?? '');
$f_yr    = (int)($_GET['yr'] ?? 0);
$f_course= (int)($_GET['course'] ?? 0);
$f_month = isset($_GET['month']) ? (int)$_GET['month'] : (int)date('n'); // 0 = All Months

// ─── DYNAMIC QUERY BUILDERS ───────────────────────────────────────────
$stuWhere = "ar.school_year_id = ?";
$stuParams = [$f_sy];

if ($f_month > 0) {
    $stuWhere .= " AND MONTH(al.scan_date) = ?";
    $stuParams[] = $f_month;
}

$stuJoin = "
    JOIN students s ON al.student_id = s.id
    JOIN student_academic_records ar ON s.id = ar.student_id AND ar.school_year_id = al.schedule_id * 0 + ? 
    JOIN schedules sc ON al.schedule_id = sc.id
";

// Bind the SY parameter for the academic records JOIN
array_unshift($stuParams, $f_sy);

if ($f_yr > 0) {
    $stuWhere .= " AND ar.year_level = ?";
    $stuParams[] = $f_yr;
}
if ($f_course > 0) {
    $stuWhere .= " AND sc.subject_id = ?";
    $stuParams[] = $f_course;
}
if ($f_sem !== '') {
    $stuWhere .= " AND sc.semester = ?";
    $stuParams[] = $f_sem;
}

$facWhere = "1=1";
$facParams = [];

if ($f_month > 0) {
    $facWhere .= " AND MONTH(fal.scan_date) = ?";
    $facParams[] = $f_month;
}

$facJoin = "
    JOIN faculty f ON fal.faculty_id = f.id
    LEFT JOIN schedules sc ON fal.schedule_id = sc.id
";

// Scope faculty stats dynamically to the school year / filters (falling back if off-schedule)
$facWhere .= " AND (sc.school_year_id = ? OR fal.schedule_id IS NULL)";
$facParams[] = $f_sy;

if ($f_sem !== '') {
    $facWhere .= " AND (sc.semester = ? OR fal.schedule_id IS NULL)";
    $facParams[] = $f_sem;
}
if ($f_yr > 0) {
    $facWhere .= " AND (sc.year_level = ? OR fal.schedule_id IS NULL)";
    $facParams[] = $f_yr;
}
if ($f_course > 0) {
    $facWhere .= " AND (sc.subject_id = ? OR fal.schedule_id IS NULL)";
    $facParams[] = $f_course;
}

// ─── TOTAL METRICS ────────────────────────────────────────────────────
$stuCountParams = [$f_sy];
$stuCountSql = "SELECT COUNT(*) FROM student_academic_records ar WHERE ar.school_year_id = ?";
if ($f_yr > 0) { $stuCountSql .= " AND ar.year_level = ?"; $stuCountParams[] = $f_yr; }

$stmt = $db->prepare($stuCountSql);
$stmt->execute($stuCountParams);
$totalStudents = (int)$stmt->fetchColumn();

$totalFaculty = (int)$db->query("SELECT COUNT(*) FROM faculty")->fetchColumn();

// ─── TOP LISTS (PERFECT & FREQUENT ABSENT) ────────────────────────────

// 1. Perfect Attendance Students
$stmt = $db->prepare("
    SELECT CONCAT(s.first_name, ' ', s.last_name) AS name, ar.year_level, COUNT(*) AS present_count
    FROM attendance_logs al
    $stuJoin
    WHERE $stuWhere
    GROUP BY al.student_id, ar.year_level
    HAVING SUM(al.status = 'absent') = 0 AND SUM(al.status = 'late') = 0 AND present_count > 0
    ORDER BY present_count DESC
    LIMIT 5
");
$stmt->execute($stuParams);
$perfectStudents = $stmt->fetchAll();

// 2. Frequent Absent Students
$stmt = $db->prepare("
    SELECT CONCAT(s.first_name, ' ', s.last_name) AS name, ar.year_level, SUM(al.status = 'absent') AS absences
    FROM attendance_logs al
    $stuJoin
    WHERE $stuWhere
    GROUP BY al.student_id, ar.year_level
    HAVING absences > 0
    ORDER BY absences DESC
    LIMIT 5
");
$stmt->execute($stuParams);
$frequentAbsentStudents = $stmt->fetchAll();

// 3. Perfect Attendance Faculty
$stmt = $db->prepare("
    SELECT CONCAT(f.first_name, ' ', f.last_name) AS name, COUNT(*) AS present_count
    FROM faculty_attendance_logs fal
    $facJoin
    WHERE $facWhere
    GROUP BY fal.faculty_id
    HAVING SUM(fal.punctuality_flag = 'late') = 0 AND SUM(fal.departure_flag = 'early_leave') = 0 AND present_count > 0
    ORDER BY present_count DESC
    LIMIT 5
");
$stmt->execute($facParams);
$perfectFaculty = $stmt->fetchAll();

// 4. Frequent Late / Early Leave Faculty
$stmt = $db->prepare("
    SELECT CONCAT(f.first_name, ' ', f.last_name) AS name, 
           SUM(fal.punctuality_flag = 'late' OR fal.departure_flag = 'early_leave') AS exceptions
    FROM faculty_attendance_logs fal
    $facJoin
    WHERE $facWhere
    GROUP BY fal.faculty_id
    HAVING exceptions > 0
    ORDER BY exceptions DESC
    LIMIT 5
");
$stmt->execute($facParams);
$frequentExceptionFaculty = $stmt->fetchAll();

// ─── MONITORS (TABLES) ────────────────────────────────────────────────

// Student Attendance Monitor
$stmt = $db->prepare("
    SELECT subj.code AS course_code, subj.name AS course_name, ar.year_level,
           SUM(al.status='present') AS on_time,
           SUM(al.status='late') AS late,
           SUM(al.status='absent') AS absent,
           COUNT(al.id) AS total_logs
    FROM attendance_logs al
    $stuJoin
    LEFT JOIN subjects subj ON sc.subject_id = subj.id
    WHERE $stuWhere
    GROUP BY sc.subject_id, ar.year_level
    ORDER BY ar.year_level, subj.name
");
$stmt->execute($stuParams);
$studentMonitor = $stmt->fetchAll();

// Faculty Attendance Monitor (Duration Difference)
$stmt = $db->prepare("
    SELECT CONCAT(f.first_name, ' ', f.last_name) AS faculty_name,
           fal.scan_date,
           fal.actual_minutes,
           fal.scheduled_minutes,
           (COALESCE(fal.actual_minutes, 0) - COALESCE(fal.scheduled_minutes, 0)) AS duration_diff,
           subj.code AS course_code
    FROM faculty_attendance_logs fal
    $facJoin
    LEFT JOIN subjects subj ON sc.subject_id = subj.id
    WHERE $facWhere AND fal.scheduled_minutes > 0
    ORDER BY fal.scan_time DESC
    LIMIT 100
");
$stmt->execute($facParams);
$facultyMonitor = $stmt->fetchAll();

// ─── DROPDOWN DATA ────────────────────────────────────────────────────
$schoolYears = $db->query("SELECT * FROM school_years ORDER BY year_label DESC")->fetchAll();
$coursesList = $db->query("SELECT id, code, name FROM subjects ORDER BY name")->fetchAll();

include __DIR__ . '/../includes/header.php';
?>

<div class="section-header">
  <h2>📊 Analytics Dashboard</h2>
</div>

<div class="card" style="margin-bottom:24px;">
  <div class="card-header"><span class="card-title">🔍 Dashboard Filters</span></div>
  <div style="padding:16px;">
    <form method="GET" style="display:flex;gap:12px;align-items:flex-end;flex-wrap:wrap;">
      <div class="form-group" style="margin:0;min-width:140px;">
        <label>School Year</label>
        <select name="sy" class="form-control">
          <?php foreach ($schoolYears as $sy): ?>
            <option value="<?= $sy['id'] ?>" <?= $f_sy === (int)$sy['id'] ? 'selected' : '' ?>>
              <?= htmlspecialchars($sy['year_label']) ?>
            </option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="form-group" style="margin:0;min-width:120px;">
        <label>Semester</label>
        <select name="sem" class="form-control">
          <option value="">All Semesters</option>
          <option value="1st" <?= $f_sem === '1st' ? 'selected' : '' ?>>1st</option>
          <option value="2nd" <?= $f_sem === '2nd' ? 'selected' : '' ?>>2nd</option>
          <option value="Summer" <?= $f_sem === 'Summer' ? 'selected' : '' ?>>Summer</option>
        </select>
      </div>
      <div class="form-group" style="margin:0;min-width:140px;">
        <label>Course (Subject)</label>
        <select name="course" class="form-control">
          <option value="0">All Courses</option>
          <?php foreach ($coursesList as $course): ?>
            <option value="<?= $course['id'] ?>" <?= $f_course === (int)$course['id'] ? 'selected' : '' ?>>
              <?= htmlspecialchars($course['code']) ?>
            </option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="form-group" style="margin:0;min-width:120px;">
        <label>Year Level</label>
        <select name="yr" class="form-control">
          <option value="0">All Levels</option>
          <?php for($i=1; $i<=4; $i++): ?>
            <option value="<?= $i ?>" <?= $f_yr === $i ? 'selected' : '' ?>>Year <?= $i ?></option>
          <?php endfor; ?>
        </select>
      </div>
      <div class="form-group" style="margin:0;min-width:140px;">
        <label>Month</label>
        <select name="month" class="form-control">
          <option value="0" <?= $f_month === 0 ? 'selected' : '' ?>>All Months</option>
          <?php for($m=1; $m<=12; $m++): ?>
            <option value="<?= $m ?>" <?= $f_month === $m ? 'selected' : '' ?>><?= date('F', mktime(0,0,0,$m,1)) ?></option>
          <?php endfor; ?>
        </select>
      </div>
      <button type="submit" class="btn btn-primary" style="padding:10px 20px;">Apply Filters</button>
      <a href="dashboard.php" class="btn btn-ghost" style="padding:10px 20px;">Reset</a>
    </form>
  </div>
</div>

<div class="stats-grid" style="grid-template-columns:1fr 1fr; margin-bottom:24px;">
  <div class="stat-card blue">
    <div class="stat-icon">🎓</div>
    <div class="stat-label">Total Filtered Students</div>
    <div class="stat-value"><?= number_format($totalStudents) ?></div>
  </div>
  <div class="stat-card purple">
    <div class="stat-icon">👨‍🏫</div>
    <div class="stat-label">Total Faculty</div>
    <div class="stat-value"><?= number_format($totalFaculty) ?></div>
  </div>
</div>

<div style="display:grid; grid-template-columns:1fr 1fr; gap:20px; margin-bottom:24px;">
  
  <div class="card">
    <div class="card-header"><span class="card-title">⭐ Perfect Attendance (Students)</span></div>
    <div class="table-wrap">
      <table>
        <thead><tr><th>Student</th><th>Year Level</th><th>Days Present</th></tr></thead>
        <tbody>
          <?php if ($perfectStudents): foreach ($perfectStudents as $s): ?>
          <tr>
            <td class="fw-bold text-white"><?= htmlspecialchars($s['name']) ?></td>
            <td>Yr <?= (int)$s['year_level'] ?></td>
            <td><span class="badge badge-present"><?= $s['present_count'] ?></span></td>
          </tr>
          <?php endforeach; else: ?>
          <tr><td colspan="3"><div class="empty-state"><div class="empty-icon">⭐</div><p>No perfect attendance records found.</p></div></td></tr>
          <?php endif; ?>
        </tbody>
      </table>
    </div>
  </div>

  <div class="card">
    <div class="card-header"><span class="card-title">⭐ Perfect Attendance (Faculty)</span></div>
    <div class="table-wrap">
      <table>
        <thead><tr><th>Faculty</th><th>Sessions Present (On-Time)</th></tr></thead>
        <tbody>
          <?php if ($perfectFaculty): foreach ($perfectFaculty as $f): ?>
          <tr>
            <td class="fw-bold text-white"><?= htmlspecialchars($f['name']) ?></td>
            <td><span class="badge badge-present"><?= $f['present_count'] ?></span></td>
          </tr>
          <?php endforeach; else: ?>
          <tr><td colspan="2"><div class="empty-state"><div class="empty-icon">⭐</div><p>No perfect attendance records found.</p></div></td></tr>
          <?php endif; ?>
        </tbody>
      </table>
    </div>
  </div>

  <div class="card">
    <div class="card-header"><span class="card-title">⚠ Frequent Absentees (Students)</span></div>
    <div class="table-wrap">
      <table>
        <thead><tr><th>Student</th><th>Year Level</th><th>Absences</th></tr></thead>
        <tbody>
          <?php if ($frequentAbsentStudents): foreach ($frequentAbsentStudents as $a): ?>
          <tr>
            <td class="fw-bold text-white"><?= htmlspecialchars($a['name']) ?></td>
            <td>Yr <?= (int)$a['year_level'] ?></td>
            <td><span class="badge badge-absent"><?= $a['absences'] ?></span></td>
          </tr>
          <?php endforeach; else: ?>
          <tr><td colspan="3"><div class="empty-state"><div class="empty-icon">✅</div><p>No absences recorded.</p></div></td></tr>
          <?php endif; ?>
        </tbody>
      </table>
    </div>
  </div>

  <div class="card">
    <div class="card-header"><span class="card-title">⚠ Frequent Late / Early Leave (Faculty)</span></div>
    <div class="table-wrap">
      <table>
        <thead><tr><th>Faculty</th><th>Rule Exceptions (Late/Early Leave)</th></tr></thead>
        <tbody>
          <?php if ($frequentExceptionFaculty): foreach ($frequentExceptionFaculty as $f): ?>
          <tr>
            <td class="fw-bold text-white"><?= htmlspecialchars($f['name']) ?></td>
            <td><span class="badge badge-late"><?= $f['exceptions'] ?></span></td>
          </tr>
          <?php endforeach; else: ?>
          <tr><td colspan="2"><div class="empty-state"><div class="empty-icon">✅</div><p>No faculty exceptions recorded.</p></div></td></tr>
          <?php endif; ?>
        </tbody>
      </table>
    </div>
  </div>

</div>

<div class="card" style="margin-bottom:24px;">
  <div class="card-header"><span class="card-title">🏫 Student Attendance Monitor</span></div>
  <div class="table-wrap">
    <table>
      <thead>
        <tr>
          <th>Course (Subject)</th>
          <th>Year Level</th>
          <th>Total Class Logs</th>
          <th>On Time</th>
          <th>Late</th>
          <th>Absent</th>
          <th>Health Rate</th>
        </tr>
      </thead>
      <tbody>
        <?php if ($studentMonitor): foreach ($studentMonitor as $sm): 
            $health = $sm['total_logs'] > 0 ? round((($sm['on_time'] + $sm['late']) / $sm['total_logs']) * 100, 1) : 0;
        ?>
        <tr>
          <td>
            <div style="color:#93c5fd;font-weight:600;"><?= htmlspecialchars($sm['course_code']) ?></div>
            <div class="text-muted" style="font-size:11px;"><?= htmlspecialchars($sm['course_name']) ?></div>
          </td>
          <td class="fw-bold text-white">Year <?= (int)$sm['year_level'] ?></td>
          <td><?= number_format($sm['total_logs']) ?></td>
          <td><span class="badge badge-present"><?= number_format($sm['on_time']) ?></span></td>
          <td><span class="badge badge-late"><?= number_format($sm['late']) ?></span></td>
          <td><span class="badge badge-absent"><?= number_format($sm['absent']) ?></span></td>
          <td>
            <span style="color:<?= $health >= 80 ? '#4ade80' : ($health >= 60 ? '#f59e0b' : '#f87171') ?>;font-weight:600;">
              <?= $health ?>%
            </span>
          </td>
        </tr>
        <?php endforeach; else: ?>
        <tr><td colspan="7"><div class="empty-state"><div class="empty-icon">📊</div><p>No class data found for selected filters.</p></div></td></tr>
        <?php endif; ?>
      </tbody>
    </table>
  </div>
</div>

<div class="card" style="margin-bottom:24px;">
  <div class="card-header">
    <span class="card-title">⏱️ Faculty Duration Monitor (Actual vs Scheduled)</span>
    <span class="text-muted" style="font-size:12px;">Tracking exact minutes taught vs official schedule</span>
  </div>
  <div class="table-wrap">
    <table>
      <thead>
        <tr>
          <th>Date</th>
          <th>Faculty</th>
          <th>Course (Subject)</th>
          <th>Scheduled Time</th>
          <th>Actual Taught Time</th>
          <th>Difference</th>
        </tr>
      </thead>
      <tbody>
        <?php if ($facultyMonitor): foreach ($facultyMonitor as $fm): ?>
        <tr>
          <td class="mono" style="font-size:11px;"><?= date('M j, Y', strtotime($fm['scan_date'])) ?></td>
          <td class="fw-bold text-white"><?= htmlspecialchars($fm['faculty_name']) ?></td>
          <td><?= htmlspecialchars($fm['course_code'] ?? 'Unassigned') ?></td>
          <td><?= (int)$fm['scheduled_minutes'] ?> mins</td>
          <td><?= (int)$fm['actual_minutes'] ?> mins</td>
          <td>
            <?php 
              $diff = (int)$fm['duration_diff'];
              if ($diff > 15) {
                  echo '<span class="badge badge-late">+' . $diff . ' mins (Overtime)</span>';
              } elseif ($diff < -15) {
                  echo '<span class="badge badge-absent">' . $diff . ' mins (Under-time)</span>';
              } else {
                  $sign = $diff > 0 ? '+' : '';
                  echo '<span class="badge badge-present">' . $sign . $diff . ' mins (On Target)</span>';
              }
            ?>
          </td>
        </tr>
        <?php endforeach; else: ?>
        <tr><td colspan="6"><div class="empty-state"><div class="empty-icon">⏱️</div><p>No duration logs found for selected filters.</p></div></td></tr>
        <?php endif; ?>
      </tbody>
    </table>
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