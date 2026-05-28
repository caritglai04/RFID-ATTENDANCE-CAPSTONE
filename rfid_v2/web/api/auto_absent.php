<?php

error_reporting(0);
ini_set('display_errors', 0);
require_once __DIR__ . '/../includes/config.php';

// Allow localhost + valid API key
$ip     = $_SERVER['REMOTE_ADDR'] ?? '';
$apiKey = $_GET['key'] ?? '';
$validKey = getSetting('api_key', 'rfid2024secretkey');

$allowed = in_array($ip, ['127.0.0.1', '::1']) || $apiKey === $validKey;
if (!$allowed) {
    http_response_code(401);
    die(json_encode(['error' => 'Unauthorized']));
}

$db      = getDB();

// GET ACTIVE SCHOOL YEAR
$syStmt = $db->query("SELECT id FROM school_years WHERE is_active = 1 LIMIT 1");
$activeSyId = (int)$syStmt->fetchColumn();

$today   = date('Y-m-d');
$dayNow  = date('D');
$timeNow = date('H:i:s');
$marked  = 0;
$ghostCount = 0;
$log     = [];

// =========================================================================
// 1. FACULTY GHOST SESSION CLEANUP
// =========================================================================
if (hasFacultyAttendanceLogsTable()) {
    try {
        $hasNewCols = (bool)$db->query("SHOW COLUMNS FROM faculty_attendance_logs LIKE 'time_out'")->fetch();
        if ($hasNewCols) {
            $ghosts = $db->prepare("
                SELECT fal.id, fal.scan_time, sc.time_end
                FROM faculty_attendance_logs fal
                LEFT JOIN schedules sc ON fal.schedule_id = sc.id
                WHERE fal.scan_date = ? AND fal.time_out IS NULL
            ");
            $ghosts->execute([$today]);
            
            foreach ($ghosts->fetchAll() as $g) {
                $shouldClose = false;
                $timeoutStr = date('Y-m-d H:i:s');
                
                if (!empty($g['time_end'])) {
                    // If it's a scheduled class, check if the class has officially ended
                    if ($g['time_end'] <= $timeNow) {
                        $shouldClose = true;
                        $timeoutStr = $today . ' ' . $g['time_end']; // Assume they left when class ended
                    }
                } else {
                    // If it's an off-schedule session, auto-close if it's been over 3 hours
                    $inTs = strtotime($g['scan_time']);
                    if ((time() - $inTs) > (3 * 3600)) {
                        $shouldClose = true;
                        $timeoutStr = date('Y-m-d H:i:s', $inTs + (3 * 3600)); // Cap at 3 hours
                    }
                }
                
                if ($shouldClose) {
                    $inTs = strtotime($g['scan_time']);
                    $outTs = strtotime($timeoutStr);
                    $actualMins = max(0, (int)round(($outTs - $inTs) / 60));
                    
                    $db->prepare("
                        UPDATE faculty_attendance_logs 
                        SET time_out = ?, actual_minutes = ?, departure_flag = 'missing_tap_out'
                        WHERE id = ?
                    ")->execute([$timeoutStr, $actualMins, $g['id']]);
                    
                    $ghostCount++;
                    $log[] = "GHOST CLEANUP: Faculty Session ID {$g['id']} auto-closed at " . date('h:i A', $outTs);
                }
            }
        }
    } catch (Exception $e) {
        $log[] = "ERROR (Ghost Cleanup): " . $e->getMessage();
    }
}

// =========================================================================
// 2. STUDENT AUTO-ABSENT FOR FINISHED SCHEDULES
// =========================================================================
$stmt = $db->query("
    SELECT sc.*, subj.name AS subject_name, subj.code AS subject_code
    FROM schedules sc
    JOIN subjects subj ON sc.subject_id = subj.id
    WHERE sc.is_active = 1 AND sc.school_year_id = $activeSyId
      AND FIND_IN_SET('$dayNow', sc.day_of_week) > 0
      AND sc.time_end <= '$timeNow'
");
$finishedSchedules = $stmt->fetchAll();

foreach ($finishedSchedules as $sch) {
    $scheduleId = $sch['id'];

    // Get all enrolled students for this schedule using the new academic records table
    $enrolledStudents = $db->prepare("
        SELECT DISTINCT s.id, s.student_id, s.first_name, s.last_name, ar.student_type
        FROM students s
        JOIN student_academic_records ar ON s.id = ar.student_id AND ar.school_year_id = ?
        WHERE s.is_active = 1
        AND (
            (ar.student_type = 'regular' AND ar.year_level = ? AND LOWER(TRIM(ar.section)) = LOWER(TRIM(?)))
            OR
            (ar.student_type = 'irregular' AND s.id IN (SELECT student_id FROM enrollments WHERE schedule_id = ?))
        )
    ");
    $enrolledStudents->execute([$activeSyId, $sch['year_level'], $sch['section'], $scheduleId]);
    $students = $enrolledStudents->fetchAll();

    foreach ($students as $student) {
        $check = $db->prepare("
            SELECT id FROM attendance_logs
            WHERE student_id=? AND schedule_id=? AND scan_date=?
        ");
        $check->execute([$student['id'], $scheduleId, $today]);

        if ($check->fetch()) continue;

        try {
            $db->prepare("
                INSERT INTO attendance_logs
                (student_id, schedule_id, rfid_uid, scan_time, scan_date, status, marked_by, device_ip)
                VALUES (?, ?, 'AUTO', ?, ?, 'absent', 'auto', 'auto-system')
            ")->execute([
                $student['id'],
                $scheduleId,
                $today . ' ' . $sch['time_end'],
                $today
            ]);
            $marked++;
            $log[] = "ABSENT: {$student['first_name']} {$student['last_name']} — {$sch['subject_code']} ({$sch['section']}) at {$sch['time_end']}";
        } catch (Exception $e) {
            $log[] = "ERROR: {$student['first_name']} {$student['last_name']} — " . $e->getMessage();
        }
    }
}

header('Content-Type: application/json');
echo json_encode([
    'status'                => 'success',
    'date'                  => $today,
    'day'                   => $dayNow,
    'time'                  => date('h:i A'),
    'schedules_processed'   => count($finishedSchedules),
    'marked_absent'         => $marked,
    'ghost_sessions_closed' => $ghostCount,
    'log'                   => $log,
], JSON_PRETTY_PRINT);