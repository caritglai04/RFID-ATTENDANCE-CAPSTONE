<?php
require_once __DIR__ . '/../includes/config.php';
requireLogin('admin');

$db = getDB();
$pageTitle  = 'Student Management';
$activePage = 'Students';

$msg = $err = '';

// GET ACTIVE SCHOOL YEAR
$syStmt = $db->query("SELECT id FROM school_years WHERE is_active = 1 LIMIT 1");
$activeSyId = $syStmt->fetchColumn();

if (!$activeSyId) {
    $err = "CRITICAL ERROR: No active school year found. Please set an active school year in settings.";
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $activeSyId) {
    if (!verifyCsrfToken($_POST['csrf_token'] ?? null)) {
        $err = 'Invalid request token. Please refresh and try again.';
    }
    $action = $_POST['action'] ?? '';
    
    if ($err === '') {
        if ($action === 'add') {
            $fn      = clean($_POST['first_name']   ?? '');
            $ln      = clean($_POST['last_name']    ?? '');
            $mn      = clean($_POST['middle_name']  ?? '');
            $sid     = clean($_POST['student_id']   ?? '');
            $yr      = (int)($_POST['year_level']   ?? 1);
            $sec     = clean($_POST['section']      ?? '');
            $course  = clean($_POST['course']       ?? '');
            $type    = clean($_POST['student_type'] ?? 'regular');
            $email   = '';
            $phone   = clean($_POST['phone']        ?? '');
            $pEmail  = clean($_POST['parent_email'] ?? '');
            $pPhone  = clean($_POST['parent_phone'] ?? '');
            $uid     = strtoupper(clean($_POST['rfid_uid'] ?? ''));
            $pass    = $_POST['password'] ?? '';

            if (!$fn || !$ln || !$sid) {
                $err = 'Please fill required fields.';
            } else {
                try {
                    $db->beginTransaction();
                    $email = ensureUniqueEmail(generateSpccEmail($ln, $fn, 'spcc.edu.ph'));
                    $hash = password_hash($pass ?: $sid, PASSWORD_BCRYPT, ['cost' => BCRYPT_COST]);
                    
                    // 1. Insert User
                    $db->prepare("INSERT INTO users (username,password,email,phone,role) VALUES (?,?,?,?,'student')")
                       ->execute([$sid, $hash, $email, $phone]);
                    $userId = $db->lastInsertId();

                    // 2. Insert permanent Student profile
                    $db->prepare("INSERT INTO students (user_id,student_id,first_name,last_name,middle_name,parent_email,parent_phone) VALUES (?,?,?,?,?,?,?)")
                       ->execute([$userId,$sid,$fn,$ln,$mn,$pEmail,$pPhone]);
                    $studentDbId = $db->lastInsertId();

                    // 3. Insert yearly Academic Record
                    $db->prepare("INSERT INTO student_academic_records (student_id, school_year_id, year_level, section, course, student_type) VALUES (?,?,?,?,?,?)")
                       ->execute([$studentDbId, $activeSyId, $yr, $sec, $course, $type]);

                    if ($type === 'regular') {
                        autoEnrollRegularStudent($studentDbId, $yr, $sec);
                    }

                    if ($uid) {
                        $db->prepare("INSERT INTO rfid_cards (uid,student_id) VALUES (?,?) ON DUPLICATE KEY UPDATE student_id=?,is_active=1")
                           ->execute([$uid, $studentDbId, $studentDbId]);
                    }
                    $db->commit();
                    $msg = "Student <strong>$fn $ln</strong> added successfully.";
                } catch (PDOException $e) {
                    $db->rollBack();
                    $err = 'Error: ' . $e->getMessage();
                }
            }

        } elseif ($action === 'reset_password') {
            $id = (int)($_POST['id'] ?? 0);
            try {
                $stmt = $db->prepare("SELECT student_id, user_id FROM students WHERE id=?");
                $stmt->execute([$id]);
                $student = $stmt->fetch();
                
                if ($student) {
                    $hash = password_hash($student['student_id'], PASSWORD_BCRYPT, ['cost' => BCRYPT_COST]);
                    $db->prepare("UPDATE users SET password=? WHERE id=?")->execute([$hash, $student['user_id']]);
                    $msg = "Password for <strong>" . htmlspecialchars($student['student_id']) . "</strong> reset to their Student ID.";
                } else {
                    $err = "Student not found.";
                }
            } catch (PDOException $e) { $err = 'Error: ' . $e->getMessage(); }

        } elseif ($action === 'upload_csv') {
            if (isset($_FILES['csv_file']) && $_FILES['csv_file']['error'] === UPLOAD_ERR_OK) {
                $fileName = $_FILES['csv_file']['name'];
                $fileExt = strtolower(pathinfo($fileName, PATHINFO_EXTENSION));
                
                if ($fileExt !== 'csv') {
                    $err = "Invalid file format. Please save your Excel file as a .csv.";
                } else {
                    $tmpName = $_FILES['csv_file']['tmp_name'];
                    if (($handle = fopen($tmpName, 'r')) !== false) {
                        $successCount = $skipCount = $row = 0;
                        try {
                            $db->beginTransaction();
  while (($data = fgetcsv($handle, 1000, ",")) !== false) {
                                if (count($data) === 1 && strpos($data[0], ';') !== false) {
                                    $data = str_getcsv($data[0], ';');
                                }
                                $row++;
                                if ($row === 1) {
                                    $data[0] = preg_replace('/^\xEF\xBB\xBF/', '', $data[0]);
                                }
                                if ($row === 1 && strtolower(trim($data[0])) === 'student id') continue;
                                if (count($data) < 3 || trim($data[0]) === '' || trim($data[1]) === '' || trim($data[2]) === '') {
                                    $skipCount++; continue;
                                }
                                
                                $sid    = clean($data[0]);
                                $fn     = clean($data[1]);
                                $ln     = clean($data[2]);
                                $mn     = clean($data[3] ?? '');
                                $yr     = (int)($data[4] ?? 1);
                                $sec    = clean($data[5] ?? '');
                                $course = clean($data[6] ?? '');
                                $type   = strtolower(clean($data[7] ?? 'regular'));
                                $uid    = strtoupper(clean($data[8] ?? ''));
                                $phone  = clean($data[9] ?? '');
                                $pEmail = clean($data[10] ?? '');
                                $pPhone = clean($data[11] ?? '');
                                if (!in_array($type, ['regular', 'irregular'])) $type = 'regular';

                                // CHECK IF STUDENT ALREADY EXISTS
                                $stmt = $db->prepare("SELECT id FROM students WHERE student_id=?");
                                $stmt->execute([$sid]);
                                $existingStudentId = $stmt->fetchColumn();

                                if ($existingStudentId) {
                                    // STUDENT EXISTS: Bulk Promote / Enroll for the new active school year
                                    $db->prepare("INSERT INTO student_academic_records (student_id, school_year_id, year_level, section, course, student_type) VALUES (?,?,?,?,?,?) ON DUPLICATE KEY UPDATE year_level=?, section=?, course=?, student_type=?")
                                       ->execute([$existingStudentId, $activeSyId, $yr, $sec, $course, $type, $yr, $sec, $course, $type]);
                                       
                                    if ($type === 'regular') { autoEnrollRegularStudent($existingStudentId, $yr, $sec); }
                                    
                                    if ($uid) {
                                        $db->prepare("UPDATE rfid_cards SET is_active=0 WHERE student_id=?")->execute([$existingStudentId]);
                                        $db->prepare("INSERT INTO rfid_cards (uid,student_id) VALUES (?,?) ON DUPLICATE KEY UPDATE student_id=?,is_active=1")
                                           ->execute([$uid, $existingStudentId, $existingStudentId]);
                                    }
                                    $successCount++;
                                    continue; // Move to the next row in the CSV
                                }

                                // STUDENT DOES NOT EXIST: Create brand new profile
                                $email = ensureUniqueEmail(generateSpccEmail($ln, $fn, 'spcc.edu.ph'));
                                $hash  = password_hash($sid, PASSWORD_BCRYPT, ['cost' => BCRYPT_COST]);
                                
                                $db->prepare("INSERT INTO users (username,password,email,phone,role) VALUES (?,?,?,?,'student')")
                                   ->execute([$sid, $hash, $email, $phone]);
                                $userId = $db->lastInsertId();

                                $db->prepare("INSERT INTO students (user_id,student_id,first_name,last_name,middle_name,parent_email,parent_phone) VALUES (?,?,?,?,?,?,?)")
                                   ->execute([$userId,$sid,$fn,$ln,$mn,$pEmail,$pPhone]);
                                $studentDbId = $db->lastInsertId();

                                $db->prepare("INSERT INTO student_academic_records (student_id, school_year_id, year_level, section, course, student_type) VALUES (?,?,?,?,?,?)")
                                   ->execute([$studentDbId, $activeSyId, $yr, $sec, $course, $type]);

                                if ($type === 'regular') { autoEnrollRegularStudent($studentDbId, $yr, $sec); }
                                if ($uid) {
                                    $db->prepare("INSERT INTO rfid_cards (uid,student_id) VALUES (?,?) ON DUPLICATE KEY UPDATE student_id=?,is_active=1")
                                       ->execute([$uid, $studentDbId, $studentDbId]);
                                }
                                $successCount++;
                            }
                            $db->commit();
                            $msg = "CSV Import completed. Added <strong>$successCount</strong> students. Skipped $skipCount rows.";
                        } catch (Exception $e) {
                            $db->rollBack(); $err = "Error during import: " . $e->getMessage();
                        }
                        fclose($handle);
                    }
                }
            }

        } elseif ($action === 'edit') {
            $id     = (int)($_POST['id'] ?? 0);
            $sid    = clean($_POST['student_id'] ?? '');
            $fn     = clean($_POST['first_name'] ?? '');
            $ln     = clean($_POST['last_name'] ?? '');
            $mn     = clean($_POST['middle_name'] ?? '');
            $yr     = (int)($_POST['year_level'] ?? 1);
            $sec    = clean($_POST['section'] ?? '');
            $course = clean($_POST['course'] ?? '');
            $type   = clean($_POST['student_type'] ?? 'regular');
            $phone  = clean($_POST['phone'] ?? '');
            $pEmail = clean($_POST['parent_email'] ?? '');
            $pPhone = clean($_POST['parent_phone'] ?? '');
            $uid    = strtoupper(clean($_POST['rfid_uid'] ?? ''));

            try {
                $db->prepare("UPDATE students SET student_id=?, first_name=?,last_name=?,middle_name=?,parent_email=?,parent_phone=? WHERE id=?")
                   ->execute([$sid,$fn,$ln,$mn,$pEmail,$pPhone,$id]);
                   
                $db->prepare("UPDATE users u JOIN students s ON s.user_id=u.id SET u.phone=?, u.username=? WHERE s.id=?")
                   ->execute([$phone,$sid,$id]);

                // Update Academic Records (Insert if missing for current year, otherwise update)
                $db->prepare("INSERT INTO student_academic_records (student_id, school_year_id, year_level, section, course, student_type) VALUES (?,?,?,?,?,?) ON DUPLICATE KEY UPDATE year_level=?, section=?, course=?, student_type=?")
                   ->execute([$id, $activeSyId, $yr, $sec, $course, $type, $yr, $sec, $course, $type]);

                if ($type === 'regular') { autoEnrollRegularStudent($id, $yr, $sec); }
                if (!empty($uid)) {
                    $checkCard = $db->prepare("SELECT id FROM rfid_cards WHERE student_id=? AND uid=? AND is_active=1");
                    $checkCard->execute([$id, $uid]);
                    if (!$checkCard->fetch()) {
                        $db->prepare("UPDATE rfid_cards SET is_active=0 WHERE student_id=?")->execute([$id]);
                        $db->prepare("INSERT INTO rfid_cards (uid,student_id) VALUES (?,?) ON DUPLICATE KEY UPDATE student_id=?,is_active=1")
                           ->execute([$uid,$id,$id]);
                    }
                }
                $msg = "Student updated successfully.";
            } catch (PDOException $e) { $err = $e->getMessage(); }

        } elseif ($action === 'delete') {
            $id = (int)($_POST['id'] ?? 0);
            try {
                $db->beginTransaction();
                $db->prepare("DELETE FROM users WHERE id=(SELECT user_id FROM students WHERE id=?)")->execute([$id]);
                // student_academic_records, remarks, attendance, etc will auto-delete due to CASCADE
                $db->commit();
                $msg = "Student deleted successfully.";
            } catch (Exception $e) {
                $db->rollBack(); $err = "Error: " . $e->getMessage();
            }
        } elseif ($action === 'enroll') {
            $id         = (int)($_POST['student_id']  ?? 0);
            $scheduleId = (int)($_POST['schedule_id'] ?? 0);
            $enAction   = $_POST['enroll_action'] ?? 'add';
            try {
                if ($enAction === 'add') {
                    $db->prepare("INSERT IGNORE INTO enrollments (student_id,schedule_id) VALUES (?,?)")->execute([$id, $scheduleId]);
                    $msg = "Student enrolled in subject.";
                } else {
                    $db->prepare("DELETE FROM enrollments WHERE student_id=? AND schedule_id=?")->execute([$id, $scheduleId]);
                    $msg = "Student removed from subject.";
                }
            } catch (Exception $e) { $err = $e->getMessage(); }
        }
    }
}

