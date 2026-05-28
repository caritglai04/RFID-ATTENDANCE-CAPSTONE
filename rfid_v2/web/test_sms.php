<?php

$apiKey  = '9a7dddf06d894e48f4a92e9672163f92';
$phone   = '09300179508'; // iyong phone number
$message = 'Test SMS from RFID Attendance';
$sender  = 'SEMAPHORE';

$payload = json_encode([
    'apikey'     => $apiKey,
    'number'     => $phone,
    'message'    => $message,
    'sendername' => $sender,
]);

$ch = curl_init('https://api.semaphore.co/api/v4/messages');
curl_setopt_array($ch, [
    CURLOPT_POST           => true,
    CURLOPT_POSTFIELDS     => $payload,
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_TIMEOUT        => 30,
    CURLOPT_HTTPHEADER     => ['Content-Type: application/json'],
]);
$response = curl_exec($ch);
$httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
$error    = curl_error($ch);
curl_close($ch);

echo "<h3>Result:</h3>";
echo "HTTP Code: <strong>$httpCode</strong><br><br>";
echo "cURL Error: <strong>" . ($error ?: 'None') . "</strong><br><br>";
echo "Response: <pre>$response</pre>";
?>