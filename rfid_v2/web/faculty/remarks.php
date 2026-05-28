<?php
require_once __DIR__ . '/../includes/config.php';
requireLogin();
if (!in_array($_SESSION['role'], ['faculty','admin'])) { header('Location: '.APP_URL.'/unauthorized.php'); exit; }

$db = getDB();
$pageTitle  = 'Student Remarks';
$activePage = 'Remarks';

$activeSyId = getActiveSchoolYearId();

// Get faculty
$stmt = $db->prepare("SELECT * FROM faculty WHERE user_id=?");
$stmt->execute([$_SESSION['user_id']]);
$faculty = $stmt->fetch();
if (!$faculty) die('Faculty profile not found.');
$fid = $faculty['id'];

$msg = $err = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $studentId   = (int)($_POST['student_id']   ?? 0);
    $scheduleId  = (int)($_POST['schedule_id']  ?? $_GET['schedule'] ?? 0);
    $remarkDate  = clean($_POST['remark_date']  ?? date('Y-m-d'));
    $remarkText  = clean($_POST['remark_text']  ?? '');

    if ($studentId && $scheduleId && $remarkText) {
        try {
            $db->prepare("INSERT INTO remarks (student_id,schedule_id,faculty_id,remark_date,remark_text) VALUES (?,?,?,?,?)")
               ->execute([$studentId,$scheduleId,$fid,$remarkDate,$remarkText]);
            $msg = "Remark added successfully.";
        } catch (Exception $e) {
            $err = "Error: " . $e->getMessage();
        }
    } else {
        $err = "Please fill all required fields. student=" . $studentId . " sched=" . $scheduleId . " text=" . $remarkText;
    }
}

