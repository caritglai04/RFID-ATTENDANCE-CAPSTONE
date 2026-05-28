<?php
error_reporting(0);
ini_set('display_errors', 0);

define('DB_HOST',    'localhost');
define('DB_NAME',    'attendancev2');
define('DB_USER',    'root');
define('DB_PASS',    '');
define('DB_CHARSET', 'utf8mb4');

define('APP_NAME', 'RFID Attendance System');

// Logic for dynamic URL
$protocol = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? "https://" : "http://";
$host = $_SERVER['HTTP_HOST']; 

// Now define the APP_URL using those variables
define('APP_URL', $protocol . $host . '/rfid_v2/web');

define('APP_VERSION', '2.0.0');
define('TIMEZONE', 'Asia/Manila');

define('BCRYPT_COST', 10);

date_default_timezone_set(TIMEZONE);

if (session_status() === PHP_SESSION_NONE) {
    ini_set('session.cookie_httponly', 1);
    session_start();
}

function getDB(): PDO {
    static $pdo = null;
    if ($pdo === null) {
        $dsn = "mysql:host=".DB_HOST.";dbname=".DB_NAME.";charset=".DB_CHARSET;
        try {
            $pdo = new PDO($dsn, DB_USER, DB_PASS, [
                PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES   => false,
            ]);
        } catch (PDOException $e) {
            http_response_code(500);
            die(json_encode(['error' => 'DB connection failed']));
        }
    }
    return $pdo;
}

function getActiveSchoolYearId(): int {
    static $syId = null;
    if ($syId !== null) return $syId;
    try {
        $db = getDB();
        $syId = (int)$db->query("SELECT id FROM school_years WHERE is_active=1 LIMIT 1")->fetchColumn();
    } catch (Exception $e) { 
        $syId = 0; 
    }
    return $syId;
}

function getSetting(string $key, string $default = ''): string {
    try {
        $db   = getDB();
        $stmt = $db->prepare("SELECT value FROM settings WHERE setting_key=?");
        $stmt->execute([$key]);
        $row  = $stmt->fetch();
        return $row ? (string)$row['value'] : $default;
    } catch (Exception $e) { return $default; }
}

function isLoggedIn(): bool {
    return isset($_SESSION['user_id'], $_SESSION['role']);
}

function requireLogin(string $role = ''): void {
    if (!isLoggedIn()) {
        header('Location: '.APP_URL.'/login.php'); exit;
    }
    if ($role && $_SESSION['role'] !== $role && $_SESSION['role'] !== 'admin') {
        header('Location: '.APP_URL.'/unauthorized.php'); exit;
    }
}

function jsonResponse(array $data, int $code = 200): void {
    http_response_code($code);
    header('Content-Type: application/json');
    echo json_encode($data);
    exit;
}

function clean(string $input): string {
    return htmlspecialchars(strip_tags(trim($input)), ENT_QUOTES, 'UTF-8');
}

