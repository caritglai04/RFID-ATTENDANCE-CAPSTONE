<?php
require_once __DIR__ . '/../includes/config.php';
requireLogin('admin');

$db = getDB();
$pageTitle  = 'Schedule Management';
$activePage = 'Schedules';
$hasScheduleDateRange = (bool)$db->query("SHOW COLUMNS FROM schedules LIKE 'semester_start_date'")->fetch()
    && (bool)$db->query("SHOW COLUMNS FROM schedules LIKE 'semester_end_date'")->fetch();

$msg = $err = '';

function timeOverlaps(string $aStart, string $aEnd, string $bStart, string $bEnd): bool {
    $as = strtotime($aStart);
    $ae = strtotime($aEnd);
    $bs = strtotime($bStart);
    $be = strtotime($bEnd);
    return ($as < $be) && ($bs < $ae);
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    if ($action === 'add_room') {
        try {
            if (!verifyCsrfToken($_POST['csrf_token'] ?? null)) {
                throw new Exception('Invalid request token.');
            }
            if (!hasRoomsTable()) {
                throw new Exception('Rooms table missing. Run migration first.');
            }
            $name = trim(clean($_POST['room_name'] ?? ''));
            if ($name === '') {
                throw new Exception('Room name is required.');
            }
            $db->prepare("INSERT IGNORE INTO rooms (name,is_active) VALUES (?,1)")->execute([$name]);
            $msg = 'Room added.';
        } catch (Exception $e) {
            $err = 'Error: ' . $e->getMessage();
        }
    } elseif ($action === 'add_section') {
        try {
            if (!verifyCsrfToken($_POST['csrf_token'] ?? null)) {
                throw new Exception('Invalid request token.');
            }
            if (!hasSectionsTable()) {
                throw new Exception('Sections table missing. Run migration first.');
            }
            $name = trim(clean($_POST['section_name'] ?? ''));
            if ($name === '') {
                throw new Exception('Section name is required.');
            }
            $db->prepare("INSERT IGNORE INTO sections (name,is_active) VALUES (?,1)")->execute([$name]);
            $msg = 'Section added.';
        } catch (Exception $e) {
            $err = 'Error: ' . $e->getMessage();
        }
    }

    if ($action === 'add' || $action === 'edit') {
        $syId      = (int)$_POST['school_year_id'];
        $sem       = clean($_POST['semester']);
        $subjId    = (int)$_POST['subject_id'];
        $facId     = (int)$_POST['faculty_id'];
        $yr        = (int)$_POST['year_level'];
        $sec       = clean($_POST['section']);
        $room      = clean($_POST['room'] ?? '');
        $days      = implode(',', $_POST['days'] ?? []);
        $tStart    = clean($_POST['time_start']);
        $tEnd      = clean($_POST['time_end']);
        $semStart  = clean($_POST['semester_start_date'] ?? '');
        $semEnd    = clean($_POST['semester_end_date'] ?? '');
        $idExclude = ($action === 'edit') ? (int)($_POST['id'] ?? 0) : 0;

        if ($hasScheduleDateRange) {
            if ($semStart !== '' && !validateDate($semStart)) {
                $err = "Invalid semester start date.";
            } elseif ($semEnd !== '' && !validateDate($semEnd)) {
                $err = "Invalid semester end date.";
            } elseif ($semStart !== '' && $semEnd !== '' && strtotime($semStart) > strtotime($semEnd)) {
                $err = "Semester start date must be earlier than or equal to end date.";
            }
        }

        try {
            if ($err !== '') {
                throw new Exception($err);
            }

            $dayList = array_filter(array_map('trim', explode(',', $days)));
            if (strtotime($tEnd) <= strtotime($tStart)) {
                throw new Exception('End time must be after start time.');
            }
            foreach ($dayList as $d) {
                if ($room !== '') {
                    $roomConflict = $db->prepare("
                        SELECT id FROM schedules sc
                        WHERE sc.is_active=1
                          AND (? = 0 OR sc.id <> ?)
                          AND FIND_IN_SET(?, sc.day_of_week) > 0
                          AND (? < sc.time_end AND ? > sc.time_start)
                          AND LOWER(TRIM(COALESCE(sc.room,''))) = LOWER(TRIM(?))
                        LIMIT 1
                    ");
                    $roomConflict->execute([$idExclude, $idExclude, $d, $tStart, $tEnd, $room]);
                    if ($roomConflict->fetch()) {
                        throw new Exception("Schedule overlaps in room \"$room\" on $d.");
                    }
                }

                $facConflict = $db->prepare("
                    SELECT sc.id FROM schedules sc
                    LEFT JOIN schedule_teachers st ON st.schedule_id = sc.id
                    WHERE sc.is_active=1
                      AND (? = 0 OR sc.id <> ?)
                      AND FIND_IN_SET(?, sc.day_of_week) > 0
                      AND (? < sc.time_end AND ? > sc.time_start)
                      AND (sc.faculty_id = ? OR st.faculty_id = ?)
                    LIMIT 1
                ");
                $facConflict->execute([$idExclude, $idExclude, $d, $tStart, $tEnd, $facId, $facId]);
                if ($facConflict->fetch()) {
                    throw new Exception("Faculty has a conflicting schedule on $d.");
                }
            }

            if ($action === 'add') {
                if ($hasScheduleDateRange) {
                    $db->prepare("INSERT INTO schedules (school_year_id,semester,semester_start_date,semester_end_date,subject_id,faculty_id,year_level,section,room,day_of_week,time_start,time_end) VALUES (?,?,?,?,?,?,?,?,?,?,?,?)")
                       ->execute([$syId,$sem,$semStart !== '' ? $semStart : null,$semEnd !== '' ? $semEnd : null,$subjId,$facId,$yr,$sec,$room,$days,$tStart,$tEnd]);
                } else {
                    $db->prepare("INSERT INTO schedules (school_year_id,semester,subject_id,faculty_id,year_level,section,room,day_of_week,time_start,time_end) VALUES (?,?,?,?,?,?,?,?,?,?)")
                       ->execute([$syId,$sem,$subjId,$facId,$yr,$sec,$room,$days,$tStart,$tEnd]);
                }
                $newSchedId = $db->lastInsertId();
                try {
                    $db->prepare("INSERT IGNORE INTO schedule_teachers (schedule_id, faculty_id, is_primary) VALUES (?,?,1)")
                       ->execute([$newSchedId, $facId]);
                } catch (Exception $e) {}
                $regStudents = $db->prepare("
                    SELECT s.id 
                    FROM students s 
                    JOIN student_academic_records ar ON s.id = ar.student_id 
                    WHERE ar.school_year_id=? 
                      AND ar.student_type='regular' 
                      AND ar.year_level=? 
                      AND LOWER(TRIM(ar.section))=LOWER(TRIM(?))
                ");
                $regStudents->execute([$syId, $yr, $sec]);
                foreach ($regStudents->fetchAll() as $rs) {
                    $db->prepare("INSERT IGNORE INTO enrollments (student_id,schedule_id) VALUES (?,?)")
                       ->execute([$rs['id'], $newSchedId]);
                }
                $msg = "Schedule added and students enrolled.";
            } else {
                $id = (int)$_POST['id'];
                if ($hasScheduleDateRange) {
                    $db->prepare("UPDATE schedules SET school_year_id=?,semester=?,semester_start_date=?,semester_end_date=?,subject_id=?,faculty_id=?,year_level=?,section=?,room=?,day_of_week=?,time_start=?,time_end=? WHERE id=?")
                       ->execute([$syId,$sem,$semStart !== '' ? $semStart : null,$semEnd !== '' ? $semEnd : null,$subjId,$facId,$yr,$sec,$room,$days,$tStart,$tEnd,$id]);
                } else {
                    $db->prepare("UPDATE schedules SET school_year_id=?,semester=?,subject_id=?,faculty_id=?,year_level=?,section=?,room=?,day_of_week=?,time_start=?,time_end=? WHERE id=?")
                       ->execute([$syId,$sem,$subjId,$facId,$yr,$sec,$room,$days,$tStart,$tEnd,$id]);
                }
                try {
                    $db->prepare("DELETE FROM schedule_teachers WHERE schedule_id=?")->execute([$id]);
                    $db->prepare("INSERT IGNORE INTO schedule_teachers (schedule_id, faculty_id, is_primary) VALUES (?,?,1)")
                       ->execute([$id, $facId]);
                } catch (Exception $e) {}
                $msg = "Schedule updated.";
            }
        } catch (Exception $e) {
            $err = "Error: " . $e->getMessage();
        }
    } elseif ($action === 'toggle') {
        $id = (int)$_POST['id'];
        $db->prepare("UPDATE schedules SET is_active = NOT is_active WHERE id=?")->execute([$id]);
        $msg = "Schedule status toggled.";
    } elseif ($action === 'delete') {
        $id = (int)$_POST['id'];
        try {
            $db->beginTransaction();
            $db->prepare("DELETE FROM remarks WHERE schedule_id=?")->execute([$id]);
            $db->prepare("DELETE FROM attendance_logs WHERE schedule_id=?")->execute([$id]);
            $db->prepare("DELETE FROM schedules WHERE id=?")->execute([$id]);
            $db->commit();
            $msg = "Schedule deleted successfully.";
        } catch (Exception $e) {
            $db->rollBack();
            $err = "Error deleting schedule: " . $e->getMessage();
        }
    }
}

// Filter parameters (GET)
$f_sy   = trim($_GET['sy']   ?? '');
$f_sem  = trim($_GET['sem']  ?? '');
$f_room = trim($_GET['room'] ?? '');
$f_sec  = trim($_GET['sec']  ?? '');

// Load data
$hasMakeupCreatedLink = (bool)$db->query("SHOW TABLES LIKE 'make_up_class_requests'")->fetch()
    && (bool)$db->query("SHOW COLUMNS FROM make_up_class_requests LIKE 'created_schedule_id'")->fetch();

$schedulesSql = "
    SELECT sc.*, sy.year_label,
           subj.code AS subject_code, subj.name AS subject_name,
           CONCAT(f.first_name,' ',f.last_name) AS faculty_name,
           (SELECT GROUP_CONCAT(CONCAT(ff.first_name,' ',ff.last_name) ORDER BY st.is_primary DESC, ff.last_name SEPARATOR ', ')
            FROM schedule_teachers st
            JOIN faculty ff ON st.faculty_id = ff.id
            WHERE st.schedule_id = sc.id
           ) AS faculty_team,
           (SELECT GROUP_CONCAT(st.faculty_id ORDER BY st.is_primary DESC SEPARATOR ',')
            FROM schedule_teachers st
            WHERE st.schedule_id = sc.id
           ) AS faculty_ids
";
if ($hasMakeupCreatedLink) {
    $schedulesSql .= ", mk.id AS makeup_request_id, mk.class_date AS makeup_class_date ";
}
$schedulesSql .= "
    FROM schedules sc
    JOIN school_years sy   ON sc.school_year_id = sy.id
    JOIN subjects     subj ON sc.subject_id     = subj.id
    JOIN faculty      f    ON sc.faculty_id     = f.id
";
if ($hasMakeupCreatedLink) {
    $schedulesSql .= " LEFT JOIN make_up_class_requests mk ON mk.created_schedule_id = sc.id ";
}

// Build WHERE clause for filters
$whereClauses = [];
$whereParams  = [];
if ($f_sy !== '') {
    $whereClauses[] = "sy.year_label = ?";
    $whereParams[]  = $f_sy;
}
if ($f_sem !== '') {
    $whereClauses[] = "sc.semester = ?";
    $whereParams[]  = $f_sem;
}
if ($f_room !== '') {
    $whereClauses[] = "LOWER(TRIM(sc.room)) = LOWER(TRIM(?))";
    $whereParams[]  = $f_room;
}
if ($f_sec !== '') {
    $whereClauses[] = "LOWER(TRIM(sc.section)) = LOWER(TRIM(?))";
    $whereParams[]  = $f_sec;
}
if (!empty($whereClauses)) {
    $schedulesSql .= " WHERE " . implode(' AND ', $whereClauses);
}
$schedulesSql .= " ORDER BY sy.year_label DESC, sc.year_level, sc.section, sc.time_start";

$stmt = $db->prepare($schedulesSql);
$stmt->execute($whereParams);
$schedules = $stmt->fetchAll();

$schoolYears = $db->query("SELECT * FROM school_years ORDER BY year_label DESC")->fetchAll();
$subjects    = $db->query("SELECT * FROM subjects ORDER BY name")->fetchAll();
$faculties   = $db->query("SELECT f.id, CONCAT(f.first_name,' ',last_name) AS name FROM faculty f ORDER BY f.last_name")->fetchAll();

$rooms = [];
if (hasRoomsTable()) {
    $rooms = $db->query("SELECT name FROM rooms WHERE is_active=1 ORDER BY name")->fetchAll(PDO::FETCH_COLUMN);
}
$sectionsList = [];
if (hasSectionsTable()) {
    $sectionsList = $db->query("SELECT name FROM sections WHERE is_active=1 ORDER BY name")->fetchAll(PDO::FETCH_COLUMN);
}

$sections = !empty($sectionsList)
    ? $sectionsList
    : array_unique(array_column(
          $db->query("SELECT DISTINCT section FROM schedules ORDER BY section")->fetchAll(),
          'section'
      ));

// --- DYNAMIC TIMETABLE CALCULATION ---
$startHour     = 7;   // Default start
$endHour       = 22;  // Default end
$pixelsPerHour = 60;  

if (!empty($schedules)) {
    $minH = 24;
    $maxH = 0;
    foreach ($schedules as $sc) {
        $sh = (int)date('H', strtotime($sc['time_start']));
        $eh = (int)date('H', strtotime($sc['time_end']));
        if ((int)date('i', strtotime($sc['time_end'])) > 0) $eh++;
        if ($sh < $minH) $minH = $sh;
        if ($eh > $maxH) $maxH = $eh;
    }
    if ($minH < $startHour) $startHour = $minH;
    if ($maxH > $endHour) $endHour = $maxH;
    // Safety fallback
    if ($startHour > $endHour) { $startHour = 7; $endHour = 22; }
}

include __DIR__ . '/../includes/header.php';
?>

<?php if ($msg): ?><div class="alert alert-success"><?= $msg ?></div><?php endif; ?>
<?php if ($err): ?><div class="alert alert-danger"><?= htmlspecialchars($err) ?></div><?php endif; ?>

<style>
/* Timetable grid */
.timetable-wrapper {
  display: flex;
  overflow-x: auto;
  border: 1px solid var(--border, rgba(255,255,255,.1));
  border-radius: 8px;
  background: var(--card-bg, #1e2535);
  min-height: 300px;
}
.tt-time-col {
  min-width: 56px;
  width: 56px;
  position: relative;
  border-right: 1px solid var(--border, rgba(255,255,255,.08));
  flex-shrink: 0;
}
.tt-day-col {
  flex: 1;
  min-width: 110px;
  position: relative;
  border-right: 1px solid var(--border, rgba(255,255,255,.06));
}
.tt-day-col:last-child { border-right: none; }
.tt-header {
  height: 40px;
  line-height: 40px;
  text-align: center;
  font-size: 11px;
  font-weight: 700;
  letter-spacing: .5px;
  text-transform: uppercase;
  color: var(--muted, #94a3b8);
  border-bottom: 1px solid var(--border, rgba(255,255,255,.1));
  background: rgba(255,255,255,.03);
  position: sticky;
  top: 0;
  z-index: 3;
}
.tt-time-label {
  position: absolute;
  right: 6px;
  font-size: 9px;
  color: var(--muted, #64748b);
  transform: translateY(-50%);
  line-height: 1;
  white-space: nowrap;
  z-index: 2;
}
.hour-line {
  position: absolute;
  left: 0;
  right: 0;
  height: 1px;
  background: rgba(255,255,255,.05);
  z-index: 1;
}
.tt-slot {
  position: absolute;
  left: 2px;
  right: 2px;
  border-radius: 6px;
  background: linear-gradient(135deg,rgba(59,130,246,.75),rgba(99,102,241,.75));
  border: 1px solid rgba(99,102,241,.5);
  padding: 4px 6px;
  overflow: hidden;
  cursor: default;
  transition: filter .15s;
  z-index: 2;
  display: flex;
  flex-direction: column;
  gap: 1px;
}
.tt-slot:hover { filter: brightness(1.2); z-index: 10; }
.tt-subj {
  font-size: 10px;
  font-weight: 700;
  color: #fff;
  white-space: nowrap;
  overflow: hidden;
  text-overflow: ellipsis;
}
.tt-fac {
  font-size: 9px;
  color: rgba(255,255,255,.75);
  white-space: nowrap;
  overflow: hidden;
  text-overflow: ellipsis;
}
.tt-room-sec {
  font-size: 9px;
  color: var(--accent, #60a5fa);
  white-space: nowrap;
  overflow: hidden;
  text-overflow: ellipsis;
}
.tt-time-label-slot {
  font-size: 8px;
  margin-top: auto;
  color: rgba(255,255,255,.45);
}
.tt-day-col, .tt-time-col {
  height: calc(<?= ($endHour - $startHour + 1) * $pixelsPerHour ?>px + 45px);
}
</style>

<div class="section-header">
  <h2>📅 Schedule Management</h2>
  <button class="btn btn-primary" onclick="openModal('addModal')">+ Add Schedule</button>
</div>

<div class="card" style="margin-bottom:20px;">
  <div class="card-header" style="padding-bottom:0;">
    <span class="card-title">🔍 Filter Schedules</span>
    <?php if ($f_sy || $f_sem || $f_room || $f_sec): ?>
      <a href="schedules.php" class="btn btn-ghost btn-sm">✕ Clear filters</a>
    <?php endif; ?>
  </div>
  <div style="padding:16px;">
    <form method="GET" style="display:flex;gap:12px;align-items:flex-end;flex-wrap:wrap;">
      <div class="form-group" style="margin:0;min-width:140px;">
        <label>School Year</label>
        <select name="sy" class="form-control">
          <option value="">All Years</option>
          <?php foreach ($schoolYears as $sy): ?>
            <option value="<?= htmlspecialchars($sy['year_label']) ?>" <?= $f_sy === $sy['year_label'] ? 'selected' : '' ?>>
              <?= htmlspecialchars($sy['year_label']) ?>
            </option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="form-group" style="margin:0;min-width:120px;">
        <label>Semester</label>
        <select name="sem" class="form-control">
          <option value="">All Semesters</option>
          <option value="1st"    <?= $f_sem === '1st'    ? 'selected' : '' ?>>1st</option>
          <option value="2nd"    <?= $f_sem === '2nd'    ? 'selected' : '' ?>>2nd</option>
          <option value="Summer" <?= $f_sem === 'Summer' ? 'selected' : '' ?>>Summer</option>
        </select>
      </div>
      <div class="form-group" style="margin:0;min-width:140px;">
        <label>Room / Device</label>
        <select name="room" class="form-control">
          <option value="">All Rooms</option>
          <?php foreach ($rooms as $r): ?>
            <option value="<?= htmlspecialchars($r) ?>" <?= $f_room === $r ? 'selected' : '' ?>>
              <?= htmlspecialchars($r) ?>
            </option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="form-group" style="margin:0;min-width:140px;">
        <label>Section</label>
        <select name="sec" class="form-control">
          <option value="">All Sections</option>
          <?php foreach ($sections as $sec): ?>
            <option value="<?= htmlspecialchars($sec) ?>" <?= $f_sec === $sec ? 'selected' : '' ?>>
              <?= htmlspecialchars($sec) ?>
            </option>
          <?php endforeach; ?>
        </select>
      </div>
      <button type="submit" class="btn btn-primary" style="padding:10px 20px;">Filter</button>
    </form>
  </div>
</div>

<div class="card" style="margin-bottom:24px;">
  <div class="card-header">
    <span class="card-title">🗓 Weekly Timetable</span>
    <span class="text-muted" style="font-size:12px;">
      <?php if ($f_sy || $f_sem || $f_room || $f_sec): ?>
        Showing filtered schedules
      <?php else: ?>
        Filter by SY + Semester for best view
      <?php endif; ?>
    </span>
  </div>
  <div style="padding:16px;">
    <?php if (!$f_sy && !$f_sem): ?>
      <div class="alert" style="background:rgba(245,158,11,.1);border:1px solid rgba(245,158,11,.3);color:#fcd34d;margin-bottom:12px;">
        <strong>Tip:</strong> Select a <strong>School Year</strong> and <strong>Semester</strong> above to get a focused timetable view.
      </div>
    <?php endif; ?>

    <?php if (empty($schedules)): ?>
      <div class="empty-state"><div class="empty-icon">📅</div><p>No schedules match the current filters.</p></div>
    <?php else: ?>
    <div class="timetable-wrapper">
      <div class="tt-time-col">
        <div class="tt-header">Time</div>
        <?php for ($h = $startHour; $h <= $endHour; $h++):
              $topPx = ($h - $startHour) * $pixelsPerHour + 40;
        ?>
          <div class="tt-time-label" style="top:<?= $topPx ?>px;"><?= date('g A', strtotime("$h:00")) ?></div>
          <div class="hour-line"     style="top:<?= $topPx ?>px;left:0;right:0;width:100%;"></div>
        <?php endfor; ?>
      </div>

      <?php foreach (['Mon','Tue','Wed','Thu','Fri','Sat','Sun'] as $dayName): ?>
      <div class="tt-day-col">
        <div class="tt-header"><?= $dayName ?></div>
        <?php for ($h = $startHour; $h <= $endHour; $h++):
              $topPx = ($h - $startHour) * $pixelsPerHour + 40;
        ?>
          <div class="hour-line" style="top:<?= $topPx ?>px;"></div>
        <?php endfor; ?>

        <?php foreach ($schedules as $sc):
              $days = array_map('trim', explode(',', $sc['day_of_week']));
              if (!in_array($dayName, $days)) continue;

              $ts = strtotime($sc['time_start']);
              $te = strtotime($sc['time_end']);
              $startMins = (int)date('H', $ts) * 60 + (int)date('i', $ts);
              $endMins   = (int)date('H', $te) * 60 + (int)date('i', $te);
              $gridStart = $startHour * 60;
              $top    = (($startMins - $gridStart) / 60) * $pixelsPerHour + 40;
              $height = max(20, (($endMins - $startMins) / 60) * $pixelsPerHour);
              $opacity = $sc['is_active'] ? '1' : '0.4';
        ?>
          <div class="tt-slot"
               style="top:<?= $top ?>px;height:<?= $height ?>px;opacity:<?= $opacity ?>;"
               title="<?= htmlspecialchars($sc['subject_name']) ?> — <?= htmlspecialchars($sc['faculty_name']) ?>">
            <div class="tt-subj"><?= htmlspecialchars($sc['subject_code']) ?></div>
            <?php if ($height >= 38): ?>
            <div class="tt-fac">👤 <?= htmlspecialchars($sc['faculty_name']) ?></div>
            <?php endif; ?>
            <?php if ($height >= 52): ?>
            <div class="tt-room-sec">
              <?= htmlspecialchars($sc['room'] ?: '—') ?> · <?= htmlspecialchars($sc['section']) ?>
            </div>
            <?php endif; ?>
            <?php if ($height >= 68): ?>
            <div class="tt-time-label-slot">
              <?= date('g:i A', $ts) ?> – <?= date('g:i A', $te) ?>
            </div>
            <?php endif; ?>
          </div>
        <?php endforeach; ?>
      </div>
      <?php endforeach; ?>
    </div>
    <?php endif; ?>
  </div>
</div>

<div class="card">
  <div class="card-header">
    <span class="card-title">All Schedules</span>
    <span class="text-muted" style="font-size:12px;"><?= count($schedules) ?> schedule(s)</span>
  </div>
  <div class="table-wrap">
    <table>
      <thead>
        <tr>
          <th>SY / Sem</th>
          <th>Subject</th>
          <th>Faculty</th>
          <th>Yr / Sec</th>
          <th>Days</th>
          <?php if ($hasMakeupCreatedLink): ?><th>Make-up date</th><?php endif; ?>
          <th>Time</th>
          <th>Room</th>
          <th>Grace</th>
          <th>Status</th>
          <th>Actions</th>
        </tr>
      </thead>
      <tbody>
        <?php if ($schedules): foreach ($schedules as $sc): ?>
        <tr>
          <td>
            <div class="fw-bold text-white" style="font-size:12px;"><?= htmlspecialchars($sc['year_label']) ?></div>
            <div class="text-muted" style="font-size:11px;"><?= $sc['semester'] ?> Sem</div>
          </td>
          <td>
            <div style="color:#93c5fd;font-weight:600;">
              <?= htmlspecialchars($sc['subject_code']) ?>
              <?php if ($hasMakeupCreatedLink && !empty($sc['makeup_request_id'])): ?>
                <span class="badge badge-late" style="margin-left:6px;font-size:10px;">Make-up</span>
              <?php endif; ?>
            </div>
            <div style="font-size:11px;color:var(--muted);"><?= htmlspecialchars($sc['subject_name']) ?></div>
          </td>
          <td>
            <div class="fw-bold text-white" style="font-size:13px;"><?= htmlspecialchars($sc['faculty_name']) ?></div>
            <?php if (!empty($sc['faculty_team']) && $sc['faculty_team'] !== $sc['faculty_name']): ?>
              <div class="text-muted" style="font-size:11px;">Team: <?= htmlspecialchars($sc['faculty_team']) ?></div>
            <?php endif; ?>
          </td>
          <td>Yr <?= $sc['year_level'] ?> — <?= htmlspecialchars($sc['section']) ?></td>
          <td class="mono" style="font-size:11px;"><?= htmlspecialchars($sc['day_of_week']) ?></td>
          <?php if ($hasMakeupCreatedLink): ?>
          <td class="mono" style="font-size:11px;">
            <?php if (!empty($sc['makeup_request_id']) && !empty($sc['makeup_class_date'])): ?>
              <?= htmlspecialchars(date('M j, Y', strtotime($sc['makeup_class_date']))) ?>
            <?php else: ?>
              <span class="text-muted">—</span>
            <?php endif; ?>
          </td>
          <?php endif; ?>
          <td class="mono" style="font-size:11px;">
            <?= date('h:i A', strtotime($sc['time_start'])) ?><br>
            <?= date('h:i A', strtotime($sc['time_end'])) ?>
          </td>
          <td><?= htmlspecialchars($sc['room'] ?? '—') ?></td>
          <td class="text-muted"><?= htmlspecialchars($sc['late_grace_minutes'] ?? '5') ?> min</td>
          <td>
            <form method="POST" style="display:inline;">
              <input type="hidden" name="action" value="toggle">
              <input type="hidden" name="id" value="<?= $sc['id'] ?>">
              <button class="badge <?= $sc['is_active'] ? 'badge-present' : 'badge-absent' ?>" style="cursor:pointer;border:none;">
                <?= $sc['is_active'] ? 'Active' : 'Inactive' ?>
              </button>
            </form>
          </td>
          <td>
            <div class="flex gap-2">
              <button class="btn btn-ghost btn-sm" onclick="editSched(<?= htmlspecialchars(json_encode($sc)) ?>)">✏</button>
              <form method="POST" onsubmit="return confirm('Delete schedule?');" style="display:inline;">
                <input type="hidden" name="action" value="delete">
                <input type="hidden" name="id" value="<?= $sc['id'] ?>">
                <button class="btn btn-danger btn-sm">🗑</button>
              </form>
            </div>
          </td>
        </tr>
        <?php endforeach; else: ?>
        <tr>
          <td colspan="<?= $hasMakeupCreatedLink ? '11' : '10' ?>">
            <div class="empty-state"><div class="empty-icon">📅</div><p>No schedules match the current filters.</p></div>
          </td>
        </tr>
        <?php endif; ?>
      </tbody>
    </table>
  </div>
</div>

<?php foreach (['add','edit'] as $mode): ?>
<div class="modal-overlay" id="<?=$mode?>Modal">
  <div class="modal" style="max-width:600px;">
    <div class="modal-header">
      <span class="modal-title"><?=$mode==='add'?'+ Add':'✏ Edit'?> Schedule</span>
      <button class="modal-close" onclick="closeModal('<?=$mode?>Modal')">×</button>
    </div>
    <form method="POST">
      <input type="hidden" name="action" value="<?=$mode?>">
      <input type="hidden" name="id"     id="<?=$mode?>_id">
      <div class="form-row">
        <div class="form-group">
          <label>School Year *</label>
          <select name="school_year_id" id="<?=$mode?>_sy" class="form-control" required>
            <?php foreach ($schoolYears as $sy): ?>
            <option value="<?=$sy['id']?>" <?=$sy['is_active']?'selected':''?>><?= htmlspecialchars($sy['year_label']) ?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <div class="form-group">
          <label>Semester *</label>
          <select name="semester" id="<?=$mode?>_sem" class="form-control" required>
            <option value="1st">1st Semester</option>
            <option value="2nd">2nd Semester</option>
            <option value="Summer">Summer</option>
          </select>
        </div>
      </div>
      <?php if ($hasScheduleDateRange): ?>
      <div class="form-row">
        <div class="form-group">
          <label>Semester Start Date</label>
          <input type="date" name="semester_start_date" id="<?=$mode?>_sem_start" class="form-control">
        </div>
        <div class="form-group">
          <label>Semester End Date</label>
          <input type="date" name="semester_end_date" id="<?=$mode?>_sem_end" class="form-control">
        </div>
      </div>
      <?php endif; ?>
      <div class="form-row">
        <div class="form-group">
          <label>Subject *</label>
          <select name="subject_id" id="<?=$mode?>_subj" class="form-control" required>
            <?php foreach ($subjects as $sub): ?>
            <option value="<?=$sub['id']?>"><?= htmlspecialchars($sub['code'].' - '.$sub['name']) ?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <div class="form-group">
          <label>Faculty *</label>
          <select name="faculty_id" id="<?=$mode?>_fac" class="form-control" required>
            <?php foreach ($faculties as $f): ?>
            <option value="<?=$f['id']?>"><?= htmlspecialchars($f['name']) ?></option>
            <?php endforeach; ?>
          </select>
        </div>
      </div>
      <div class="form-row">
        <div class="form-group">
          <label>Year Level *</label>
          <select name="year_level" id="<?=$mode?>_yr" class="form-control" required>
            <?php for($y=1;$y<=4;$y++): ?>
            <option value="<?=$y?>">Year <?=$y?></option>
            <?php endfor; ?>
          </select>
        </div>
        <div class="form-group">
          <label>Section *</label>
          <?php if (!empty($sectionsList)): ?>
            <div style="display:flex;gap:8px;align-items:center;">
              <select name="section" id="<?=$mode?>_sec" class="form-control" required>
                <option value="">Select...</option>
                <?php foreach ($sectionsList as $secName): ?>
                <option value="<?= htmlspecialchars($secName) ?>"><?= htmlspecialchars($secName) ?></option>
                <?php endforeach; ?>
              </select>
              <button type="button" class="btn btn-ghost btn-sm" onclick="openInlineAdd('section')">+ Add</button>
            </div>
          <?php else: ?>
            <input type="text" name="section" id="<?=$mode?>_sec" class="form-control" placeholder="e.g. BSIT 3A" required>
          <?php endif; ?>
        </div>
        <div class="form-group">
          <label>Room</label>
          <?php if (!empty($rooms)): ?>
            <div style="display:flex;gap:8px;align-items:center;">
              <select name="room" id="<?=$mode?>_room" class="form-control">
                <option value="">—</option>
                <?php foreach ($rooms as $roomName): ?>
                <option value="<?= htmlspecialchars($roomName) ?>"><?= htmlspecialchars($roomName) ?></option>
                <?php endforeach; ?>
              </select>
              <button type="button" class="btn btn-ghost btn-sm" onclick="openInlineAdd('room')">+ Add</button>
            </div>
          <?php else: ?>
            <input type="text" name="room" id="<?=$mode?>_room" class="form-control" placeholder="e.g. Room 201">
          <?php endif; ?>
        </div>
      </div>
      <div class="form-group" style="margin-bottom:16px;">
        <label>Days *</label>
        <div style="display:flex;gap:10px;flex-wrap:wrap;margin-top:6px;">
          <?php foreach (['Mon','Tue','Wed','Thu','Fri','Sat','Sun'] as $d): ?>
          <label style="display:flex;align-items:center;gap:5px;font-size:13px;color:var(--light);cursor:pointer;text-transform:none;letter-spacing:0;">
            <input type="checkbox" name="days[]" value="<?=$d?>" id="<?=$mode?>_day_<?=$d?>" style="width:auto;"> <?=$d?>
          </label>
          <?php endforeach; ?>
        </div>
      </div>
      <div class="form-row">
        <div class="form-group">
          <label>Time Start *</label>
          <input type="time" name="time_start" id="<?=$mode?>_ts" class="form-control" required>
        </div>
        <div class="form-group">
          <label>Time End *</label>
          <input type="time" name="time_end" id="<?=$mode?>_te" class="form-control" required>
        </div>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-ghost" onclick="closeModal('<?=$mode?>Modal')">Cancel</button>
        <button type="submit" class="btn btn-primary"><?=$mode==='add'?'Add Schedule':'Save Changes'?></button>
      </div>
    </form>
  </div>
</div>
<?php endforeach; ?>

<script>
function openModal(id)  { document.getElementById(id).classList.add('open'); }
function closeModal(id) { document.getElementById(id).classList.remove('open'); }
function toggleSidebar(){ document.getElementById('sidebar').classList.toggle('open'); }

function updateClock() {
  const el = document.getElementById('topbar-clock');
  if (el) el.textContent = new Date().toLocaleTimeString('en-PH',{hour:'2-digit',minute:'2-digit',second:'2-digit'});
}
setInterval(updateClock, 1000); updateClock();

function editSched(sc) {
  document.getElementById('edit_id').value   = sc.id;
  document.getElementById('edit_sy').value   = sc.school_year_id;
  document.getElementById('edit_sem').value  = sc.semester;
  document.getElementById('edit_subj').value = sc.subject_id;
  document.getElementById('edit_fac').value  = sc.faculty_id;
  document.getElementById('edit_yr').value   = sc.year_level;
  document.getElementById('edit_sec').value  = sc.section;
  document.getElementById('edit_room').value = sc.room || '';

  var semStart = document.getElementById('edit_sem_start');
  var semEnd   = document.getElementById('edit_sem_end');
  if (semStart) semStart.value = sc.semester_start_date || '';
  if (semEnd)   semEnd.value   = sc.semester_end_date   || '';

  document.getElementById('edit_ts').value = sc.time_start;
  document.getElementById('edit_te').value = sc.time_end;

  ['Mon','Tue','Wed','Thu','Fri','Sat','Sun'].forEach(d => {
    var cb = document.getElementById('edit_day_' + d);
    if (cb) cb.checked = sc.day_of_week.split(',').map(s => s.trim()).includes(d);
  });

  openModal('editModal');
}

function openInlineAdd(kind) {
  const name = prompt(kind === 'room' ? 'Enter new room name' : 'Enter new section name');
  if (!name) return;

  const f = document.createElement('form');
  f.method = 'POST';
  f.style.display = 'none';

  [['action', kind === 'room' ? 'add_room' : 'add_section'],
   ['csrf_token', '<?= htmlspecialchars(csrfToken()); ?>'],
   [kind === 'room' ? 'room_name' : 'section_name', name]
  ].forEach(([n, v]) => {
    const i = document.createElement('input');
    i.type = 'hidden'; i.name = n; i.value = v;
    f.appendChild(i);
  });

  document.body.appendChild(f);
  f.submit();
}
</script>

<?php include __DIR__ . '/../includes/footer.php'; ?>