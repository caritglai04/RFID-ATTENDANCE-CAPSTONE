<?php
error_reporting(0);
ini_set('display_errors', 0);
require_once __DIR__ . '/../includes/config.php';

header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: POST');
header('Access-Control-Allow-Headers: Content-Type');

set_error_handler(function ($severity, $message, $file, $line) {
    throw new ErrorException($message, 0, $severity, $file, $line);
});
set_exception_handler(function (Throwable $e) {
    error_log('[scan.php] ' . $e->getMessage() . ' @ ' . $e->getFile() . ':' . $e->getLine());
    http_response_code(500);
    echo json_encode([
        'status' => 'error',
        'message' => 'Server error: ' . $e->getMessage()
    ]);
    exit;
});

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    jsonResponse(['status' => 'error', 'message' => 'Method not allowed'], 405);
}

$input = json_decode(file_get_contents('php://input'), true);
if (!$input) {
    jsonResponse(['status' => 'error', 'message' => 'Invalid JSON'], 400);
}

$uid     = strtoupper(trim($input['uid']     ?? ''));
$api_key = trim($input['api_key'] ?? '');
$scannedAt = $input['scanned_at'] ?? null;
$deviceId = trim($input['device_id'] ?? '');
$ip      = $_SERVER['REMOTE_ADDR'] ?? '';

$validKey = getSetting('api_key', 'rfid2024secretkey');
if ($api_key !== $validKey) {
    logScan($uid, 'error', $ip, 'Invalid API key');
    jsonResponse(['status' => 'error', 'message' => 'Unauthorized'], 401);
}

if (empty($uid) || !preg_match('/^[0-9A-F:]+$/', $uid)) {
    jsonResponse(['status' => 'error', 'message' => 'Invalid UID'], 400);
}

$deviceIdNorm = strtoupper(trim($deviceId));
$db = getDB();

// GET ACTIVE SCHOOL YEAR
$syStmt = $db->query("SELECT id FROM school_years WHERE is_active = 1 LIMIT 1");
$activeSyId = (int)$syStmt->fetchColumn();

