<?php
require_once __DIR__ . '/../includes/config.php';
requireLogin('admin');

$db = getDB();
$pageTitle  = 'Room Management';
$activePage = 'Rooms';

$msg = $err = '';

if (!hasRoomsTable()) {
    include __DIR__ . '/../includes/header.php';
    echo '<div class="alert alert-danger">Rooms table is missing. Run migration: <span class="mono">web/migrations/2026_04_add_rooms_sections_profile.sql</span></div>';
    include __DIR__ . '/../includes/footer.php';
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verifyCsrfToken($_POST['csrf_token'] ?? null)) {
        $err = 'Invalid request token.';
    } else {
        $action = $_POST['action'] ?? '';
        if ($action === 'add') {
            $name = trim(clean($_POST['name'] ?? ''));
            if ($name === '') {
                $err = 'Room name is required.';
            } else {
                try {
                    $db->prepare("INSERT IGNORE INTO rooms (name,is_active) VALUES (?,1)")->execute([$name]);
                    $msg = 'Room saved.';
                } catch (Exception $e) { $err = $e->getMessage(); }
            }
        } elseif ($action === 'toggle') {
            $id = (int)($_POST['id'] ?? 0);
            try {
                $db->prepare("UPDATE rooms SET is_active = NOT is_active WHERE id=?")->execute([$id]);
                $msg = 'Room status updated.';
            } catch (Exception $e) { $err = $e->getMessage(); }
        }
    }
}

$rooms = $db->query("SELECT * FROM rooms ORDER BY is_active DESC, name")->fetchAll();
$selectedRoom = trim(clean($_GET['room'] ?? ''));
if ($selectedRoom === '' && $rooms) {
    $selectedRoom = (string)$rooms[0]['name'];
}

