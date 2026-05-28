<?php
require_once __DIR__ . '/../includes/config.php';
requireLogin('admin');

$db = getDB();
$pageTitle  = 'Subjects';
$activePage = 'Subjects';
$msg = $err = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verifyCsrfToken($_POST['csrf_token'] ?? null)) {
        $err = 'Invalid request token.';
    } else {
        $action = $_POST['action'] ?? '';
        try {
            if ($action === 'add') {
                $code  = strtoupper(trim(clean($_POST['code'] ?? '')));
                $name  = trim(clean($_POST['name'] ?? ''));
                $units = (int)($_POST['units'] ?? 3);
                if ($code === '' || $name === '') throw new Exception('Code and name are required.');
                $units = max(1, min(10, $units));
                $db->prepare("INSERT INTO subjects (code,name,units) VALUES (?,?,?)")->execute([$code,$name,$units]);
                $msg = 'Subject added.';
            } elseif ($action === 'edit') {
                $id    = (int)($_POST['id'] ?? 0);
                $code  = strtoupper(trim(clean($_POST['code'] ?? '')));
                $name  = trim(clean($_POST['name'] ?? ''));
                $units = (int)($_POST['units'] ?? 3);
                if ($id <= 0) throw new Exception('Invalid subject.');
                if ($code === '' || $name === '') throw new Exception('Code and name are required.');
                $units = max(1, min(10, $units));
                $db->prepare("UPDATE subjects SET code=?, name=?, units=? WHERE id=?")->execute([$code,$name,$units,$id]);
                $msg = 'Subject updated.';
            }
        } catch (Exception $e) {
            $err = 'Error: ' . $e->getMessage();
        }
    }
}

$subjects = $db->query("SELECT * FROM subjects ORDER BY code")->fetchAll();

include __DIR__ . '/../includes/header.php';
?>

<?php if ($msg): ?><div class="alert alert-success"><?= htmlspecialchars($msg) ?></div><?php endif; ?>
<?php if ($err): ?><div class="alert alert-danger"><?= htmlspecialchars($err) ?></div><?php endif; ?>

<div class="section-header">
  <h2>📚 Subjects</h2>
  <button class="btn btn-primary" onclick="openModal('addModal')">+ Add Subject</button>
</div>

<div class="card">
  <div class="card-header"><span class="card-title">All Subjects</span></div>
  <div class="table-wrap">
    <table>
      <thead><tr><th>Code</th><th>Name</th><th>Units</th><th>Actions</th></tr></thead>
      <tbody>
        <?php if ($subjects): foreach ($subjects as $s): ?>
        <tr>
          <td class="mono"><?= htmlspecialchars($s['code']) ?></td>
          <td><?= htmlspecialchars($s['name']) ?></td>
          <td class="text-muted"><?= (int)$s['units'] ?></td>
          <td>
            <button class="btn btn-ghost btn-sm" onclick="editSubject(<?= htmlspecialchars(json_encode($s)) ?>)">✏</button>
          </td>
        </tr>
        <?php endforeach; else: ?>
        <tr><td colspan="4"><div class="empty-state"><div class="empty-icon">📚</div><p>No subjects yet.</p></div></td></tr>
        <?php endif; ?>
      </tbody>
    </table>
  </div>
</div>

<!-- Add Modal -->
<div class="modal-overlay" id="addModal">
  <div class="modal">
    <div class="modal-header">
      <span class="modal-title">+ Add Subject</span>
      <button class="modal-close" onclick="closeModal('addModal')">×</button>
    </div>
    <form method="POST">
      <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(csrfToken()); ?>">
      <input type="hidden" name="action" value="add">
      <div class="form-row">
        <div class="form-group"><label>Code *</label><input type="text" name="code" class="form-control mono" required placeholder="e.g. IT101"></div>
        <div class="form-group"><label>Units</label><input type="number" name="units" class="form-control" value="3" min="1" max="10"></div>
      </div>
      <div class="form-group"><label>Name *</label><input type="text" name="name" class="form-control" required placeholder="e.g. Information Technology"></div>
      <div class="modal-footer">
        <button type="button" class="btn btn-ghost" onclick="closeModal('addModal')">Cancel</button>
        <button type="submit" class="btn btn-primary">Save</button>
      </div>
    </form>
  </div>
</div>

<!-- Edit Modal -->
<div class="modal-overlay" id="editModal">
  <div class="modal">
    <div class="modal-header">
      <span class="modal-title">✏ Edit Subject</span>
      <button class="modal-close" onclick="closeModal('editModal')">×</button>
    </div>
    <form method="POST">
      <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(csrfToken()); ?>">
      <input type="hidden" name="action" value="edit">
      <input type="hidden" name="id" id="edit_id">
      <div class="form-row">
        <div class="form-group"><label>Code *</label><input type="text" name="code" id="edit_code" class="form-control mono" required></div>
        <div class="form-group"><label>Units</label><input type="number" name="units" id="edit_units" class="form-control" min="1" max="10"></div>
      </div>
      <div class="form-group"><label>Name *</label><input type="text" name="name" id="edit_name" class="form-control" required></div>
      <div class="modal-footer">
        <button type="button" class="btn btn-ghost" onclick="closeModal('editModal')">Cancel</button>
        <button type="submit" class="btn btn-primary">Save</button>
      </div>
    </form>
  </div>
</div>

<script>
function openModal(id) { document.getElementById(id).classList.add('open'); }
function closeModal(id) { document.getElementById(id).classList.remove('open'); }
function toggleSidebar() { document.getElementById('sidebar').classList.toggle('open'); }
function updateClock() {
  var el = document.getElementById('topbar-clock');
  if (el) el.textContent = new Date().toLocaleTimeString('en-PH',{hour:'2-digit',minute:'2-digit',second:'2-digit'});
}
setInterval(updateClock, 1000); updateClock();

function editSubject(s) {
  document.getElementById('edit_id').value = s.id;
  document.getElementById('edit_code').value = s.code;
  document.getElementById('edit_name').value = s.name;
  document.getElementById('edit_units').value = s.units;
  openModal('editModal');
}
</script>

<?php include __DIR__ . '/../includes/footer.php'; ?>

