<?php
require_once __DIR__ . '/../includes/config.php';
requireLogin();
if ($_SESSION['role'] !== 'student' && $_SESSION['role'] !== 'admin') {
    header('Location: ' . APP_URL . '/unauthorized.php'); exit;
}

$db = getDB();
$pageTitle  = 'My Attendance';
$activePage = 'My Attendance';

$activeSyId = getActiveSchoolYearId();

// Get student record joined with current academic records
$stmt = $db->prepare("
    SELECT s.*, u.email, ar.year_level, ar.section 
    FROM students s 
    JOIN users u ON s.user_id=u.id 
    LEFT JOIN student_academic_records ar ON ar.student_id = s.id AND ar.school_year_id = ?
    WHERE s.user_id=?
");
$stmt->execute([$activeSyId, $_SESSION['user_id']]);
$student = $stmt->fetch();
if (!$student) die('Student profile not found.');
$sid = $student['id'];

// Filters
$fSubject = (int)($_GET['subject'] ?? 0);
$fStatus  = clean($_GET['status']  ?? '');
$fMonth   = (int)($_GET['month']   ?? 0);
$fYear    = (int)($_GET['year']    ?? date('Y'));

// Build WHERE
$where  = "WHERE al.student_id = ?";
$params = [$sid];
if ($fSubject) { $where .= " AND sc.subject_id = ?"; $params[] = $fSubject; }
if ($fStatus)  { $where .= " AND al.status = ?";     $params[] = $fStatus; }
if ($fMonth)   { $where .= " AND MONTH(al.scan_time) = ?"; $params[] = $fMonth; }
if ($fYear)    { $where .= " AND YEAR(al.scan_time) = ?";  $params[] = $fYear; }

// Get attendance records
$records = $db->prepare("
    SELECT al.scan_time, al.scan_date, al.status, al.marked_by,
           subj.code AS subject_code, subj.name AS subject_name,
           sc.time_start, sc.time_end,
           CONCAT(f.first_name,' ',f.last_name) AS faculty_name
    FROM attendance_logs al
    JOIN schedules sc   ON al.schedule_id = sc.id
    JOIN subjects  subj ON sc.subject_id  = subj.id
    JOIN faculty   f    ON sc.faculty_id  = f.id
    $where
    ORDER BY al.scan_time DESC
");
$records->execute($params);
$rows = $records->fetchAll();

// Summary for filters
$summary = $db->prepare("
    SELECT COUNT(*) AS total,
           SUM(al.status='present') AS present,
           SUM(al.status='late')    AS late,
           SUM(al.status='absent')  AS absent,
           SUM(al.status='excused') AS excused
    FROM attendance_logs al
    JOIN schedules sc ON al.schedule_id = sc.id
    $where
");
$summary->execute($params);
$sum = $summary->fetch();

// Get subjects for filter dropdown
$mySubjects = $db->prepare("
    SELECT DISTINCT subj.id, subj.code, subj.name
    FROM attendance_logs al
    JOIN schedules sc   ON al.schedule_id = sc.id
    JOIN subjects  subj ON sc.subject_id  = subj.id
    WHERE al.student_id = ?
    ORDER BY subj.name
");
$mySubjects->execute([$sid]);
$subjectList = $mySubjects->fetchAll();

include __DIR__ . '/../includes/header.php';
?>

<div class="section-header">
  <div>
    <h2>&#x2705; My Attendance</h2>
    <p class="text-muted" style="margin-top:4px;">
      <?php echo htmlspecialchars($student['first_name'].' '.$student['last_name']); ?> —
      Year <?php echo (int)($student['year_level'] ?? 0); ?>,
      <?php echo htmlspecialchars($student['section'] ?? 'Unassigned'); ?>
    </p>
  </div>
</div>

<div class="filters-bar">
  <form method="GET" style="display:contents;">
    <div class="form-group">
      <label>Subject</label>
      <select name="subject" class="form-control">
        <option value="">All Subjects</option>
        <?php foreach ($subjectList as $sub): ?>
        <option value="<?php echo $sub['id']; ?>" <?php echo $fSubject==$sub['id']?'selected':''; ?>>
          <?php echo htmlspecialchars($sub['code'].' - '.$sub['name']); ?>
        </option>
        <?php endforeach; ?>
      </select>
    </div>
    <div class="form-group">
      <label>Status</label>
      <select name="status" class="form-control">
        <option value="">All</option>
        <option value="present" <?php echo $fStatus==='present'?'selected':''; ?>>Present</option>
        <option value="late"    <?php echo $fStatus==='late'   ?'selected':''; ?>>Late</option>
        <option value="absent"  <?php echo $fStatus==='absent' ?'selected':''; ?>>Absent</option>
        <option value="excused" <?php echo $fStatus==='excused'?'selected':''; ?>>Excused</option>
      </select>
    </div>
    <div class="form-group">
      <label>Month</label>
      <select name="month" class="form-control">
        <option value="">All Months</option>
        <?php for($m=1;$m<=12;$m++): ?>
        <option value="<?php echo $m; ?>" <?php echo $fMonth==$m?'selected':''; ?>>
          <?php echo date('F', mktime(0,0,0,$m,1)); ?>
        </option>
        <?php endfor; ?>
      </select>
    </div>
    <div class="form-group">
      <label>Year</label>
      <select name="year" class="form-control">
        <?php for($y=date('Y');$y>=date('Y')-2;$y--): ?>
        <option value="<?php echo $y; ?>" <?php echo $fYear==$y?'selected':''; ?>><?php echo $y; ?></option>
        <?php endfor; ?>
      </select>
    </div>
    <button type="submit" class="btn btn-primary" style="align-self:flex-end;">Filter</button>
    <a href="?" class="btn btn-ghost" style="align-self:flex-end;">Reset</a>
  </form>
</div>

<div class="stats-grid" style="margin-bottom:20px;">
  <div class="stat-card blue">
    <div class="stat-label">Total</div>
    <div class="stat-value"><?php echo $sum['total']; ?></div>
  </div>
  <div class="stat-card green">
    <div class="stat-label">Present</div>
    <div class="stat-value"><?php echo $sum['present']; ?></div>
  </div>
  <div class="stat-card amber">
    <div class="stat-label">Late</div>
    <div class="stat-value"><?php echo $sum['late']; ?></div>
  </div>
  <div class="stat-card red">
    <div class="stat-label">Absent</div>
    <div class="stat-value"><?php echo $sum['absent']; ?></div>
  </div>
  <div class="stat-card purple">
    <div class="stat-label">Excused</div>
    <div class="stat-value"><?php echo $sum['excused']; ?></div>
  </div>
</div>

<div class="card">
  <div class="card-header">
    <span class="card-title">Attendance Records</span>
    <span class="text-muted" style="font-size:12px;"><?php echo count($rows); ?> record(s)</span>
  </div>
  <div class="table-wrap">
    <table>
      <thead>
        <tr>
          <th>Date</th>
          <th>Time</th>
          <th>Subject</th>
          <th>Faculty</th>
          <th>Class Time</th>
          <th>Method</th>
          <th>Status</th>
        </tr>
      </thead>
      <tbody>
        <?php if ($rows): foreach ($rows as $r): ?>
        <tr>
          <td>
            <div class="fw-bold text-white"><?php echo date('M j, Y', strtotime($r['scan_time'])); ?></div>
            <div class="text-muted" style="font-size:11px;"><?php echo date('l', strtotime($r['scan_time'])); ?></div>
          </td>
          <td class="mono" style="font-size:12px;">
            <?php echo $r['marked_by'] === 'rfid' ? date('h:i A', strtotime($r['scan_time'])) : '-'; ?>
          </td>
          <td>
            <div style="color:#93c5fd;font-weight:600;"><?php echo htmlspecialchars($r['subject_code']); ?></div>
            <div class="text-muted" style="font-size:11px;"><?php echo htmlspecialchars($r['subject_name']); ?></div>
          </td>
          <td class="text-muted" style="font-size:12px;"><?php echo htmlspecialchars($r['faculty_name']); ?></td>
          <td class="mono text-muted" style="font-size:11px;">
            <?php echo date('h:i A', strtotime($r['time_start'])); ?> -
            <?php echo date('h:i A', strtotime($r['time_end'])); ?>
          </td>
          <td style="font-size:11px;">
            <?php
            if ($r['marked_by'] === 'auto')        echo '<span style="color:#f59e0b;">Auto</span>';
            elseif ($r['marked_by'] === 'manual')  echo '<span style="color:#a78bfa;">Manual</span>';
            else                                    echo '<span style="color:#60a5fa;">RFID</span>';
            ?>
          </td>
          <td>
            <span class="badge badge-<?php echo $r['status']; ?>">
              <?php echo ucfirst($r['status']); ?>
            </span>
          </td>
        </tr>
        <?php endforeach; else: ?>
        <tr>
          <td colspan="7">
            <div class="empty-state">
              <div class="empty-icon">&#x2705;</div>
              <p>Walang attendance records.</p>
              <p class="text-muted" style="font-size:12px;margin-top:8px;">
                Mag-scan ng RFID card para ma-record ang attendance.
              </p>
            </div>
          </td>
        </tr>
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