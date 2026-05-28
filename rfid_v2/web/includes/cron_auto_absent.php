<?php
// 1. Security Check: Ensure this script is ONLY run by the server background task (CLI) 
// or via a secret key if triggering manually for testing.
if (php_sapi_name() !== 'cli' && (!isset($_GET['key']) || $_GET['key'] !== 'secret_admin_trigger')) {
    die("Unauthorized access.");
}

require_once __DIR__ . '/includes/config.php';

$db = getDB();

// 2. GET ACTIVE SCHOOL YEAR
$syStmt = $db->query("SELECT id FROM school_years WHERE is_active = 1 LIMIT 1");
$activeSyId = (int)$syStmt->fetchColumn();

if (!$activeSyId) {
    die("No active school year found. Cron aborted.\n");
}

$today   = date('Y-m-d');
$dayNow  = date('D');
$timeNow = date('H:i:s');
$marked  = 0;

// 3. Find all schedules for today that have ALREADY ENDED
$finishedScheds = $db->query("
    SELECT sc.*, subj.code AS subject_code
    FROM schedules sc
    JOIN subjects subj ON sc.subject_id = subj.id
    WHERE sc.is_active = 1 
      AND sc.school_year_id = $activeSyId
      AND FIND_IN_SET('$dayNow', sc.day_of_week) > 0
      AND sc.time_end <= '$timeNow'
")->fetchAll();

foreach ($finishedScheds as $sch) {
    $schedId = $sch['id'];
    $yr      = $sch['year_level'];
    $sec     = $sch['section'];

    // 4. Find every student who is SUPPOSED to be in this class
    $allStudents = $db->prepare("
        SELECT DISTINCT s.id 
        FROM students s
        JOIN student_academic_records ar ON s.id = ar.student_id AND ar.school_year_id = ?
        WHERE (
            (ar.student_type = 'regular' AND ar.year_level = ? AND LOWER(TRIM(ar.section)) = LOWER(TRIM(?)))
            OR
            (ar.student_type = 'irregular' AND s.id IN (SELECT student_id FROM enrollments WHERE schedule_id = ?))
        )
    ");
    $allStudents->execute([$activeSyId, $yr, $sec, $schedId]);
    
    foreach ($allStudents->fetchAll() as $s) {
        $studentId = $s['id'];
        
        // 5. Did this student tap their RFID today?
        $check = $db->prepare("SELECT id FROM attendance_logs WHERE student_id = ? AND schedule_id = ? AND scan_date = ?");
        $check->execute([$studentId, $schedId, $today]);
        
        if (!$check->fetch()) {
            // 6. If NO, mark them absent automatically!
            // We set the scan time exactly to the minute the class ended so the logs look clean.
            $absentTime = $today . ' ' . $sch['time_end'];
            
            try {
                $db->prepare("
                    INSERT INTO attendance_logs (student_id, schedule_id, rfid_uid, scan_time, scan_date, status, marked_by, device_ip) 
                    VALUES (?, ?, 'AUTO', ?, ?, 'absent', 'auto', 'cron-system')
                ")->execute([$studentId, $schedId, $absentTime, $today]);
                $marked++;
            } catch (Exception $e) {
                // Ignore silent duplicate errors
            }
        }
    }
}

echo "Auto-absent cron completed successfully. $marked students marked absent for $today.\n";
?>