// Get my schedules for filter
$mySchedules = $db->prepare("
    SELECT sc.id, subj.code, subj.name AS subject_name, sc.section, sc.year_level
    FROM schedules sc
    JOIN schedule_teachers st ON st.schedule_id = sc.id
    JOIN subjects subj ON sc.subject_id=subj.id
    WHERE st.faculty_id=? AND sc.is_active=1 AND sc.school_year_id=?
    ORDER BY subj.name
");
$mySchedules->execute([$fid, $activeSyId]);
$schedules = $mySchedules->fetchAll();

// Filter
$fSched = (int)($_GET['schedule'] ?? 0);
$fDate  = clean($_GET['date'] ?? '');

// Get students for selected schedule
$students = [];
if ($fSched) {
    $schInfo = $db->prepare("SELECT * FROM schedules WHERE id=? AND EXISTS (SELECT 1 FROM schedule_teachers st WHERE st.schedule_id=schedules.id AND st.faculty_id=?)");
    $schInfo->execute([$fSched, $fid]);
    $schRow = $schInfo->fetch();
    if ($schRow) {
        $s2 = $db->prepare("
            SELECT s.id, s.student_id, s.first_name, s.last_name 
            FROM students s
            JOIN student_academic_records ar ON s.id = ar.student_id AND ar.school_year_id = ?
            WHERE ar.year_level=? AND ar.section=? 
            ORDER BY s.last_name
        ");
        $s2->execute([$activeSyId, $schRow['year_level'], $schRow['section']]);
        $students = $s2->fetchAll();
    }
}

// Recent remarks
$recentW = $fSched ? "AND r.schedule_id=$fSched" : "";
$dateW   = $fDate  ? "AND r.remark_date='$fDate'" : "";
$remarks = $db->prepare("
    SELECT r.*, CONCAT(s.first_name,' ',s.last_name) AS student_name,
           s.student_id AS student_no, ar.section,
           subj.code AS subject_code
    FROM remarks r
    JOIN students s ON r.student_id=s.id
    LEFT JOIN student_academic_records ar ON s.id = ar.student_id AND ar.school_year_id = ?
    JOIN schedules sc ON r.schedule_id=sc.id
    JOIN subjects subj ON sc.subject_id=subj.id
    WHERE r.faculty_id=? $recentW $dateW
    ORDER BY r.created_at DESC
    LIMIT 50
");
$remarks->execute([$activeSyId, $fid]);
$remarkRows = $remarks->fetchAll();

include __DIR__ . '/../includes/header.php';
?>

<?php if ($msg): ?><div class="alert alert-success"><?= $msg ?></div><?php endif; ?>
<?php if ($err): ?><div class="alert alert-danger"><?= htmlspecialchars($err) ?></div><?php endif; ?>

<div class="section-header"><h2>📝 Student Remarks</h2></div>

<div style="display:grid;grid-template-columns:350px 1fr;gap:20px;">
  <div class="card" style="height:fit-content;">
    <div class="card-header"><span class="card-title">+ Add Remark</span></div>
    <div class="card-body">
      <form method="POST">
        <input type="hidden" name="schedule_id" id="hidden_schedule_id" value="<?= $fSched ?>">
        <div class="form-group" style="margin-bottom:14px;">
          <label>Schedule / Subject *</label>
          <select name="_schedule_select" class="form-control" onchange="document.getElementById('hidden_schedule_id').value=this.value; window.location.href='?schedule='+this.value;">
            <option value="">Select schedule…</option>
            <?php foreach ($schedules as $sc): ?>
            <option value="<?=$sc['id']?>" <?=$fSched==$sc['id']?'selected':''?>>
              <?= htmlspecialchars($sc['code'].' - '.$sc['subject_name'].' ('.$sc['section'].')') ?>
            </option>
            <?php endforeach; ?>
          </select>
        </div>
        <?php if ($students): ?>
        <div class="form-group" style="margin-bottom:14px;">
          <label>Student *</label>
          <select name="student_id" class="form-control" required>
            <option value="">Select student…</option>
            <?php foreach ($students as $s): ?>
            <option value="<?=$s['id']?>"><?= htmlspecialchars($s['student_id'].' - '.$s['first_name'].' '.$s['last_name']) ?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <div class="form-group" style="margin-bottom:14px;">
          <label>Date</label>
          <input type="date" name="remark_date" class="form-control" value="<?= date('Y-m-d') ?>">
        </div>
        <div class="form-group" style="margin-bottom:14px;">
          <label>Remark *</label>
          <select name="remark_preset" class="form-control" style="margin-bottom:8px;" onchange="document.getElementById('remark_text').value=this.value">
            <option value="">— Quick presets —</option>
            <option value="Present">Present</option>
            <option value="Late arrival">Late arrival</option>
            <option value="Absent — not excused">Absent — not excused</option>
            <option value="Excused absence">Excused absence</option>
            <option value="Good participation">Good participation</option>
            <option value="Needs improvement in participation">Needs improvement in participation</option>
            <option value="Outstanding performance">Outstanding performance</option>
          </select>
          <textarea name="remark_text" id="remark_text" class="form-control" placeholder="Type or select a remark…" required rows="3"></textarea>
        </div>
        <button type="submit" class="btn btn-primary" style="width:100%;">Add Remark</button>
        <?php else: ?>
        <p class="text-muted" style="font-size:13px;">Select a schedule to load students.</p>
        <?php endif; ?>
      </form>
    </div>
  </div>

  <div class="card">
    <div class="card-header">
      <span class="card-title">Remark History</span>
      <div class="flex gap-2">
        <form method="GET" style="display:flex;gap:8px;">
          <input type="hidden" name="schedule" value="<?= $fSched ?>">
          <input type="date" name="date" class="form-control" value="<?= $fDate ?>" style="padding:6px 10px;">
          <button type="submit" class="btn btn-ghost btn-sm">Filter</button>
        </form>
      </div>
    </div>
    <?php if ($remarkRows): ?>
    <div style="padding:12px 16px;display:flex;flex-direction:column;gap:10px;max-height:600px;overflow-y:auto;">
      <?php foreach ($remarkRows as $r): ?>
      <div style="background:rgba(255,255,255,0.04);border:1px solid rgba(255,255,255,0.07);border-radius:8px;padding:14px 16px;">
        <div style="display:flex;justify-content:space-between;align-items:flex-start;margin-bottom:8px;">
          <div>
            <span class="fw-bold text-white" style="font-size:13px;"><?= htmlspecialchars($r['student_name']) ?></span>
            <span class="text-muted" style="font-size:11px;margin-left:8px;"><?= htmlspecialchars($r['student_no']) ?></span>
          </div>
          <div style="text-align:right;">
            <div style="font-size:11px;color:#93c5fd;"><?= htmlspecialchars($r['subject_code']) ?></div>
            <div class="mono text-muted" style="font-size:10px;"><?= date('M j, Y', strtotime($r['remark_date'])) ?></div>
          </div>
        </div>
        <p style="color:var(--text);font-size:13px;margin:0;line-height:1.5;"><?= htmlspecialchars($r['remark_text']) ?></p>
      </div>
      <?php endforeach; ?>
    </div>
    <?php else: ?>
    <div class="card-body"><div class="empty-state"><div class="empty-icon">📝</div><p>No remarks found.</p></div></div>
    <?php endif; ?>
  </div>
</div>

<script>
function toggleSidebar() { document.getElementById('sidebar').classList.toggle('open'); }
function updateClock() {
  const el = document.getElementById('topbar-clock');
  if (el) el.textContent = new Date().toLocaleTimeString('en-PH',{hour:'2-digit',minute:'2-digit',second:'2-digit'});
}
setInterval(updateClock, 1000); updateClock();
</script>
<?php include __DIR__ . '/../includes/footer.php'; ?>