<?php
// api/live_feed.php — Returns last 15 attendance records as JSON
require_once __DIR__ . '/../includes/config.php';
requireLogin();

$db   = getDB();
$date = date('Y-m-d');

// GET ACTIVE SCHOOL YEAR
$syStmt = $db->query("SELECT id FROM school_years WHERE is_active = 1 LIMIT 1");
$activeSyId = (int)$syStmt->fetchColumn();

$rows = $db->query("
    SELECT al.scan_time, al.status,
           CONCAT(s.first_name,' ',s.last_name) AS student_name,
           ar.section, subj.code AS subject_code
    FROM attendance_logs al
    JOIN students  s    ON al.student_id  = s.id
    LEFT JOIN student_academic_records ar ON s.id = ar.student_id AND ar.school_year_id = $activeSyId
    JOIN schedules sc   ON al.schedule_id = sc.id
    JOIN subjects  subj ON sc.subject_id  = subj.id
    WHERE DATE(al.scan_time) = '$date'
    ORDER BY al.scan_time DESC
    LIMIT 15
")->fetchAll();

$out = array_map(fn($r) => [
    'time'         => date('h:i A', strtotime($r['scan_time'])),
    'student_name' => $r['student_name'],
    'section'      => $r['section'] ?? 'Unassigned',
    'subject_code' => $r['subject_code'],
    'status'       => $r['status'],
], $rows);

header('Content-Type: application/json');
echo json_encode($out);