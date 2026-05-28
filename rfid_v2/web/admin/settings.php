<?php
require_once __DIR__ . '/../includes/config.php';
requireLogin('admin');

$db = getDB();
$pageTitle  = 'System Settings';
$activePage = 'Settings';

$msg = $err = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $keys = [
        'school_name','school_email','smtp_host','smtp_port',
        'smtp_username','smtp_password','smtp_from_name',
        'sms_api_key','sms_api_url','sms_sender',
        'api_key','late_grace_minutes'
    ];

    $stmt = $db->prepare("UPDATE settings SET value=? WHERE setting_key=?");
    foreach ($keys as $key) {
        if (isset($_POST[$key])) {
            $stmt->execute([clean($_POST[$key]), $key]);
        }
    }
    foreach (['email_notify', 'sms_notify'] as $cbKey) {
        $stmt->execute([isset($_POST[$cbKey]) ? '1' : '0', $cbKey]);
    }

    if (isset($_POST['test_sms'])) {
        $testPhone = clean($_POST['test_phone'] ?? '');
        if (empty($testPhone)) {
            $err = "Please enter a phone number for the test SMS.";
        } else {
            require_once __DIR__ . '/../includes/notifications.php';
            $testData = [
                'student_id'   => 0,
                'student_name' => 'Test Student',
                'subject_code' => 'TEST101',
                'subject'      => 'Test Subject',
                'faculty'      => 'System',
                'time'         => date('h:i A'),
                'status'       => 'Present',
            ];

            $apiKey = trim(getSetting('sms_api_key'));
            $apiUrl = trim(getSetting('sms_api_url'));
            $sender = trim(getSetting('sms_sender'));

            if (empty($apiKey)) {
                $err = "SMS API Key is empty. Please save your settings first.";
            } elseif (empty($apiUrl)) {
                $err = "SMS API URL is empty. Please save your settings first.";
            } else {
                $sent = sendSmsNotification($testData, $testPhone);
                if ($sent) {
                    $msg = "Test SMS sent successfully to $testPhone.";
                } else {
                    $err = "Test SMS failed.<br>"
                         . "API Key: " . (empty($apiKey) ? 'EMPTY' : substr($apiKey,0,6).'...') . "<br>"
                         . "API URL: " . htmlspecialchars($apiUrl) . "<br>"
                         . "Sender ID: " . htmlspecialchars($sender) . "<br>"
                         . "Phone: " . htmlspecialchars($testPhone) . "<br>"
                         . "Check error log: <code>C:\\xampp\\apache\\logs\\error.log</code>";
                }
            }
        }
    } else {
        $msg = "Settings saved successfully.";
    }
}

$allSettings = [];
$rows = $db->query("SELECT setting_key, value FROM settings")->fetchAll();
foreach ($rows as $r) $allSettings[$r['setting_key']] = $r['value'];

function sv(array $s, string $k, string $default = ''): string {
    return htmlspecialchars($s[$k] ?? $default);
}

include __DIR__ . '/../includes/header.php';
?>

<?php if ($msg): ?><div class="alert alert-success">&#x2705; <?php echo $msg; ?></div><?php endif; ?>
<?php if ($err):  ?><div class="alert alert-danger">&#x26A0;&#xFE0F; <?php echo $err; ?></div><?php endif; ?>

<div class="section-header"><h2>&#x2699; System Settings</h2></div>

