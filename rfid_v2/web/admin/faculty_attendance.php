<?php
require_once __DIR__ . '/../includes/config.php';
requireLogin('admin');

$db = getDB();
$pageTitle = 'Faculty RFID Attendance';
$activePage = 'Faculty RFID Attendance';

$fDate = clean($_GET['date'] ?? date('Y-m-d'));
$fFaculty = (int)($_GET['faculty_id'] ?? 0);

// Pagination setup
$perPage = 50;
$page = max(1, (int)($_GET['p'] ?? 1));
$offset = ($page - 1) * $perPage;

$faculties = $db->query("SELECT id, CONCAT(first_name,' ',last_name) AS full_name FROM faculty ORDER BY last_name, first_name")->fetchAll();

$rows = [];
$totalPages = 1;

if (hasFacultyAttendanceLogsTable()) {
    $whereParams = [$fDate];
    $whereSql = "WHERE fal.scan_date = ?";
    
    if ($fFaculty > 0) {
        $whereSql .= " AND fal.faculty_id = ?";
        $whereParams[] = $fFaculty;
    }

    // Get total count for pagination
    $countStmt = $db->prepare("SELECT COUNT(*) FROM faculty_attendance_logs fal $whereSql");
    $countStmt->execute($whereParams);
    $totalRows = (int)$countStmt->fetchColumn();
    $totalPages = max(1, (int)ceil($totalRows / $perPage));

    // Get the actual data with room_assignments joined
    $sql = "
        SELECT fal.*, 
               CONCAT(f.first_name,' ',f.last_name) AS faculty_name,
               subj.code AS subject_code, subj.name AS subject_name,
               ra.device_id AS room_name
        FROM faculty_attendance_logs fal
        JOIN faculty f ON f.id = fal.faculty_id
        LEFT JOIN schedules sc ON sc.id = fal.schedule_id
        LEFT JOIN subjects subj ON subj.id = sc.subject_id
        LEFT JOIN room_assignments ra ON fal.device_ip = ra.device_ip
        $whereSql
        ORDER BY fal.scan_time DESC
        LIMIT $perPage OFFSET $offset
    ";
    $stmt = $db->prepare($sql);
    $stmt->execute($whereParams);
    $rows = $stmt->fetchAll();
}

include __DIR__ . '/../includes/header.php';
?>
<div class="section-header">
  <h2>🧑‍🏫 Faculty RFID Attendance</h2>
  <form method="GET" class="flex gap-2">
    <input type="date" name="date" class="form-control" value="<?php echo htmlspecialchars($fDate); ?>">
    <select name="faculty_id" class="form-control">
      <option value="">All Faculty</option>
      <?php foreach ($faculties as $f): ?>
      <option value="<?php echo (int)$f['id']; ?>" <?php echo $fFaculty === (int)$f['id'] ? 'selected' : ''; ?>>
        <?php echo htmlspecialchars($f['full_name']); ?>
      </option>
      <?php endforeach; ?>
    </select>
    <button type="submit" class="btn btn-primary btn-sm">Filter</button>
  </form>
</div>

<div class="card">
  <div class="table-wrap">
    <table>
      <thead>
        <tr>
          <th>Times (IN / OUT)</th>
          <th>Faculty</th>
          <th>Status</th>
          <th>Location / Subject</th>
          <th>Duration</th>
          <th>Behavior</th>
        </tr>
      </thead>
      <tbody>
        <?php if ($rows): foreach ($rows as $r): ?>
        <tr>
          <td class="mono" style="font-size:11px;">
            IN: <?php echo date('h:i A', strtotime($r['scan_time'])); ?><br>
            <span class="text-muted">OUT: <?php echo $r['time_out'] ? date('h:i A', strtotime($r['time_out'])) : 'Active'; ?></span>
          </td>
          <td class="fw-bold text-white"><?php echo htmlspecialchars($r['faculty_name']); ?></td>
          <td>
            <span class="badge <?php echo $r['status'] === 'on_schedule' ? 'badge-present' : 'badge-late'; ?>">
              <?php echo $r['status'] === 'on_schedule' ? 'On Schedule' : 'Off Schedule'; ?>
            </span>
          </td>
          <td>
            <div style="color:#93c5fd;font-weight:600;">📍 <?php echo htmlspecialchars($r['room_name'] ?? $r['device_ip'] ?? 'Unknown'); ?></div>
            <div class="text-muted" style="font-size:10px;">
              <?php echo htmlspecialchars(($r['subject_code'] ?? 'Unassigned') . (!empty($r['subject_name']) ? ' - ' . $r['subject_name'] : '')); ?>
            </div>
          </td>
          <td class="mono">
            <?php echo $r['actual_minutes'] ? $r['actual_minutes'] . ' mins' : '-'; ?>
          </td>
          <td>
            <?php 
              if ($r['departure_flag'] === 'early_leave') echo '<span class="badge badge-absent">Early Leave</span>';
              elseif ($r['departure_flag'] === 'overtime') echo '<span class="badge badge-late">Overtime</span>';
              elseif ($r['departure_flag'] === 'on_time_departure') echo '<span class="badge badge-present">Standard</span>';
              else echo '<span class="text-muted">-</span>';
            ?>
          </td>
        </tr>
        <?php endforeach; else: ?>
        <tr><td colspan="6"><div class="empty-state"><div class="empty-icon">📭</div><p>No faculty RFID logs for selected filters.</p></div></td></tr>
        <?php endif; ?>
      </tbody>
    </table>
  </div>
</div>

<?php if ($totalPages > 1): ?>
<div class="pagination" style="margin-top:14px;">
  <?php for ($i = 1; $i <= $totalPages; $i++): ?>
    <a href="?date=<?php echo urlencode($fDate); ?>&faculty_id=<?php echo $fFaculty; ?>&p=<?php echo $i; ?>" class="page-btn <?php echo $i === $page ? 'active' : ''; ?>"><?php echo $i; ?></a>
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
</script>
<?php include __DIR__ . '/../includes/footer.php'; ?>