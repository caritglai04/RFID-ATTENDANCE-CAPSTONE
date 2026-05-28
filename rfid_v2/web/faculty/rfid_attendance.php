<?php
require_once __DIR__ . '/../includes/config.php';
requireLogin();
if (!in_array($_SESSION['role'], ['faculty', 'admin'], true)) {
    header('Location: ' . APP_URL . '/unauthorized.php');
    exit;
}

$db = getDB();
$pageTitle = 'My RFID Attendance';
$activePage = 'My RFID Attendance';

$facultyStmt = $db->prepare("SELECT id FROM faculty WHERE user_id=? LIMIT 1");
$facultyStmt->execute([$_SESSION['user_id']]);
$faculty = $facultyStmt->fetch();
if (!$faculty) {
    die('Faculty profile not found.');
}
$facultyId = (int)$faculty['id'];

$fDate = clean($_GET['date'] ?? date('Y-m-d'));
$logs = [];
if (hasFacultyAttendanceLogsTable()) {
    // Check if the new behavioral columns exist to prevent errors if migration isn't fully detected
    $hasNewCols = (bool)$db->query("SHOW COLUMNS FROM faculty_attendance_logs LIKE 'time_out'")->fetch();
    
    $stmt = $db->prepare("
        SELECT fal.*, subj.code AS subject_code, subj.name AS subject_name
        FROM faculty_attendance_logs fal
        LEFT JOIN schedules sc ON sc.id = fal.schedule_id
        LEFT JOIN subjects subj ON subj.id = sc.subject_id
        WHERE fal.faculty_id=?
          AND fal.scan_date=?
        ORDER BY fal.scan_time DESC
    ");
    $stmt->execute([$facultyId, $fDate]);
    $logs = $stmt->fetchAll();
}

include __DIR__ . '/../includes/header.php';
?>

<style>
    @keyframes pulse {
        0% { opacity: 1; }
        50% { opacity: 0.4; }
        100% { opacity: 1; }
    }
    .pulse-text {
        color: #f59e0b;
        font-size: 11px;
        font-weight: 700;
        letter-spacing: 0.5px;
        animation: pulse 2s infinite;
    }
</style>

<div class="section-header">
  <h2>🪪 My RFID Sessions (Behavior Tracking)</h2>
  <form method="GET" class="flex gap-2">
    <input type="date" name="date" class="form-control" value="<?php echo htmlspecialchars($fDate); ?>">
    <button type="submit" class="btn btn-primary btn-sm">Filter</button>
  </form>
</div>

<div class="card">
  <div class="table-wrap">
    <table>
      <thead>
        <tr>
            <th>Subject</th>
            <th>Time In</th>
            <th>Time Out</th>
            <th>Duration (Act / Sch)</th>
            <th>Punctuality</th>
            <th>Departure</th>
            <th>Session Type</th>
        </tr>
      </thead>
      <tbody>
        <?php if ($logs): foreach ($logs as $r): ?>
        <tr>
          <td>
            <div style="color:#93c5fd;font-weight:600;"><?php echo htmlspecialchars($r['subject_code'] ?? 'Unassigned'); ?></div>
            <div class="text-muted" style="font-size:11px;"><?php echo htmlspecialchars($r['subject_name'] ?? 'Ad-Hoc Session'); ?></div>
          </td>
          
          <td class="mono"><?php echo date('h:i A', strtotime($r['scan_time'])); ?></td>
          
          <td class="mono">
            <?php 
                if (!empty($r['time_out'])) {
                    echo date('h:i A', strtotime($r['time_out']));
                } elseif ($hasNewCols) {
                    echo '<span class="pulse-text">● IN PROGRESS</span>';
                } else {
                    echo '-';
                }
            ?>
          </td>
          
          <td class="mono" style="font-size:12px;">
            <?php 
              if (isset($r['actual_minutes']) && $r['actual_minutes'] !== null) {
                  echo '<strong style="color:var(--text);">' . $r['actual_minutes'] . 'm</strong>';
              } else {
                  echo '<span class="text-muted">-</span>';
              }
              if (!empty($r['scheduled_minutes'])) {
                  echo ' <span class="text-muted">/ ' . $r['scheduled_minutes'] . 'm</span>';
              }
            ?>
          </td>
          
          <td>
            <?php if (isset($r['punctuality_flag']) && $r['punctuality_flag'] === 'late'): ?>
                <span class="badge badge-absent">Late</span>
            <?php else: ?>
                <span class="badge badge-present">On Time</span>
            <?php endif; ?>
          </td>
          
          <td>
            <?php 
              $dFlag = $r['departure_flag'] ?? '';
              if (empty($r['time_out']) && $hasNewCols) {
                  echo '<span class="text-muted" style="font-size:11px;">Waiting...</span>';
              } elseif ($dFlag === 'early_leave') {
                  echo '<span class="badge badge-absent">Left Early</span>';
              } elseif ($dFlag === 'overtime') {
                  echo '<span class="badge badge-excused">Overtime</span>';
              } elseif ($dFlag === 'missing_tap_out') {
                  echo '<span class="badge badge-late">No Tap-Out</span>';
              } elseif (!empty($r['time_out'])) {
                  echo '<span class="badge badge-present">On Time</span>';
              } else {
                  echo '<span class="text-muted">-</span>';
              }
            ?>
          </td>
          
          <td>
            <span class="badge <?php echo $r['status'] === 'on_schedule' ? 'badge-present' : 'badge-late'; ?>">
                <?php echo $r['status'] === 'on_schedule' ? 'Scheduled' : 'Off-Schedule'; ?>
            </span>
          </td>
        </tr>
        <?php endforeach; else: ?>
        <tr><td colspan="7"><div class="empty-state"><div class="empty-icon">🪪</div><p>No RFID sessions recorded for this date.</p></div></td></tr>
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

// Only reload if no modals are open
setInterval(function() { 
  var isModalOpen = document.querySelectorAll('.modal-overlay.open').length > 0;
  if (!isModalOpen) {
      location.reload(); 
  }
}, 30000);
</script>
<?php include __DIR__ . '/../includes/footer.php'; ?>