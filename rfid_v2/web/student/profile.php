<?php
require_once __DIR__ . '/../includes/config.php';
requireLogin();
if ($_SESSION['role'] !== 'student' && $_SESSION['role'] !== 'admin') {
    header('Location: ' . APP_URL . '/unauthorized.php'); exit;
}

$db = getDB();
$pageTitle  = 'My Profile';
$activePage = 'My Profile';
$msg = $err = '';

$stmt = $db->prepare("
    SELECT s.*, u.email, u.phone, u.username, u.photo_path, u.id AS user_pk
    FROM students s
    JOIN users u ON s.user_id = u.id
    WHERE s.user_id=?
    LIMIT 1
");
$stmt->execute([$_SESSION['user_id']]);
$me = $stmt->fetch();
if (!$me) die('Student profile not found.');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verifyCsrfToken($_POST['csrf_token'] ?? null)) {
        $err = 'Invalid request token.';
    } else {
        $action = $_POST['action'] ?? '';

        if ($action === 'update_contact') {
            $phone = clean($_POST['phone'] ?? '');
            $pEmail = clean($_POST['parent_email'] ?? '');
            $pPhone = clean($_POST['parent_phone'] ?? '');
            try {
                $db->prepare("UPDATE users SET phone=? WHERE id=?")->execute([$phone, (int)$me['user_pk']]);
                $db->prepare("UPDATE students SET parent_email=?, parent_phone=? WHERE user_id=?")
                   ->execute([$pEmail !== '' ? $pEmail : null, $pPhone !== '' ? $pPhone : null, (int)$me['user_pk']]);
                $msg = 'Profile updated.';
            } catch (Exception $e) { $err = $e->getMessage(); }

        } elseif ($action === 'change_password') {
            $current = $_POST['current_password'] ?? '';
            $new1 = $_POST['new_password'] ?? '';
            $new2 = $_POST['confirm_password'] ?? '';
            if ($new1 === '' || $new2 === '' || $current === '') {
                $err = 'Please complete all password fields.';
            } elseif ($new1 !== $new2) {
                $err = 'New passwords do not match.';
            } elseif (strlen($new1) < 6) {
                $err = 'Password must be at least 6 characters.';
            } else {
                $u = $db->prepare("SELECT password FROM users WHERE id=? LIMIT 1");
                $u->execute([(int)$me['user_pk']]);
                $row = $u->fetch();
                if (!$row || !password_verify($current, $row['password'])) {
                    $err = 'Current password is incorrect.';
                } else {
                    $hash = password_hash($new1, PASSWORD_BCRYPT, ['cost' => BCRYPT_COST]);
                    $db->prepare("UPDATE users SET password=? WHERE id=?")->execute([$hash, (int)$me['user_pk']]);
                    $msg = 'Password changed.';
                }
            }

        } elseif ($action === 'upload_photo') {
            if (!hasUserPhotoColumn()) {
                $err = 'Photo feature not enabled. Run migration first.';
            } else {
                $res = handleValidatedUpload(
                    $_FILES['photo'] ?? [],
                    ['jpg','jpeg','png','webp'],
                    ['image/jpeg','image/png','image/webp'],
                    2 * 1024 * 1024,
                    __DIR__ . '/../uploads/avatars',
                    'student_' . (int)$me['id']
                );
                if (!$res['ok']) {
                    $err = $res['error'] ?? 'Upload failed.';
                } else {
                    $path = $res['path'] ?? null;
                    $db->prepare("UPDATE users SET photo_path=? WHERE id=?")->execute([$path, (int)$me['user_pk']]);
                    $msg = 'Photo updated.';
                }
            }
        }
    }

    // Refresh view data + session user
    $stmt->execute([$_SESSION['user_id']]);
    $me = $stmt->fetch();
    try {
        $u2 = $db->prepare("SELECT * FROM users WHERE id=? LIMIT 1");
        $u2->execute([(int)$me['user_pk']]);
        $_SESSION['user'] = $u2->fetch() ?: $_SESSION['user'];
    } catch (Exception $e) {}
}

$photoUrl = '';
if (!empty($me['photo_path'])) {
    $photoUrl = APP_URL . '/uploads/avatars/' . rawurlencode($me['photo_path']);
}

