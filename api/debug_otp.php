<?php
/**
 * Developer helper endpoint to retrieve simulated OTP for local testing.
 * Strictly forbidden in production (checks DEBUG_MODE).
 */

require_once __DIR__ . '/../config.php';

if (!DEBUG_MODE) {
    send_json(['error' => 'Forbidden: Debug mode is disabled.'], 403);
}

$email = $_GET['email'] ?? '';

if (empty($email)) {
    send_json(['error' => 'Email parameter is required'], 400);
}

$db = get_db();
$stmt = $db->prepare("
    SELECT otp_code, expires_at 
    FROM otp_verification 
    WHERE email = :email AND verified = 0 AND expires_at > CURRENT_TIMESTAMP 
    ORDER BY id DESC LIMIT 1
");
$stmt->execute([':email' => $email]);
$record = $stmt->fetch();

if ($record) {
    send_json([
        'otp' => $record['otp_code'],
        'expires' => $record['expires_at']
    ]);
} else {
    send_json(['otp' => null, 'message' => 'No active OTP found for this email.']);
}
