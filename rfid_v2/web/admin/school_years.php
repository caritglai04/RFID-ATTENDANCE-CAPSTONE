<?php
require_once __DIR__ . '/../includes/config.php';
requireLogin('admin');

$db = getDB();
$pageTitle  = 'School Years';
$activePage = 'School Years';
$msg = $err = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verifyCsrfToken($_POST['csrf_token'] ?? null)) {
        $err = 'Invalid request token.';
    } else {
        $action = $_POST['action'] ?? '';
        try {
            if ($action === 'add') {
                $label = trim(clean($_POST['year_label'] ?? ''));
                if ($label === '') throw new Exception('School year label is required.');
                $db->prepare("INSERT INTO school_years (year_label,is_active) VALUES (?,0)")->execute([$label]);
                $msg = 'School year added.';
            } elseif ($action === 'set_active') {
                $id = (int)($_POST['id'] ?? 0);
                if ($id <= 0) throw new Exception('Invalid school year.');
                $db->beginTransaction();
                $db->exec("UPDATE school_years SET is_active=0");
                $db->prepare("UPDATE school_years SET is_active=1 WHERE id=?")->execute([$id]);
                $db->commit();
                $msg = 'Active school year updated.';
            }
        } catch (Exception $e) {
            if ($db->inTransaction()) $db->rollBack();
            $err = 'Error: ' . $e->getMessage();
        }
    }
}

$years = $db->query("SELECT * FROM school_years ORDER BY year_label DESC")->fetchAll();

include __DIR__ . '/../includes/header.php';
?>

<?php if ($msg): ?><div class="alert alert-success"><?= htmlspecialchars($msg) ?></div><?php endif; ?>
<?php if ($err): ?><div class="alert alert-danger"><?= htmlspecialchars($err) ?></div><?php endif; ?>

<div class="section-header">
  <h2>🗓 School Years</h2>
</div>

<div class="card" style="margin-bottom:18px;">
  <div class="card-header"><span class="card-title">Add School Year</span></div>
  <div class="card-body">
    <form method="POST" style="display:flex;gap:10px;align-items:end;flex-wrap:wrap;">
      <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(csrfToken()); ?>">
      <input type="hidden" name="action" value="add">
      <div class="form-group" style="min-width:240px;">
        <label>Year Label *</label>
        <input type="text" name="year_label" class="form-control" placeholder="e.g. 2026-2027" required>
      </div>
      <button class="btn btn-primary" type="submit">Save</button>
    </form>
  </div>
</div>

<div class="card">
  <div class="card-header"><span class="card-title">All School Years</span></div>
  <div class="table-wrap">
    <table>
      <thead><tr><th>Year</th><th>Status</th><th>Action</th></tr></thead>
      <tbody>
        <?php if ($years): foreach ($years as $y): ?>
        <tr>
          <td class="mono"><?= htmlspecialchars($y['year_label']) ?></td>
          <td>
            <span class="badge <?= (int)$y['is_active']===1 ? 'badge-present' : 'badge-absent' ?>">
              <?= (int)$y['is_active']===1 ? 'Active' : 'Inactive' ?>
            </span>
          </td>
          <td>
            <?php if ((int)$y['is_active'] !== 1): ?>
              <form method="POST" style="display:inline;">
                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(csrfToken()); ?>">
                <input type="hidden" name="action" value="set_active">
                <input type="hidden" name="id" value="<?= (int)$y['id'] ?>">
                <button class="btn btn-ghost btn-sm" type="submit">Set Active</button>
              </form>
            <?php else: ?>
              <span class="text-muted">—</span>
            <?php endif; ?>
          </td>
        </tr>
        <?php endforeach; else: ?>
        <tr><td colspan="3"><div class="empty-state"><div class="empty-icon">🗓</div><p>No school years yet.</p></div></td></tr>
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

