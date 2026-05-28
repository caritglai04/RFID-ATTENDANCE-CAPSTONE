<?php
require_once __DIR__ . '/../includes/config.php';
requireLogin();
if ($_SESSION['role'] !== 'student' && $_SESSION['role'] !== 'admin') {
    header('Location: ' . APP_URL . '/unauthorized.php'); exit;
}

$db = getDB();
$pageTitle  = 'My Schedule';
$activePage = 'My Schedule';

$stmt = $db->prepare("SELECT s.* FROM students s WHERE s.user_id=? LIMIT 1");
$stmt->execute([$_SESSION['user_id']]);
$student = $stmt->fetch();
if (!$student) die('Student profile not found.');
$sid = (int)$student['id'];

// Helper to ensure locations are not abbreviated
function formatRoomName($room) {
    if (!$room) return '—';
    $room = preg_replace('/\bL1\b/i', 'Lab 1', $room);
    $room = preg_replace('/\bL2\b/i', 'Lab 2', $room);
    $room = preg_replace('/\bL3\b/i', 'Lab 3', $room);
    return htmlspecialchars($room);
}

$all = getStudentSchedules($sid);

$dayOrder = ['Mon','Tue','Wed','Thu','Fri','Sat','Sun'];
$byDay = [];
foreach ($all as $sc) {
    $days = array_filter(array_map('trim', explode(',', (string)$sc['day_of_week'])));
    foreach ($days as $d) {
        if (!isset($byDay[$d])) $byDay[$d] = [];
        $byDay[$d][] = $sc;
    }
}
foreach ($byDay as $d => $items) {
    usort($byDay[$d], fn($a,$b) => strcmp((string)$a['time_start'], (string)$b['time_start']));
}

$today = date('D');

include __DIR__ . '/../includes/header.php';
?>

<style>
  .card { border: 1px solid rgba(255,255,255,0.05); background: rgba(255,255,255,0.02); box-shadow: none; }
  .table-wrap table th { color: #9ca3af; font-weight: 500; font-size: 13px; border-bottom: 1px solid rgba(255,255,255,0.05); padding-bottom: 12px; }
  .table-wrap table td { border-bottom: 1px solid rgba(255,255,255,0.02); padding: 14px 10px; }
  .text-subtle { color: #6b7280; font-size: 12px; }
  .day-group { color: #d1d5db; font-weight: 500; padding-top: 18px !important; }
</style>

<div class="section-header" style="margin-bottom: 30px;">
  <h2 style="font-weight: 400;">Schedule & Locations</h2>
  <div class="text-subtle" style="margin-top:6px;">
    <?php echo date('l, F j, Y'); ?>
  </div>
</div>

<?php if (empty($all)): ?>
<div class="card">
  <div class="card-body">
    <p class="text-subtle" style="text-align: center; padding: 40px 0;">No active schedule assigned. Please contact administration.</p>
  </div>
</div>
<?php else: ?>

<div class="card">
  <div class="table-wrap">
    <table>
      <thead>
        <tr><th>Day</th><th>Time</th><th>Subject</th><th>Section</th><th>Room</th></tr>
      </thead>
      <tbody>
        <?php foreach ($dayOrder as $d): ?>
          <?php if (empty($byDay[$d])) continue; ?>
          <?php $first = true; foreach ($byDay[$d] as $sc): 
            $isToday = ($d === $today);
            $now = date('H:i:s');
            $isNow = ($isToday && $now >= $sc['time_start'] && $now <= $sc['time_end']);
          ?>
          <tr style="<?= $isNow ? 'background:rgba(255,255,255,0.03);' : '' ?>">
            <?php if ($first): ?>
            <td rowspan="<?= count($byDay[$d]) ?>" class="day-group" style="vertical-align:top; border-right: 1px solid rgba(255,255,255,0.03); width: 80px;">
              <?= htmlspecialchars($d) ?>
              <?php if ($isToday): ?><div style="font-size:10px; color:#4ade80; margin-top: 4px;">Today</div><?php endif; ?>
            </td>
            <?php $first = false; endif; ?>
            <td class="mono text-subtle" style="width: 140px;">
              <?= date('h:i A', strtotime($sc['time_start'])) ?> - <?= date('h:i A', strtotime($sc['time_end'])) ?>
            </td>
            <td>
              <div style="color:#d1d5db; font-weight: 500; font-size: 13px;">
                <?= htmlspecialchars($sc['subject_code'] ?? '') ?>
                <?php if ($isNow): ?><span style="margin-left: 8px; width: 6px; height: 6px; border-radius: 50%; background: #4ade80; display: inline-block;"></span><?php endif; ?>
              </div>
              <div class="text-subtle"><?= htmlspecialchars($sc['subject_name'] ?? '') ?></div>
            </td>
            <td class="text-subtle">Yr <?= (int)($sc['year_level'] ?? 0) ?> — <?= htmlspecialchars($sc['section'] ?? '') ?></td>
            <td class="text-subtle"><?= formatRoomName($sc['room'] ?? '') ?></td>
          </tr>
          <?php endforeach; ?>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</div>

<?php endif; ?>

<script>
function toggleSidebar() { document.getElementById('sidebar').classList.toggle('open'); }
</script>

<?php include __DIR__ . '/../includes/footer.php'; ?>