if ($deviceIdNorm !== '') {
    try {
        $hasRoomAssignments = (bool)$db->query("SHOW TABLES LIKE 'room_assignments'")->fetch();
        if ($hasRoomAssignments) {
            $stmt = $db->prepare("
                INSERT INTO room_assignments (device_id, device_ip, room_name, is_active, last_seen)
                VALUES (?, ?, ?, 1, NOW())
                ON DUPLICATE KEY UPDATE
                    device_ip = VALUES(device_ip),
                    room_name = VALUES(room_name),
                    is_active = 1,
                    last_seen = NOW()
            ");
            $stmt->execute([$deviceIdNorm, (string)$ip, $deviceIdNorm]);
        }
    } catch (Exception $e) {}
}

$nowTs = time();
if (is_numeric($scannedAt)) {
    $candidate = (int)$scannedAt;
    if ($candidate >= 1672531200 && $candidate <= ($nowTs + 86400)) {
        $nowTs = $candidate;
    }
}
$now        = date('Y-m-d H:i:s', $nowTs);
$timeNow    = date('H:i:s', $nowTs);
$today_date = date('Y-m-d', $nowTs);

$hasFacultyCardColumn = (bool)$db->query("SHOW COLUMNS FROM rfid_cards LIKE 'faculty_id'")->fetch();
$lookupSql = "
    SELECT rc.id, rc.uid, rc.student_id, " . ($hasFacultyCardColumn ? "rc.faculty_id" : "NULL AS faculty_id") . ", rc.is_active, rc.issued_at,
           s.id AS sid, NULL AS fid, s.first_name, s.last_name,
           ar.year_level, ar.section, ar.student_type,
           u.email, u.phone, s.parent_email, s.parent_phone,
           'student' AS card_owner_type
    FROM rfid_cards rc
    JOIN students s ON rc.student_id = s.id
    LEFT JOIN student_academic_records ar ON s.id = ar.student_id AND ar.school_year_id = $activeSyId
    JOIN users u    ON s.user_id     = u.id
    WHERE rc.uid = ? AND rc.is_active = 1
";
if ($hasFacultyCardColumn) {
    $lookupSql .= "
    UNION ALL
    SELECT rc.id, rc.uid, rc.student_id, rc.faculty_id, rc.is_active, rc.issued_at,
           NULL AS sid, f.id AS fid, f.first_name, f.last_name,
           NULL AS year_level, NULL AS section, NULL AS student_type,
           fu.email, fu.phone, NULL AS parent_email, NULL AS parent_phone,
           'faculty' AS card_owner_type
    FROM rfid_cards rc
    JOIN faculty f ON rc.faculty_id = f.id
    JOIN users fu  ON fu.id = f.user_id
    WHERE rc.uid = ? AND rc.is_active = 1
    ";
}
$lookupSql .= " LIMIT 1";
$stmt = $db->prepare($lookupSql);
$stmt->execute($hasFacultyCardColumn ? [$uid, $uid] : [$uid]);
$card = $stmt->fetch();

if (!$card) {
    logScan($uid, 'not_registered', $ip, 'Card not in database');
    jsonResponse(['status' => 'not_registered', 'message' => 'Card Not Registered']);
}

// =========================================================================
// FACULTY TAP-IN / TAP-OUT STATE MACHINE
// =========================================================================
if (($card['card_owner_type'] ?? 'student') === 'faculty') {
    $facultyId = (int)($card['fid'] ?? 0);
    $facultySchedule = $facultyId > 0 ? getCurrentFacultySchedule($facultyId, $today_date, $timeNow, $deviceIdNorm) : null;
    $scheduleId = $facultySchedule ? (int)$facultySchedule['id'] : null;
    
    if ($facultyId > 0 && hasFacultyAttendanceLogsTable()) {
        try {
            // 1. CHECK FOR OPEN SESSION (Tapped in, but hasn't tapped out yet today)
            $stmt = $db->prepare("SELECT id, scan_time, schedule_id FROM faculty_attendance_logs WHERE faculty_id = ? AND scan_date = ? AND time_out IS NULL ORDER BY scan_time DESC LIMIT 1");
            $stmt->execute([$facultyId, $today_date]);
            $openSession = $stmt->fetch();

            if ($openSession) {
                // ------------------------------------------
                // TAP-OUT LOGIC (Closing the session)
                // ------------------------------------------
                $sessionId = $openSession['id'];
                $timeIn = strtotime($openSession['scan_time']);
                $timeOut = $nowTs;
                $actualMinutes = (int)round(($timeOut - $timeIn) / 60);

                // Analyze departure behavior
                $departureFlag = 'on_time_departure';
                if ($openSession['schedule_id']) {
                    $schStmt = $db->prepare("SELECT time_end FROM schedules WHERE id = ?");
                    $schStmt->execute([$openSession['schedule_id']]);
                    $schData = $schStmt->fetch();
                    
                    if ($schData) {
                        $scheduledEndTs = strtotime($today_date . ' ' . $schData['time_end']);
                        $diffEndMinutes = ($timeOut - $scheduledEndTs) / 60;
                        
                        if ($diffEndMinutes < -15) {
                            $departureFlag = 'early_leave'; // Left > 15 mins early
                        } elseif ($diffEndMinutes > 30) {
                            $departureFlag = 'overtime'; // Stayed > 30 mins after end time
                        }
                    }
                }

                $db->prepare("
                    UPDATE faculty_attendance_logs 
                    SET time_out = ?, actual_minutes = ?, departure_flag = ? 
                    WHERE id = ?
                ")->execute([$now, $actualMinutes, $departureFlag, $sessionId]);

                logScan($uid, 'success', $ip, 'Faculty TAP-OUT recorded');
                jsonResponse([
                    'status' => 'faculty_card',
                    'message' => 'Tap-Out Recorded (' . $actualMinutes . ' mins)',
                    'name' => trim(($card['first_name'] ?? '') . ' ' . ($card['last_name'] ?? '')),
                    'faculty_status' => 'session_ended',
                    'device_id' => $deviceIdNorm !== '' ? $deviceIdNorm : null,
                ]);

            } else {
                // ------------------------------------------
                // EXCLUSIVE LOCK: Check if ANOTHER professor is already inside
                // ------------------------------------------
                $checkOccupied = $db->prepare("
                    SELECT f.first_name, f.last_name 
                    FROM faculty_attendance_logs fal
                    JOIN faculty f ON fal.faculty_id = f.id
                    WHERE fal.time_out IS NULL 
                      AND fal.scan_date = ? 
                      AND (fal.device_ip = ? OR (? != '' AND fal.device_ip IN (SELECT device_ip FROM room_assignments WHERE device_id = ?)))
                      AND fal.faculty_id != ?
                    ORDER BY fal.scan_time DESC LIMIT 1
                ");
                $checkOccupied->execute([$today_date, $ip, $deviceIdNorm, $deviceIdNorm, $facultyId]);
                $occupant = $checkOccupied->fetch();

                if ($occupant) {
                    // The room is locked by another professor! Block the tap-in.
                    $occupantName = substr($occupant['first_name'], 0, 1) . '. ' . $occupant['last_name']; // e.g., "D. Chua"
                    
                    // We log this as an 'error' because 'room_occupied' is not in the DB enum
                    logScan($uid, 'error', $ip, 'Blocked: Room occupied by ' . $occupantName);
                    
                    jsonResponse([
                        'status'  => 'error', 
                        'message' => 'Room Occupied',
                        'name'    => 'By ' . $occupantName, // Shows on the 2nd line of the LCD
                        'device_id' => $deviceIdNorm !== '' ? $deviceIdNorm : null,
                    ]);
                    exit;
                }

                // ------------------------------------------
                // TAP-IN LOGIC (Starting a new session)
                // ------------------------------------------
                $punctualityFlag = 'on_time';
                $scheduledMinutes = null;
                $facultyStatus = $facultySchedule ? 'on_schedule' : 'off_schedule';

                if ($facultySchedule) {
                    $startTs = strtotime($today_date . ' ' . $facultySchedule['time_start']);
                    $endTs = strtotime($today_date . ' ' . $facultySchedule['time_end']);
                    $scheduledMinutes = (int)round(($endTs - $startTs) / 60);
                    
                    $diffStartMinutes = ($nowTs - $startTs) / 60;
                    if ($diffStartMinutes > 15) {
                        $punctualityFlag = 'late'; // Arrived > 15 mins late
                    }
                }

                $db->prepare("
                    INSERT INTO faculty_attendance_logs (faculty_id, schedule_id, rfid_uid, scan_time, scan_date, status, punctuality_flag, scheduled_minutes, device_ip)
                    VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)
                ")->execute([
                    $facultyId,
                    $scheduleId,
                    $uid,
                    $now,
                    $today_date,
                    $facultyStatus,
                    $punctualityFlag,
                    $scheduledMinutes > 0 ? $scheduledMinutes : null,
                    $ip
                ]);

                logScan($uid, 'success', $ip, 'Faculty TAP-IN recorded');
                jsonResponse([
                    'status' => 'faculty_card',
                    'message' => $facultyStatus === 'on_schedule' ? 'Tap-In Recorded (On Schedule)' : 'Tap-In Recorded (Off Schedule)',
                    'name' => trim(($card['first_name'] ?? '') . ' ' . ($card['last_name'] ?? '')),
                    'faculty_status' => $facultyStatus,
                    'subject_code' => $facultySchedule['subject_code'] ?? null,
                    'section' => $facultySchedule['section'] ?? null,
                    'room' => $facultySchedule['room'] ?? null,
                    'device_id' => $deviceIdNorm !== '' ? $deviceIdNorm : null,
                ]);
            }
        } catch (Exception $e) {
            logScan($uid, 'error', $ip, 'Faculty logic error: ' . $e->getMessage());
            jsonResponse([
                'status' => 'error',
                'message' => 'System error processing faculty card.'
            ], 500);
        }
    }
    
    // Fallback if table doesn't exist
    logScan($uid, 'success', $ip, 'Faculty RFID recognized (no log table)');
    jsonResponse([
        'status' => 'faculty_card',
        'message' => 'Faculty card recognized',
        'name' => trim(($card['first_name'] ?? '') . ' ' . ($card['last_name'] ?? '')),
        'faculty_status' => 'off_schedule',
        'device_id' => $deviceIdNorm !== '' ? $deviceIdNorm : null,
    ]);
}
// =========================================================================

// =========================================================================
// STUDENT SINGLE-TAP LOGIC
// =========================================================================
$studentId = (int)$card['sid'];
$fullName  = $card['first_name'] . ' ' . $card['last_name'];

// Get current schedule for this student
$schedule = getCurrentSchedule($studentId, $today_date, $timeNow, $deviceIdNorm);

if (!$schedule) {
    // WAIT! Before rejecting the student, check if a professor is hosting an ad-hoc/makeup class in this EXACT room right now.
    $floatingSessionStmt = $db->prepare("
        SELECT id, faculty_id 
        FROM faculty_attendance_logs 
        WHERE status = 'off_schedule' 
          AND time_out IS NULL 
          AND scan_date = ? 
          AND (device_ip = ? OR (? != '' AND device_ip IN (SELECT device_ip FROM room_assignments WHERE device_id = ?)))
        ORDER BY scan_time DESC LIMIT 1
    ");
    $floatingSessionStmt->execute([$today_date, $ip, $deviceIdNorm, $deviceIdNorm]);
    $floatingSession = $floatingSessionStmt->fetch();

    if ($floatingSession) {
        // A professor is actively here! Save the student to the temporary floating table.
        $facLogId = (int)$floatingSession['id'];
        
        // Prevent double-tapping into the floating session
        $checkFloat = $db->prepare("SELECT id FROM floating_attendance_logs WHERE student_id=? AND faculty_log_id=?");
        $checkFloat->execute([$studentId, $facLogId]);
        if ($checkFloat->fetch()) {
            logScan($uid, 'already_logged', $ip, 'Already recorded in floating session');
            jsonResponse([
                'status'  => 'already_logged',
                'message' => 'Already Logged',
                'name'    => $fullName
            ]);
        }

        // Insert into the holding area
        $db->prepare("
            INSERT INTO floating_attendance_logs 
            (student_id, faculty_log_id, rfid_uid, scan_time, scan_date, device_ip) 
            VALUES (?, ?, ?, ?, ?, ?)
        ")->execute([$studentId, $facLogId, $uid, $now, $today_date, $ip]);

        logScan($uid, 'success', $ip, 'Added to floating makeup session');
        
        jsonResponse([
            'status'            => 'success',
            'message'           => 'Makeup Class Joined',
            'name'              => $fullName,
            'attendance_status' => 'Pending Approval',
            'subject'           => 'Unassigned Class',
            'subject_code'      => 'MAKEUP',
            'device_id'         => $deviceIdNorm !== '' ? $deviceIdNorm : null,
            'time'              => date('h:i A', $nowTs)
        ]);
    } else {
        // Truly no schedule, and no professor is running a makeup class here
        logScan($uid, 'no_schedule', $ip, 'No active schedule found');
        jsonResponse([
            'status'    => 'no_schedule',
            'message'   => 'No Class Now',
            'name'      => $fullName,
            'device_id' => $deviceIdNorm !== '' ? $deviceIdNorm : null,
        ]);
    }
}

$scheduleId = (int)$schedule['id'];

// Check duplicate
$stmt = $db->prepare("SELECT id FROM attendance_logs WHERE student_id=? AND schedule_id=? AND scan_date=?");
$stmt->execute([$studentId, $scheduleId, $today_date]);
if ($stmt->fetch()) {
    logScan($uid, 'already_logged', $ip, 'Already recorded today');
    jsonResponse([
        'status'       => 'already_logged',
        'message'      => 'Already Logged',
        'name'         => $fullName,
        'subject_code' => $schedule['subject_code'] ?? '',
    ]);
}

// Determine status
$status = determineStatus($scheduleId, $timeNow);

// Record attendance
$db->prepare("
    INSERT INTO attendance_logs
    (student_id, schedule_id, rfid_uid, scan_time, scan_date, status, marked_by, device_ip)
    VALUES (?,?,?,?,?,?,'rfid',?)
")->execute([$studentId, $scheduleId, $uid, $now, $today_date, $status, $ip]);
$attendanceId = (int)$db->lastInsertId();

logScan($uid, 'success', $ip, "Recorded: $status");

// Build JSON response
$statusLabel = ($status === 'late') ? 'Late Arrival' : 'Attendance Saved';
$jsonOutput  = json_encode([
    'status'            => 'success',
    'message'           => 'Attendance recorded',
    'name'              => $fullName,
    'attendance_status' => $statusLabel,
    'subject'           => $schedule['subject_name'],
    'subject_code'      => $schedule['subject_code'],
    'section'           => $schedule['section'] ?? null,
    'professor_name'    => trim(($schedule['f_first'] ?? '') . ' ' . ($schedule['f_last'] ?? '')),
    'room'              => $schedule['room'] ?? null,
    'device_id'         => $deviceIdNorm !== '' ? $deviceIdNorm : null,
    'time'              => date('h:i A', $nowTs),
    'attendance_id'     => $attendanceId,
]);

header('Content-Length: ' . strlen($jsonOutput));
header('Connection: close');
echo $jsonOutput;
if (ob_get_level() > 0) ob_end_flush();
flush();

ignore_user_abort(true);
set_time_limit(60);

$notifData = [
    'student_name' => $fullName,
    'subject'      => $schedule['subject_name'],
    'subject_code' => $schedule['subject_code'],
    'faculty'      => ($schedule['f_first'] ?? '') . ' ' . ($schedule['f_last'] ?? ''),
    'time'         => date('h:i A', $nowTs),
    'status'       => ucfirst($status),
    'email'        => $card['email'],
    'phone'        => $card['phone'],
    'parent_email' => $card['parent_email'],
    'parent_phone' => $card['parent_phone'],
    'student_id'   => $studentId,
];

$emailEnabled = getSetting('email_notify', '1') === '1';
$smsEnabled   = getSetting('sms_notify',   '0') === '1';

if ($emailEnabled || $smsEnabled) {
    if (file_exists(__DIR__ . '/../includes/notifications.php')) {
        require_once __DIR__ . '/../includes/notifications.php';
        sendAttendanceNotification($notifData);
    } else {
        queueNotification($notifData, $emailEnabled, $smsEnabled);
    }
}
exit;

function queueNotification(array $data, bool $emailEnabled, bool $smsEnabled): void {
    try {
        $db   = getDB();
        $body = json_encode($data);
        $subj = 'Attendance - ' . ($data['subject_code'] ?? '');

        if ($emailEnabled && !empty($data['email'])) {
            $db->prepare("INSERT INTO notification_logs (student_id,type,recipient,subject,body,status) VALUES (?,?,?,?,?,'pending')")
               ->execute([(int)$data['student_id'], 'email', $data['email'], $subj, $body]);
        }
        if ($emailEnabled && !empty($data['parent_email'])) {
            $db->prepare("INSERT INTO notification_logs (student_id,type,recipient,subject,body,status) VALUES (?,?,?,?,?,'pending')")
               ->execute([(int)$data['student_id'], 'email', $data['parent_email'], $subj, $body]);
        }
        if ($smsEnabled && !empty($data['phone'])) {
            $db->prepare("INSERT INTO notification_logs (student_id,type,recipient,subject,body,status) VALUES (?,?,?,?,?,'pending')")
               ->execute([(int)$data['student_id'], 'sms', $data['phone'], 'SMS Notification', $body]);
        }
        if ($smsEnabled && !empty($data['parent_phone'])) {
            $db->prepare("INSERT INTO notification_logs (student_id,type,recipient,subject,body,status) VALUES (?,?,?,?,?,'pending')")
               ->execute([(int)$data['student_id'], 'sms', $data['parent_phone'], 'SMS Notification', $body]);
        }
    } catch (Exception $e) {}
}

function logScan(string $uid, string $result, string $ip, string $message = ''): void {
    try {
        $db = getDB();
        $db->prepare("INSERT INTO rfid_scan_logs (uid,result,device_ip,message) VALUES (?,?,?,?)")
           ->execute([$uid, $result, $ip, $message]);
    } catch (Exception $e) {}
}