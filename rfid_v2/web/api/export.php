<?php
// api/export.php — Export attendance data as CSV or basic HTML-table PDF
require_once __DIR__ . '/../includes/config.php';
requireLogin();

$db   = getDB();
$type = clean($_GET['type'] ?? 'attendance');
$date = clean($_GET['date'] ?? date('Y-m-d'));
$fmt  = clean($_GET['format'] ?? 'csv'); // csv or pdf

if ($type === 'attendance') {
    $stmt = $db->prepare("
        SELECT al.scan_time, al.status, al.rfid_uid,
               s.student_id AS student_no,
               CONCAT(s.first_name,' ',s.last_name) AS student_name,
               s.year_level, s.section,
               subj.code AS subject_code, subj.name AS subject_name,
               CONCAT(f.first_name,' ',f.last_name) AS faculty_name
        FROM attendance_logs al
        JOIN students  s    ON al.student_id  = s.id
        JOIN schedules sc   ON al.schedule_id = sc.id
        JOIN subjects  subj ON sc.subject_id  = subj.id
        JOIN faculty   f    ON sc.faculty_id  = f.id
        WHERE DATE(al.scan_time) = ?
        ORDER BY al.scan_time DESC
    ");
    $stmt->execute([$date]);
    $rows = $stmt->fetchAll();

    $headers = ['Scan Time','Status','Student No','Student Name','Year','Section','Subject Code','Subject','Faculty','RFID UID'];
    $filename = "attendance_$date";
    $dataRows = array_map(fn($r) => [
        date('Y-m-d H:i:s', strtotime($r['scan_time'])),
        $r['status'], $r['student_no'], $r['student_name'],
        $r['year_level'], $r['section'], $r['subject_code'],
        $r['subject_name'], $r['faculty_name'], $r['rfid_uid'],
    ], $rows);

} elseif ($type === 'students') {
    $stmt = $db->query("
        SELECT s.student_id, s.first_name, s.last_name, s.middle_name,
               s.year_level, s.section, s.course, u.email, u.phone,
               s.parent_email, s.parent_phone, rc.uid AS rfid_uid
        FROM students s
        JOIN users u ON s.user_id=u.id
        LEFT JOIN rfid_cards rc ON rc.student_id=s.id AND rc.is_active=1
        ORDER BY s.last_name, s.first_name
    ");
    $rows = $stmt->fetchAll();
    $headers  = ['Student ID','First Name','Last Name','Middle Name','Year','Section','Course','Email','Phone','Parent Email','Parent Phone','RFID UID'];
    $filename = "students_" . date('Y-m-d');
    $dataRows = array_map(fn($r) => [
        $r['student_id'],$r['first_name'],$r['last_name'],$r['middle_name'],
        $r['year_level'],$r['section'],$r['course'],$r['email'],$r['phone'],
        $r['parent_email'],$r['parent_phone'],$r['rfid_uid'] ?? '',
    ], $rows);
} else {
    die('Invalid export type.');
}

// ── CSV Output ───────────────────────────────────────────────
header('Content-Type: text/csv; charset=UTF-8');
header("Content-Disposition: attachment; filename=\"$filename.csv\"");
header('Pragma: no-cache');

$out = fopen('php://output', 'w');
fprintf($out, chr(0xEF).chr(0xBB).chr(0xBF)); // UTF-8 BOM for Excel
fputcsv($out, $headers);
foreach ($dataRows as $row) fputcsv($out, $row);
fclose($out);
exit;
