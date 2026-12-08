<?php

// Application constants
define('APP_VERSION', 'v2.0');
define('APP_ROOT', dirname(__DIR__, 2) . DIRECTORY_SEPARATOR);

if (!function_exists('spams_load_env')) {
    function spams_load_env(string $envPath): void
    {
        static $loaded = false;

        if ($loaded || !is_file($envPath) || !is_readable($envPath)) {
            return;
        }

        $lines = file($envPath, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
        if ($lines === false) {
            return;
        }

        foreach ($lines as $line) {
            $line = trim($line);
            if ($line === '' || str_starts_with($line, '#') || strpos($line, '=') === false) {
                continue;
            }

            [$name, $value] = array_map('trim', explode('=', $line, 2));
            if ($name === '') {
                continue;
            }

            if (
                (isset($_ENV[$name]) && $_ENV[$name] !== '') ||
                (isset($_SERVER[$name]) && $_SERVER[$name] !== '') ||
                getenv($name) !== false
            ) {
                continue;
            }

            if (
                (str_starts_with($value, '"') && str_ends_with($value, '"')) ||
                (str_starts_with($value, "'") && str_ends_with($value, "'"))
            ) {
                $value = substr($value, 1, -1);
            }

            $_ENV[$name] = $value;
            $_SERVER[$name] = $value;
            putenv($name . '=' . $value);
        }

        $loaded = true;
    }
}

if (!function_exists('spams_env')) {
    function spams_env(string $key, ?string $default = null): ?string
    {
        $value = $_ENV[$key] ?? $_SERVER[$key] ?? getenv($key);
        if ($value === false || $value === null || $value === '') {
            return $default;
        }

        return (string) $value;
    }
}

if (!function_exists('spams_required_env')) {
    function spams_required_env(string $key): string
    {
        $value = spams_env($key);
        if ($value !== null && trim($value) !== '') {
            return $value;
        }

        $message = 'Missing required environment setting: ' . $key . '. Copy .env.example to .env and set production-safe values.';
        error_log($message);
        if (PHP_SAPI === 'cli') {
            throw new RuntimeException($message);
        }

        http_response_code(500);
        exit($message);
    }
}

if (!function_exists('spams_assert_safe_db_credentials')) {
    function spams_assert_safe_db_credentials(string $label, string $username, string $password): void
    {
        $username = trim($username);
        $password = trim($password);
        $unsafe = [];

        if ($username === '') {
            $unsafe[] = 'blank username';
        }
        if ($password === '') {
            $unsafe[] = 'blank password';
        }
        if (strcasecmp($username, 'root') === 0) {
            $unsafe[] = 'root database user';
        }
        if (in_array($password, ['CHANGE_ME_STRONG_PASSWORD', 'password', 'root', 'admin'], true)) {
            $unsafe[] = 'placeholder or weak password';
        }

        if (!$unsafe) {
            return;
        }

        $message = 'Unsafe ' . $label . ' database credentials are not allowed: ' . implode(', ', $unsafe) . '. Create a named least-privilege MySQL user with a strong password and update .env.';
        error_log($message);
        if (PHP_SAPI === 'cli') {
            throw new RuntimeException($message);
        }

        http_response_code(500);
        exit($message);
    }
}

spams_load_env(APP_ROOT . '.env');

// Database
$dbUser = spams_required_env('DB_USER');
$dbPass = spams_required_env('DB_PASS');
spams_assert_safe_db_credentials('primary', $dbUser, $dbPass);

define('DB_HOST', spams_env('DB_HOST', '127.0.0.1'));
define('DB_NAME', spams_env('DB_NAME', 'spamsdb'));
define('DB_USER', $dbUser);
define('DB_PASS', $dbPass);
define('DB_ADMIN_USER', (string) spams_env('DB_ADMIN_USER', ''));
define('DB_ADMIN_PASS', (string) spams_env('DB_ADMIN_PASS', ''));
define('AUDIT_MAINT_DB_USER', (string) spams_env('AUDIT_MAINT_DB_USER', ''));
define('AUDIT_MAINT_DB_PASS', (string) spams_env('AUDIT_MAINT_DB_PASS', ''));

define('TRIP_DB_ENABLED', filter_var(spams_env('TRIP_DB_ENABLED', '0'), FILTER_VALIDATE_BOOLEAN));
$tripDbUser = spams_env('TRIP_DB_USER', DB_USER);
$tripDbPass = spams_env('TRIP_DB_PASS', DB_PASS);
if (TRIP_DB_ENABLED) {
    spams_assert_safe_db_credentials('trip', $tripDbUser, $tripDbPass);
}

define('TRIP_DB_HOST', spams_env('TRIP_DB_HOST', DB_HOST));
define('TRIP_DB_NAME', spams_env('TRIP_DB_NAME', 'uaspms_tripdb'));
define('TRIP_DB_USER', $tripDbUser);
define('TRIP_DB_PASS', $tripDbPass);

// Misc
define('APP_NAME', spams_env('APP_NAME', 'University of Antique'));
$configuredAppUrl = trim((string) spams_env('APP_URL', ''));
$configuredAppUrlParts = $configuredAppUrl !== '' ? parse_url($configuredAppUrl) : false;
if (
    !filter_var($configuredAppUrl, FILTER_VALIDATE_URL)
    || !is_array($configuredAppUrlParts)
    || strtolower((string) ($configuredAppUrlParts['scheme'] ?? '')) !== 'https'
) {
    $configuredAppUrl = 'https://localhost';
}
define('APP_URL', rtrim($configuredAppUrl, '/'));
define('BASE_URL', rtrim((string) spams_env('BASE_URL', '/UASPMS/spams'), '/'));
define('FORCE_HTTPS', filter_var(spams_env('FORCE_HTTPS', '0'), FILTER_VALIDATE_BOOLEAN));
define('TRUSTED_PROXY', filter_var(spams_env('TRUSTED_PROXY', '0'), FILTER_VALIDATE_BOOLEAN));
define('LOGO_PATH', BASE_URL . '/assets/img/ua-logo.png');
define('TIMEZONE', spams_env('TIMEZONE', 'Asia/Manila'));
define('LOW_STOCK_THRESHOLD', (int) spams_env('LOW_STOCK_THRESHOLD', '5'));

// Uploads
define('UPLOADS_DIR', APP_ROOT . 'uploads' . DIRECTORY_SEPARATOR);

// Local OCR executable; blank uses PATH or the standard Windows installation path.
define('TESSERACT_PATH', trim((string) spams_env('TESSERACT_PATH', '')));
define('OPENAI_API_KEY', spams_env('OPENAI_API_KEY', ''));
define('ANTHROPIC_API_KEY', spams_env('ANTHROPIC_API_KEY', ''));

?>
