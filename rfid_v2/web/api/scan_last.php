<?php
error_reporting(0);
ini_set('display_errors', 0);
require_once __DIR__ . '/../includes/config.php';

header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: POST');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    jsonResponse(['status' => 'error', 'message' => 'Method not allowed'], 405);
}

$input = json_decode(file_get_contents('php://input'), true);
if (!$input) {
    jsonResponse(['status' => 'error', 'message' => 'Invalid JSON'], 400);
}

$uid     = strtoupper(trim($input['uid']     ?? ''));
$api_key = trim($input['api_key'] ?? '');
$ip      = $_SERVER['REMOTE_ADDR'] ?? '';

$validKey = getSetting('api_key', 'rfid2024secretkey');
if ($api_key !== $validKey) {
    logScan($uid, 'error', $ip, 'Invalid API key');
    jsonResponse(['status' => 'error', 'message' => 'Unauthorized'], 401);
}

if (empty($uid) || !preg_match('/^[0-9A-F:]+$/', $uid)) {
    jsonResponse(['status' => 'error', 'message' => 'Invalid UID'], 400);
}

$db         = getDB();

// GET ACTIVE SCHOOL YEAR
$syStmt = $db->query("SELECT id FROM school_years WHERE is_active = 1 LIMIT 1");
$activeSyId = (int)$syStmt->fetchColumn();

$now        = date('Y-m-d H:i:s');
$timeNow    = date('H:i:s');
$today      = date('D');
$today_date = date('Y-m-d');

// Look up RFID card
$stmt = $db->prepare("
    SELECT rc.*, s.id AS sid, s.first_name, s.last_name,
           ar.year_level, ar.section, ar.student_type,
           u.email, u.phone, s.parent_email, s.parent_phone
    FROM rfid_cards rc
    JOIN students s ON rc.student_id = s.id
    LEFT JOIN student_academic_records ar ON s.id = ar.student_id AND ar.school_year_id = $activeSyId
    JOIN users u    ON s.user_id     = u.id
    WHERE rc.uid = ? AND rc.is_active = 1
");
$stmt->execute([$uid]);
$card = $stmt->fetch();

if (!$card) {
    logScan($uid, 'not_registered', $ip, 'Card not in database');
    jsonResponse(['status' => 'not_registered', 'message' => 'Card Not Registered']);
}

$studentId = $card['sid'];
$fullName  = $card['first_name'] . ' ' . $card['last_name'];

$schedule = getCurrentSchedule($studentId);

if (!$schedule) {
    logScan($uid, 'no_schedule', $ip, 'No active schedule found');
    jsonResponse([
        'status'  => 'no_schedule',
        'message' => 'No Class Now',
        'name'    => $fullName
    ]);
}

$scheduleId = $schedule['id'];

// Check duplicate
$stmt = $db->prepare("SELECT id FROM attendance_logs WHERE student_id=? AND schedule_id=? AND scan_date=?");
$stmt->execute([$studentId, $scheduleId, $today_date]);
if ($stmt->fetch()) {
    logScan($uid, 'already_logged', $ip, 'Already recorded today');
    jsonResponse([
        'status'  => 'already_logged',
        'message' => 'Already Logged',
        'name'    => $fullName
    ]);
}

$status = determineStatus($scheduleId, $timeNow);

$db->prepare("
    INSERT INTO attendance_logs
    (student_id, schedule_id, rfid_uid, scan_time, scan_date, status, marked_by, device_ip)
    VALUES (?,?,?,?,?,?,'rfid',?)
")->execute([$studentId, $scheduleId, $uid, $now, $today_date, $status, $ip]);
$attendanceId = $db->lastInsertId();

logScan($uid, 'success', $ip, "Recorded: $status");

$statusLabel = ($status === 'late') ? 'Late Arrival' : 'Attendance Saved';
$jsonOutput = json_encode([
    'status'            => 'success',
    'message'           => 'Attendance recorded',
    'name'              => $fullName,
    'attendance_status' => $statusLabel,
    'subject'           => $schedule['subject_name'],
    'subject_code'      => $schedule['subject_code'],
    'time'              => date('h:i A'),
    'attendance_id'     => $attendanceId,
]);

header('Content-Length: ' . strlen($jsonOutput));
header('Connection: close');
echo $jsonOutput;
if (ob_get_level() > 0) ob_end_flush();
flush();

ignore_user_abort(true);  
set_time_limit(60);       

if (file_exists(__DIR__ . '/../includes/notifications.php')) {
    require_once __DIR__ . '/../includes/notifications.php';
    sendAttendanceNotification([
        'student_name' => $fullName,
        'subject'      => $schedule['subject_name'],
        'subject_code' => $schedule['subject_code'],
        'faculty'      => $schedule['f_first'] . ' ' . $schedule['f_last'],
        'time'         => date('h:i A'),
        'status'       => ucfirst($status),
        'email'        => $card['email'],
        'phone'        => $card['phone'],
        'parent_email' => $card['parent_email'],
        'parent_phone' => $card['parent_phone'],
        'student_id'   => $studentId,
    ]);
}
exit;

function logScan(string $uid, string $result, string $ip, string $message = ''): void {
    try {
        $db = getDB();
        $db->prepare("INSERT INTO rfid_scan_logs (uid,result,device_ip,message) VALUES (?,?,?,?)")
           ->execute([$uid, $result, $ip, $message]);
    } catch (Exception $e) {}
}