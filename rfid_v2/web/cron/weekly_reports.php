<?php
require_once __DIR__ . '/../includes/config.php';

// Optional token gate for web-triggered cron
$token = $_GET['token'] ?? ($_SERVER['argv'][1] ?? '');
$expected = (string)getSetting('api_key', '');
if (PHP_SAPI !== 'cli' && ($expected === '' || !hash_equals($expected, (string)$token))) {
    http_response_code(403);
    exit('Forbidden');
}

$db = getDB();
$activeSyId = getActiveSchoolYearId();
$weekStart = date('Y-m-d', strtotime('monday this week'));
$weekEnd = date('Y-m-d', strtotime('sunday this week'));

$rows = $db->prepare("
    SELECT s.student_id, CONCAT(s.first_name,' ',s.last_name) AS student_name, ar.section,
           COUNT(*) AS total_logs,
           SUM(al.status='present') AS present,
           SUM(al.status='late') AS late,
           SUM(al.status='absent') AS absent,
           SUM(al.status='excused') AS excused
    FROM attendance_logs al
    JOIN students s ON s.id = al.student_id
    LEFT JOIN student_academic_records ar ON s.id = ar.student_id AND ar.school_year_id = ?
    WHERE al.scan_date BETWEEN ? AND ?
    GROUP BY al.student_id
    ORDER BY ar.section, s.last_name, s.first_name
");
$rows->execute([$activeSyId, $weekStart, $weekEnd]);
$data = $rows->fetchAll();

$dir = __DIR__ . '/../exports/weekly_reports';
if (!is_dir($dir)) {
    mkdir($dir, 0775, true);
}
$filename = $dir . '/weekly_attendance_' . $weekStart . '_to_' . $weekEnd . '.csv';
$fp = fopen($filename, 'w');
fputcsv($fp, ['Student ID', 'Student Name', 'Section', 'Total Logs', 'Present', 'Late', 'Absent', 'Excused']);
foreach ($data as $r) {
    fputcsv($fp, [
        $r['student_id'], $r['student_name'], $r['section'] ?? 'Unassigned',
        $r['total_logs'], $r['present'], $r['late'], $r['absent'], $r['excused']
    ]);
}
fclose($fp);

echo 'Weekly report generated: ' . $filename . PHP_EOL;