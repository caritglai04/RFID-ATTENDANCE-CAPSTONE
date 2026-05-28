<?php
require_once __DIR__ . '/../includes/config.php';
requireLogin('admin');

$db = getDB();
$pageTitle  = 'System Settings';
$activePage = 'Settings';

$msg        = '';
$err        = '';
$testResult = '';

// ── Handle Test SMS (own action, completely separate from Save) ──────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_GET['test_sms'])) {
    $testPhone = clean($_POST['test_phone'] ?? '');

    if (empty($testPhone)) {
        $testResult = '❌ Please enter a phone number.';
    } else {
        // Load fresh settings from DB
        $settingsRows = $db->query("SELECT setting_key, value FROM settings")->fetchAll();
        $s = [];
        foreach ($settingsRows as $r) $s[$r['setting_key']] = $r['value'];

        $apiKey   = $s['sms_api_key'] ?? '';
        $apiUrl   = $s['sms_api_url'] ?? 'https://api.semaphore.co/api/v4/messages';
        $senderId = $s['sms_sender']  ?? '';

        // Debug: show what was loaded
        $debugInfo  = '<hr style="margin:10px 0;opacity:.3;">';
        $debugInfo .= '<strong style="font-size:11px;">🔍 Debug Info:</strong><br>';
        $debugInfo .= 'API Key: '   . (empty($apiKey)   ? '<span style="color:#f87171;">❌ Empty — not saved yet</span>'          : '<span style="color:#4ade80;">✅ ' . substr($apiKey,0,6) . '...</span>') . '<br>';
        $debugInfo .= 'API URL: '   . (empty($apiUrl)   ? '<span style="color:#f87171;">❌ Empty</span>'                           : '<span style="color:#4ade80;">✅ ' . htmlspecialchars($apiUrl) . '</span>') . '<br>';
        $debugInfo .= 'Sender ID: ' . (empty($senderId) ? '<span style="color:#fbbf24;">⚠️ Empty (will use SEMAPHORE)</span>'      : '<span style="color:#4ade80;">✅ ' . htmlspecialchars($senderId) . '</span>') . '<br>';

        if (empty($apiKey) || empty($apiUrl)) {
            $testResult = '❌ <strong>API Key or URL is missing.</strong> Fill in the SMS fields above and click 💾 Save Settings first, then test.' . $debugInfo;
        } else {
            // Normalize PH number → E.164 (639XXXXXXXXX)
            $phone = preg_replace('/[^0-9]/', '', $testPhone);
            if (strlen($phone) === 10) $phone = '0' . $phone;
            if (strlen($phone) === 11 && str_starts_with($phone, '0')) {
                $phone = '63' . substr($phone, 1);
            }
            $debugInfo .= 'Phone (normalized): <strong>' . $phone . '</strong><br>';

            if (!preg_match('/^639\d{9}$/', $phone)) {
                $testResult = '❌ <strong>Invalid PH number format.</strong> Use 09XXXXXXXXX (11 digits).' . $debugInfo;
            } else {
                $ch = curl_init($apiUrl);
                curl_setopt_array($ch, [
                    CURLOPT_POST           => true,
                    CURLOPT_POSTFIELDS     => http_build_query([
                        'apikey'     => $apiKey,
                        'number'     => $phone,
                        'message'    => 'RFID Attendance Test: SMS is working correctly. You may ignore this message.',
                        'sendername' => $senderId ?: 'SEMAPHORE',
                    ]),
                    CURLOPT_RETURNTRANSFER => true,
                    CURLOPT_TIMEOUT        => 15,
                    CURLOPT_SSL_VERIFYPEER => true,
                ]);

                $response = curl_exec($ch);
                $curlErr  = curl_error($ch);
                $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
                curl_close($ch);

                $debugInfo .= 'HTTP Code: <strong>' . $httpCode . '</strong><br>';
                $debugInfo .= 'cURL Error: ' . (empty($curlErr) ? 'none' : '<strong style="color:#f87171;">' . htmlspecialchars($curlErr) . '</strong>') . '<br>';
                $debugInfo .= 'Raw Response: <code style="font-size:11px;word-break:break-all;background:#1e293b;color:#e2e8f0;padding:4px 6px;border-radius:4px;">'
                            . htmlspecialchars($response ?: '(empty)') . '</code><br>';

                $result = json_decode($response, true);
                $ok     = ($httpCode === 200 && is_array($result) && isset($result[0]['message_id']));

                if ($ok) {
                    $testResult = '✅ <strong>SMS sent successfully!</strong> Message ID: ' . htmlspecialchars($result[0]['message_id']) . $debugInfo;
                } else {
                    // Give a helpful hint based on HTTP code / cURL error
                    $hint = '';
                    if (!empty($curlErr) && (str_contains($curlErr, 'resolve') || str_contains($curlErr, 'Could not'))) {
                        $hint = '<br>💡 <strong>Hint:</strong> Your server cannot reach api.semaphore.co. Check outbound internet / firewall settings.';
                    } elseif ($httpCode === 401) {
                        $hint = '<br>💡 <strong>Hint:</strong> Wrong API key. Re-copy it exactly from your Semaphore dashboard → Account Settings.';
                    } elseif ($httpCode === 422) {
                        $hint = '<br>💡 <strong>Hint:</strong> Sender ID not approved yet, or number is invalid. Try setting Sender ID to <strong>SEMAPHORE</strong> temporarily.';
                    } elseif ($httpCode === 403) {
                        $hint = '<br>💡 <strong>Hint:</strong> Account may be suspended or unverified. Log in to semaphore.co and check account status.';
                    } elseif ($httpCode === 0) {
                        $hint = '<br>💡 <strong>Hint:</strong> No response received (HTTP 0). Your server likely has no outbound internet. Test by visiting <code>test_curl.php</code>.';
                    }
                    $testResult = '❌ <strong>SMS failed.</strong>' . $hint . $debugInfo;
                }
            }
        }
    }
}

