<?php
require_once __DIR__ . '/../includes/config.php';
requireLogin('admin');

$db = getDB();
$pageTitle  = 'RFID Cards';
$activePage = 'RFID Cards';
$hasFacultyCardColumn = (bool)$db->query("SHOW COLUMNS FROM rfid_cards LIKE 'faculty_id'")->fetch();

// GET ACTIVE SCHOOL YEAR
$syStmt = $db->query("SELECT id FROM school_years WHERE is_active = 1 LIMIT 1");
$activeSyId = (int)$syStmt->fetchColumn();

$msg = $err = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verifyCsrfToken($_POST['csrf_token'] ?? null)) {
        $err = "Invalid request token. Please refresh and try again.";
    }
    $action = $_POST['action'] ?? '';
    
    if ($err === '' && $action === 'assign') {
        $uid = strtoupper(clean($_POST['uid'] ?? ''));
        $assignTarget = clean($_POST['assign_target'] ?? 'student'); // 'student' or 'faculty'
        $assignMode   = clean($_POST['assign_mode'] ?? 'new'); // 'new' or 'replace'
        
        $sid = 0; $fid = 0;
        if ($assignTarget === 'student') {
            $sid = (int)($_POST[$assignMode === 'new' ? 'student_id_new' : 'student_id_replace'] ?? 0);
        } else {
            $fid = (int)($_POST[$assignMode === 'new' ? 'faculty_id_new' : 'faculty_id_replace'] ?? 0);
        }

        if ($uid && (($assignTarget === 'student' && $sid > 0) || ($assignTarget === 'faculty' && $fid > 0 && $hasFacultyCardColumn))) {
            try {
                $db->beginTransaction();

                // AUTOMATICALLY INACTIVATE EXISTING CARD IF ANY
                if ($assignTarget === 'faculty' && $hasFacultyCardColumn) {
                    $db->prepare("UPDATE rfid_cards SET is_active = 0 WHERE faculty_id = ?")->execute([$fid]);
                } else {
                    $db->prepare("UPDATE rfid_cards SET is_active = 0 WHERE student_id = ?")->execute([$sid]);
                }

                // ASSIGN NEW CARD (or reactivate if UID already exists in DB)
                if ($assignTarget === 'faculty' && $hasFacultyCardColumn) {
                    $db->prepare("INSERT INTO rfid_cards (uid, student_id, faculty_id) VALUES (?,NULL,?) ON DUPLICATE KEY UPDATE student_id=NULL, faculty_id=VALUES(faculty_id), is_active=1")
                       ->execute([$uid, $fid]);
                } else {
                    $db->prepare("INSERT INTO rfid_cards (uid, student_id" . ($hasFacultyCardColumn ? ", faculty_id" : "") . ") VALUES (?,?" . ($hasFacultyCardColumn ? ",NULL" : "") . ") ON DUPLICATE KEY UPDATE student_id=VALUES(student_id)" . ($hasFacultyCardColumn ? ", faculty_id=NULL" : "") . ", is_active=1")
                       ->execute([$uid, $sid]);
                }

                $db->commit();
                $msg = $assignMode === 'replace' ? "Old card deactivated. New RFID card assigned successfully." : "RFID card assigned successfully.";
            } catch (Exception $e) {
                $db->rollBack();
                $err = $e->getMessage();
            }
        } else {
            $err = "Please complete all fields and ensure a user is selected.";
        }
    } elseif ($err === '' && $action === 'deactivate') {
        $id = (int)($_POST['id'] ?? 0);
        $db->prepare("UPDATE rfid_cards SET is_active=0 WHERE id=?")->execute([$id]);
        $msg = "Card deactivated manually.";
    } elseif ($err === '' && $action === 'activate') {
        $id = (int)($_POST['id'] ?? 0);
        $db->prepare("UPDATE rfid_cards SET is_active=1 WHERE id=?")->execute([$id]);
        $msg = "Card reactivated.";
    }
}