// Load students (Joining with new academic records table)
$search  = clean($_GET['q'] ?? '');
$yearLvl = (int)($_GET['year'] ?? 0);
$section = clean($_GET['section'] ?? '');
$typeF   = clean($_GET['type'] ?? '');
$perPage = 20;
$page    = max(1, (int)($_GET['p'] ?? 1));
$offset  = ($page - 1) * $perPage;

$where  = "WHERE 1=1";
$params = [];
if ($search)  { $where .= " AND (s.first_name LIKE ? OR s.last_name LIKE ? OR s.student_id LIKE ?)"; $params = array_merge($params, ["%$search%","%$search%","%$search%"]); }
if ($yearLvl) { $where .= " AND ar.year_level=?";    $params[] = $yearLvl; }
if ($section) { $where .= " AND ar.section=?";       $params[] = $section; }
if ($typeF)   { $where .= " AND ar.student_type=?";  $params[] = $typeF; }

$countStmt = $db->prepare("
    SELECT COUNT(*) FROM students s 
    LEFT JOIN student_academic_records ar ON s.id = ar.student_id AND ar.school_year_id = " . (int)$activeSyId . "
    $where
");
$countStmt->execute($params);
$total = $countStmt->fetchColumn();
$pages = ceil($total / $perPage);

$stmt = $db->prepare("
    SELECT s.id, s.student_id, s.first_name, s.last_name, s.middle_name, s.parent_email, s.parent_phone,
           u.email, u.phone, u.last_login,
           rc.uid AS rfid_uid,
           ar.year_level, ar.section, ar.course, ar.student_type
    FROM students s
    JOIN users u ON s.user_id=u.id
    LEFT JOIN student_academic_records ar ON s.id = ar.student_id AND ar.school_year_id = " . (int)$activeSyId . "
    LEFT JOIN rfid_cards rc ON rc.student_id=s.id AND rc.is_active=1
    $where
    ORDER BY s.last_name, s.first_name
    LIMIT $perPage OFFSET $offset
");
$stmt->execute($params);
$students = $stmt->fetchAll();

$sections  = $db->query("SELECT DISTINCT section FROM student_academic_records WHERE school_year_id=" . (int)$activeSyId . " ORDER BY section")->fetchAll(PDO::FETCH_COLUMN);

// ... rest of HTML headers ...
include __DIR__ . '/../includes/header.php';
?>

<?php if ($msg): ?><div class="alert alert-success"><?php echo $msg; ?></div><?php endif; ?>
<?php if ($err): ?><div class="alert alert-danger"><?php echo htmlspecialchars($err); ?></div><?php endif; ?>

<div class="section-header">
  <h2>&#x1F393; Student Management</h2>
  <div class="flex gap-2">
    <button class="btn btn-ghost" onclick="openModal('csvModal')" style="border: 1px solid var(--border);">&#x1F4C2; Bulk Upload CSV</button>
    <button class="btn btn-primary" onclick="openModal('addModal')">+ Add Student</button>
  </div>
</div>

<div class="filters-bar">
  <form method="GET" style="display:contents;">
    <div class="form-group">
      <label>Search</label>
      <input type="text" name="q" class="form-control" placeholder="Name or ID..." value="<?php echo htmlspecialchars($search); ?>">
    </div>
    <div class="form-group">
      <label>Year Level</label>
      <select name="year" class="form-control">
        <option value="">All</option>
        <?php for($y=1;$y<=4;$y++): ?>
        <option value="<?php echo $y; ?>" <?php echo $yearLvl==$y?'selected':''; ?>>Year <?php echo $y; ?></option>
        <?php endfor; ?>
      </select>
    </div>
    <div class="form-group">
      <label>Section</label>
      <select name="section" class="form-control">
        <option value="">All</option>
        <?php foreach($sections as $sec): ?>
        <option value="<?php echo htmlspecialchars($sec); ?>" <?php echo $section===$sec?'selected':''; ?>><?php echo htmlspecialchars($sec); ?></option>
        <?php endforeach; ?>
      </select>
    </div>
    <div class="form-group">
      <label>Type</label>
      <select name="type" class="form-control">
        <option value="">All</option>
        <option value="regular"   <?php echo $typeF==='regular'  ?'selected':''; ?>>Regular</option>
        <option value="irregular" <?php echo $typeF==='irregular'?'selected':''; ?>>Irregular</option>
      </select>
    </div>
    <button type="submit" class="btn btn-primary" style="align-self:flex-end;">Filter</button>
    <a href="?" class="btn btn-ghost" style="align-self:flex-end;">Reset</a>
  </form>
</div>

<div class="card">
  <div class="card-header">
    <span class="card-title">Students (<?php echo number_format($total); ?>)</span>
  </div>
  <div class="table-wrap">
    <table>
      <thead>
        <tr>
          <th>#</th><th>Student ID</th><th>Name</th><th>Type</th>
          <th>Year / Section</th><th>RFID</th><th>Actions</th>
        </tr>
      </thead>
      <tbody>
        <?php if ($students): $n=$offset+1; foreach($students as $s): ?>
        <tr>
          <td class="text-muted"><?php echo $n++; ?></td>
          <td class="mono"><?php echo htmlspecialchars($s['student_id'] ?? ''); ?></td>
          <td>
            <div class="fw-bold text-white"><?php echo htmlspecialchars(($s['first_name']??'').' '.($s['last_name']??'')); ?></div>
            <div class="text-muted" style="font-size:11px;"><?php echo htmlspecialchars($s['course'] ?? 'Not Assigned'); ?></div>
          </td>
          <td>
            <?php if (($s['student_type'] ?? '') === 'regular'): ?>
              <span class="badge badge-present">Regular</span>
            <?php else: ?>
              <span class="badge badge-late">Irregular</span>
            <?php endif; ?>
          </td>
          <td>Yr <?php echo $s['year_level'] ?? '-'; ?> — <?php echo htmlspecialchars($s['section'] ?? 'Unassigned'); ?></td>
          <td class="mono" style="font-size:11px;">
            <?php echo $s['rfid_uid'] ? htmlspecialchars($s['rfid_uid']) : '<span class="text-muted">-</span>'; ?>
          </td>
          <td>
            <div class="flex gap-2">
              <button class="btn btn-ghost btn-sm" onclick="editStudent(<?php echo htmlspecialchars(json_encode($s)); ?>)">&#x270F;</button>
              
              <form method="POST" onsubmit="return confirm('Reset password to Student ID?');" style="display:inline;">
                <input type="hidden" name="action" value="reset_password">
                <input type="hidden" name="id" value="<?php echo $s['id']; ?>">
                <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars(csrfToken()); ?>">
                <button type="submit" class="btn btn-warning btn-sm" title="Reset Password">&#x1F512;</button>
              </form>

              <?php if (($s['student_type'] ?? '') === 'irregular'): ?>
              <button class="btn btn-primary btn-sm" onclick="manageEnrollment(<?php echo $s['id']; ?>, '<?php echo htmlspecialchars(($s['first_name']??'').' '.($s['last_name']??'')); ?>')">&#x1F4DA; Subjects</button>
              <?php endif; ?>
              
              <form method="POST" onsubmit="return confirm('Delete this student?');" style="display:inline;">
                <input type="hidden" name="action" value="delete">
                <input type="hidden" name="id" value="<?php echo $s['id']; ?>">
                <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars(csrfToken()); ?>">
                <button class="btn btn-danger btn-sm">&#x1F5D1;</button>
              </form>
            </div>
          </td>
        </tr>
        <?php endforeach; else: ?>
        <tr><td colspan="7"><div class="empty-state"><div class="empty-icon">&#x1F393;</div><p>No students found.</p></div></td></tr>
        <?php endif; ?>
      </tbody>
    </table>
  </div>
  <?php if ($pages > 1): ?>
  <div class="pagination">
    <?php for($i=1;$i<=$pages;$i++): ?>
    <a href="?p=<?php echo $i; ?>&q=<?php echo urlencode($search); ?>&year=<?php echo $yearLvl; ?>&section=<?php echo urlencode($section); ?>"
       class="page-btn <?php echo $page==$i?'active':''; ?>"><?php echo $i; ?></a>
    <?php endfor; ?>
  </div>
  <?php endif; ?>
</div>

<div class="modal-overlay" id="csvModal">
  <div class="modal">
    <div class="modal-header">
      <span class="modal-title">&#x1F4C2; Upload Students CSV</span>
      <button class="modal-close" onclick="closeModal('csvModal')">&#x00D7;</button>
    </div>
    <form method="POST" enctype="multipart/form-data">
      <input type="hidden" name="action" value="upload_csv">
      <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars(csrfToken()); ?>">
      <div class="form-group" style="margin-bottom: 20px;">
        <label>Select CSV File *</label>
        <input type="file" name="csv_file" class="form-control" accept=".csv" required style="padding: 10px;">
      </div>
      <div class="alert alert-warning" style="font-size: 13px;">
        <strong>Required CSV Format:</strong>
        <ol style="margin-top: 5px; margin-bottom: 0; padding-left: 20px;">
          <li>Student ID *</li><li>First Name *</li><li>Last Name *</li>
          <li>Middle Name</li><li>Year Level</li><li>Section</li>
          <li>Course</li><li>Type (regular/irregular)</li><li>RFID UID</li>
          <li>Phone Number</li><li>Parent Email</li><li>Parent Phone</li>
        </ol>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-ghost" onclick="closeModal('csvModal')">Cancel</button>
        <button type="submit" class="btn btn-primary">Upload & Import</button>
      </div>
    </form>
  </div>
</div>

<div class="modal-overlay" id="addModal">
  <div class="modal">
    <div class="modal-header">
      <span class="modal-title">+ Add Student</span>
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
        <div class="form-group"><label>Student ID *</label><input type="text" name="student_id" class="form-control" required></div>
        <div class="form-group">
          <label>Student Type *</label>
          <select name="student_type" class="form-control" required>
            <option value="regular">Regular</option>
            <option value="irregular">Irregular</option>
          </select>
        </div>
      </div>
      <div class="form-row">
        <div class="form-group">
          <label>Year Level *</label>
          <select name="year_level" class="form-control">
            <option value="1">1st Year</option><option value="2">2nd Year</option>
            <option value="3">3rd Year</option><option value="4">4th Year</option>
          </select>
        </div>
        <div class="form-group"><label>Section *</label><input type="text" name="section" class="form-control" placeholder="e.g. BSIT 3A"></div>
        <div class="form-group"><label>Course</label><input type="text" name="course" class="form-control"></div>
      </div>
      <div class="form-row">
        <div class="form-group"><label>RFID UID</label><input type="text" name="rfid_uid" class="form-control mono" style="text-transform:uppercase;"></div>
        <div class="form-group">
          <label>Email (auto)</label>
          <input type="email" name="email" class="form-control" value="" readonly placeholder="auto-generated">
        </div>
        <div class="form-group"><label>Phone</label><input type="text" name="phone" class="form-control"></div>
      </div>
      <div class="form-row">
        <div class="form-group"><label>Parent Email</label><input type="email" name="parent_email" class="form-control"></div>
        <div class="form-group"><label>Parent Phone</label><input type="text" name="parent_phone" class="form-control"></div>
      </div>
      <div class="form-group"><label>Password (default: Student ID)</label><input type="password" name="password" class="form-control"></div>
      <div class="modal-footer">
        <button type="button" class="btn btn-ghost" onclick="closeModal('addModal')">Cancel</button>
        <button type="submit" class="btn btn-primary">Add Student</button>
      </div>
    </form>
  </div>
</div>

<div class="modal-overlay" id="editModal">
  <div class="modal">
    <div class="modal-header">
      <span class="modal-title">&#x270F; Edit Student</span>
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
        <div class="form-group">
          <label>Student Type *</label>
          <select name="student_type" id="edit_type" class="form-control">
            <option value="regular">Regular</option>
            <option value="irregular">Irregular</option>
          </select>
        </div>
        <div class="form-group">
          <label>Year Level *</label>
          <select name="year_level" id="edit_yr" class="form-control">
            <option value="1">1st Year</option><option value="2">2nd Year</option>
            <option value="3">3rd Year</option><option value="4">4th Year</option>
          </select>
        </div>
        <div class="form-group"><label>Section</label><input type="text" name="section" id="edit_sec" class="form-control"></div>
      </div>
      <div class="form-row">
        <div class="form-group">
          <label>Course</label>
          <input type="text" name="course" id="edit_course" class="form-control">
        </div>
        <div class="form-group">
          <label>Student ID *</label>
          <input type="text" name="student_id" id="edit_sid" class="form-control" required>
        </div>
        <div class="form-group">
          <label>RFID UID</label>
          <input type="text" name="rfid_uid" id="edit_rfid" class="form-control mono" style="text-transform:uppercase;">
        </div>
      </div>
      <div class="form-row">
        <div class="form-group">
          <label>Email (auto)</label>
          <input type="email" name="email" id="edit_email" class="form-control" readonly>
        </div>
        <div class="form-group"><label>Phone</label><input type="text" name="phone" id="edit_phone" class="form-control"></div>
      </div>
      <div class="form-row">
        <div class="form-group"><label>Parent Email</label><input type="email" name="parent_email" id="edit_pemail" class="form-control"></div>
        <div class="form-group"><label>Parent Phone</label><input type="text" name="parent_phone" id="edit_pphone" class="form-control"></div>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-ghost" onclick="closeModal('editModal')">Cancel</button>
        <button type="submit" class="btn btn-primary">Save Changes</button>
      </div>
    </form>
  </div>
</div>

<div class="modal-overlay" id="enrollModal">
  <div class="modal" style="max-width:600px;">
    <div class="modal-header">
      <span class="modal-title">&#x1F4DA; Manage Subjects — <span id="enroll_name"></span></span>
      <button class="modal-close" onclick="closeModal('enrollModal')">&#x00D7;</button>
    </div>
    <div id="enrollContent" style="max-height:400px;overflow-y:auto;">
      <div class="empty-state"><div class="empty-icon">&#x1F4DA;</div><p>Loading...</p></div>
    </div>
  </div>
</div>

<script>
function openModal(id) { document.getElementById(id).classList.add('open'); }
function closeModal(id) { document.getElementById(id).classList.remove('open'); }
function toggleSidebar() { document.getElementById('sidebar').classList.toggle('open'); }

function editStudent(s) {
  document.getElementById('edit_id').value     = s.id;
  document.getElementById('edit_sid').value    = s.student_id;
  document.getElementById('edit_fn').value     = s.first_name;
  document.getElementById('edit_ln').value     = s.last_name;
  document.getElementById('edit_mn').value     = s.middle_name || '';
  document.getElementById('edit_yr').value     = s.year_level || 1;
  document.getElementById('edit_sec').value    = s.section || '';
  document.getElementById('edit_course').value = s.course || '';
  document.getElementById('edit_type').value   = s.student_type || 'regular';
  document.getElementById('edit_rfid').value   = s.rfid_uid || '';
  document.getElementById('edit_email').value  = s.email || '';
  document.getElementById('edit_phone').value  = s.phone || '';
  document.getElementById('edit_pemail').value = s.parent_email || '';
  document.getElementById('edit_pphone').value = s.parent_phone || '';
  openModal('editModal');
}

function manageEnrollment(studentId, studentName) {
  document.getElementById('enroll_name').textContent = studentName;
  openModal('enrollModal');

  var csrfToken = '<?php echo htmlspecialchars(csrfToken(), ENT_QUOTES); ?>';
  fetch('<?php echo APP_URL; ?>/api/enrollment.php?student_id=' + studentId)
    .then(function(r) { return r.json(); })
    .then(function(data) {
      var html = '<table style="width:100%;border-collapse:collapse;">';
      html += '<thead><tr><th style="padding:8px;text-align:left;color:var(--muted);font-size:11px;">Subject</th><th style="padding:8px;text-align:left;color:var(--muted);font-size:11px;">Schedule</th><th style="padding:8px;text-align:left;color:var(--muted);font-size:11px;">Enrolled</th></tr></thead><tbody>';

      data.schedules.forEach(function(sc) {
        var enrolled = data.enrolled.includes(sc.id);
        html += '<tr style="border-bottom:1px solid rgba(255,255,255,0.05);">';
        html += '<td style="padding:10px 8px;color:#93c5fd;font-weight:600;">' + sc.subject_code + '<br><span style="font-size:11px;color:var(--muted);">' + sc.subject_name + '</span></td>';
        html += '<td style="padding:10px 8px;font-size:11px;color:var(--muted);">' + sc.section + ' | ' + sc.day_of_week + ' ' + sc.time_start + '</td>';
        html += '<td style="padding:10px 8px;">';
        if (enrolled) {
          html += '<form method="POST" style="display:inline;"><input type="hidden" name="action" value="enroll"><input type="hidden" name="enroll_action" value="remove"><input type="hidden" name="student_id" value="' + studentId + '"><input type="hidden" name="schedule_id" value="' + sc.id + '"><input type="hidden" name="csrf_token" value="' + csrfToken + '"><button class="btn btn-danger btn-sm">Remove</button></form>';
        } else {
          html += '<form method="POST" style="display:inline;"><input type="hidden" name="action" value="enroll"><input type="hidden" name="enroll_action" value="add"><input type="hidden" name="student_id" value="' + studentId + '"><input type="hidden" name="schedule_id" value="' + sc.id + '"><input type="hidden" name="csrf_token" value="' + csrfToken + '"><button class="btn btn-success btn-sm">Enroll</button></form>';
        }
        html += '</td></tr>';
      });
      html += '</tbody></table>';
      document.getElementById('enrollContent').innerHTML = html;
    })
    .catch(function() {
      document.getElementById('enrollContent').innerHTML = '<div class="alert alert-danger">Error loading subjects.</div>';
    });
}
</script>

<?php include __DIR__ . '/../includes/footer.php'; ?>