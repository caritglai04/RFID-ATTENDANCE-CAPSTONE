<?php
require_once __DIR__ . '/../includes/config.php';
requireLogin('admin');

$db = getDB();
$pageTitle  = 'Faculty Management';
$activePage = 'Faculty';
$hasFacultyCardColumn = (bool)$db->query("SHOW COLUMNS FROM rfid_cards LIKE 'faculty_id'")->fetch();

$msg = $err = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verifyCsrfToken($_POST['csrf_token'] ?? null)) {
        $err = 'Invalid request token. Please refresh and try again.';
    }
    $action = $_POST['action'] ?? '';

    if ($err === '' && $action === 'add') {
        $fn       = clean($_POST['first_name']   ?? '');
        $ln       = clean($_POST['last_name']    ?? '');
        $mn       = clean($_POST['middle_name']  ?? '');
        $empId    = clean($_POST['employee_id']  ?? '');
        // (surname_firstname@spcc.edu.ph)
        $email    = '';
        $phone    = clean($_POST['phone']        ?? '');
        $position = clean($_POST['position']     ?? '');
        $uid      = strtoupper(clean($_POST['rfid_uid'] ?? ''));
        $pass     = $_POST['password']           ?? '';

        if (!$fn || !$ln || !$empId) {
            $err = "Please fill in all required fields.";
        } else {
            try {
                $db->beginTransaction();
                $email = ensureUniqueEmail(generateSpccEmail($ln, $fn, 'spcc.edu.ph'));
                $hash = password_hash($pass ?: $empId, PASSWORD_BCRYPT);
                $db->prepare("INSERT INTO users (username,password,email,phone,role) VALUES (?,?,?,?,'faculty')")
                   ->execute([$empId,$hash,$email,$phone]);
                $userId = $db->lastInsertId();
                $db->prepare("INSERT INTO faculty (user_id,employee_id,first_name,last_name,middle_name,position) VALUES (?,?,?,?,?,?)")
                   ->execute([$userId,$empId,$fn,$ln,$mn,$position]);
                $facultyId = (int)$db->lastInsertId();
                if ($hasFacultyCardColumn && $uid !== '') {
                    $db->prepare("UPDATE rfid_cards SET is_active=0 WHERE faculty_id=?")->execute([$facultyId]);
                    $db->prepare("INSERT INTO rfid_cards (uid, student_id, faculty_id) VALUES (?,NULL,?) ON DUPLICATE KEY UPDATE student_id=NULL, faculty_id=VALUES(faculty_id), is_active=1")
                       ->execute([$uid, $facultyId]);
                }
                $db->commit();
                $msg = "Faculty $fn $ln added successfully.";
            } catch (Exception $e) {
                $db->rollBack();
                $err = "Error: " . $e->getMessage();
            }
        }

    } elseif ($err === '' && $action === 'edit') {
        $id       = (int)($_POST['id']           ?? 0);
        $fn       = clean($_POST['first_name']   ?? '');
        $ln       = clean($_POST['last_name']    ?? '');
        $mn       = clean($_POST['middle_name']  ?? '');
        $empId    = clean($_POST['employee_id']  ?? '');
        // Email is immutable (do not update from admin form)
        $phone    = clean($_POST['phone']        ?? '');
        $position = clean($_POST['position']     ?? '');
        $uid      = strtoupper(clean($_POST['rfid_uid'] ?? ''));
        try {
            $db->prepare("UPDATE faculty SET first_name=?,last_name=?,middle_name=?,employee_id=?,position=? WHERE id=?")
               ->execute([$fn,$ln,$mn,$empId,$position,$id]);
            $db->prepare("UPDATE users u JOIN faculty f ON f.user_id=u.id SET u.phone=? WHERE f.id=?")
               ->execute([$phone,$id]);
            if ($hasFacultyCardColumn && $uid !== '') {
                $checkCard = $db->prepare("SELECT id FROM rfid_cards WHERE faculty_id=? AND uid=? AND is_active=1");
                $checkCard->execute([$id, $uid]);
                if (!$checkCard->fetch()) {
                    $db->prepare("UPDATE rfid_cards SET is_active=0 WHERE faculty_id=?")->execute([$id]);
                    $db->prepare("INSERT INTO rfid_cards (uid, student_id, faculty_id) VALUES (?,NULL,?) ON DUPLICATE KEY UPDATE student_id=NULL, faculty_id=VALUES(faculty_id), is_active=1")
                       ->execute([$uid, $id]);
                }
            }
            $msg = "Faculty updated successfully.";
        } catch (Exception $e) { $err = "Error: " . $e->getMessage(); }

    } elseif ($err === '' && $action === 'delete') {
        $id = (int)($_POST['id'] ?? 0);
        try {
            $db->beginTransaction();

            // Get all schedule IDs of this faculty
            $schStmt = $db->prepare("SELECT id FROM schedules WHERE faculty_id=?");
            $schStmt->execute([$id]);
            $scheduleIds = array_column($schStmt->fetchAll(), 'id');

            // Delete all related records per schedule
            foreach ($scheduleIds as $schId) {
                $db->prepare("DELETE FROM remarks         WHERE schedule_id=?")->execute([$schId]);
                $db->prepare("DELETE FROM attendance_logs WHERE schedule_id=?")->execute([$schId]);
                $db->prepare("DELETE FROM enrollments     WHERE schedule_id=?")->execute([$schId]);
            }

            // Delete schedules
            $db->prepare("DELETE FROM schedules WHERE faculty_id=?")->execute([$id]);

            // Remove from multi-teacher assignments (if enabled)
            try {
                $db->prepare("DELETE FROM schedule_teachers WHERE faculty_id=?")->execute([$id]);
                $db->prepare("DELETE FROM faculty_subjects WHERE faculty_id=?")->execute([$id]);
            } catch (Exception $e) {}

            // Delete remarks made by this faculty
            $db->prepare("DELETE FROM remarks WHERE faculty_id=?")->execute([$id]);

            // Delete user (cascades to faculty via FK)
            $db->prepare("DELETE FROM users WHERE id=(SELECT user_id FROM faculty WHERE id=?)")
               ->execute([$id]);

            $db->commit();
            $msg = "Faculty deleted successfully.";
        } catch (Exception $e) {
            $db->rollBack();
            $err = "Error: " . $e->getMessage();
        }

    } elseif ($err === '' && $action === 'reset_password') {
        $id      = (int)($_POST['id']           ?? 0);
        $newpass = clean($_POST['new_password'] ?? '');
        if ($newpass) {
            $hash = password_hash($newpass, PASSWORD_BCRYPT);
            $db->prepare("UPDATE users u JOIN faculty f ON f.user_id=u.id SET u.password=? WHERE f.id=?")
               ->execute([$hash,$id]);
            $msg = "Password reset successfully.";
        }
    }
}

