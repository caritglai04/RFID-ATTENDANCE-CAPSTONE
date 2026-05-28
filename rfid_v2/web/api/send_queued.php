<?php

error_reporting(0);
ini_set('display_errors', 0);
require_once __DIR__ . '/../includes/config.php';

// Security
$key = $_GET['key'] ?? '';
if ($key !== getSetting('api_key', 'rfid2024secretkey')) {
    http_response_code(401);
    die(json_encode(['error' => 'Unauthorized']));
}

// Check internet
$hasInternet = hasInternetConnection(3);

if (!$hasInternet) {
    header('Content-Type: application/json');
    die(json_encode([
        'status'  => 'no_internet',
        'message' => 'No internet connection. Try again later.'
    ]));
}

// Load notifications
if (!file_exists(__DIR__ . '/../includes/notifications.php')) {
    die(json_encode(['error' => 'notifications.php not found']));
}
require_once __DIR__ . '/../includes/notifications.php';

$db = getDB();

// Get pending notifications — max 50 at a time
$stmt = $db->query("
    SELECT * FROM notification_logs
    WHERE status = 'pending'
    ORDER BY created_at ASC
    LIMIT 50
");
$pending = $stmt->fetchAll();

if (empty($pending)) {
    header('Content-Type: application/json');
    die(json_encode([
        'status'  => 'ok',
        'message' => 'No pending notifications.',
        'sent'    => 0
    ]));
}

$sent   = 0;
$failed = 0;
$log    = [];

foreach ($pending as $notif) {
    $data = json_decode($notif['body'], true);
    if (!$data) {
        $db->prepare("UPDATE notification_logs SET status='failed' WHERE id=?")->execute([$notif['id']]);
        $failed++;
        continue;
    }

    try {
        if ($notif['type'] === 'email') {
            $isParent = (!empty($data['parent_email']) && $notif['recipient'] === $data['parent_email']);
            $ok = sendEmailNotification($data, $notif['recipient'], $isParent);
            if ($ok) {
                $db->prepare("UPDATE notification_logs SET status='sent', sent_at=NOW() WHERE id=?")
                  ->execute([$notif['id']]);
                $sent++;
                $log[] = "✅ Email sent to: " . $notif['recipient'];
            } else {
                $db->prepare("UPDATE notification_logs SET status='failed' WHERE id=?")
                  ->execute([$notif['id']]);
                $failed++;
                $log[] = "❌ Email failed: " . $notif['recipient'];
            }

        } elseif ($notif['type'] === 'sms') {
            $ok = sendSmsNotification($data, $notif['recipient']);
            if ($ok) {
                $db->prepare("UPDATE notification_logs SET status='sent', sent_at=NOW() WHERE id=?")
                  ->execute([$notif['id']]);
                $sent++;
                $log[] = "✅ SMS sent to: " . $notif['recipient'];
            } else {
                $db->prepare("UPDATE notification_logs SET status='failed' WHERE id=?")
                  ->execute([$notif['id']]);
                $failed++;
                $log[] = "❌ SMS failed: " . $notif['recipient'];
            }
        }

        delay_ms(500); // small delay between sends

    } catch (Exception $e) {
        $db->prepare("UPDATE notification_logs SET status='failed' WHERE id=?")
           ->execute([$notif['id']]);
        $failed++;
        $log[] = "❌ Failed: " . $notif['recipient'] . " — " . $e->getMessage();
    }
}

// Count remaining pending
$remaining = $db->query("SELECT COUNT(*) FROM notification_logs WHERE status='pending'")->fetchColumn();

header('Content-Type: application/json');
echo json_encode([
    'status'    => 'done',
    'sent'      => $sent,
    'failed'    => $failed,
    'remaining' => (int)$remaining,
    'log'       => $log,
], JSON_PRETTY_PRINT);

function delay_ms(int $ms): void {
    usleep($ms * 1000);
}