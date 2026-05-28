<?php
require_once __DIR__ . '/../includes/config.php';
requireLogin('admin');

$studentId = (int)($_GET['student_id'] ?? 0);
if (!$studentId) {
    echo json_encode(['error' => 'Invalid student ID']);
    exit;
}

$db = getDB();

// 1. Get Active School Year
$syStmt = $db->query("SELECT id FROM school_years WHERE is_active = 1 LIMIT 1");
$activeSyId = $syStmt->fetchColumn();

// 2. Fetch Student Data (Joined with Academic Records)
$stmt = $db->prepare("
    SELECT s.first_name, s.last_name, 
           ar.year_level, ar.section, ar.student_type
    FROM students s
    LEFT JOIN student_academic_records ar ON s.id = ar.student_id AND ar.school_year_id = ?
    WHERE s.id = ?
");
$stmt->execute([$activeSyId, $studentId]);
$student = $stmt->fetch();

if (!$student) {
    echo json_encode(['error' => 'Student not found or not enrolled in active school year']);
    exit;
}

// 3. Fetch all schedules for this year
$schedStmt = $db->prepare("
    SELECT sc.id, subj.code AS subject_code, subj.name AS subject_name, 
           sc.section, sc.day_of_week, sc.time_start
    FROM schedules sc
    JOIN subjects subj ON sc.subject_id = subj.id
    WHERE sc.school_year_id = ? AND sc.is_active = 1
    ORDER BY subj.name
");
$schedStmt->execute([$activeSyId]);
$schedules = $schedStmt->fetchAll();

// 4. Fetch currently enrolled schedules
$enrolledStmt = $db->prepare("SELECT schedule_id FROM enrollments WHERE student_id = ?");
$enrolledStmt->execute([$studentId]);
$enrolled = $enrolledStmt->fetchAll(PDO::FETCH_COLUMN);

echo json_encode([
    'student' => $student,
    'schedules' => $schedules,
    'enrolled' => $enrolled
]);
?>