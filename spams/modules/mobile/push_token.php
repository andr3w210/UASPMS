<?php
require_once __DIR__ . '/../../app/config/init.php';
require_login();

header('Content-Type: application/json; charset=utf-8');

if (strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET')) !== 'POST') {
    http_response_code(405);
    header('Allow: POST');
    echo json_encode(['ok' => false, 'message' => 'Invalid request method.']);
    exit;
}

$request = request_schema_enforce([
    'token' => [
        'type' => 'string',
        'required' => true,
        'min' => 40,
        'max' => 2048,
        'pattern' => '/^[\x21-\x7E]+$/',
    ],
], null, true);

$token = trim((string) $request['data']['token']);
$tokenHash = hash('sha256', $token);
$userId = (int) (current_user_id() ?? 0);
$db = db();
if (!$db || $userId <= 0) {
    http_response_code(503);
    echo json_encode(['ok' => false, 'message' => 'Push registration is temporarily unavailable.']);
    exit;
}

$stmt = $db->prepare(
    'INSERT INTO mobile_push_tokens (user_id, token_hash, token, is_active, last_seen_at)
     VALUES (?, ?, ?, 1, NOW())
     ON DUPLICATE KEY UPDATE user_id = VALUES(user_id), token = VALUES(token), is_active = 1, last_seen_at = NOW()'
);
if (!$stmt) {
    http_response_code(500);
    echo json_encode(['ok' => false, 'message' => 'Push registration is temporarily unavailable.']);
    exit;
}

$stmt->bind_param('iss', $userId, $tokenHash, $token);
$ok = $stmt->execute();
$stmt->close();
if (!$ok) {
    http_response_code(500);
    echo json_encode(['ok' => false, 'message' => 'Push registration is temporarily unavailable.']);
    exit;
}

echo json_encode(['ok' => true]);
