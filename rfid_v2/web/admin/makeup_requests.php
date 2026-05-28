<?php
require_once __DIR__ . '/../includes/config.php';
requireLogin('admin');

$db = getDB();
$pageTitle = 'Make-up Requests';
$activePage = 'Make-up Requests';
$msg = $err = '';

// GET ACTIVE SCHOOL YEAR
$activeSyId = getActiveSchoolYearId();

$hasMakeupTable = (bool)$db->query("SHOW TABLES LIKE 'make_up_class_requests'")->fetch();
$hasMakeupCreatedScheduleCol = $hasMakeupTable
    && (bool)$db->query("SHOW COLUMNS FROM make_up_class_requests LIKE 'created_schedule_id'")->fetch();
if (!$hasMakeupTable) {
    include __DIR__ . '/../includes/header.php';
    echo '<div class="alert alert-danger">Run migration first: make_up_class_requests table is missing.</div>';
    include __DIR__ . '/../includes/footer.php';
    exit;
}

function overlapsTime(string $aStart, string $aEnd, string $bStart, string $bEnd): bool {
    return (strtotime($aStart) < strtotime($bEnd)) && (strtotime($bStart) < strtotime($aEnd));
}

$hasScheduleDateRange = (bool)$db->query("SHOW COLUMNS FROM schedules LIKE 'semester_start_date'")->fetch()
    && (bool)$db->query("SHOW COLUMNS FROM schedules LIKE 'semester_end_date'")->fetch();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verifyCsrfToken($_POST['csrf_token'] ?? null)) {
        $err = 'Invalid request token.';
    } else {
        $id = (int)($_POST['id'] ?? 0);
        $action = $_POST['action'] ?? '';
        $note = trim(clean($_POST['admin_note'] ?? ''));

        if ($id <= 0 || !in_array($action, ['approve', 'reject'], true)) {
            $err = 'Invalid request.';
        } else {
            try {
                $requestStmt = $db->prepare("
                    SELECT mr.*, sc.room AS schedule_room, sc.day_of_week, sc.id AS schedule_id_resolved
                    FROM make_up_class_requests mr
                    JOIN schedules sc ON sc.id = mr.schedule_id
                    WHERE mr.id=?
                    LIMIT 1
                ");
                $requestStmt->execute([$id]);
                $req = $requestStmt->fetch();
                if (!$req || $req['status'] !== 'pending') {
                    throw new Exception('Request is no longer pending.');
                }

                if ($action === 'approve') {
                    $day = date('D', strtotime($req['class_date']));
                    $facultyIdsStmt = $db->prepare("SELECT faculty_id FROM schedule_teachers WHERE schedule_id=?");
                    $facultyIdsStmt->execute([(int)$req['schedule_id_resolved']]);
                    $facultyIds = array_map('intval', array_column($facultyIdsStmt->fetchAll(), 'faculty_id'));
                    if (!$facultyIds) {
                        $primaryFaculty = $db->prepare("SELECT faculty_id FROM schedules WHERE id=?");
                        $primaryFaculty->execute([(int)$req['schedule_id_resolved']]);
                        $row = $primaryFaculty->fetch();
                        if ($row) {
                            $facultyIds[] = (int)$row['faculty_id'];
                        }
                    }
                    $facultyIds = array_values(array_unique(array_filter($facultyIds, fn($v) => $v > 0)));

                    if ($facultyIds) {
                        $placeholders = implode(',', array_fill(0, count($facultyIds), '?'));
                        // FIX: Ensure conflict check is locked to the current school year
                        $teacherConflictSql = "
                            SELECT sc.time_start, sc.time_end
                            FROM schedule_teachers st
                            JOIN schedules sc ON sc.id = st.schedule_id
                            WHERE st.faculty_id IN ($placeholders)
                              AND sc.id <> ?
                              AND sc.is_active = 1
                              AND sc.school_year_id = ?
                              AND FIND_IN_SET(?, sc.day_of_week) > 0
                        ";
                        $teacherConflict = $db->prepare($teacherConflictSql);
                        $teacherConflict->execute([...$facultyIds, (int)$req['schedule_id_resolved'], $activeSyId, $day]);
                        foreach ($teacherConflict->fetchAll() as $c) {
                            if (overlapsTime($req['class_time_start'], $req['class_time_end'], $c['time_start'], $c['time_end'])) {
                                throw new Exception('Cannot approve: class time conflicts with assigned teacher schedule.');
                            }
                        }
                    }

                    $roomToCheck = trim((string)($req['room'] ?? ''));
                    if ($roomToCheck !== '') {
                        $roomConflict = $db->prepare("
                            SELECT mr.class_time_start, mr.class_time_end
                            FROM make_up_class_requests mr
                            WHERE mr.id <> ?
                              AND mr.class_date = ?
                              AND mr.room = ?
                              AND mr.status = 'approved'
                        ");
                        $roomConflict->execute([$id, $req['class_date'], $roomToCheck]);
                        foreach ($roomConflict->fetchAll() as $c) {
                            if (overlapsTime($req['class_time_start'], $req['class_time_end'], $c['class_time_start'], $c['class_time_end'])) {
                                throw new Exception('Cannot approve: room is already occupied at that time.');
                            }
                        }
                    }
                }

                $status = $action === 'approve' ? 'approved' : 'rejected';
                $newSchedId = null;

                $db->beginTransaction();
                try {
                    $lockStmt = $db->prepare("SELECT id FROM make_up_class_requests WHERE id=? AND status='pending' FOR UPDATE");
                    $lockStmt->execute([$id]);
                    if (!$lockStmt->fetch()) {
                        throw new Exception('Request is no longer pending.');
                    }

                    if ($action === 'approve') {
                        if ($hasScheduleDateRange) {
                            $parentStmt = $db->prepare("SELECT * FROM schedules WHERE id=?");
                            $parentStmt->execute([(int)$req['schedule_id_resolved']]);
                            $parent = $parentStmt->fetch();
                            if (!$parent) {
                                throw new Exception('Source schedule not found.');
                            }

                            $dowSingle = date('D', strtotime($req['class_date']));
                            $roomUse = trim((string)($req['room'] ?? ''));
                            if ($roomUse === '') {
                                $roomUse = $parent['room'] ?? '';
                            }

                            $attOpen = isset($parent['attendance_open']) ? (int)$parent['attendance_open'] : 1;
                            $lateGrace = isset($parent['late_grace_minutes']) ? (int)$parent['late_grace_minutes'] : 5;
                            $classDate = $req['class_date'];

                            $db->prepare("
                                INSERT INTO schedules (
                                    school_year_id, semester, semester_start_date, semester_end_date,
                                    subject_id, faculty_id, year_level, section, room, day_of_week,
                                    time_start, time_end, is_active, attendance_open, late_grace_minutes
                                ) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,1,?,?)
                            ")->execute([
                                $parent['school_year_id'],
                                $parent['semester'],
                                $classDate,
                                $classDate,
                                (int)$parent['subject_id'],
                                (int)$parent['faculty_id'],
                                (int)$parent['year_level'],
                                $parent['section'],
                                $roomUse !== '' ? $roomUse : null,
                                $dowSingle,
                                $req['class_time_start'],
                                $req['class_time_end'],
                                $attOpen,
                                $lateGrace,
                            ]);

                            $newSchedId = (int)$db->lastInsertId();
                            $parentSid = (int)$req['schedule_id_resolved'];

                            try {
                                $copyTeachers = $db->prepare("
                                    INSERT INTO schedule_teachers (schedule_id, faculty_id, is_primary)
                                    SELECT ?, faculty_id, is_primary FROM schedule_teachers WHERE schedule_id=?
                                ");
                                $copyTeachers->execute([$newSchedId, $parentSid]);
                                if ($copyTeachers->rowCount() === 0) {
                                    $db->prepare("INSERT IGNORE INTO schedule_teachers (schedule_id, faculty_id, is_primary) VALUES (?,?,1)")
                                       ->execute([$newSchedId, (int)$parent['faculty_id']]);
                                }
                            } catch (Exception $e) {
                                $db->prepare("INSERT IGNORE INTO schedule_teachers (schedule_id, faculty_id, is_primary) VALUES (?,?,1)")
                                   ->execute([$newSchedId, (int)$parent['faculty_id']]);
                            }

                            $db->prepare("
                                INSERT IGNORE INTO enrollments (student_id, schedule_id)
                                SELECT student_id, ? FROM enrollments WHERE schedule_id=?
                            ")->execute([$newSchedId, $parentSid]);
                        }
                    }

                    if ($hasMakeupCreatedScheduleCol && $newSchedId) {
                        $upd = $db->prepare("
                            UPDATE make_up_class_requests
                            SET status=?, approved_by=?, approved_at=NOW(), admin_note=?, created_schedule_id=?
                            WHERE id=? AND status='pending'
                        ");
                        $upd->execute([
                            $status,
                            $_SESSION['user_id'],
                            $note !== '' ? $note : null,
                            $newSchedId,
                            $id,
                        ]);
                    } else {
                        $upd = $db->prepare("
                            UPDATE make_up_class_requests
                            SET status=?, approved_by=?, approved_at=NOW(), admin_note=?
                            WHERE id=? AND status='pending'
                        ");
                        $upd->execute([
                            $status,
                            $_SESSION['user_id'],
                            $note !== '' ? $note : null,
                            $id,
                        ]);
                    }

                    if ($upd->rowCount() === 0) {
                        throw new Exception('Could not update request.');
                    }

                    // --- MIGRATION LOGIC: Transfer floating students to official attendance ---
                    if ($action === 'approve' && !empty($req['floating_log_id'])) {
                        // Use the newly created schedule ID for the makeup class, or fallback to the original
                        $targetScheduleId = $newSchedId ? $newSchedId : (int)$req['schedule_id_resolved'];

                        // 1. Copy the students to the official attendance logs
                        $transferStmt = $db->prepare("
                            INSERT INTO attendance_logs 
                            (student_id, schedule_id, rfid_uid, scan_time, scan_date, status, marked_by, device_ip)
                            SELECT 
                                f.student_id, 
                                ?, -- The official schedule ID
                                f.rfid_uid, 
                                f.scan_time, 
                                ?, -- The official class date
                                'present', -- Automatically mark them present for the captured makeup class
                                'rfid', 
                                f.device_ip
                            FROM floating_attendance_logs f
                            WHERE f.faculty_log_id = ?
                            -- Prevent duplicates using explicit table aliases
                            AND f.student_id NOT IN (
                                SELECT a.student_id FROM attendance_logs a 
                                WHERE a.schedule_id = ? AND a.scan_date = ?
                            )
                        ");
                        
                        $transferStmt->execute([
                            $targetScheduleId,
                            $req['class_date'],
                            $req['floating_log_id'],
                            $targetScheduleId,
                            $req['class_date']
                        ]);

                        // 2. Remove the moved students from the holding area
                        $deleteStmt = $db->prepare("DELETE FROM floating_attendance_logs WHERE faculty_log_id = ?");
                        $deleteStmt->execute([$req['floating_log_id']]);
                    }
                    // --- END MIGRATION LOGIC ---

                    $db->commit();
                } catch (Exception $e) {
                    if ($db->inTransaction()) {
                        $db->rollBack();
                    }
                    throw $e;
                }

                $approvedWithoutScheduleSync = ($status === 'approved' && $action === 'approve' && !$newSchedId && !$hasScheduleDateRange);

                try {
                    $db->prepare("
                        INSERT INTO audit_logs (user_id, actor_role, event_type, entity_type, entity_id, after_state, reason)
                        VALUES (?, 'admin', 'makeup_request_review', 'make_up_class_requests', ?, ?, ?)
                    ")->execute([
                        $_SESSION['user_id'],
                        $id,
                        json_encode(['status' => $status, 'admin_note' => $note]),
                        'Admin reviewed make-up class request'
                    ]);
                } catch (Exception $e) {}

                try {
                    $notifStmt = $db->prepare("
                        SELECT u.email, u.phone, CONCAT(f.first_name,' ',f.last_name) AS faculty_name,
                               subj.code AS subject_code, mr.class_date, mr.class_time_start, mr.class_time_end
                        FROM make_up_class_requests mr
                        JOIN users u ON u.id = mr.requested_by
                        JOIN schedules sc ON sc.id = mr.schedule_id
                        JOIN subjects subj ON subj.id = sc.subject_id
                        JOIN faculty f ON f.user_id = u.id
                        WHERE mr.id = ?
                        LIMIT 1
                    ");
                    $notifStmt->execute([$id]);
                    $n = $notifStmt->fetch();
                    if ($n && !empty($n['email'])) {
                        $subject = 'Make-up Class Request ' . ucfirst($status);
                        $message = "Hello " . $n['faculty_name'] . ",\n\n"
                            . "Your make-up class request has been " . strtoupper($status) . ".\n"
                            . "Subject: " . $n['subject_code'] . "\n"
                            . "Date: " . $n['class_date'] . "\n"
                            . "Time: " . date('h:i A', strtotime($n['class_time_start'])) . " - " . date('h:i A', strtotime($n['class_time_end'])) . "\n"
                            . "Admin Note: " . ($note !== '' ? $note : 'None') . "\n\n"
                            . "RFID Attendance System";
                        @mail($n['email'], $subject, $message, "From: " . getSetting('smtp_from_name', 'RFID Attendance') . " <" . getSetting('smtp_username', 'noreply@localhost') . ">\r\n");
                    }
                } catch (Exception $e) {}
                $msg = 'Request ' . $status . '.';
                if ($approvedWithoutScheduleSync) {
                    $msg .= ' Add semester_start_date / semester_end_date to schedules (see migration 2026_04_17_system_revisions.sql) to mirror approved make-ups in Schedule Management.';
                }
            } catch (Exception $e) {
                $err = $e->getMessage();
            }
        }
    }
}

$statusFilter = validateStatus(clean($_GET['status'] ?? 'pending'), ['pending', 'approved', 'rejected', 'all'], 'pending');

// FIX: Filter requests by active school year
$sql = "
    SELECT mr.*, subj.code AS subject_code, subj.name AS subject_name,
           sc.section, sc.year_level,
           CONCAT(f.first_name, ' ', f.last_name) AS primary_faculty_name,
           requester.username AS requester_username,
           approver.username AS approver_username
    FROM make_up_class_requests mr
    JOIN schedules sc ON sc.id = mr.schedule_id
    JOIN subjects subj ON subj.id = sc.subject_id
    JOIN faculty f ON f.id = sc.faculty_id
    LEFT JOIN users requester ON requester.id = mr.requested_by
    LEFT JOIN users approver ON approver.id = mr.approved_by
    WHERE sc.school_year_id = ?
";
$params = [$activeSyId];
if ($statusFilter !== 'all') {
    $sql .= " AND mr.status = ? ";
    $params[] = $statusFilter;
}
$sql .= " ORDER BY CASE WHEN mr.status='pending' THEN 0 ELSE 1 END, mr.created_at DESC LIMIT 200";

$stmt = $db->prepare($sql);
$stmt->execute($params);
$rows = $stmt->fetchAll();

include __DIR__ . '/../includes/header.php';
?>
<?php if ($msg): ?><div class="alert alert-success"><?php echo htmlspecialchars($msg); ?></div><?php endif; ?>
<?php if ($err): ?><div class="alert alert-danger"><?php echo htmlspecialchars($err); ?></div><?php endif; ?>

<div class="section-header">
  <h2>🗓 Make-up Class Requests</h2>
  <form method="GET" class="flex gap-2">
    <select name="status" class="form-control" onchange="this.form.submit()">
      <option value="pending" <?php echo $statusFilter === 'pending' ? 'selected' : ''; ?>>Pending</option>
      <option value="approved" <?php echo $statusFilter === 'approved' ? 'selected' : ''; ?>>Approved</option>
      <option value="rejected" <?php echo $statusFilter === 'rejected' ? 'selected' : ''; ?>>Rejected</option>
      <option value="all" <?php echo $statusFilter === 'all' ? 'selected' : ''; ?>>All</option>
    </select>
  </form>
</div>

<div class="card">
  <div class="table-wrap">
    <table>
      <thead>
        <tr><th>Subject</th><th>Faculty</th><th>Date</th><th>Time</th><th>Room</th><th>Reason</th><th>Status</th><th>Action</th></tr>
      </thead>
      <tbody>
        <?php if ($rows): foreach ($rows as $r): ?>
        <tr>
          <td>
            <div style="color:#93c5fd;font-weight:600;"><?php echo htmlspecialchars($r['subject_code']); ?></div>
            <div class="text-muted" style="font-size:11px;">Yr <?php echo (int)$r['year_level']; ?> - <?php echo htmlspecialchars($r['section']); ?></div>
          </td>
          <td>
            <div class="fw-bold text-white"><?php echo htmlspecialchars($r['primary_faculty_name']); ?></div>
            <div class="text-muted" style="font-size:11px;">Requested by <?php echo htmlspecialchars($r['requester_username'] ?? 'unknown'); ?></div>
          </td>
          <td class="mono"><?php echo htmlspecialchars($r['class_date']); ?></td>
          <td class="mono"><?php echo date('h:i A', strtotime($r['class_time_start'])); ?> - <?php echo date('h:i A', strtotime($r['class_time_end'])); ?></td>
          <td><?php echo htmlspecialchars($r['room'] ?? '-'); ?></td>
          <td><?php echo htmlspecialchars($r['reason'] ?? '-'); ?></td>
          <td><span class="badge badge-<?php echo $r['status'] === 'approved' ? 'present' : ($r['status'] === 'rejected' ? 'absent' : 'late'); ?>"><?php echo ucfirst($r['status']); ?></span></td>
          <td>
            <?php if ($r['status'] === 'pending'): ?>
            <form method="POST" style="display:flex;flex-direction:column;gap:6px;min-width:180px;">
              <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars(csrfToken()); ?>">
              <input type="hidden" name="id" value="<?php echo (int)$r['id']; ?>">
              <input type="text" name="admin_note" class="form-control" placeholder="Optional note">
              <div class="flex gap-2">
                <button type="submit" name="action" value="approve" class="btn btn-primary btn-sm">Approve</button>
                <button type="submit" name="action" value="reject" class="btn btn-danger btn-sm">Reject</button>
              </div>
            </form>
            <?php else: ?>
            <div class="text-muted" style="font-size:11px;">
              <?php echo htmlspecialchars($r['admin_note'] ?? '-'); ?><br>
              <?php if (!empty($r['approver_username'])): ?>
                by <?php echo htmlspecialchars($r['approver_username']); ?>
              <?php endif; ?>
            </div>
            <?php endif; ?>
          </td>
        </tr>
        <?php endforeach; else: ?>
        <tr><td colspan="8"><div class="empty-state"><div class="empty-icon">📭</div><p>No requests found.</p></div></td></tr>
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