// 1. Fetch Registered Cards
$cards = $db->query("
    SELECT rc.*, CONCAT(s.first_name,' ',s.last_name) AS student_name,
           s.student_id AS student_no, ar.section, ar.year_level,
           CONCAT(f.first_name,' ',f.last_name) AS faculty_name
    FROM rfid_cards rc
    LEFT JOIN students s ON rc.student_id = s.id
    LEFT JOIN student_academic_records ar ON s.id = ar.student_id AND ar.school_year_id = $activeSyId
    " . ($hasFacultyCardColumn ? "LEFT JOIN faculty f ON rc.faculty_id = f.id" : "LEFT JOIN faculty f ON 1=0") . "
    ORDER BY rc.issued_at DESC
")->fetchAll();

// 2. Fetch Users WITHOUT active cards (For "Assign New")
$unassignedStudents = $db->query("
    SELECT s.id, s.student_id, CONCAT(s.first_name,' ',s.last_name) AS name, ar.section
    FROM students s
    LEFT JOIN student_academic_records ar ON s.id = ar.student_id AND ar.school_year_id = $activeSyId
    WHERE s.id NOT IN (SELECT student_id FROM rfid_cards WHERE student_id IS NOT NULL AND is_active=1)
    ORDER BY s.last_name
")->fetchAll();

$unassignedFaculty = $db->query("
    SELECT f.id, f.employee_id, CONCAT(f.first_name,' ',f.last_name) AS name
    FROM faculty f
    WHERE f.id NOT IN (SELECT faculty_id FROM rfid_cards WHERE faculty_id IS NOT NULL AND is_active=1)
    ORDER BY f.last_name
")->fetchAll();

// 3. Fetch Users WITH active cards (For "Replace Card")
$assignedStudents = $db->query("
    SELECT s.id, s.student_id, CONCAT(s.first_name,' ',s.last_name) AS name, ar.section, rc.uid
    FROM students s
    JOIN rfid_cards rc ON rc.student_id = s.id AND rc.is_active = 1
    LEFT JOIN student_academic_records ar ON s.id = ar.student_id AND ar.school_year_id = $activeSyId
    ORDER BY s.last_name
")->fetchAll();

$assignedFaculty = $db->query("
    SELECT f.id, f.employee_id, CONCAT(f.first_name,' ',f.last_name) AS name, rc.uid
    FROM faculty f
    JOIN rfid_cards rc ON rc.faculty_id = f.id AND rc.is_active = 1
    ORDER BY f.last_name
")->fetchAll();

// Fetch Recent Scans
$scanLogs = $db->query("SELECT * FROM rfid_scan_logs ORDER BY scanned_at DESC LIMIT 20")->fetchAll();

include __DIR__ . '/../includes/header.php';
?>

<?php if ($msg): ?>
<div class="alert alert-success"><?php echo $msg; ?></div>
<?php endif; ?>
<?php if ($err): ?>
<div class="alert alert-danger"><?php echo htmlspecialchars($err); ?></div>
<?php endif; ?>

<div class="section-header">
  <h2>&#x1F4B3; RFID Card Management</h2>
  <button class="btn btn-primary" onclick="openModal('assignModal')">+ Assign Card</button>
</div>

<div style="display:grid;grid-template-columns:2fr 1fr;gap:20px;">

  <div>
    <div class="card">
      <div class="card-header">
        <span class="card-title">Registered Cards (<?php echo count($cards); ?>)</span>
      </div>
      <div class="table-wrap">
        <table>
          <thead>
            <tr>
              <th>UID</th><th>Assigned To</th><th>Section / Role</th>
              <th>Issued</th><th>Status</th><th>Action</th>
            </tr>
          </thead>
          <tbody>
            <?php if ($cards): ?>
            <?php foreach ($cards as $c): ?>
            <tr>
              <td class="mono" style="font-size:12px;"><?php echo htmlspecialchars($c['uid']); ?></td>
              <td>
                <?php if (!empty($c['student_name'])): ?>
                  <span class="fw-bold text-white"><?php echo htmlspecialchars($c['student_name']); ?></span>
                  <div class="text-muted mono" style="font-size:10px;"><?php echo htmlspecialchars($c['student_no']); ?></div>
                <?php elseif (!empty($c['faculty_name'])): ?>
                  <span class="fw-bold text-white"><?php echo htmlspecialchars($c['faculty_name']); ?></span>
                <?php else: ?>
                  <span class="text-muted">Unassigned</span>
                <?php endif; ?>
              </td>
              <td class="text-muted">
                <?php
                  if (!empty($c['student_name'])) echo htmlspecialchars($c['section'] ?? 'Unassigned');
                  elseif (!empty($c['faculty_name'])) echo 'Professor';
                  else echo '-';
                ?>
              </td>
              <td class="mono text-muted" style="font-size:11px;"><?php echo date('M j, Y', strtotime($c['issued_at'])); ?></td>
              <td>
                <?php if ($c['is_active']): ?>
                  <span class="badge badge-present">Active</span>
                <?php else: ?>
                  <span class="badge badge-absent">Inactive</span>
                <?php endif; ?>
              </td>
              <td>
                <form method="POST" style="display:inline;">
                  <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars(csrfToken()); ?>">
                  <?php if ($c['is_active']): ?>
                    <input type="hidden" name="action" value="deactivate">
                  <?php else: ?>
                    <input type="hidden" name="action" value="activate">
                  <?php endif; ?>
                  <input type="hidden" name="id" value="<?php echo $c['id']; ?>">
                  <button class="btn btn-ghost btn-sm"><?php echo $c['is_active'] ? 'Deactivate' : 'Activate'; ?></button>
                </form>
              </td>
            </tr>
            <?php endforeach; ?>
            <?php else: ?>
            <tr><td colspan="6"><div class="empty-state"><div class="empty-icon">&#x1F4B3;</div><p>No RFID cards yet.</p></div></td></tr>
            <?php endif; ?>
          </tbody>
        </table>
      </div>
    </div>
  </div>

  <div class="card">
    <div class="card-header">
      <span class="card-title"><span class="live-dot"></span>Recent Scan Logs</span>
    </div>
    <div style="max-height:500px;overflow-y:auto;">
      <table>
        <thead><tr><th>Time</th><th>UID</th><th>Result</th></tr></thead>
        <tbody>
          <?php if ($scanLogs): ?>
          <?php foreach ($scanLogs as $log): ?>
          <?php
            if ($log['result'] === 'success') {
                $cls = 'badge-present';
            } elseif ($log['result'] === 'already_logged') {
                $cls = 'badge-excused';
            } elseif ($log['result'] === 'not_registered' || $log['result'] === 'no_schedule') {
                $cls = 'badge-absent';
            } else {
                $cls = 'badge-late';
            }
          ?>
          <tr>
            <td class="mono text-muted" style="font-size:10px;"><?php echo date('H:i:s', strtotime($log['scanned_at'])); ?></td>
            <td class="mono" style="font-size:11px;"><?php echo htmlspecialchars(substr($log['uid'], 0, 11)); ?></td>
            <td><span class="badge <?php echo $cls; ?>" style="font-size:10px;"><?php echo ucfirst(str_replace('_', ' ', $log['result'])); ?></span></td>
          </tr>
          <?php endforeach; ?>
          <?php else: ?>
          <tr><td colspan="3" class="text-center text-muted">No scan logs yet.</td></tr>
          <?php endif; ?>
        </tbody>
      </table>
    </div>
  </div>

</div>

<div class="modal-overlay" id="assignModal">
  <div class="modal">
    <div class="modal-header">
      <span class="modal-title">&#x1F4B3; Assign / Replace RFID Card</span>
      <button class="modal-close" onclick="closeModal('assignModal')">&#x00D7;</button>
    </div>
    <form method="POST">
      <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars(csrfToken()); ?>">
      <input type="hidden" name="action" value="assign">
      
      <div class="form-group" style="margin-bottom:16px;">
        <label>Assignment Type *</label>
        <div style="display:flex; gap:16px; margin-top:8px;">
          <label style="cursor:pointer;"><input type="radio" name="assign_mode" value="new" checked onchange="toggleAssignTarget()"> Assign New Card (Unassigned Users)</label>
          <label style="cursor:pointer;"><input type="radio" name="assign_mode" value="replace" onchange="toggleAssignTarget()"> Replace Existing Card (Lost/Broken)</label>
        </div>
      </div>

      <div class="form-group" style="margin-bottom:16px;">
        <label>User Role *</label>
        <select name="assign_target" id="assign_target" class="form-control" onchange="toggleAssignTarget()" required>
          <option value="student">Student</option>
          <?php if ($hasFacultyCardColumn): ?>
          <option value="faculty">Professor</option>
          <?php endif; ?>
        </select>
      </div>

      <div class="form-group" style="margin-bottom:16px;">
        <label>New RFID UID *</label>
        <input type="text" name="uid" class="form-control mono" placeholder="e.g. A1:B2:C3:D4" required style="text-transform:uppercase;">
        <small style="color:var(--muted);font-size:11px;">Copy the UID from Serial Monitor after scanning the new card.</small>
      </div>

      <div class="form-group" style="margin-bottom:20px;" id="div_student_new">
        <label>Select Student (No active card) *</label>
        <select name="student_id_new" id="sel_student_new" class="form-control">
          <option value="">Select student...</option>
          <?php foreach ($unassignedStudents as $s): ?>
          <option value="<?php echo $s['id']; ?>"><?php echo htmlspecialchars($s['student_id'] . ' - ' . $s['name'] . ' (' . ($s['section'] ?? 'Unassigned') . ')'); ?></option>
          <?php endforeach; ?>
        </select>
      </div>

      <div class="form-group" style="margin-bottom:20px; display:none;" id="div_student_replace">
        <label>Select Student (Has active card) *</label>
        <select name="student_id_replace" id="sel_student_replace" class="form-control">
          <option value="">Select student to replace card...</option>
          <?php foreach ($assignedStudents as $s): ?>
          <option value="<?php echo $s['id']; ?>"><?php echo htmlspecialchars($s['student_id'] . ' - ' . $s['name'] . ' (Current: ' . $s['uid'] . ')'); ?></option>
          <?php endforeach; ?>
        </select>
      </div>

      <?php if ($hasFacultyCardColumn): ?>
      <div class="form-group" style="margin-bottom:20px; display:none;" id="div_faculty_new">
        <label>Select Professor (No active card) *</label>
        <select name="faculty_id_new" id="sel_faculty_new" class="form-control">
          <option value="">Select professor...</option>
          <?php foreach ($unassignedFaculty as $f): ?>
          <option value="<?php echo (int)$f['id']; ?>"><?php echo htmlspecialchars($f['employee_id'] . ' - ' . $f['name']); ?></option>
          <?php endforeach; ?>
        </select>
      </div>

      <div class="form-group" style="margin-bottom:20px; display:none;" id="div_faculty_replace">
        <label>Select Professor (Has active card) *</label>
        <select name="faculty_id_replace" id="sel_faculty_replace" class="form-control">
          <option value="">Select professor to replace card...</option>
          <?php foreach ($assignedFaculty as $f): ?>
          <option value="<?php echo (int)$f['id']; ?>"><?php echo htmlspecialchars($f['employee_id'] . ' - ' . $f['name'] . ' (Current: ' . $f['uid'] . ')'); ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <?php endif; ?>

      <div class="modal-footer">
        <button type="button" class="btn btn-ghost" onclick="closeModal('assignModal')">Cancel</button>
        <button type="submit" class="btn btn-primary">Process Card</button>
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

function toggleAssignTarget() {
  var target = document.getElementById('assign_target').value; // 'student' or 'faculty'
  var mode = document.querySelector('input[name="assign_mode"]:checked').value; // 'new' or 'replace'

  // Reset all to hidden and disabled
  var els = ['student_new', 'student_replace', 'faculty_new', 'faculty_replace'];
  els.forEach(function(e) {
      var div = document.getElementById('div_' + e);
      var sel = document.getElementById('sel_' + e);
      if (div) div.style.display = 'none';
      if (sel) sel.disabled = true;
  });

  // Enable the selected one
  var activeKey = target + '_' + mode;
  var activeDiv = document.getElementById('div_' + activeKey);
  var activeSel = document.getElementById('sel_' + activeKey);
  
  if (activeDiv) activeDiv.style.display = 'block';
  if (activeSel) {
      activeSel.disabled = false;
      activeSel.required = true;
  }
}

setInterval(function() { 
  // Check if any modal has the 'open' class
  var isModalOpen = document.querySelectorAll('.modal-overlay.open').length > 0;
  
  // Only reload the page if no modals are currently open
  if (!isModalOpen) {
      location.reload(); 
  }
}, 3000);
</script>
<?php include __DIR__ . '/../includes/footer.php'; ?>