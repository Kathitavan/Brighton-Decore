<?php
declare(strict_types=1);

require_once __DIR__ . '/env.php';

$privateRoot = dirname(__DIR__);

// Load .env from private root (outside public_html in recommended Hostinger setup)
loadEnvFile($privateRoot . '/.env');

$timezone = envValue('APP_TIMEZONE', 'America/Regina');
if (@date_default_timezone_set($timezone) === false) {
    date_default_timezone_set('UTC');
    $timezone = 'UTC';
}

$allowedOriginsRaw = envValue('ALLOWED_ORIGINS', '');
$allowedOrigins = array_values(array_filter(array_map(
    static fn(string $origin): string => rtrim(trim($origin), '/'),
    explode(',', $allowedOriginsRaw)
)));

return [
    'app' => [
        'env' => envValue('APP_ENV', 'production'),
        'url' => rtrim(envValue('APP_URL', ''), '/'),
        'timezone' => $timezone,
        'private_root' => $privateRoot,
        'logs_dir' => $privateRoot . '/storage/logs',
        'business_name' => 'Brighton Decor Ltd',
        'business_phone' => '+1 (306) 580-6476',
        'business_address' => '2911B Cleveland Ave, Saskatoon, SK S7K 8A9',
        'business_email_display' => 'Shoieb@brightondecor.co',
    ],
    'db' => [
        'host' => envValue('DB_HOST', 'localhost'),
        'port' => (int)envValue('DB_PORT', '3306'),
        'name' => envValue('DB_NAME', ''),
        'user' => envValue('DB_USER', ''),
        'pass' => envValue('DB_PASS', ''),
        'charset' => 'utf8mb4',
    ],
    'smtp' => [
        'host' => envValue('SMTP_HOST', 'smtp.hostinger.com'),
        'port' => (int)envValue('SMTP_PORT', '465'),
        'encryption' => strtolower(envValue('SMTP_ENCRYPTION', 'ssl')),
        'username' => envValue('SMTP_USERNAME', ''),
        'password' => envValue('SMTP_PASSWORD', ''),
        'from_email' => envValue('SMTP_FROM_EMAIL', envValue('SMTP_USERNAME', '')),
        'from_name' => envValue('SMTP_FROM_NAME', 'Brighton Decor'),
        'admin_email' => envValue('ADMIN_EMAIL', ''),
    ],
    'security' => [
        'csrf_secret' => envValue('CSRF_SECRET', ''),
        'csrf_ttl_seconds' => 7200, // 2 hours
        'allowed_origins' => $allowedOrigins,
        'rate_limit_max_attempts' => max(1, (int)envValue('RATE_LIMIT_MAX_ATTEMPTS', '6')),
        'rate_limit_window_seconds' => max(30, (int)envValue('RATE_LIMIT_WINDOW_SECONDS', '300')),
        'duplicate_window_seconds' => max(30, (int)envValue('DUPLICATE_WINDOW_SECONDS', '300')),
        'max_payload_bytes' => 8 * 1024 * 1024, // 8MB max (handles optional 3D Studio PNG screenshot)
        'max_screenshot_bytes' => 5 * 1024 * 1024,
    ],
];
