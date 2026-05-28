<?php
require_once __DIR__ . '/config.php';

// Load PHPMailer if available
if (file_exists(__DIR__ . '/../vendor/autoload.php')) {
    require_once __DIR__ . '/../vendor/autoload.php';
    define('PHPMAILER_AVAILABLE', true);
} else {
    define('PHPMAILER_AVAILABLE', false);
}

// ── Main notification dispatcher 
function sendAttendanceNotification(array $data): void {
    $emailEnabled = getSetting('email_notify', '1') === '1';
    $smsEnabled   = getSetting('sms_notify',   '0') === '1';

    if ($emailEnabled && !empty($data['email'])) {
        sendEmailNotification($data);
    }
    if ($emailEnabled && !empty($data['parent_email'])) {
        sendEmailNotification($data, $data['parent_email'], true);
    }
    if ($smsEnabled && !empty($data['phone'])) {
        sendSmsNotification($data, $data['phone']);
    }
    if ($smsEnabled && !empty($data['parent_phone'])) {
        sendSmsNotification($data, $data['parent_phone']);
    }
}

// ── Email Notification 
function sendEmailNotification(array $data, string $override_email = '', bool $isParent = false): bool {
    $to        = $override_email ?: $data['email'];
    $recipient = $isParent ? 'Parent/Guardian of ' . $data['student_name'] : $data['student_name'];
    $subject   = "Attendance Confirmation - " . $data['subject_code'];
    $body      = buildEmailBody($data, $recipient, $isParent);

    if (PHPMAILER_AVAILABLE) {
        return sendViaPHPMailer($to, $subject, $body, (int)($data['student_id'] ?? 0));
    } else {
        $headers  = "MIME-Version: 1.0\r\n";
        $headers .= "Content-type: text/html; charset=UTF-8\r\n";
        $headers .= "From: " . getSetting('smtp_from_name') . " <" . getSetting('smtp_username') . ">\r\n";
        $sent = mail($to, $subject, $body, $headers);
        safeLogNotification((int)($data['student_id'] ?? 0), 'email', $to, $subject, $body, $sent ? 'sent' : 'failed');
        return (bool)$sent;
    }
}

// ── Build Email Body 
function buildEmailBody(array $d, string $recipient, bool $isParent): string {
    $statusColor = $d['status'] === 'Late' ? '#f59e0b' : '#22c55e';
    $schoolName  = getSetting('school_name', 'School Attendance System');

    return "<!DOCTYPE html>
<html>
<head><meta charset='UTF-8'></head>
<body style='font-family:Arial,sans-serif;background:#f5f5f5;margin:0;padding:20px;'>
<div style='max-width:600px;margin:0 auto;background:#fff;border-radius:10px;overflow:hidden;box-shadow:0 2px 10px rgba(0,0,0,0.1);'>
  <div style='background:#1e3a5f;padding:30px 40px;text-align:center;'>
    <h1 style='color:#fff;margin:0;font-size:22px;'>Attendance Confirmation</h1>
    <p style='color:#93c5fd;margin:5px 0 0;'>" . htmlspecialchars($schoolName) . "</p>
  </div>
  <div style='padding:40px;'>
    <p style='color:#374151;font-size:15px;'>Dear <strong>" . htmlspecialchars($recipient) . "</strong>,</p>
    <p style='color:#374151;'>Attendance has been recorded with the following details:</p>
    <div style='background:#f8fafc;border-left:4px solid " . $statusColor . ";padding:20px;border-radius:6px;margin:20px 0;'>
      <table style='width:100%;border-collapse:collapse;'>
        <tr><td style='padding:8px 0;color:#6b7280;width:40%;'>Student</td>
            <td style='padding:8px 0;color:#111827;font-weight:bold;'>" . htmlspecialchars($d['student_name']) . "</td></tr>
        <tr><td style='padding:8px 0;color:#6b7280;'>Subject</td>
            <td style='padding:8px 0;color:#111827;'>" . htmlspecialchars($d['subject']) . " (" . htmlspecialchars($d['subject_code']) . ")</td></tr>
        <tr><td style='padding:8px 0;color:#6b7280;'>Faculty</td>
            <td style='padding:8px 0;color:#111827;'>" . htmlspecialchars($d['faculty'] ?? '') . "</td></tr>
        <tr><td style='padding:8px 0;color:#6b7280;'>Time</td>
            <td style='padding:8px 0;color:#111827;'>" . htmlspecialchars($d['time']) . "</td></tr>
        <tr><td style='padding:8px 0;color:#6b7280;'>Status</td>
            <td style='padding:8px 0;'>
              <span style='background:" . $statusColor . ";color:#fff;padding:3px 12px;border-radius:20px;font-size:13px;font-weight:bold;'>
                " . htmlspecialchars($d['status']) . "
              </span>
            </td></tr>
      </table>
    </div>
    <p style='color:#6b7280;font-size:13px;'>This is an automated message. Please do not reply.</p>
  </div>
  <div style='background:#f8fafc;padding:20px 40px;text-align:center;border-top:1px solid #e5e7eb;'>
    <p style='color:#9ca3af;font-size:12px;margin:0;'>
      &copy; " . date('Y') . " " . htmlspecialchars($schoolName) . " - RFID Attendance System
    </p>
  </div>
</div>
</body></html>";
}