include __DIR__ . '/../includes/header.php';
?>

<?php if ($msg): ?><div class="alert alert-success"><?= htmlspecialchars($msg) ?></div><?php endif; ?>
<?php if ($err): ?><div class="alert alert-danger"><?= htmlspecialchars($err) ?></div><?php endif; ?>

<div class="section-header">
  <h2>👤 My Profile</h2>
</div>

<div style="display:grid;grid-template-columns:1fr 1fr;gap:18px;">
  <div class="card">
    <div class="card-header"><span class="card-title">Profile</span></div>
    <div class="card-body">
      <div style="display:flex;gap:14px;align-items:center;margin-bottom:14px;">
        <div style="width:64px;height:64px;border-radius:999px;overflow:hidden;border:1px solid rgba(255,255,255,0.12);background:rgba(255,255,255,0.04);display:flex;align-items:center;justify-content:center;">
          <?php if ($photoUrl): ?>
            <img src="<?= htmlspecialchars($photoUrl) ?>" alt="Profile photo" style="width:100%;height:100%;object-fit:cover;">
          <?php else: ?>
            <span style="font-weight:700;"><?= strtoupper(substr($me['last_name'],0,1)) ?></span>
          <?php endif; ?>
        </div>
        <div>
          <div class="fw-bold text-white"><?= htmlspecialchars($me['first_name'] . ' ' . $me['last_name']) ?></div>
          <div class="text-muted" style="font-size:12px;">Student ID: <span class="mono"><?= htmlspecialchars($me['student_id']) ?></span></div>
          <div class="text-muted" style="font-size:12px;">Email: <span class="mono"><?= htmlspecialchars($me['email']) ?></span></div>
        </div>
      </div>

      <form method="POST" enctype="multipart/form-data" style="margin-bottom:12px;">
        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(csrfToken()); ?>">
        <input type="hidden" name="action" value="upload_photo">
        <div class="form-group">
          <label>Upload Photo</label>
          <input type="file" name="photo" class="form-control" accept="image/png,image/jpeg,image/webp">
        </div>
        <button class="btn btn-primary btn-sm" type="submit">Upload</button>
      </form>

      <form method="POST">
        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(csrfToken()); ?>">
        <input type="hidden" name="action" value="update_contact">
        <div class="form-row">
          <div class="form-group">
            <label>Phone</label>
            <input type="text" name="phone" class="form-control" value="<?= htmlspecialchars($me['phone'] ?? '') ?>">
          </div>
        </div>
        <div class="form-row">
          <div class="form-group">
            <label>Parent Email</label>
            <input type="email" name="parent_email" class="form-control" value="<?= htmlspecialchars($me['parent_email'] ?? '') ?>">
          </div>
          <div class="form-group">
            <label>Parent Phone</label>
            <input type="text" name="parent_phone" class="form-control" value="<?= htmlspecialchars($me['parent_phone'] ?? '') ?>">
          </div>
        </div>
        <button class="btn btn-primary btn-sm" type="submit">Save</button>
      </form>
    </div>
  </div>

  <div class="card">
    <div class="card-header"><span class="card-title">Change Password</span></div>
    <div class="card-body">
      <form method="POST">
        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(csrfToken()); ?>">
        <input type="hidden" name="action" value="change_password">
        <div class="form-group">
          <label>Current Password</label>
          <input type="password" name="current_password" class="form-control" required>
        </div>
        <div class="form-row">
          <div class="form-group">
            <label>New Password</label>
            <input type="password" name="new_password" class="form-control" required>
          </div>
          <div class="form-group">
            <label>Confirm</label>
            <input type="password" name="confirm_password" class="form-control" required>
          </div>
        </div>
        <button class="btn btn-warning btn-sm" type="submit">Update Password</button>
      </form>
    </div>
  </div>
</div>

<script>
function toggleSidebar() { document.getElementById('sidebar').classList.toggle('open'); }
function updateClock() {
  var el = document.getElementById('topbar-clock');
  if (el) el.textContent = new Date().toLocaleTimeString('en-PH',{hour:'2-digit',minute:'2-digit',second:'2-digit'});
}
setInterval(updateClock, 1000); updateClock();
</script>

<?php include __DIR__ . '/../includes/footer.php'; ?>