$facultyList = $db->query("
    SELECT f.*, u.email, u.phone, u.last_login, u.is_active,
           " . ($hasFacultyCardColumn ? "rc.uid AS rfid_uid" : "NULL AS rfid_uid") . "
    FROM faculty f JOIN users u ON f.user_id=u.id
    " . ($hasFacultyCardColumn ? "LEFT JOIN rfid_cards rc ON rc.faculty_id=f.id AND rc.is_active=1" : "") . "
    ORDER BY f.last_name, f.first_name
")->fetchAll();

include __DIR__ . '/../includes/header.php';
?>

<?php if ($msg): ?><div class="alert alert-success"><?php echo $msg; ?></div><?php endif; ?>
<?php if ($err): ?><div class="alert alert-danger"><?php echo htmlspecialchars($err); ?></div><?php endif; ?>

<div class="section-header">
  <h2>&#x1F468;&#x200D;&#x1F3EB; Faculty Management</h2>
  <button class="btn btn-primary" onclick="openModal('addModal')">+ Add Faculty</button>
</div>

<div class="card">
  <div class="card-header">
    <span class="card-title">Faculty List (<?php echo count($facultyList); ?>)</span>
  </div>
  <div class="table-wrap">
    <table>
      <thead>
        <tr><th>#</th><th>Employee ID</th><th>Name</th><th>Position</th><th>RFID UID</th><th>Email</th><th>Phone</th><th>Last Login</th><th>Status</th><th>Actions</th></tr>
      </thead>
      <tbody>
        <?php if ($facultyList): $n=1; foreach ($facultyList as $f): ?>
        <tr>
          <td class="text-muted"><?php echo $n++; ?></td>
          <td class="mono"><?php echo htmlspecialchars($f['employee_id']); ?></td>
          <td>
            <div class="fw-bold text-white"><?php echo htmlspecialchars($f['first_name'].' '.$f['last_name']); ?></div>
            <?php if ($f['middle_name']): ?>
            <div class="text-muted" style="font-size:11px;"><?php echo htmlspecialchars($f['middle_name']); ?></div>
            <?php endif; ?>
          </td>
          <td><?php echo htmlspecialchars($f['position'] ?? '-'); ?></td>
          <td class="mono" style="font-size:11px;">
            <?php echo $f['rfid_uid'] ? htmlspecialchars($f['rfid_uid']) : '<span class="text-muted">-</span>'; ?>
          </td>
          <td><?php echo htmlspecialchars($f['email']); ?></td>
          <td><?php echo htmlspecialchars($f['phone'] ?? '-'); ?></td>
          <td class="text-muted" style="font-size:12px;">
            <?php echo $f['last_login'] ? date('M j, g:i A', strtotime($f['last_login'])) : 'Never'; ?>
          </td>
          <td>
            <?php if ($f['is_active']): ?>
              <span class="badge badge-present">Active</span>
            <?php else: ?>
              <span class="badge badge-absent">Inactive</span>
            <?php endif; ?>
          </td>
          <td>
            <div class="flex gap-2">
              <button class="btn btn-ghost btn-sm" onclick="editFaculty(<?php echo htmlspecialchars(json_encode($f)); ?>)">&#x270F;</button>
              <button class="btn btn-warning btn-sm" onclick="resetPassword(<?php echo $f['id']; ?>)">&#x1F511;</button>
              <form method="POST" onsubmit="return confirm('Delete this faculty? This will also delete all their schedules and attendance records.');" style="display:inline;">
                <input type="hidden" name="action" value="delete">
                <input type="hidden" name="id" value="<?php echo $f['id']; ?>">
                <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars(csrfToken()); ?>">
                <button class="btn btn-danger btn-sm">&#x1F5D1;</button>
              </form>
            </div>
          </td>
        </tr>
        <?php endforeach; else: ?>
        <tr><td colspan="10">
          <div class="empty-state"><div class="empty-icon">&#x1F468;&#x200D;&#x1F3EB;</div><p>No faculty added yet.</p></div>
        </td></tr>
        <?php endif; ?>
      </tbody>
    </table>
  </div>
</div>

<!-- Add Modal -->
<div class="modal-overlay" id="addModal">
  <div class="modal">
    <div class="modal-header">
      <span class="modal-title">+ Add Faculty</span>
      <button class="modal-close" onclick="closeModal('addModal')">&#x00D7;</button>
    </div>
    <form method="POST">
      <input type="hidden" name="action" value="add">
      <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars(csrfToken()); ?>">
      <div class="form-row">
        <div class="form-group"><label>First Name *</label><input type="text" name="first_name" class="form-control" required></div>
        <div class="form-group"><label>Last Name *</label><input type="text" name="last_name" class="form-control" required></div>
        <div class="form-group"><label>Middle Name</label><input type="text" name="middle_name" class="form-control"></div>
      </div>
      <div class="form-row">
        <div class="form-group"><label>Employee ID *</label><input type="text" name="employee_id" class="form-control" required placeholder="e.g. EMP-001"></div>
        <div class="form-group"><label>Position</label><input type="text" name="position" class="form-control" placeholder="e.g. Professor"></div>
      </div>
      <div class="form-row">
        <?php if ($hasFacultyCardColumn): ?>
        <div class="form-group"><label>RFID UID</label><input type="text" name="rfid_uid" class="form-control mono" placeholder="A1:B2:C3:D4" style="text-transform:uppercase;"></div>
        <?php endif; ?>
        <div class="form-group">
          <label>Email (auto)</label>
          <input type="email" name="email" class="form-control" value="" readonly placeholder="surname_firstname@spcc.edu.ph">
        </div>
        <div class="form-group"><label>Phone</label><input type="text" name="phone" class="form-control"></div>
      </div>
      <div class="form-group"><label>Password (default: Employee ID)</label><input type="password" name="password" class="form-control" placeholder="Leave blank to use Employee ID"></div>
      <div class="modal-footer">
        <button type="button" class="btn btn-ghost" onclick="closeModal('addModal')">Cancel</button>
        <button type="submit" class="btn btn-primary">Add Faculty</button>
      </div>
    </form>
  </div>
</div>

<!-- Edit Modal -->
<div class="modal-overlay" id="editModal">
  <div class="modal">
    <div class="modal-header">
      <span class="modal-title">&#x270F; Edit Faculty</span>
      <button class="modal-close" onclick="closeModal('editModal')">&#x00D7;</button>
    </div>
    <form method="POST">
      <input type="hidden" name="action" value="edit">
      <input type="hidden" name="id" id="edit_id">
      <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars(csrfToken()); ?>">
      <div class="form-row">
        <div class="form-group"><label>First Name *</label><input type="text" name="first_name" id="edit_fn" class="form-control" required></div>
        <div class="form-group"><label>Last Name *</label><input type="text" name="last_name" id="edit_ln" class="form-control" required></div>
        <div class="form-group"><label>Middle Name</label><input type="text" name="middle_name" id="edit_mn" class="form-control"></div>
      </div>
      <div class="form-row">
        <div class="form-group"><label>Employee ID *</label><input type="text" name="employee_id" id="edit_empid" class="form-control" required></div>
        <div class="form-group"><label>Position</label><input type="text" name="position" id="edit_pos" class="form-control"></div>
      </div>
      <div class="form-row">
        <?php if ($hasFacultyCardColumn): ?>
        <div class="form-group"><label>RFID UID</label><input type="text" name="rfid_uid" id="edit_rfid" class="form-control mono" style="text-transform:uppercase;"></div>
        <?php endif; ?>
        <div class="form-group">
          <label>Email (auto)</label>
          <input type="email" name="email" id="edit_email" class="form-control" readonly>
        </div>
        <div class="form-group"><label>Phone</label><input type="text" name="phone" id="edit_phone" class="form-control"></div>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-ghost" onclick="closeModal('editModal')">Cancel</button>
        <button type="submit" class="btn btn-primary">Save Changes</button>
      </div>
    </form>
  </div>
</div>

<!-- Reset Password Modal -->
<div class="modal-overlay" id="resetModal">
  <div class="modal">
    <div class="modal-header">
      <span class="modal-title">&#x1F511; Reset Password</span>
      <button class="modal-close" onclick="closeModal('resetModal')">&#x00D7;</button>
    </div>
    <form method="POST">
      <input type="hidden" name="action" value="reset_password">
      <input type="hidden" name="id" id="reset_id">
      <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars(csrfToken()); ?>">
      <div class="form-group" style="margin-bottom:20px;">
        <label>New Password *</label>
        <input type="password" name="new_password" class="form-control" required>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-ghost" onclick="closeModal('resetModal')">Cancel</button>
        <button type="submit" class="btn btn-warning">Reset Password</button>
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

function editFaculty(f) {
  document.getElementById('edit_id').value    = f.id;
  document.getElementById('edit_fn').value    = f.first_name;
  document.getElementById('edit_ln').value    = f.last_name;
  document.getElementById('edit_mn').value    = f.middle_name || '';
  document.getElementById('edit_empid').value = f.employee_id;
  document.getElementById('edit_pos').value   = f.position || '';
  var editRfid = document.getElementById('edit_rfid');
  if (editRfid) editRfid.value = f.rfid_uid || '';
  document.getElementById('edit_email').value = f.email;
  document.getElementById('edit_phone').value = f.phone || '';
  openModal('editModal');
}

function resetPassword(id) {
  document.getElementById('reset_id').value = id;
  openModal('resetModal');
}
</script>

<?php include __DIR__ . '/../includes/footer.php'; ?>