$dayOrder = ['Mon','Tue','Wed','Thu','Fri','Sat','Sun'];
$byDay = [];
if ($selectedRoom !== '') {
    $stmt = $db->prepare("
        SELECT sc.*, subj.code AS subject_code, subj.name AS subject_name,
               CONCAT(f.first_name,' ',f.last_name) AS faculty_name
        FROM schedules sc
        JOIN subjects subj ON subj.id = sc.subject_id
        JOIN faculty f ON f.id = sc.faculty_id
        WHERE sc.is_active=1
          AND LOWER(TRIM(COALESCE(sc.room,''))) = LOWER(TRIM(?))
        ORDER BY sc.time_start
    ");
    $stmt->execute([$selectedRoom]);
    $schedules = $stmt->fetchAll();

    foreach ($schedules as $sc) {
        $days = array_filter(array_map('trim', explode(',', (string)$sc['day_of_week'])));
        foreach ($days as $d) {
            if (!isset($byDay[$d])) $byDay[$d] = [];
            $byDay[$d][] = $sc;
        }
    }
}

include __DIR__ . '/../includes/header.php';
?>

<?php if ($msg): ?><div class="alert alert-success"><?= htmlspecialchars($msg) ?></div><?php endif; ?>
<?php if ($err): ?><div class="alert alert-danger"><?= htmlspecialchars($err) ?></div><?php endif; ?>

<div class="section-header">
  <h2>🏫 Room Management</h2>
</div>

<div class="card" style="margin-bottom:18px;">
  <div class="card-header"><span class="card-title">Add Room</span></div>
  <div class="card-body">
    <form method="POST" style="display:flex;gap:10px;align-items:end;flex-wrap:wrap;">
      <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(csrfToken()); ?>">
      <input type="hidden" name="action" value="add">
      <div class="form-group" style="min-width:240px;">
        <label>Room Name *</label>
        <input type="text" name="name" class="form-control" placeholder="e.g. ROOM_101" required>
      </div>
      <button class="btn btn-primary" type="submit">Save</button>
    </form>
    <div class="text-muted" style="font-size:12px;margin-top:8px;">
      Tip: Use the same label as the device <span class="mono">DEVICE_LOCATION</span> (e.g. <span class="mono">ROOM_101</span>).
    </div>
  </div>
</div>

<div class="card" style="margin-bottom:18px;">
  <div class="card-header"><span class="card-title">Rooms</span></div>
  <div class="table-wrap">
    <table>
      <thead><tr><th>Name</th><th>Status</th><th>Action</th></tr></thead>
      <tbody>
        <?php if ($rooms): foreach ($rooms as $r): ?>
        <tr>
          <td class="mono"><?= htmlspecialchars($r['name']) ?></td>
          <td>
            <span class="badge <?= (int)$r['is_active']===1 ? 'badge-present' : 'badge-absent' ?>">
              <?= (int)$r['is_active']===1 ? 'Active' : 'Inactive' ?>
            </span>
          </td>
          <td>
            <form method="POST" style="display:inline;">
              <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(csrfToken()); ?>">
              <input type="hidden" name="action" value="toggle">
              <input type="hidden" name="id" value="<?= (int)$r['id'] ?>">
              <button class="btn btn-ghost btn-sm" type="submit">Toggle</button>
            </form>
          </td>
        </tr>
        <?php endforeach; else: ?>
        <tr><td colspan="3"><div class="empty-state"><div class="empty-icon">🏫</div><p>No rooms yet.</p></div></td></tr>
        <?php endif; ?>
      </tbody>
    </table>
  </div>
</div>

<div class="card">
  <div class="card-header" style="display:flex;justify-content:space-between;align-items:center;gap:12px;flex-wrap:wrap;">
    <span class="card-title">📅 Weekly Schedule per Room</span>
    <form method="GET" style="display:flex;gap:10px;align-items:end;flex-wrap:wrap;">
      <div class="form-group" style="min-width:240px;margin:0;">
        <label style="margin:0 0 6px;">Room</label>
        <select name="room" class="form-control">
          <?php foreach ($rooms as $r): if ((int)$r['is_active'] !== 1) continue; ?>
            <option value="<?= htmlspecialchars($r['name']) ?>" <?= $selectedRoom===$r['name']?'selected':'' ?>>
              <?= htmlspecialchars($r['name']) ?>
            </option>
          <?php endforeach; ?>
        </select>
      </div>
      <button class="btn btn-primary btn-sm" type="submit">View</button>
    </form>
  </div>

  <?php if ($selectedRoom === ''): ?>
    <div class="card-body"><div class="empty-state"><div class="empty-icon">📅</div><p>No room selected.</p></div></div>
  <?php else: ?>
    <div class="card-body">
      <div class="text-muted" style="font-size:12px;">
        Showing all active schedules for <span class="mono"><?= htmlspecialchars($selectedRoom) ?></span>.
      </div>
    </div>
    <div class="table-wrap">
      <table>
        <thead><tr><th>Day</th><th>Schedules</th></tr></thead>
        <tbody>
          <?php foreach ($dayOrder as $d): ?>
          <tr>
            <td class="mono" style="width:90px;"><?= htmlspecialchars($d) ?></td>
            <td>
              <?php if (!empty($byDay[$d])): ?>
                <div style="display:flex;flex-direction:column;gap:8px;">
                  <?php foreach ($byDay[$d] as $sc): ?>
                    <div style="padding:10px 12px;border:1px solid rgba(255,255,255,0.08);border-radius:10px;background:rgba(255,255,255,0.03);">
                      <div style="display:flex;justify-content:space-between;gap:12px;flex-wrap:wrap;">
                        <div>
                          <div style="color:#93c5fd;font-weight:700;"><?= htmlspecialchars($sc['subject_code']) ?></div>
                          <div class="text-muted" style="font-size:11px;"><?= htmlspecialchars($sc['subject_name']) ?></div>
                        </div>
                        <div class="mono" style="font-size:12px;">
                          <?= date('h:i A', strtotime($sc['time_start'])) ?> - <?= date('h:i A', strtotime($sc['time_end'])) ?>
                        </div>
                      </div>
                      <div class="text-muted" style="font-size:12px;margin-top:6px;">
                        Yr <?= (int)$sc['year_level'] ?> — <?= htmlspecialchars($sc['section']) ?> · <?= htmlspecialchars($sc['faculty_name']) ?>
                      </div>
                    </div>
                  <?php endforeach; ?>
                </div>
              <?php else: ?>
                <span class="text-muted">—</span>
              <?php endif; ?>
            </td>
          </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  <?php endif; ?>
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

