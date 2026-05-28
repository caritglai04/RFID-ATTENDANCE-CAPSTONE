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
$emailEnabled = getSetting('faculty_upcoming_notify_email', '1') === '1';
if (!$emailEnabled) {
    echo "Faculty upcoming reminder is disabled.\n";
    exit;
}

$activeSyId = getActiveSchoolYearId();
$hasScheduleTeachers = (bool)$db->query("SHOW TABLES LIKE 'schedule_teachers'")->fetch();
$hasSubstitutions = (bool)$db->query("SHOW TABLES LIKE 'schedule_substitutions'")->fetch();
$hasDateRange = hasScheduleDateRangeColumns();

$today = date('Y-m-d');
$day = date('D');
$windowStart = date('H:i:s', strtotime('+30 minutes'));
$windowEnd = date('H:i:s', strtotime('+60 minutes'));
$bucket = date('YmdHi', strtotime(date('Y-m-d H:00:00')));

$scheduleSql = "
    SELECT sc.id, sc.subject_id, sc.section, sc.year_level, sc.room, sc.time_start, sc.time_end,
           subj.code AS subject_code, subj.name AS subject_name
    FROM schedules sc
    JOIN subjects subj ON subj.id = sc.subject_id
    WHERE sc.is_active = 1 AND sc.school_year_id = ?
      AND FIND_IN_SET(?, sc.day_of_week) > 0
      AND sc.time_start BETWEEN ? AND ?
";
if ($hasDateRange) {
    $scheduleSql .= "
      AND (sc.semester_start_date IS NULL OR sc.semester_start_date <= CURDATE())
      AND (sc.semester_end_date IS NULL OR sc.semester_end_date >= CURDATE())
    ";
}
$scheduleSql .= " ORDER BY sc.time_start ASC";

$scheduleStmt = $db->prepare($scheduleSql);
$scheduleStmt->execute([$activeSyId, $day, $windowStart, $windowEnd]);
$schedules = $scheduleStmt->fetchAll();

$sent = 0;
$skipped = 0;
$failed = 0;

foreach ($schedules as $sc) {
    $scheduleId = (int)$sc['id'];
    $recipientFacultyIds = [];

    if ($hasSubstitutions) {
        $subStmt = $db->prepare("
            SELECT substitute_faculty_id
            FROM schedule_substitutions
            WHERE schedule_id=? AND class_date=? AND status='approved'
            ORDER BY id DESC
            LIMIT 1
        ");
        $subStmt->execute([$scheduleId, $today]);
        $sub = $subStmt->fetch();
        if ($sub && (int)$sub['substitute_faculty_id'] > 0) {
            $recipientFacultyIds[] = (int)$sub['substitute_faculty_id'];
        }
    }

    if (!$recipientFacultyIds) {
        if ($hasScheduleTeachers) {
            $tStmt = $db->prepare("SELECT faculty_id FROM schedule_teachers WHERE schedule_id=?");
            $tStmt->execute([$scheduleId]);
            $recipientFacultyIds = array_map('intval', array_column($tStmt->fetchAll(), 'faculty_id'));
        } else {
            $fStmt = $db->prepare("SELECT faculty_id FROM schedules WHERE id=?");
            $fStmt->execute([$scheduleId]);
            $row = $fStmt->fetch();
            if ($row) {
                $recipientFacultyIds[] = (int)$row['faculty_id'];
            }
        }
    }

    $recipientFacultyIds = array_values(array_unique(array_filter($recipientFacultyIds, fn($v) => $v > 0)));
    if (!$recipientFacultyIds) {
        continue;
    }

    foreach ($recipientFacultyIds as $facultyId) {
        try {
            $ins = $db->prepare("
                INSERT INTO faculty_schedule_reminders (faculty_id, schedule_id, class_date, reminder_bucket)
                VALUES (?, ?, ?, ?)
            ");
            $ins->execute([$facultyId, $scheduleId, $today, $bucket]);
        } catch (Exception $e) {
            $skipped++;
            continue;
        }

        $uStmt = $db->prepare("
            SELECT u.email, u.is_active,
                   f.first_name, f.last_name
            FROM faculty f
            JOIN users u ON u.id = f.user_id
            WHERE f.id=?
            LIMIT 1
        ");
        $uStmt->execute([$facultyId]);
        $faculty = $uStmt->fetch();
        if (!$faculty || (int)$faculty['is_active'] !== 1 || trim((string)$faculty['email']) === '') {
            $failed++;
            continue;
        }

        $facultyName = trim($faculty['first_name'] . ' ' . $faculty['last_name']);
        $subjectLine = 'Upcoming Class Reminder - ' . $sc['subject_code'];
        $body = "Hello {$facultyName},\n\n"
            . "This is a reminder that your class will start soon.\n\n"
            . "Subject: {$sc['subject_name']} ({$sc['subject_code']})\n"
            . "Section: Year {$sc['year_level']} - {$sc['section']}\n"
            . "Room: " . ($sc['room'] !== null && $sc['room'] !== '' ? $sc['room'] : 'TBA') . "\n"
            . "Time: " . date('h:i A', strtotime($sc['time_start'])) . " to " . date('h:i A', strtotime($sc['time_end'])) . "\n"
            . "Date: " . date('F j, Y') . "\n\n"
            . "Please be ready 30-60 minutes before your class schedule.\n\n"
            . "RFID Attendance System";

        $headers = "From: " . getSetting('smtp_from_name', 'RFID Attendance') . " <" . getSetting('smtp_username', 'noreply@localhost') . ">\r\n";
        $ok = @mail((string)$faculty['email'], $subjectLine, $body, $headers);
        if ($ok) {
            $sent++;
            try {
                $db->prepare("INSERT INTO audit_logs (user_id, actor_role, event_type, entity_type, entity_id, after_state, reason) VALUES (0, 'system', 'faculty_upcoming_reminder', 'schedules', ?, ?, 'Automated 30-60 minute reminder')")
                    ->execute([$scheduleId, json_encode([
                        'faculty_id' => $facultyId,
                        'email' => $faculty['email'],
                        'class_date' => $today,
                        'time_start' => $sc['time_start'],
                    ])]);
            } catch (Exception $e) {}
        } else {
            $failed++;
        }
    }
}

echo "Faculty reminders processed.\n";
echo "Sent: {$sent}\n";
echo "Skipped (duplicate bucket): {$skipped}\n";
echo "Failed: {$failed}\n";