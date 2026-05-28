<?php
require_once __DIR__ . '/../includes/config.php';
requireLogin();
if ($_SESSION['role'] !== 'student' && $_SESSION['role'] !== 'admin') {
    header('Location: ' . APP_URL . '/unauthorized.php'); exit;
}

$db = getDB();
$pageTitle  = 'My Remarks';
$activePage = 'Remarks';

// Get student record
$stmt = $db->prepare("SELECT s.* FROM students s WHERE s.user_id=?");
$stmt->execute([$_SESSION['user_id']]);
$student = $stmt->fetch();
if (!$student) die('Student profile not found.');
$sid = $student['id'];

// Filters
$fSubject = (int)($_GET['subject'] ?? 0);
$fMonth   = (int)($_GET['month']   ?? 0);

$where  = "WHERE r.student_id = ?";
$params = [$sid];
if ($fSubject) { $where .= " AND sc.subject_id = ?"; $params[] = $fSubject; }
if ($fMonth)   { $where .= " AND MONTH(r.remark_date) = ?"; $params[] = $fMonth; }

// Get remarks
$remarks = $db->prepare("
    SELECT r.remark_date, r.remark_text, r.created_at,
           subj.code AS subject_code, subj.name AS subject_name,
           CONCAT(f.first_name,' ',f.last_name) AS faculty_name
    FROM remarks r
    JOIN schedules sc   ON r.schedule_id = sc.id
    JOIN subjects  subj ON sc.subject_id  = subj.id
    JOIN faculty   f    ON r.faculty_id   = f.id
    $where
    ORDER BY r.created_at DESC
");
$remarks->execute($params);
$rows = $remarks->fetchAll();

// Subjects for filter
$mySubjects = $db->prepare("
    SELECT DISTINCT subj.id, subj.code, subj.name
    FROM remarks r
    JOIN schedules sc   ON r.schedule_id = sc.id
    JOIN subjects  subj ON sc.subject_id  = subj.id
    WHERE r.student_id = ?
    ORDER BY subj.name
");
$mySubjects->execute([$sid]);
$subjectList = $mySubjects->fetchAll();

include __DIR__ . '/../includes/header.php';
?>

<div class="section-header">
  <h2>&#x1F4DD; My Remarks</h2>
</div>

<!-- Filters -->
<div class="filters-bar">
  <form method="GET" style="display:contents;">
    <div class="form-group">
      <label>Subject</label>
      <select name="subject" class="form-control">
        <option value="">All Subjects</option>
        <?php foreach ($subjectList as $sub): ?>
        <option value="<?php echo $sub['id']; ?>" <?php echo $fSubject==$sub['id']?'selected':''; ?>>
          <?php echo htmlspecialchars($sub['code'].' - '.$sub['name']); ?>
        </option>
        <?php endforeach; ?>
      </select>
    </div>
    <div class="form-group">
      <label>Month</label>
      <select name="month" class="form-control">
        <option value="">All Months</option>
        <?php for($m=1;$m<=12;$m++): ?>
        <option value="<?php echo $m; ?>" <?php echo $fMonth==$m?'selected':''; ?>>
          <?php echo date('F', mktime(0,0,0,$m,1)); ?>
        </option>
        <?php endfor; ?>
      </select>
    </div>
    <button type="submit" class="btn btn-primary" style="align-self:flex-end;">Filter</button>
    <a href="?" class="btn btn-ghost" style="align-self:flex-end;">Reset</a>
  </form>
</div>

<!-- Remarks count -->
<div class="stats-grid" style="grid-template-columns:repeat(2,1fr);margin-bottom:20px;max-width:400px;">
  <div class="stat-card blue">
    <div class="stat-label">Total Remarks</div>
    <div class="stat-value"><?php echo count($rows); ?></div>
  </div>
  <div class="stat-card purple">
    <div class="stat-label">Subjects</div>
    <div class="stat-value"><?php echo count($subjectList); ?></div>
  </div>
</div>

<!-- Remarks List -->
<?php if ($rows): ?>
<div style="display:flex;flex-direction:column;gap:12px;">
  <?php foreach ($rows as $r): ?>
  <div class="card" style="margin-bottom:0;">
    <div style="padding:16px 20px;">
      <div style="display:flex;justify-content:space-between;align-items:flex-start;margin-bottom:10px;">
        <div>
          <span style="color:#93c5fd;font-weight:700;font-size:13px;">
            <?php echo htmlspecialchars($r['subject_code']); ?>
          </span>
          <span class="text-muted" style="font-size:12px;margin-left:8px;">
            <?php echo htmlspecialchars($r['subject_name']); ?>
          </span>
        </div>
        <div style="text-align:right;">
          <div class="mono text-muted" style="font-size:11px;">
            <?php echo date('M j, Y', strtotime($r['remark_date'])); ?>
          </div>
          <div class="text-muted" style="font-size:10px;">
            <?php echo date('h:i A', strtotime($r['created_at'])); ?>
          </div>
        </div>
      </div>
      <p style="color:var(--text);font-size:14px;margin:0;line-height:1.6;">
        <?php echo htmlspecialchars($r['remark_text']); ?>
      </p>
      <p style="color:var(--muted);font-size:11px;margin-top:8px;margin-bottom:0;">
        — <?php echo htmlspecialchars($r['faculty_name']); ?>
      </p>
    </div>
  </div>
  <?php endforeach; ?>
</div>

<?php else: ?>
<div class="card">
  <div class="card-body">
    <div class="empty-state">
      <div class="empty-icon">&#x1F4DD;</div>
      <p>No remarks from your teachers yet.</p>
      <p class="text-muted" style="font-size:12px;margin-top:8px;">
        Remarks given by your faculty will appear here.
      </p>
    </div>
  </div>
</div>
<?php endif; ?>

<script>
function toggleSidebar() { document.getElementById('sidebar').classList.toggle('open'); }
function updateClock() {
  var el = document.getElementById('topbar-clock');
  if (el) el.textContent = new Date().toLocaleTimeString('en-PH',{hour:'2-digit',minute:'2-digit',second:'2-digit'});
}
setInterval(updateClock, 1000); updateClock();
</script>

<?php include __DIR__ . '/../includes/footer.php'; ?>