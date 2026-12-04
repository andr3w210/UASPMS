<?php

function spams_request_is_https(array $server, bool $trustedProxy): bool
{
    $directHttps = (!empty($server['HTTPS']) && strtolower((string) $server['HTTPS']) !== 'off')
        || (isset($server['SERVER_PORT']) && (string) $server['SERVER_PORT'] === '443');
    $forwardedProto = strtolower(trim((string) ($server['HTTP_X_FORWARDED_PROTO'] ?? '')));
    return $directHttps || ($trustedProxy && $forwardedProto === 'https');
}
