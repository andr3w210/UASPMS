<?php

function mobile_push_base64url(string $value): string
{
    return rtrim(strtr(base64_encode($value), '+/', '-_'), '=');
}

function mobile_push_http_post(string $url, array $headers, string $body): array
{
    $context = stream_context_create([
        'http' => [
            'method' => 'POST',
            'header' => implode("\r\n", $headers),
            'content' => $body,
            'timeout' => 5,
            'ignore_errors' => true,
        ],
        'ssl' => [
            'verify_peer' => true,
            'verify_peer_name' => true,
        ],
    ]);
    $response = @file_get_contents($url, false, $context);
    $statusLine = $http_response_header[0] ?? '';
    preg_match('/\s(\d{3})\s/', $statusLine, $matches);
    return [(int) ($matches[1] ?? 0), is_string($response) ? $response : ''];
}

function mobile_push_access_token(array $serviceAccount): ?string
{
    $clientEmail = trim((string) ($serviceAccount['client_email'] ?? ''));
    $privateKey = (string) ($serviceAccount['private_key'] ?? '');
    if ($clientEmail === '' || $privateKey === '' || !function_exists('openssl_sign')) {
        return null;
    }

    $now = time();
    $claims = [
        'iss' => $clientEmail,
        'scope' => 'https://www.googleapis.com/auth/firebase.messaging',
        'aud' => 'https://oauth2.googleapis.com/token',
        'iat' => $now,
        'exp' => $now + 3600,
    ];
    $unsigned = mobile_push_base64url((string) json_encode(['alg' => 'RS256', 'typ' => 'JWT']))
        . '.' . mobile_push_base64url((string) json_encode($claims));
    $signature = '';
    if (!openssl_sign($unsigned, $signature, $privateKey, OPENSSL_ALGO_SHA256)) {
        return null;
    }

    $assertion = $unsigned . '.' . mobile_push_base64url($signature);
    [$status, $body] = mobile_push_http_post(
        'https://oauth2.googleapis.com/token',
        ['Content-Type: application/x-www-form-urlencoded'],
        http_build_query([
            'grant_type' => 'urn:ietf:params:oauth:grant-type:jwt-bearer',
            'assertion' => $assertion,
        ])
    );
    $payload = json_decode($body, true);
    return $status >= 200 && $status < 300 && is_array($payload)
        ? (string) ($payload['access_token'] ?? '') ?: null
        : null;
}

function mobile_push_send_direct_message(mysqli $db, int $recipientUserId, int $senderUserId): void
{
    $stmt = $db->prepare('SELECT token_hash, token FROM mobile_push_tokens WHERE user_id = ? AND is_active = 1');
    if (!$stmt) {
        return;
    }
    $stmt->bind_param('i', $recipientUserId);
    $stmt->execute();
    $result = $stmt->get_result();
    $tokens = $result ? $result->fetch_all(MYSQLI_ASSOC) : [];
    $stmt->close();
    if (!$tokens) {
        return;
    }

    $credentialsPath = trim((string) spams_env('FCM_SERVICE_ACCOUNT_PATH', ''));
    if ($credentialsPath === '' || !is_file($credentialsPath) || !is_readable($credentialsPath)) {
        return;
    }
    $serviceAccount = json_decode((string) @file_get_contents($credentialsPath), true);
    if (!is_array($serviceAccount)) {
        error_log('Mobile push: service-account configuration is invalid.');
        return;
    }
    $projectId = trim((string) ($serviceAccount['project_id'] ?? ''));
    $accessToken = mobile_push_access_token($serviceAccount);
    if ($projectId === '' || $accessToken === null) {
        error_log('Mobile push: Firebase access token could not be obtained.');
        return;
    }

    $title = 'New message in UASPMS';
    $body = 'You have a new direct message. Open UASPMS to read it.';
    $endpoint = 'https://fcm.googleapis.com/v1/projects/' . rawurlencode($projectId) . '/messages:send';
    foreach ($tokens as $device) {
        $payload = json_encode([
            'message' => [
                'token' => (string) $device['token'],
                'data' => [
                    'title' => $title,
                    'body' => $body,
                    'sender_id' => (string) $senderUserId,
                ],
                'android' => ['priority' => 'HIGH'],
            ],
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        if (!is_string($payload)) {
            continue;
        }
        [$status, $responseBody] = mobile_push_http_post(
            $endpoint,
            ['Content-Type: application/json', 'Authorization: Bearer ' . $accessToken],
            $payload
        );
        if ($status >= 200 && $status < 300) {
            continue;
        }
        if (str_contains($responseBody, 'UNREGISTERED')) {
            $deactivate = $db->prepare('UPDATE mobile_push_tokens SET is_active = 0 WHERE token_hash = ?');
            if ($deactivate) {
                $tokenHash = (string) $device['token_hash'];
                $deactivate->bind_param('s', $tokenHash);
                $deactivate->execute();
                $deactivate->close();
            }
            continue;
        }
        error_log('Mobile push: FCM delivery failed with HTTP ' . $status . '.');
    }
}
