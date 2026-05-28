<?php
require_once __DIR__ . '/includes/config.php';


if (isLoggedIn()) {
    $role = $_SESSION['role'];
    header('Location: ' . APP_URL . "/{$role}/dashboard.php");
    exit;
}

$error = '';
$username = '';
$maxAttempts = 5;
$lockMinutes = 15;

function loginAttemptsTableExists(PDO $db): bool {
    try {
        return (bool)$db->query("SHOW TABLES LIKE 'login_attempts'")->fetch();
    } catch (Exception $e) {
        return false;
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $username = trim($_POST['username'] ?? '');
    $password = trim($_POST['password'] ?? '');

    if ($username && $password) {
        $db   = getDB();
        $tableExists = loginAttemptsTableExists($db);
        if ($tableExists) {
            $lockCheck = $db->prepare("
                SELECT COUNT(*) FROM login_attempts
                WHERE username = ? AND attempt_time >= DATE_SUB(NOW(), INTERVAL ? MINUTE)
            ");
            $lockCheck->execute([$username, $lockMinutes]);
            $recentFails = (int)$lockCheck->fetchColumn();
            if ($recentFails >= $maxAttempts) {
                $error = "Too many failed attempts. Try again after {$lockMinutes} minutes.";
            }
        }

        if ($error === '') {
        $identifier = $username;
        $isEmail = (strpos($identifier, '@') !== false);

        if ($isEmail) {
            // Students/Faculty must login by email.
            $stmt = $db->prepare("SELECT * FROM users WHERE LOWER(email)=LOWER(?) AND role IN ('student','faculty') AND is_active=1 LIMIT 1");
            $stmt->execute([$identifier]);
        } else {
            // Admin can keep username login.
            $stmt = $db->prepare("SELECT * FROM users WHERE username = ? AND role='admin' AND is_active = 1 LIMIT 1");
            $stmt->execute([$identifier]);
        }
        $user = $stmt->fetch();

        if ($user && password_verify($password, $user['password'])) {
            // Regenerate session
            session_regenerate_id(true);
            $_SESSION['user_id']  = $user['id'];
            $_SESSION['role']     = $user['role'];
            $_SESSION['username'] = $user['username'];
            $_SESSION['email']    = $user['email'];
            $_SESSION['user']     = $user;

            // Update last login
            $db->prepare("UPDATE users SET last_login = NOW() WHERE id = ?")
               ->execute([$user['id']]);

            if ($tableExists) {
                $db->prepare("DELETE FROM login_attempts WHERE username = ?")->execute([$username]);
            }

            // Redirect by role
            $dest = APP_URL . "/{$user['role']}/dashboard.php";
            header("Location: $dest");
            exit;
        } else {
            if ($tableExists) {
                $db->prepare("INSERT INTO login_attempts (username, ip_address, attempt_time) VALUES (?, ?, NOW())")
                   ->execute([$username, $_SERVER['REMOTE_ADDR'] ?? 'unknown']);
            }
            $error = $isEmail ? 'Invalid email or password.' : 'Invalid admin username or password.';
        }
        }
    } else {
        $error = 'Please enter your credentials.';
    }
}

$school = getSetting('school_name', 'RFID Attendance System');
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Login — <?= htmlspecialchars($school) ?></title>
<link rel="icon" href="<?= APP_URL ?>/assets/css/images/Logo.jpg">
<link rel="preconnect" href="https://fonts.googleapis.com">
<link href="https://fonts.googleapis.com/css2?family=Sora:wght@300;400;600;700&family=JetBrains+Mono:wght@400;600&display=swap" rel="stylesheet">
<style>
  :root {
    --navy:   #0f2044;
    --blue:   #1e4d8c;
    --accent: #3b82f6;
    --gold:   #f59e0b;
    --bg:     #060e1f;
    --card:   rgba(255,255,255,0.04);
    --border: rgba(255,255,255,0.08);
    --text:   #e2e8f0;
    --muted:  #64748b;
  }
  *, *::before, *::after { box-sizing: border-box; margin: 0; padding: 0; }
  body {
    font-family: 'Sora', sans-serif;
    background: var(--bg);
    color: var(--text);
    min-height: 100vh;
    display: grid;
    grid-template-columns: 1fr 1fr;
    overflow: hidden;
  }

  /* ── Left Panel ── */
  .panel-left {
    background: linear-gradient(135deg, #0f2044 0%, #1e4d8c 60%, #0a3d6b 100%);
    display: flex;
    flex-direction: column;
    justify-content: center;
    align-items: center;
    padding: 60px;
    position: relative;
    overflow: hidden;
  }
  .brand {
    position: relative; z-index: 1;
    display: flex;
    flex-direction: column;
    align-items: center;
    gap: 16px;
    margin-bottom: 8px;
  }
  .brand-logo {
    width: 132px;
    height: 132px;
    border-radius: 999px;
    object-fit: cover;
    background: rgba(255,255,255,0.10);
    border: 1px solid rgba(255,255,255,0.25);
    box-shadow:
      0 12px 40px rgba(0,0,0,0.35),
      inset 0 0 0 6px rgba(255,255,255,0.06);
  }
  .brand-badge {
    font-size: 11px;
    letter-spacing: 0.12em;
    text-transform: uppercase;
    color: rgba(255,255,255,0.75);
    background: rgba(255,255,255,0.10);
    border: 1px solid rgba(255,255,255,0.18);
    padding: 7px 12px;
    border-radius: 999px;
  }
  .panel-left::before {
    content: '';
    position: absolute;
    width: 500px; height: 500px;
    border-radius: 50%;
    background: radial-gradient(circle, rgba(59,130,246,0.2) 0%, transparent 70%);
    top: -100px; right: -100px;
  }
  .panel-left::after {
    content: '';
    position: absolute;
    width: 300px; height: 300px;
    border-radius: 50%;
    background: radial-gradient(circle, rgba(245,158,11,0.1) 0%, transparent 70%);
    bottom: -50px; left: -50px;
  }
  .rfid-icon { display:none; }
  @keyframes float {
    0%, 100% { transform: translateY(0); }
    50%       { transform: translateY(-12px); }
  }
  .panel-left h1 {
    font-size: 28px; font-weight: 700;
    color: #fff; text-align: center;
    line-height: 1.3;
    position: relative; z-index: 1;
    margin-bottom: 12px;
  }
  .panel-left p {
    font-size: 14px; color: rgba(255,255,255,0.6);
    text-align: center; line-height: 1.6;
    position: relative; z-index: 1;
    max-width: 320px;
  }
  .features {
    margin-top: 40px; position: relative; z-index: 1;
    display: flex; flex-direction: column; gap: 12px;
  }
  .feature-item {
    display: flex; align-items: center; gap: 12px;
    background: rgba(255,255,255,0.06);
    border: 1px solid rgba(255,255,255,0.1);
    border-radius: 10px; padding: 12px 16px;
    font-size: 13px; color: rgba(255,255,255,0.8);
  }
  .feature-item span { font-size: 18px; }

  /* ── Right Panel / Form ── */
  .panel-right {
    background: var(--bg);
    display: flex;
    justify-content: center;
    align-items: center;
    padding: 40px;
    position: relative;
  }
  .login-box {
    width: 100%; max-width: 400px;
  }
  .login-card {
    background: rgba(255,255,255,0.04);
    border: 1px solid rgba(255,255,255,0.10);
    border-radius: 16px;
    padding: 22px 22px 18px;
    box-shadow: 0 20px 60px rgba(0,0,0,0.35);
    backdrop-filter: blur(10px);
  }
  .login-top {
    display: flex;
    align-items: center;
    gap: 12px;
    margin-bottom: 14px;
  }
  .mini-logo {
    width: 42px; height: 42px;
    border-radius: 999px;
    object-fit: cover;
    border: 1px solid rgba(255,255,255,0.18);
    background: rgba(255,255,255,0.08);
  }
  .login-box h2 {
    font-size: 26px; font-weight: 700;
    color: #fff; margin-bottom: 6px;
  }
  .login-box .subtitle {
    color: var(--muted); font-size: 14px;
    margin-bottom: 36px;
  }
  .form-group {
    margin-bottom: 20px;
  }
  label {
    display: block; font-size: 12px; font-weight: 600;
    color: var(--muted); text-transform: uppercase;
    letter-spacing: 0.08em; margin-bottom: 8px;
  }
  input {
    width: 100%; padding: 13px 16px;
    background: rgba(255,255,255,0.05);
    border: 1px solid var(--border);
    border-radius: 10px;
    color: var(--text);
    font-family: 'Sora', sans-serif;
    font-size: 14px;
    outline: none;
    transition: border-color 0.2s, background 0.2s;
  }
  input:focus {
    border-color: var(--accent);
    background: rgba(59,130,246,0.06);
  }
  .btn-login {
    width: 100%; padding: 14px;
    background: linear-gradient(135deg, var(--accent), #1d4ed8);
    border: none; border-radius: 10px;
    color: #fff; font-size: 15px; font-weight: 600;
    font-family: 'Sora', sans-serif;
    cursor: pointer;
    transition: opacity 0.2s, transform 0.15s;
    margin-top: 8px;
  }
  .btn-login:hover { opacity: 0.9; transform: translateY(-1px); }
  .btn-login:active { transform: translateY(0); }
  .error-msg {
    background: rgba(239,68,68,0.1);
    border: 1px solid rgba(239,68,68,0.3);
    color: #f87171;
    padding: 12px 16px; border-radius: 8px;
    font-size: 13px; margin-bottom: 20px;
  }
  .roles-hint {
    margin-top: 28px;
    display: flex; gap: 8px; justify-content: center;
    flex-wrap: wrap;
  }
  .role-badge {
    padding: 5px 14px; border-radius: 20px;
    font-size: 11px; font-weight: 600;
    letter-spacing: 0.05em;
  }
  .role-admin   { background: rgba(245,158,11,0.15); color: #f59e0b; border: 1px solid rgba(245,158,11,0.3); }
  .role-faculty { background: rgba(59,130,246,0.15); color: #60a5fa; border: 1px solid rgba(59,130,246,0.3); }
  .role-student { background: rgba(34,197,94,0.15);  color: #4ade80; border: 1px solid rgba(34,197,94,0.3); }
  .version-tag {
    position: absolute; bottom: 20px; right: 20px;
    font-family: 'JetBrains Mono', monospace;
    font-size: 11px; color: var(--muted);
  }

  @media (max-width: 768px) {
    body { grid-template-columns: 1fr; }
    .panel-left { display: none; }
    .panel-right { padding: 22px; }
    .login-card { padding: 18px 16px 14px; border-radius: 14px; }
    .login-box h2 { font-size: 22px; }
    .login-box .subtitle { margin-bottom: 18px; }
  }
</style>
</head>
<body>

<div class="panel-left">
  <div class="brand">
    <img class="brand-logo" src="<?= APP_URL ?>/assets/css/images/Logo.jpg" alt="School logo">
    <div class="brand-badge">RFID Attendance System</div>
  </div>
  <h1><?= htmlspecialchars($school) ?></h1>
  <p>Smart RFID-powered attendance tracking for modern classrooms</p>
  <div class="features">
    <div class="feature-item"><span>⚡</span> Real-time attendance recording</div>
    <div class="feature-item"><span>📊</span> Comprehensive reports & analytics</div>
    <div class="feature-item"><span>📧</span> Email & SMS notifications</div>
    <div class="feature-item"><span>🔒</span> Role-based secure access</div>
  </div>
</div>

<div class="panel-right">
  <div class="login-box">
    <div class="login-card">
      <div class="login-top">
        <img class="mini-logo" src="<?= APP_URL ?>/assets/css/images/Logo.jpg" alt="School logo">
        <div>
          <h2 style="margin:0;">Welcome back</h2>
          <div class="subtitle" style="margin:4px 0 0;">Sign in to your account to continue</div>
        </div>
      </div>

      <?php if ($error): ?>
        <div class="error-msg">⚠ <?= htmlspecialchars($error) ?></div>
      <?php endif; ?>

      <form method="POST" action="">
        <div class="form-group">
          <label for="username">Email</label>
          <input type="text" id="username" name="username"
                 placeholder="student/faculty email (or admin username)" required
                 autocomplete="email"
                 value="<?= htmlspecialchars($_POST['username'] ?? '') ?>">
        </div>
        <div class="form-group">
          <label for="password">Password</label>
          <input type="password" id="password" name="password"
                 placeholder="Enter your password" required
                 autocomplete="current-password">
        </div>
        <button type="submit" class="btn-login">Sign In →</button>
      </form>

      <div class="roles-hint">
        <span class="role-badge role-admin">Admin</span>
        <span class="role-badge role-faculty">Faculty</span>
        <span class="role-badge role-student">Student</span>
      </div>
    </div>
  </div>
  <span class="version-tag">v1.0.0</span>
</div>

</body>
</html>