// ── Handle Save Settings ─────────────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST' && !isset($_GET['test_sms'])) {
    $keys = [
        'school_name','school_email','smtp_host','smtp_port',
        'smtp_username','smtp_password','smtp_from_name',
        'sms_api_key','sms_api_url','sms_sender',
        'api_key','late_grace_minutes'
    ];

    $stmt = $db->prepare("UPDATE settings SET value=? WHERE setting_key=?");

    // Save regular text fields
    foreach ($keys as $key) {
        if (isset($_POST[$key])) {
            $stmt->execute([clean($_POST[$key]), $key]);
        }
    }

    // Fix checkbox fields — unchecked sends nothing, so explicitly save '0'
    foreach (['email_notify', 'sms_notify'] as $cbKey) {
        $stmt->execute([isset($_POST[$cbKey]) ? '1' : '0', $cbKey]);
    }

    $msg = "Settings saved successfully.";
}

// ── Load all settings for display ───────────────────────────────────────────
$allSettings = [];
$rows = $db->query("SELECT setting_key, value FROM settings")->fetchAll();
foreach ($rows as $r) $allSettings[$r['setting_key']] = $r['value'];

function sv(array $s, string $k, string $default = ''): string {
    return htmlspecialchars($s[$k] ?? $default);
}

include __DIR__ . '/../includes/header.php';
?>

<?php if ($msg): ?><div class="alert alert-success">✅ <?= $msg ?></div><?php endif; ?>
<?php if ($err):  ?><div class="alert alert-danger">⚠️ <?= $err ?></div><?php endif; ?>

<div class="section-header"><h2>⚙ System Settings</h2></div>

<!-- ═══════════════════════════════════════════════════════════════════════════
     MAIN SETTINGS FORM
     ═══════════════════════════════════════════════════════════════════════ -->
