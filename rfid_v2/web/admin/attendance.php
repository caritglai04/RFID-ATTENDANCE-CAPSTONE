<?php
require_once __DIR__ . '/../includes/config.php';
requireLogin('admin');

$db = getDB();
$pageTitle  = 'Attendance Monitoring';
$activePage = 'Attendance';

$msg = $err = '';

// GET ACTIVE SCHOOL YEAR
$syStmt = $db->query("SELECT id FROM school_years WHERE is_active = 1 LIMIT 1");
$activeSyId = (int)$syStmt->fetchColumn();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verifyCsrfToken($_POST['csrf_token'] ?? null)) {
        $err = "Invalid request token. Please refresh the page and try again.";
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

    if ($err === '' && !validateDate($date)) {
        $err = "Invalid date format.";
    }

    if ($err === '' && isset($statusMap[$action]) && $studentId && $scheduleId) {
        $newStatus = $statusMap[$action];
        try {
            $check = $db->prepare("SELECT id FROM attendance_logs WHERE student_id=? AND schedule_id=? AND scan_date=?");
            $check->execute([$studentId, $scheduleId, $date]);
            if ($check->fetch()) {
                $db->prepare("UPDATE attendance_logs SET status=?,marked_by='manual' WHERE student_id=? AND schedule_id=? AND scan_date=?")
                   ->execute([$newStatus, $studentId, $scheduleId, $date]);
            } else {
                $db->prepare("INSERT INTO attendance_logs (student_id,schedule_id,rfid_uid,scan_time,scan_date,status,marked_by,device_ip) VALUES (?,?,'MANUAL',?,?,?,'manual','manual')")
                   ->execute([$studentId, $scheduleId, $date.' 00:00:00', $date, $newStatus]);
            }
            try {
                $db->prepare("INSERT INTO audit_logs (user_id, actor_role, event_type, entity_type, entity_id, after_state, reason) VALUES (?, 'admin', 'attendance_manual_update', 'attendance_logs', 0, ?, 'Manual status update from attendance page')")
                   ->execute([$_SESSION['user_id'], json_encode(['student_id' => $studentId, 'schedule_id' => $scheduleId, 'scan_date' => $date, 'status' => $newStatus])]);
            } catch (Exception $e) {}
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

// Filters
$fDate     = clean($_GET['date']     ?? date('Y-m-d'));
$fSubject  = (int)($_GET['subject']  ?? 0);
$fSection  = clean($_GET['section']  ?? '');
$fStatus   = clean($_GET['status']   ?? '');
$fStudent  = clean($_GET['student']  ?? '');
$fSchedule = (int)($_GET['schedule'] ?? 0);
$fFaculty  = (int)($_GET['faculty'] ?? 0);
$fBehavior = clean($_GET['behavior'] ?? 'all');
$fStatus = validateStatus($fStatus, ['', 'present', 'late', 'absent', 'excused'], '');
$fBehavior = validateStatus($fBehavior, ['all', 'on_time', 'late_start', 'off_window'], 'all');
$perPage = 25;
$page = max(1, (int)($_GET['p'] ?? 1));
$offset = ($page - 1) * $perPage;

$where  = "WHERE DATE(al.scan_time) = ?";
$params = [$fDate];
if ($fSubject) { $where .= " AND sc.subject_id=?"; $params[] = $fSubject; }
if ($fSection) { $where .= " AND ar.section=?";     $params[] = $fSection; }
if ($fStatus)  { $where .= " AND al.status=?";     $params[] = $fStatus; }
if ($fStudent) {
    $where .= " AND (s.first_name LIKE ? OR s.last_name LIKE ? OR s.student_id LIKE ?)";
    $params = array_merge($params, ["%$fStudent%","%$fStudent%","%$fStudent%"]);
}

$records = $db->prepare("
    SELECT al.id, al.scan_time, al.status, al.rfid_uid, al.marked_by,
           s.student_id AS student_no,
           CONCAT(s.first_name,' ',s.last_name) AS student_name,
           ar.year_level, ar.section, ar.student_type,
           subj.code AS subject_code, subj.name AS subject_name,
           CONCAT(f.first_name,' ',f.last_name) AS faculty_name,
           sc.time_start, sc.time_end, sc.id AS schedule_id
    FROM attendance_logs al
    JOIN students  s    ON al.student_id  = s.id
    LEFT JOIN student_academic_records ar ON s.id = ar.student_id AND ar.school_year_id = $activeSyId
    JOIN schedules sc   ON al.schedule_id = sc.id
    JOIN subjects  subj ON sc.subject_id  = subj.id
    JOIN faculty   f    ON sc.faculty_id  = f.id
    $where
    ORDER BY al.scan_time DESC
    LIMIT $perPage OFFSET $offset
");
$records->execute($params);
$rows = $records->fetchAll();

$totalStmt = $db->prepare("
    SELECT COUNT(*)
    FROM attendance_logs al
    JOIN students  s    ON al.student_id  = s.id
    LEFT JOIN student_academic_records ar ON s.id = ar.student_id AND ar.school_year_id = $activeSyId
    JOIN schedules sc   ON al.schedule_id = sc.id
    JOIN subjects  subj ON sc.subject_id  = subj.id
    JOIN faculty   f    ON sc.faculty_id  = f.id
    $where
");
$totalStmt->execute($params);
$totalRows = (int)$totalStmt->fetchColumn();
$totalPages = max(1, (int)ceil($totalRows / $perPage));
if ($page > $totalPages) {
    $page = $totalPages;
}

$summary = $db->prepare("
    SELECT COUNT(*) AS total,
           SUM(al.status='present') AS present,
           SUM(al.status='late')    AS late,
           SUM(al.status='absent')  AS absent,
           SUM(al.status='excused') AS excused
    FROM attendance_logs al
    JOIN students  s  ON al.student_id  = s.id
    LEFT JOIN student_academic_records ar ON s.id = ar.student_id AND ar.school_year_id = $activeSyId
    JOIN schedules sc ON al.schedule_id = sc.id
    $where
");
$summary->execute($params);
$sum = $summary->fetch();

$subjects  = $db->query("SELECT id, code, name FROM subjects ORDER BY name")->fetchAll();
$sections  = $db->query("SELECT DISTINCT section FROM student_academic_records WHERE school_year_id = $activeSyId ORDER BY section")->fetchAll(PDO::FETCH_COLUMN);
$faculties = $db->query("SELECT id, CONCAT(first_name,' ',last_name) AS full_name FROM faculty ORDER BY last_name, first_name")->fetchAll();

$pendingExcuseCount = $db->query("SELECT COUNT(*) FROM excuse_requests WHERE status='pending'")->fetchColumn();

// --- FIXED BEHAVIOR TRACKING LOGIC ---
// Look exclusively at faculty hardware taps, completely disconnected from student guesses.
$behaviorWhere = "WHERE fal.scan_date = ?";
$behaviorParams = [$fDate];
if ($fFaculty > 0) {
    $behaviorWhere .= " AND fal.faculty_id = ?";
    $behaviorParams[] = $fFaculty;
}
if ($fSubject > 0) {
    $behaviorWhere .= " AND COALESCE(msc.subject_id, sc.subject_id) = ?";
    $behaviorParams[] = $fSubject;
}
if ($fSection !== '') {
    $behaviorWhere .= " AND COALESCE(msc.section, sc.section) = ?";
    $behaviorParams[] = $fSection;
}

$behaviorStmt = $db->prepare("
    SELECT fal.scan_date AS class_date,
           fal.status AS fal_status,
           COALESCE(msc.id, sc.id) AS schedule_id,
           COALESCE(msubj.code, subj.code, 'MAKEUP') AS subject_code,
           COALESCE(msubj.name, subj.name, 'Pending Assignment') AS subject_name,
           COALESCE(msc.section, sc.section, 'N/A') AS section,
           COALESCE(msc.time_start, sc.time_start) AS time_start,
           COALESCE(msc.time_end, sc.time_end) AS time_end,
           CONCAT(f.first_name,' ',f.last_name) AS faculty_name,
           fal.scan_time AS first_scan_at,
           fal.time_out AS last_scan_at,
           fal.punctuality_flag,
           (SELECT COUNT(*) FROM attendance_logs WHERE schedule_id = COALESCE(msc.id, sc.id) AND scan_date = fal.scan_date) AS total_scans
    FROM faculty_attendance_logs fal
    JOIN faculty f ON f.id = fal.faculty_id
    LEFT JOIN schedules sc ON sc.id = fal.schedule_id
    LEFT JOIN subjects subj ON subj.id = sc.subject_id
    LEFT JOIN make_up_class_requests mr ON mr.floating_log_id = fal.id AND mr.status = 'approved'
    LEFT JOIN schedules msc ON msc.id = mr.created_schedule_id
    LEFT JOIN subjects msubj ON msubj.id = msc.subject_id
    {$behaviorWhere}
    ORDER BY fal.scan_time DESC
    LIMIT 250
");
$behaviorStmt->execute($behaviorParams);
$behaviorRowsRaw = $behaviorStmt->fetchAll();

$behaviorRows = [];
foreach ($behaviorRowsRaw as $br) {
    if ($br['time_start']) {
        $startTs = strtotime($br['class_date'] . ' ' . $br['time_start']);
        $endTs = strtotime($br['class_date'] . ' ' . $br['time_end']);
        $firstTs = strtotime($br['first_scan_at']);
        $offsetMin = (int)floor(($firstTs - $startTs) / 60);
    } else {
        $offsetMin = 0;
        $startTs = 0;
    }

    $behavior = 'on_time';
    $label = 'On Time';
    
    if ($br['fal_status'] === 'off_schedule' && empty($br['schedule_id'])) {
         $behavior = 'off_window';
         $label = 'Unassigned';
    } elseif ($br['punctuality_flag'] === 'late') {
         $behavior = 'late_start';
         $label = 'Late Start';
    } elseif ($startTs && ($firstTs > ($endTs + (30 * 60)) || $firstTs < ($startTs - (30 * 60)))) {
        $behavior = 'off_window';
        $label = 'Outside Window';
    } elseif ($startTs && $offsetMin > 15) {
        $behavior = 'late_start';
        $label = 'Late Start';
    }

    if ($fBehavior !== 'all' && $behavior !== $fBehavior) {
        continue;
    }
    $br['behavior'] = $behavior;
    $br['behavior_label'] = $label;
    $br['first_offset_min'] = $offsetMin;
    $behaviorRows[] = $br;
}
// --- END BEHAVIOR TRACKING LOGIC ---

if (($_GET['partial'] ?? '') === 'attendance_table') {
    if ($rows) {
        foreach ($rows as $r) {
            echo '<tr>';
            echo '<td class="mono" style="font-size:11px;">' . date('h:i:s A', strtotime($r['scan_time'])) . '</td>';
            echo '<td class="fw-bold text-white">' . htmlspecialchars($r['student_name']) . '</td>';
            echo '<td>';
            echo ($r['student_type'] ?? '') === 'irregular'
                ? '<span class="badge badge-late" style="font-size:10px;">IRR</span>'
                : '<span class="badge badge-present" style="font-size:10px;">REG</span>';
            echo '</td>';
            echo '<td>Yr' . (int)($r['year_level'] ?? 0) . ' ' . htmlspecialchars($r['section'] ?? 'Unassigned') . '</td>';
            echo '<td><div style="color:#93c5fd;font-weight:600;">' . htmlspecialchars($r['subject_code']) . '</div><div class="text-muted" style="font-size:10px;">' . htmlspecialchars($r['subject_name']) . '</div></td>';
            echo '<td class="text-muted" style="font-size:12px;">' . htmlspecialchars($r['faculty_name']) . '</td>';
            echo '<td style="font-size:11px;">';
            if ($r['marked_by'] === 'auto') {
                echo '<span style="color:#f59e0b;">Auto</span>';
            } elseif ($r['marked_by'] === 'manual') {
                echo '<span style="color:#a78bfa;">Manual</span>';
            } else {
                echo '<span style="color:#60a5fa;">RFID</span>';
            }
            echo '</td>';
            echo '<td><span class="badge badge-' . htmlspecialchars($r['status']) . '">' . ucfirst($r['status']) . '</span></td>';
            echo '</tr>';
        }
    } else {
        echo '<tr><td colspan="8"><div class="empty-state"><div class="empty-icon">&#x2705;</div><p>No records found.</p></div></td></tr>';
    }
    exit;
}

include __DIR__ . '/../includes/header.php';
?>

<?php if ($msg): ?><div class="alert alert-success"><?php echo $msg; ?></div><?php endif; ?>
<?php if ($err): ?><div class="alert alert-danger"><?php echo htmlspecialchars($err); ?></div><?php endif; ?>

<div class="section-header">
  <h2>&#x2705; Attendance Monitoring</h2>
  <div class="flex gap-2">
    <a href="<?php echo APP_URL; ?>/admin/excuse_requests.php" class="btn btn-ghost btn-sm">
      &#x1F4E9; Excuse Requests (<?php echo (int)$pendingExcuseCount; ?> pending)
    </a>
    <a href="<?php echo APP_URL; ?>/api/export.php?type=attendance&date=<?php echo urlencode($fDate); ?>" class="btn btn-ghost btn-sm">
      &#x2B07; Export CSV
    </a>
  </div>
</div>


<div class="filters-bar">
  <form method="GET" style="display:contents;">
    <div class="form-group">
      <label>Date</label>
      <input type="date" name="date" class="form-control" value="<?php echo $fDate; ?>">
    </div>
    <div class="form-group">
      <label>Subject</label>
      <select name="subject" class="form-control">
        <option value="">All</option>
        <?php foreach ($subjects as $sub): ?>
        <option value="<?php echo $sub['id']; ?>" <?php echo $fSubject==$sub['id']?'selected':''; ?>>
          <?php echo htmlspecialchars($sub['code'].' - '.$sub['name']); ?>
        </option>
        <?php endforeach; ?>
      </select>
    </div>
    <div class="form-group">
      <label>Section</label>
      <select name="section" class="form-control">
        <option value="">All</option>
        <?php foreach ($sections as $sec): ?>
        <option value="<?php echo htmlspecialchars($sec); ?>" <?php echo $fSection===$sec?'selected':''; ?>><?php echo htmlspecialchars($sec); ?></option>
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
      <label>Student</label>
      <input type="text" name="student" class="form-control" placeholder="Name or ID..." value="<?php echo htmlspecialchars($fStudent); ?>">
    </div>
    <div class="form-group">
      <label>Faculty Behavior</label>
      <select name="behavior" class="form-control">
        <option value="all" <?php echo $fBehavior==='all'?'selected':''; ?>>All</option>
        <option value="on_time" <?php echo $fBehavior==='on_time'?'selected':''; ?>>On Time</option>
        <option value="late_start" <?php echo $fBehavior==='late_start'?'selected':''; ?>>Late Start</option>
        <option value="off_window" <?php echo $fBehavior==='off_window'?'selected':''; ?>>Outside Window</option>
      </select>
    </div>
    <div class="form-group">
      <label>Faculty</label>
      <select name="faculty" class="form-control">
        <option value="">All</option>
        <?php foreach ($faculties as $fac): ?>
        <option value="<?php echo (int)$fac['id']; ?>" <?php echo $fFaculty === (int)$fac['id'] ? 'selected' : ''; ?>>
          <?php echo htmlspecialchars($fac['full_name']); ?>
        </option>
        <?php endforeach; ?>
      </select>
    </div>
    <button type="submit" class="btn btn-primary" style="align-self:flex-end;">Filter</button>
    <a href="?" class="btn btn-ghost" style="align-self:flex-end;">Reset</a>
  </form>
</div>


<div class="stats-grid" style="grid-template-columns:repeat(5,1fr);margin-bottom:20px;">
  <div class="stat-card blue"><div class="stat-label">Total</div><div class="stat-value"><?php echo $sum['total']; ?></div></div>
  <div class="stat-card green"><div class="stat-label">Present</div><div class="stat-value"><?php echo $sum['present']; ?></div></div>
  <div class="stat-card amber"><div class="stat-label">Late</div><div class="stat-value"><?php echo $sum['late']; ?></div></div>
  <div class="stat-card red"><div class="stat-label">Absent</div><div class="stat-value"><?php echo $sum['absent']; ?></div></div>
  <div class="stat-card purple"><div class="stat-label">Excused</div><div class="stat-value"><?php echo $sum['excused']; ?></div></div>
</div>

<div class="card" style="margin-bottom:20px;">
  <div class="card-header">
    <span class="card-title">&#x1F4E9; Excuse Requests Queue</span>
    <a href="<?php echo APP_URL; ?>/admin/excuse_requests.php" class="btn btn-ghost btn-sm">Open Review Page</a>
  </div>
  <div class="card-body" style="display:flex;align-items:center;justify-content:space-between;gap:16px;">
    <div>
      <div class="text-muted" style="font-size:12px;">Pending requests requiring review</div>
      <div style="font-size:28px;font-weight:700;color:#f59e0b;line-height:1.2;"><?php echo (int)$pendingExcuseCount; ?></div>
    </div>
    <a href="<?php echo APP_URL; ?>/admin/excuse_requests.php?status=pending" class="btn btn-primary">Review Pending</a>
  </div>
</div>

<div class="card" style="margin-bottom:20px;">
  <div class="card-header">
    <span class="card-title">&#x1F575; Faculty Attendance Behavior Tracking</span>
    <span class="text-muted" style="font-size:12px;">
      <?php echo count($behaviorRows); ?> class session(s)
    </span>
  </div>
  <div class="table-wrap">
    <table>
      <thead>
        <tr>
          <th>Faculty</th><th>Subject</th><th>Section</th><th>Schedule</th><th>Times</th><th>Offset</th><th>Behavior</th><th>Student Scans</th>
        </tr>
      </thead>
      <tbody>
        <?php if ($behaviorRows): foreach ($behaviorRows as $b): ?>
        <tr>
          <td class="fw-bold text-white"><?php echo htmlspecialchars($b['faculty_name']); ?></td>
          <td>
            <div style="color:#93c5fd;font-weight:600;"><?php echo htmlspecialchars($b['subject_code']); ?></div>
            <div class="text-muted" style="font-size:10px;"><?php echo htmlspecialchars($b['subject_name']); ?></div>
          </td>
          <td><?php echo htmlspecialchars($b['section']); ?></td>
          <td class="mono" style="font-size:11px;">
            <?php echo $b['time_start'] ? date('h:i A', strtotime($b['time_start'])) . ' - ' . date('h:i A', strtotime($b['time_end'])) : 'TBD'; ?>
          </td>
          <td class="mono" style="font-size:11px;">
             IN: <?php echo date('h:i A', strtotime($b['first_scan_at'])); ?><br>
             <span style="color:#6c757d; font-size:10px;">OUT: <?php echo $b['last_scan_at'] ? date('h:i A', strtotime($b['last_scan_at'])) : 'Active'; ?></span>
          </td>
          <td>
            <?php if($b['time_start']): ?>
                <span class="badge <?php echo ($b['first_offset_min'] <= 15 && $b['first_offset_min'] >= -30) ? 'badge-present' : 'badge-late'; ?>">
                  <?php echo ($b['first_offset_min'] > 0 ? '+' : '') . (int)$b['first_offset_min']; ?> min
                </span>
            <?php else: ?>
                <span class="badge badge-absent" style="background:#4b5563;">N/A</span>
            <?php endif; ?>
          </td>
          <td>
            <?php
              $cls = 'badge-present';
              if ($b['behavior'] === 'late_start') $cls = 'badge-late';
              elseif ($b['behavior'] === 'off_window') $cls = 'badge-absent';
            ?>
            <span class="badge <?php echo $cls; ?>"><?php echo htmlspecialchars($b['behavior_label']); ?></span>
          </td>
          <td><?php echo (int)$b['total_scans']; ?></td>
        </tr>
        <?php endforeach; else: ?>
        <tr><td colspan="8"><div class="empty-state"><div class="empty-icon">&#x1F4CA;</div><p>No behavior tracking records for selected filters.</p></div></td></tr>
        <?php endif; ?>
      </tbody>
    </table>
  </div>
</div>

<div class="card">
  <div class="card-header">
    <span class="card-title">
      <span class="live-dot"></span>
      Records — <?php echo date('F j, Y', strtotime($fDate)); ?>
    </span>
    <span class="text-muted" style="font-size:12px;"><?php echo number_format($totalRows); ?> record(s)</span>
  </div>
  <div class="table-wrap">
    <table>
      <thead>
        <tr>
          <th>Time</th><th>Student</th><th>Type</th>
          <th>Section</th><th>Subject</th><th>Faculty</th>
          <th>Method</th><th>Status</th>
        </tr>
      </thead>
      <tbody id="attendanceTableWrap">
        <?php if ($rows): foreach ($rows as $r): ?>
        <tr>
          <td class="mono" style="font-size:11px;"><?php echo date('h:i:s A', strtotime($r['scan_time'])); ?></td>
          <td class="fw-bold text-white"><?php echo htmlspecialchars($r['student_name']); ?></td>
          <td>
            <?php if (($r['student_type'] ?? '') === 'irregular'): ?>
              <span class="badge badge-late" style="font-size:10px;">IRR</span>
            <?php else: ?>
              <span class="badge badge-present" style="font-size:10px;">REG</span>
            <?php endif; ?>
          </td>
          <td>Yr<?php echo (int)($r['year_level'] ?? 0); ?> <?php echo htmlspecialchars($r['section'] ?? 'Unassigned'); ?></td>
          <td>
            <div style="color:#93c5fd;font-weight:600;"><?php echo htmlspecialchars($r['subject_code']); ?></div>
            <div class="text-muted" style="font-size:10px;"><?php echo htmlspecialchars($r['subject_name']); ?></div>
          </td>
          <td class="text-muted" style="font-size:12px;"><?php echo htmlspecialchars($r['faculty_name']); ?></td>
          <td style="font-size:11px;">
            <?php
            if ($r['marked_by'] === 'auto')   echo '<span style="color:#f59e0b;">Auto</span>';
            elseif ($r['marked_by'] === 'manual') echo '<span style="color:#a78bfa;">Manual</span>';
            else echo '<span style="color:#60a5fa;">RFID</span>';
            ?>
          </td>
          <td><span class="badge badge-<?php echo $r['status']; ?>"><?php echo ucfirst($r['status']); ?></span></td>
        </tr>
        <?php endforeach; else: ?>
        <tr><td colspan="8">
          <div class="empty-state"><div class="empty-icon">&#x2705;</div><p>No records found.</p></div>
        </td></tr>
        <?php endif; ?>
      </tbody>
    </table>
  </div>
</div>

<?php if ($totalPages > 1): ?>
<div class="pagination" style="margin-top:14px;">
  <?php for ($i = 1; $i <= $totalPages; $i++): ?>
  <a href="?date=<?php echo urlencode($fDate); ?>&subject=<?php echo (int)$fSubject; ?>&section=<?php echo urlencode($fSection); ?>&status=<?php echo urlencode($fStatus); ?>&student=<?php echo urlencode($fStudent); ?>&p=<?php echo $i; ?>"
     class="page-btn <?php echo $i === $page ? 'active' : ''; ?>"><?php echo $i; ?></a>
  <?php endfor; ?>
</div>
<?php endif; ?>

<script>
function toggleSidebar() { document.getElementById('sidebar').classList.toggle('open'); }
function updateClock() {
  var el = document.getElementById('topbar-clock');
  if (el) el.textContent = new Date().toLocaleTimeString('en-PH',{hour:'2-digit',minute:'2-digit',second:'2-digit'});
}
setInterval(updateClock, 1000); updateClock();
setInterval(function() {
  var url = new URL(window.location.href);
  url.searchParams.set('partial', 'attendance_table');
  fetch(url.toString(), { headers: { 'X-Requested-With': 'XMLHttpRequest' } })
    .then(function(r) { return r.text(); })
    .then(function(html) {
      var wrap = document.getElementById('attendanceTableWrap');
      if (wrap && html.trim()) wrap.innerHTML = html;
    })
    .catch(function() {});
}, 30000);
</script>

<?php include __DIR__ . '/../includes/footer.php'; ?>