<form method="POST">
<div style="display:grid;gap:24px;">

  <div class="card">
    <div class="card-header"><span class="card-title">&#x1F3EB; School Information</span></div>
    <div class="card-body">
      <div class="form-row">
        <div class="form-group">
          <label>School Name</label>
          <input type="text" name="school_name" class="form-control" value="<?php echo sv($allSettings,'school_name'); ?>">
        </div>
        <div class="form-group">
          <label>School Email</label>
          <input type="email" name="school_email" class="form-control" value="<?php echo sv($allSettings,'school_email'); ?>">
        </div>
      </div>
    </div>
  </div>

  <div class="card">
    <div class="card-header">
      <span class="card-title">&#x1F4E7; Email Notification (SMTP)</span>
      <label style="display:flex;align-items:center;gap:8px;font-size:13px;color:var(--light);cursor:pointer;">
        <input type="checkbox" name="email_notify" value="1" <?php echo ($allSettings['email_notify']??'1')==='1'?'checked':''; ?>>
        Enable Email Notifications
      </label>
    </div>
    <div class="card-body">
      <div class="alert alert-info" style="margin-bottom:16px;font-size:13px;">
        &#x1F4A1; For Gmail use <strong>smtp.gmail.com:587</strong> with App Password.
        <a href="https://myaccount.google.com/apppasswords" target="_blank" style="color:#93c5fd;">Get App Password</a>
      </div>
      <div class="form-row">
        <div class="form-group"><label>SMTP Host</label><input type="text" name="smtp_host" class="form-control" value="<?php echo sv($allSettings,'smtp_host','smtp.gmail.com'); ?>"></div>
        <div class="form-group"><label>SMTP Port</label><input type="number" name="smtp_port" class="form-control" value="<?php echo sv($allSettings,'smtp_port','587'); ?>"></div>
      </div>
      <div class="form-row">
        <div class="form-group"><label>SMTP Username / Email</label><input type="email" name="smtp_username" class="form-control" value="<?php echo sv($allSettings,'smtp_username'); ?>"></div>
        <div class="form-group"><label>SMTP Password / App Password</label><input type="password" name="smtp_password" class="form-control" value="<?php echo sv($allSettings,'smtp_password'); ?>" placeholder="Enter app password"></div>
        <div class="form-group"><label>Sender Name</label><input type="text" name="smtp_from_name" class="form-control" value="<?php echo sv($allSettings,'smtp_from_name','RFID Attendance'); ?>"></div>
      </div>
    </div>
  </div>

  <div class="card">
    <div class="card-header">
      <span class="card-title">&#x1F4F1; SMS Notification (Philsms PH)</span>
      <label style="display:flex;align-items:center;gap:8px;font-size:13px;color:var(--light);cursor:pointer;">
        <input type="checkbox" name="sms_notify" value="1" <?php echo ($allSettings['sms_notify']??'0')==='1'?'checked':''; ?>>
        Enable SMS Notifications
      </label>
    </div>
    <div class="card-body">
      <div class="alert alert-info" style="margin-bottom:16px;font-size:13px;">
        &#x1F4A1; Philsms API URL: <code style="color:#93c5fd;">https://dashboard.philsms.com/api/v3/sms/send</code><br>
        Get API Token: <a href="https://dashboard.philsms.com/developers" target="_blank" style="color:#93c5fd;">Philsms Dashboard</a>
        &#x2192; Developers &#x2192; API Token<br>
        Default Sender ID: <code style="color:#93c5fd;">PhilSMS</code> (no approval needed!)
      </div>
      <div class="form-row">
        <div class="form-group">
          <label>SMS API URL</label>
          <input type="url" name="sms_api_url" class="form-control"
                 value="<?php echo sv($allSettings,'sms_api_url','https://dashboard.philsms.com/api/v3/sms/send'); ?>">
        </div>
        <div class="form-group">
          <label>API Token (Bearer)</label>
          <input type="text" name="sms_api_key" class="form-control"
                 value="<?php echo sv($allSettings,'sms_api_key'); ?>"
                 placeholder="e.g. 2709|xxxxxxxxxxxxxxxx">
        </div>
        <div class="form-group">
          <label>Sender ID <small style="color:var(--muted);">(use <strong>PhilSMS</strong> if no custom)</small></label>
          <input type="text" name="sms_sender" class="form-control"
                 value="<?php echo sv($allSettings,'sms_sender','PhilSMS'); ?>"
                 placeholder="PhilSMS">
        </div>
      </div>

      <div style="margin-top:16px;padding:16px;background:rgba(255,255,255,0.03);border-radius:8px;border:1px solid rgba(255,255,255,0.08);">
        <p style="margin:0 0 6px;font-size:13px;font-weight:600;">&#x1F9EA; Test SMS</p>
        <p style="font-size:12px;color:var(--muted);margin:0 0 10px;">
          <strong>Save Settings first</strong> before testing. Format: <code>09XXXXXXXXX</code>
        </p>

        <!-- Status indicators -->
        <div style="margin-bottom:12px;font-size:12px;display:flex;gap:16px;">
          <span>API Token:
            <strong style="color:<?php echo empty($allSettings['sms_api_key']) ? '#f87171' : '#4ade80'; ?>">
              <?php echo empty($allSettings['sms_api_key']) ? '&#x274C; Not set' : '&#x2705; ' . substr($allSettings['sms_api_key'],0,6).'...'; ?>
            </strong>
          </span>
          <span>Sender ID:
            <strong style="color:<?php echo empty($allSettings['sms_sender']) ? '#f87171' : '#4ade80'; ?>">
              <?php echo empty($allSettings['sms_sender']) ? '&#x274C; Not set' : '&#x2705; '.htmlspecialchars($allSettings['sms_sender']); ?>
            </strong>
          </span>
        </div>

        <div style="display:flex;gap:10px;align-items:flex-end;">
          <div class="form-group" style="margin:0;flex:1;">
            <label style="font-size:12px;">PH Mobile Number</label>
            <input type="text" name="test_phone" class="form-control" placeholder="09171234567" maxlength="11">
          </div>
          <button type="submit" name="test_sms" value="1" class="btn btn-ghost" style="white-space:nowrap;">
            &#x1F4E4; Send Test SMS
          </button>
        </div>
      </div>
    </div>
  </div>

  <div class="card">
    <div class="card-header"><span class="card-title">&#x1F512; Hardware &amp; Security</span></div>
    <div class="card-body">
      <div class="form-row">
        <div class="form-group">
          <label>NodeMCU API Key <span style="color:#f87171;">*</span></label>
          <input type="text" name="api_key" class="form-control mono" value="<?php echo sv($allSettings,'api_key','rfid2024secretkey'); ?>">
          <small style="color:var(--muted);font-size:11px;">Must match the API_KEY in your NodeMCU sketch.</small>
        </div>
        <div class="form-group">
          <label>Default Late Grace Period (minutes)</label>
          <input type="number" name="late_grace_minutes" class="form-control" value="<?php echo sv($allSettings,'late_grace_minutes','15'); ?>" min="0" max="60">
        </div>
      </div>
    </div>
  </div>

  <div style="display:flex;justify-content:flex-end;gap:10px;">
    <a href="?" class="btn btn-ghost">Reset</a>
    <button type="submit" class="btn btn-primary">&#x1F4BE; Save Settings</button>
  </div>

</div>
</form>

<script>
function toggleSidebar() { document.getElementById('sidebar').classList.toggle('open'); }
function updateClock() {
  var el = document.getElementById('topbar-clock');
  if (el) el.textContent = new Date().toLocaleTimeString('en-PH',{hour:'2-digit',minute:'2-digit',second:'2-digit'});
}
setInterval(updateClock, 1000); updateClock();
</script>
<?php include __DIR__ . '/../includes/footer.php'; ?>