<form method="POST">
<div style="display:grid;gap:24px;">

  <!-- School Info ─────────────────────────────────────────────────────────── -->
  <div class="card">
    <div class="card-header"><span class="card-title">🏫 School Information</span></div>
    <div class="card-body">
      <div class="form-row">
        <div class="form-group">
          <label>School Name</label>
          <input type="text" name="school_name" class="form-control" value="<?= sv($allSettings,'school_name') ?>">
        </div>
        <div class="form-group">
          <label>School Email</label>
          <input type="email" name="school_email" class="form-control" value="<?= sv($allSettings,'school_email') ?>">
        </div>
      </div>
    </div>
  </div>

  <!-- SMTP / Email ────────────────────────────────────────────────────────── -->
  <div class="card">
    <div class="card-header">
      <span class="card-title">📧 Email Notification (SMTP)</span>
      <label style="display:flex;align-items:center;gap:8px;font-size:13px;color:var(--light);cursor:pointer;">
        <input type="checkbox" name="email_notify" value="1"
               <?= ($allSettings['email_notify']??'1')==='1' ? 'checked' : '' ?>>
        Enable Email Notifications
      </label>
    </div>
    <div class="card-body">
      <div class="alert alert-info" style="margin-bottom:16px;">
        💡 For Gmail, use <strong>smtp.gmail.com:587</strong> and an App Password (not your regular password).
        Enable 2FA and create an App Password at
        <a href="https://myaccount.google.com/apppasswords" style="color:#93c5fd;">myaccount.google.com/apppasswords</a>.
      </div>
      <div class="form-row">
        <div class="form-group">
          <label>SMTP Host</label>
          <input type="text" name="smtp_host" class="form-control"
                 value="<?= sv($allSettings,'smtp_host','smtp.gmail.com') ?>">
        </div>
        <div class="form-group">
          <label>SMTP Port</label>
          <input type="number" name="smtp_port" class="form-control"
                 value="<?= sv($allSettings,'smtp_port','587') ?>">
        </div>
      </div>
      <div class="form-row">
        <div class="form-group">
          <label>SMTP Username / Email</label>
          <input type="email" name="smtp_username" class="form-control"
                 value="<?= sv($allSettings,'smtp_username') ?>">
        </div>
        <div class="form-group">
          <label>SMTP Password / App Password</label>
          <input type="password" name="smtp_password" class="form-control"
                 value="<?= sv($allSettings,'smtp_password') ?>" placeholder="Enter app password">
        </div>
        <div class="form-group">
          <label>Sender Name</label>
          <input type="text" name="smtp_from_name" class="form-control"
                 value="<?= sv($allSettings,'smtp_from_name','RFID Attendance') ?>">
        </div>
      </div>
    </div>
  </div>

  <!-- SMS / Semaphore ─────────────────────────────────────────────────────── -->
  <div class="card">
    <div class="card-header">
      <span class="card-title">📱 SMS Notification (Semaphore)</span>
      <label style="display:flex;align-items:center;gap:8px;font-size:13px;color:var(--light);cursor:pointer;">
        <input type="checkbox" name="sms_notify" value="1"
               <?= ($allSettings['sms_notify']??'0')==='1' ? 'checked' : '' ?>>
        Enable SMS Notifications
      </label>
    </div>
    <div class="card-body">
      <div class="alert alert-info" style="margin-bottom:16px;">
        💡 Using <strong>Semaphore PH</strong> (semaphore.co). Set API URL to
        <code style="color:#93c5fd;">https://api.semaphore.co/api/v4/messages</code>.
        Your Sender ID must be <strong>pre-registered</strong> in your Semaphore dashboard before use.
      </div>
      <div class="form-row">
        <div class="form-group">
          <label>SMS API URL</label>
          <input type="url" name="sms_api_url" class="form-control"
                 value="<?= sv($allSettings,'sms_api_url','https://api.semaphore.co/api/v4/messages') ?>"
                 placeholder="https://api.semaphore.co/api/v4/messages">
        </div>
        <div class="form-group">
          <label>API Key</label>
          <input type="text" name="sms_api_key" class="form-control"
                 value="<?= sv($allSettings,'sms_api_key') ?>" placeholder="Your Semaphore API key">
        </div>
        <div class="form-group">
          <label>Sender ID <small style="color:var(--muted);">(must be pre-approved in Semaphore)</small></label>
          <input type="text" name="sms_sender" class="form-control"
                 value="<?= sv($allSettings,'sms_sender') ?>" placeholder="e.g. SCHOOL">
        </div>
      </div>
    </div>
  </div>

  <!-- Hardware / Security ─────────────────────────────────────────────────── -->
  <div class="card">
    <div class="card-header"><span class="card-title">🔒 Hardware & Security</span></div>
    <div class="card-body">
      <div class="form-row">
        <div class="form-group">
          <label>NodeMCU API Key <span style="color:#f87171;">*</span></label>
          <input type="text" name="api_key" class="form-control mono" value="<?= sv($allSettings,'api_key') ?>">
          <small style="color:var(--muted);font-size:11px;">Must match the API_KEY in your NodeMCU sketch.</small>
        </div>
        <div class="form-group">
          <label>Default Late Grace Period (minutes)</label>
          <input type="number" name="late_grace_minutes" class="form-control"
                 value="<?= sv($allSettings,'late_grace_minutes','15') ?>" min="0" max="60">
        </div>
      </div>
    </div>
  </div>

  <!-- Save / Reset ────────────────────────────────────────────────────────── -->
  <div style="display:flex;justify-content:flex-end;gap:10px;">
    <a href="?" class="btn btn-ghost">↺ Reset</a>
    <button type="submit" class="btn btn-primary">💾 Save Settings</button>
  </div>

</div>
</form>
<!-- END main settings form ══════════════════════════════════════════════════ -->


<!-- ═══════════════════════════════════════════════════════════════════════════
     TEST SMS — Completely separate <form> so it NEVER conflicts with Save
     ═══════════════════════════════════════════════════════════════════════ -->
<div class="card" style="margin-top:8px;">
  <div class="card-header"><span class="card-title">🧪 Test SMS</span></div>
  <div class="card-body">

    <?php if (!empty($testResult)): ?>
      <div class="alert <?= str_starts_with($testResult, '✅') ? 'alert-success' : 'alert-danger' ?>"
           style="font-size:13px;line-height:1.9;">
        <?= $testResult ?>
      </div>
    <?php endif; ?>

    <form method="POST" action="?test_sms=1">
      <div style="display:flex;gap:10px;align-items:flex-end;flex-wrap:wrap;">
        <div class="form-group" style="margin:0;flex:1;min-width:220px;">
          <label style="font-size:12px;">PH Mobile Number (e.g. 09171234567)</label>
          <input type="text" name="test_phone" class="form-control"
                 placeholder="09XXXXXXXXX" maxlength="11"
                 value="<?= htmlspecialchars($_POST['test_phone'] ?? '') ?>">
        </div>
        <button type="submit" class="btn btn-ghost" style="white-space:nowrap;height:42px;">
          📤 Send Test SMS
        </button>
      </div>
      <small style="color:var(--muted);font-size:11px;margin-top:6px;display:block;">
        ⚠️ Save your SMS credentials above <strong>before</strong> testing.
        Full debug info (HTTP code, raw response) will appear here on failure.
      </small>
    </form>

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