function csrfToken(): string {
    if (empty($_SESSION['csrf_token']) || !is_string($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

function verifyCsrfToken(?string $token): bool {
    if (!isset($_SESSION['csrf_token']) || !is_string($_SESSION['csrf_token'])) {
        return false;
    }
    if (!is_string($token) || $token === '') {
        return false;
    }
    return hash_equals($_SESSION['csrf_token'], $token);
}

function validateStatus(string $status, array $allowed, string $default = ''): string {
    return in_array($status, $allowed, true) ? $status : $default;
}

function validateDate(string $date): bool {
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
        return false;
    }
    $dt = DateTime::createFromFormat('Y-m-d', $date);
    return $dt && $dt->format('Y-m-d') === $date;
}

function hasScheduleDateRangeColumns(): bool {
    static $hasColumns = null;
    if ($hasColumns !== null) return $hasColumns;
    try {
        $db = getDB();
        $c1 = $db->query("SHOW COLUMNS FROM schedules LIKE 'semester_start_date'")->fetch();
        $c2 = $db->query("SHOW COLUMNS FROM schedules LIKE 'semester_end_date'")->fetch();
        $hasColumns = (bool)$c1 && (bool)$c2;
    } catch (Exception $e) { $hasColumns = false; }
    return $hasColumns;
}

function hasMakeupRequestsTable(): bool {
    static $hasTable = null;
    if ($hasTable !== null) return $hasTable;
    try {
        $db = getDB();
        $hasTable = (bool)$db->query("SHOW TABLES LIKE 'make_up_class_requests'")->fetch();
    } catch (Exception $e) { $hasTable = false; }
    return $hasTable;
}

function hasMakeupCreatedScheduleColumn(): bool {
    static $hasCol = null;
    if ($hasCol !== null) return $hasCol;
    if (!hasMakeupRequestsTable()) return false;
    try {
        $db = getDB();
        $hasCol = (bool)$db->query("SHOW COLUMNS FROM make_up_class_requests LIKE 'created_schedule_id'")->fetch();
    } catch (Exception $e) { $hasCol = false; }
    return $hasCol;
}

function hasFacultyAttendanceLogsTable(): bool {
    static $hasTable = null;
    if ($hasTable !== null) return $hasTable;
    try {
        $db = getDB();
        $hasTable = (bool)$db->query("SHOW TABLES LIKE 'faculty_attendance_logs'")->fetch();
    } catch (Exception $e) { $hasTable = false; }
    return $hasTable;
}

function hasRoomsTable(): bool {
    static $has = null;
    if ($has !== null) return $has;
    try {
        $db = getDB();
        $has = (bool)$db->query("SHOW TABLES LIKE 'rooms'")->fetch();
    } catch (Exception $e) { $has = false; }
    return $has;
}

function hasSectionsTable(): bool {
    static $has = null;
    if ($has !== null) return $has;
    try {
        $db = getDB();
        $has = (bool)$db->query("SHOW TABLES LIKE 'sections'")->fetch();
    } catch (Exception $e) { $has = false; }
    return $has;
}

function hasUserPhotoColumn(): bool {
    static $has = null;
    if ($has !== null) return $has;
    try {
        $db = getDB();
        $has = (bool)$db->query("SHOW COLUMNS FROM users LIKE 'photo_path'")->fetch();
    } catch (Exception $e) { $has = false; }
    return $has;
}

function normalizeNameToken(string $s): string {
    $s = strtolower(trim($s));
    $s = preg_replace('/[^a-z0-9]+/i', '', $s) ?: '';
    return $s;
}

function generateSpccEmail(string $lastName, string $firstName, string $domain = 'spcc.edu.ph'): string {
    $ln = normalizeNameToken($lastName);
    $fn = normalizeNameToken($firstName);
    $ln = $ln !== '' ? $ln : 'user';
    $fn = $fn !== '' ? $fn : 'user';
    return $ln . '_' . $fn . '@' . $domain;
}

function ensureUniqueEmail(string $baseEmail): string {
    $db = getDB();
    $baseEmail = strtolower(trim($baseEmail));
    if ($baseEmail === '') return $baseEmail;
    $email = $baseEmail;
    $i = 2;
    while (true) {
        $stmt = $db->prepare("SELECT id FROM users WHERE LOWER(email)=LOWER(?) LIMIT 1");
        $stmt->execute([$email]);
        if (!$stmt->fetch()) return $email;
        $at = strpos($baseEmail, '@');
        if ($at === false) {
            $email = $baseEmail . '_' . $i;
        } else {
            $local = substr($baseEmail, 0, $at);
            $dom = substr($baseEmail, $at + 1);
            $email = $local . '_' . $i . '@' . $dom;
        }
        $i++;
        if ($i > 99) return $email;
    }
}

// ── Enrollment helpers ────────────────────────────────────────

function getStudentSchedules(int $studentId): array {
    $db = getDB();
    $activeSyId = getActiveSchoolYearId();
    $dateFilter = hasScheduleDateRangeColumns()
        ? " AND (sc.semester_start_date IS NULL OR sc.semester_start_date <= CURDATE())
            AND (sc.semester_end_date   IS NULL OR sc.semester_end_date   >= CURDATE())"
        : "";
        
    $stmt = $db->prepare("SELECT student_type, year_level, section FROM student_academic_records WHERE student_id=? AND school_year_id=?");
    $stmt->execute([$studentId, $activeSyId]);
    $student = $stmt->fetch();
    if (!$student) return [];

    if ($student['student_type'] === 'regular') {
        $stmt2 = $db->prepare("
            SELECT DISTINCT sc.*, subj.name AS subject_name, subj.code AS subject_code
            FROM schedules sc
            JOIN subjects subj ON sc.subject_id = subj.id
            WHERE sc.is_active = 1 AND sc.school_year_id = ?
              AND (
                    (sc.year_level = ? AND LOWER(TRIM(sc.section)) = LOWER(TRIM(?)))
                    OR EXISTS (SELECT 1 FROM enrollments e WHERE e.student_id=? AND e.schedule_id=sc.id)
                    OR EXISTS (
                        SELECT 1
                        FROM enrollments e2
                        JOIN schedules sc2 ON sc2.id = e2.schedule_id
                        WHERE e2.student_id=? AND sc2.subject_id=sc.subject_id
                    )
              )
              {$dateFilter}
        ");
        $stmt2->execute([$activeSyId, $student['year_level'], $student['section'], $studentId, $studentId]);
    } else {
        $stmt2 = $db->prepare("
            SELECT DISTINCT sc.*, subj.name AS subject_name, subj.code AS subject_code
            FROM schedules sc
            JOIN subjects subj ON sc.subject_id = subj.id
            WHERE sc.is_active = 1 AND sc.school_year_id = ?
              AND EXISTS (
                  SELECT 1 FROM enrollments e 
                  JOIN schedules sc2 ON e.schedule_id = sc2.id 
                  WHERE e.student_id = ? AND sc2.subject_id = sc.subject_id
              )
              {$dateFilter}
        ");
        $stmt2->execute([$activeSyId, $studentId]);
    }
    return $stmt2->fetchAll();
}

function getCurrentSchedule(int $studentId, string $scanDate = '', string $scanTime = '', string $deviceId = ''): ?array {
    $db      = getDB();
    $activeSyId = getActiveSchoolYearId();
    $scanDate = $scanDate !== '' ? $scanDate : date('Y-m-d');
    $timeNow = $scanTime !== '' ? $scanTime : date('H:i:s');
    $today   = date('D', strtotime($scanDate));
    $deviceId = strtoupper(trim($deviceId));
    
    $stmt = $db->prepare("SELECT student_type, year_level, section FROM student_academic_records WHERE student_id=? AND school_year_id=?");
    $stmt->execute([$studentId, $activeSyId]);
    $student = $stmt->fetch();
    if (!$student) return null;

    if ($student['student_type'] === 'regular') {
        $params = [];
        $params[] = $activeSyId;
        $params[] = $student['year_level'];
        $params[] = $student['section'];
        $params[] = $studentId;
        $params[] = $studentId;
        $params[] = $today;
        $params[] = $timeNow; // BETWEEN parameter

        $roomFilterSql = "";
        if ($deviceId !== '') {
            $roomFilterSql = " AND (TRIM(COALESCE(sc.room,'')) = '' OR LOWER(TRIM(sc.room)) = LOWER(TRIM(?))) ";
            $params[] = $deviceId;
        }

        $dateFilter = "";
        if (hasScheduleDateRangeColumns()) {
            $dateFilter = " AND (sc.semester_start_date IS NULL OR sc.semester_start_date <= ?)
                            AND (sc.semester_end_date   IS NULL OR sc.semester_end_date   >= ?) ";
            $params[] = $scanDate;
            $params[] = $scanDate;
        }

        $makeupSlotDateGuard = "";
        if (hasMakeupCreatedScheduleColumn()) {
            $makeupSlotDateGuard = "
              AND NOT EXISTS (
                SELECT 1 FROM make_up_class_requests mr_slot
                WHERE mr_slot.created_schedule_id = sc.id
                  AND mr_slot.class_date <> ?
              )
            ";
            $params[] = $scanDate;
        }

        $params[] = $timeNow; // For ORDER BY

        $stmt2 = $db->prepare("
            SELECT sc.*, subj.name AS subject_name, subj.code AS subject_code,
                   f.first_name AS f_first, f.last_name AS f_last, f.id AS faculty_id
            FROM schedules sc
            JOIN subjects subj ON sc.subject_id = subj.id
            JOIN faculty  f    ON sc.faculty_id  = f.id
            WHERE sc.is_active = 1 AND sc.school_year_id = ?
              AND (
                    (sc.year_level = ? AND LOWER(TRIM(sc.section)) = LOWER(TRIM(?)))
                    OR EXISTS (SELECT 1 FROM enrollments e WHERE e.student_id=? AND e.schedule_id=sc.id)
                    OR EXISTS (
                        SELECT 1
                        FROM enrollments e2
                        JOIN schedules sc2 ON sc2.id = e2.schedule_id
                        WHERE e2.student_id=? AND sc2.subject_id=sc.subject_id
                    )
              )
              AND FIND_IN_SET(?, sc.day_of_week) > 0
              AND ? BETWEEN SUBTIME(sc.time_start, '00:15:00') AND sc.time_end
              {$roomFilterSql}
              {$dateFilter}
              {$makeupSlotDateGuard}
            ORDER BY ABS(TIME_TO_SEC(sc.time_start) - TIME_TO_SEC(?)) ASC
            LIMIT 1
        ");
        $stmt2->execute($params);
    } else {
        $params = [];
        $params[] = $activeSyId;
        $params[] = $studentId;
        $params[] = $today;
        $params[] = $timeNow; // BETWEEN parameter

        $roomFilterSql = "";
        if ($deviceId !== '') {
            $roomFilterSql = " AND (TRIM(COALESCE(sc.room,'')) = '' OR LOWER(TRIM(sc.room)) = LOWER(TRIM(?))) ";
            $params[] = $deviceId;
        }

        $dateFilter = "";
        if (hasScheduleDateRangeColumns()) {
            $dateFilter = " AND (sc.semester_start_date IS NULL OR sc.semester_start_date <= ?)
                            AND (sc.semester_end_date   IS NULL OR sc.semester_end_date   >= ?) ";
            $params[] = $scanDate;
            $params[] = $scanDate;
        }

        $makeupSlotDateGuard = "";
        if (hasMakeupCreatedScheduleColumn()) {
            $makeupSlotDateGuard = "
              AND NOT EXISTS (
                SELECT 1 FROM make_up_class_requests mr_slot
                WHERE mr_slot.created_schedule_id = sc.id
                  AND mr_slot.class_date <> ?
              )
            ";
            $params[] = $scanDate;
        }

        $params[] = $timeNow; // For ORDER BY

        $stmt2 = $db->prepare("
            SELECT sc.*, subj.name AS subject_name, subj.code AS subject_code,
                   f.first_name AS f_first, f.last_name AS f_last, f.id AS faculty_id
            FROM schedules sc
            JOIN subjects subj ON sc.subject_id = subj.id
            JOIN faculty  f    ON sc.faculty_id  = f.id
            WHERE sc.is_active = 1 AND sc.school_year_id = ?
              AND EXISTS (
                  SELECT 1 FROM enrollments e
                  JOIN schedules sc2 ON e.schedule_id = sc2.id
                  WHERE e.student_id = ? AND sc2.subject_id = sc.subject_id
              )
              AND FIND_IN_SET(?, sc.day_of_week) > 0
              AND ? BETWEEN SUBTIME(sc.time_start, '00:15:00') AND sc.time_end
              {$roomFilterSql}
              {$dateFilter}
              {$makeupSlotDateGuard}
            ORDER BY ABS(TIME_TO_SEC(sc.time_start) - TIME_TO_SEC(?)) ASC
            LIMIT 1
        ");
        $stmt2->execute($params);
    }
    
    $schedule = $stmt2->fetch();
    if ($schedule) {
        return $schedule;
    }

    // LEGACY MAKEUP FALLBACK
    if (hasMakeupRequestsTable() && !hasMakeupCreatedScheduleColumn()) {
        $mkParams = [];
        $mkParams[] = $scanDate;
        $mkParams[] = $timeNow; // BETWEEN parameter
        $mkParams[] = $activeSyId;

        if ($student['student_type'] === 'regular') {
            $mkParams[] = $student['year_level'];
            $mkParams[] = $student['section'];
            $mkParams[] = $studentId;
            $mkParams[] = $studentId;
        } else {
            $mkParams[] = $studentId;
        }

        $roomFilterSqlMk = "";
        if ($deviceId !== '') {
            $roomFilterSqlMk = " AND (TRIM(COALESCE(sc.room,'')) = '' OR LOWER(TRIM(sc.room)) = LOWER(TRIM(?))) ";
            $mkParams[] = $deviceId;
        }

        $mkParams[] = $timeNow; // For ORDER BY

        $makeupSql = "
            SELECT sc.*, subj.name AS subject_name, subj.code AS subject_code,
                   f.first_name AS f_first, f.last_name AS f_last, f.id AS faculty_id,
                   mr.class_date, mr.class_time_start, mr.class_time_end
            FROM make_up_class_requests mr
            JOIN schedules sc ON sc.id = mr.schedule_id
            JOIN subjects subj ON sc.subject_id = subj.id
            JOIN faculty f ON sc.faculty_id = f.id
            WHERE mr.status='approved'
              AND mr.class_date = ?
              AND ? BETWEEN SUBTIME(mr.class_time_start, '00:15:00') AND mr.class_time_end
              AND sc.is_active = 1 AND sc.school_year_id = ?
        ";

        if ($student['student_type'] === 'regular') {
            $makeupSql .= "
              AND (
                    (sc.year_level = ? AND LOWER(TRIM(sc.section)) = LOWER(TRIM(?)))
                    OR EXISTS (SELECT 1 FROM enrollments e WHERE e.student_id=? AND e.schedule_id=sc.id)
                    OR EXISTS (
                        SELECT 1
                        FROM enrollments e2
                        JOIN schedules sc2 ON sc2.id = e2.schedule_id
                        WHERE e2.student_id=? AND sc2.subject_id=sc.subject_id
                    )
              )
            ";
        } else {
            $makeupSql .= "
              AND EXISTS (
                  SELECT 1 FROM enrollments e
                  JOIN schedules sc2 ON e.schedule_id = sc2.id
                  WHERE e.student_id = ? AND sc2.subject_id = sc.subject_id
              )
            ";
        }
        
        $makeupSql .= " {$roomFilterSqlMk} ORDER BY ABS(TIME_TO_SEC(mr.class_time_start) - TIME_TO_SEC(?)) ASC LIMIT 1";

        $mk = $db->prepare($makeupSql);
        $mk->execute($mkParams);
        $makeupSchedule = $mk->fetch();
        if ($makeupSchedule) {
            return $makeupSchedule;
        }
    }

    return null;
}

function determineStatus(int $scheduleId, string $scanTime = ''): string {
    $db   = getDB();
    $stmt = $db->prepare("SELECT time_start, time_end, attendance_open, late_grace_minutes FROM schedules WHERE id=?");
    $stmt->execute([$scheduleId]);
    $sch  = $stmt->fetch();
    if (!$sch) return 'present';

    if (isset($sch['attendance_open']) && (int)$sch['attendance_open'] !== 1) {
        return 'absent';
    }

    $scanTime  = $scanTime ?: date('H:i:s');
    $scanTs    = strtotime($scanTime);
    $startTs   = strtotime($sch['time_start']);
    $isMorningClass = ((int)date('H', $startTs)) < 12;

    if ($isMorningClass) {
        $morningLateMinutes   = max(0, (int)getSetting('morning_late_grace_minutes', '15'));
        $morningAbsentMinutes = max($morningLateMinutes, (int)getSetting('morning_absent_after_minutes', '45'));
        $lateTs   = $startTs + ($morningLateMinutes * 60);
        $absentTs = $startTs + ($morningAbsentMinutes * 60);

        if ($scanTs > $absentTs) {
            return 'absent';
        }
        return ($scanTs > $lateTs) ? 'late' : 'present';
    }

    $graceMinutes = isset($sch['late_grace_minutes']) ? max(0, (int)$sch['late_grace_minutes']) : 5;
    $lateTs = $startTs + ($graceMinutes * 60);
    return ($scanTs > $lateTs) ? 'late' : 'present';
}

function getCurrentFacultySchedule(int $facultyId, string $scanDate = '', string $scanTime = '', string $deviceId = ''): ?array {
    $db = getDB();
    $activeSyId = getActiveSchoolYearId();
    $scanDate = $scanDate !== '' ? $scanDate : date('Y-m-d');
    $scanTime = $scanTime !== '' ? $scanTime : date('H:i:s');
    $day = date('D', strtotime($scanDate));
    $deviceId = strtoupper(trim($deviceId));

    $params = [];
    $params[] = $facultyId;
    $params[] = $activeSyId;
    $params[] = $day;
    $params[] = $scanTime; // BETWEEN parameter

    $roomFilterSql = "";
    if ($deviceId !== '') {
        $roomFilterSql = " AND (TRIM(COALESCE(sc.room,'')) = '' OR LOWER(TRIM(sc.room)) = LOWER(TRIM(?))) ";
        $params[] = $deviceId;
    }

    $dateFilter = "";
    if (hasScheduleDateRangeColumns()) {
        $dateFilter = " AND (sc.semester_start_date IS NULL OR sc.semester_start_date <= ?)
                        AND (sc.semester_end_date   IS NULL OR sc.semester_end_date   >= ?) ";
        $params[] = $scanDate;
        $params[] = $scanDate;
    }

    $makeupSlotDateGuard = "";
    if (hasMakeupCreatedScheduleColumn()) {
        $makeupSlotDateGuard = "
          AND NOT EXISTS (
            SELECT 1 FROM make_up_class_requests mr_slot
            WHERE mr_slot.created_schedule_id = sc.id
              AND mr_slot.class_date <> ?
          )
        ";
        $params[] = $scanDate;
    }

    $params[] = $scanTime; // For ORDER BY

    $stmt = $db->prepare("
        SELECT sc.*, subj.code AS subject_code, subj.name AS subject_name
        FROM schedule_teachers st
        JOIN schedules sc ON sc.id = st.schedule_id
        JOIN subjects subj ON subj.id = sc.subject_id 
        WHERE st.faculty_id = ?
          AND sc.is_active = 1 AND sc.school_year_id = ?
          AND FIND_IN_SET(?, sc.day_of_week) > 0
          AND ? BETWEEN SUBTIME(sc.time_start, '00:15:00') AND sc.time_end
          {$roomFilterSql}
          {$dateFilter}
          {$makeupSlotDateGuard}
        ORDER BY ABS(TIME_TO_SEC(sc.time_start) - TIME_TO_SEC(?)) ASC
        LIMIT 1
    ");
    $stmt->execute($params);
    $schedule = $stmt->fetch();
    if ($schedule) {
        return $schedule;
    }

    // LEGACY MAKEUP FALLBACK
    if (hasMakeupRequestsTable() && !hasMakeupCreatedScheduleColumn()) {
        $mkParams = [];
        $mkParams[] = $scanDate;
        $mkParams[] = $scanTime; // BETWEEN parameter
        $mkParams[] = $activeSyId;
        $mkParams[] = $facultyId;
        $mkParams[] = $facultyId;

        $roomFilterSqlMk = "";
        if ($deviceId !== '') {
            $roomFilterSqlMk = " AND (TRIM(COALESCE(sc.room,'')) = '' OR LOWER(TRIM(sc.room)) = LOWER(TRIM(?))) ";
            $mkParams[] = $deviceId;
        }

        $mkParams[] = $scanTime; // For ORDER BY

        $mk = $db->prepare("
            SELECT sc.*, subj.code AS subject_code, subj.name AS subject_name
            FROM make_up_class_requests mr
            JOIN schedules sc ON sc.id = mr.schedule_id
            JOIN subjects subj ON subj.id = sc.subject_id 
            LEFT JOIN schedule_substitutions ss
              ON ss.schedule_id = mr.schedule_id
             AND ss.class_date = mr.class_date
             AND ss.status = 'approved'
            WHERE mr.status='approved'
              AND mr.class_date=?
              AND ? BETWEEN SUBTIME(mr.class_time_start, '00:15:00') AND mr.class_time_end
              AND sc.is_active=1 AND sc.school_year_id = ?
              AND (
                    EXISTS (SELECT 1 FROM schedule_teachers st WHERE st.schedule_id=sc.id AND st.faculty_id=?)
                    OR ss.substitute_faculty_id=?
              )
              {$roomFilterSqlMk}
            ORDER BY ABS(TIME_TO_SEC(mr.class_time_start) - TIME_TO_SEC(?)) ASC
            LIMIT 1
        ");
        $mk->execute($mkParams);
        $makeup = $mk->fetch();
        if ($makeup) {
            return $makeup;
        }
    }

    return null;
}

function autoEnrollRegularStudent(int $studentId, int $yearLevel, string $section): void {
    $db = getDB();
    $activeSyId = getActiveSchoolYearId();
    $schedules = $db->prepare("SELECT id FROM schedules WHERE school_year_id=? AND year_level=? AND LOWER(TRIM(section))=LOWER(TRIM(?)) AND is_active=1");
    $schedules->execute([$activeSyId, $yearLevel, $section]);
    foreach ($schedules->fetchAll() as $sc) {
        try {
            $db->prepare("INSERT IGNORE INTO enrollments (student_id, schedule_id) VALUES (?,?)")
               ->execute([$studentId, $sc['id']]);
        } catch (Exception $e) {}
    }
}