// ── Send via PHPMailer
function sendViaPHPMailer(string $to, string $subject, string $body, int $studentId): bool {
    try {
        $mail = new PHPMailer\PHPMailer\PHPMailer(true);
        $mail->isSMTP();
        $mail->Host       = getSetting('smtp_host', 'smtp.gmail.com');
        $mail->SMTPAuth   = true;
        $mail->Username   = getSetting('smtp_username');
        $mail->Password   = getSetting('smtp_password');
        $mail->SMTPSecure = PHPMailer\PHPMailer\PHPMailer::ENCRYPTION_STARTTLS;
        $mail->Port       = (int)getSetting('smtp_port', '587');
        $mail->setFrom(getSetting('smtp_username'), getSetting('smtp_from_name', 'RFID Attendance'));
        $mail->addAddress($to);
        $mail->isHTML(true);
        $mail->Subject = $subject;
        $mail->Body    = $body;
        $mail->send();
        safeLogNotification($studentId, 'email', $to, $subject, $body, 'sent');
        return true;
    } catch (Exception $e) {
        safeLogNotification($studentId, 'email', $to, $subject, $body, 'failed');
        error_log("Email failed: " . $e->getMessage());
        return false;
    }
}

// ── SMS Notification 
function sendSmsNotification(array $data, string $phone): bool {
    $message   = ($data['student_name'] ?? 'Student') . " attended "
               . ($data['subject_code'] ?? '') . " at "
               . ($data['time'] ?? '') . ". Status: "
               . ($data['status'] ?? '') . ".";

    $apiKey    = getSetting('sms_api_key');
    $apiUrl    = getSetting('sms_api_url', 'https://dashboard.philsms.com/api/v3/sms/send');
    $senderId  = getSetting('sms_sender', 'PhilSMS');
    $studentId = (int)($data['student_id'] ?? 0);

    // Guard: skip if credentials not configured
    if (empty($apiKey) || empty($apiUrl)) {
        error_log("SMS skipped — sms_api_key or sms_api_url not configured.");
        safeLogNotification($studentId, 'sms', $phone, 'SMS Notification', $message, 'failed');
        return false;
    }

    // ── Normalize PH number
    $phone = preg_replace('/[^0-9]/', '', $phone);

    if (strlen($phone) === 10 && substr($phone, 0, 1) === '9') {
        $phone = '0' . $phone;
    }
    if (strlen($phone) === 11 && substr($phone, 0, 2) === '09') {
        $phone = '63' . substr($phone, 1);
    }

    // Validate final format
    if (!preg_match('/^639\d{9}$/', $phone)) {
        error_log("SMS skipped — invalid PH number: $phone");
        safeLogNotification($studentId, 'sms', $phone, 'SMS Notification', $message, 'failed');
        return false;
    }

    // ── POST to Philsms
    $payload = json_encode([
        'recipient' => $phone,
        'sender_id' => $senderId,
        'type'      => 'plain',
        'message'   => $message,
    ]);

    $ch = curl_init($apiUrl);
    curl_setopt_array($ch, [
        CURLOPT_POST           => true,
        CURLOPT_POSTFIELDS     => $payload,
        CURLOPT_HTTPHEADER     => [
            'Content-Type: application/json',
            'Accept: application/json',
            'Authorization: Bearer ' . $apiKey,
        ],
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT        => 15,
        CURLOPT_SSL_VERIFYPEER => true,
    ]);

    $response = curl_exec($ch);
    $curlErr  = curl_error($ch);
    $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    if ($curlErr !== '') {
        error_log("SMS cURL error: $curlErr");
        safeLogNotification($studentId, 'sms', $phone, 'SMS Notification', $message, 'failed');
        return false;
    }

    // Philsms returns HTTP 200 + { "status": "success" } on success
    $result = json_decode($response, true);
    $ok     = ($httpCode === 200 && isset($result['status']) && $result['status'] === 'success');

    safeLogNotification($studentId, 'sms', $phone, 'SMS Notification', $message, $ok ? 'sent' : 'failed');

    if (!$ok) {
        error_log("SMS failed (HTTP $httpCode): $response");
    }

    return $ok;
}

// ── Safe log — handles student_id = 0 (test SMS) ─────────────
function safeLogNotification(int $studentId, string $type, string $recipient, ?string $subject, string $body, string $status): void {
    try {
        $db = getDB();

        if ($studentId > 0) {
            $db->prepare("
                INSERT INTO notification_logs (student_id, type, recipient, subject, body, status, sent_at)
                VALUES (?, ?, ?, ?, ?, ?, ?)
            ")->execute([
                $studentId, $type, $recipient, $subject, $body, $status,
                $status === 'sent' ? date('Y-m-d H:i:s') : null
            ]);
        } else {
            // Test SMS — use NULL for student_id to avoid FK constraint
            $db->prepare("
                INSERT INTO notification_logs (student_id, type, recipient, subject, body, status, sent_at)
                VALUES (NULL, ?, ?, ?, ?, ?, ?)
            ")->execute([
                $type, $recipient, $subject, $body, $status,
                $status === 'sent' ? date('Y-m-d H:i:s') : null
            ]);
        }
    } catch (Exception $e) {
        error_log("logNotification failed: " . $e->getMessage());
    }
}

// Keep old function name as alias for backward compatibility
function logNotification(int $studentId, string $type, string $recipient, ?string $subject, string $body, string $status): void {
    safeLogNotification($studentId, $type, $recipient, $subject, $body, $status);
}