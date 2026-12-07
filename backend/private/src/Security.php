<?php
declare(strict_types=1);

namespace BrightonDecor;

use PDO;
use Throwable;

/**
 * Security utilities: headers, CORS, signed double-submit CSRF protection,
 * rate limiting (DB-backed with file fallback), honeypot checks, and escaping.
 */
final class Security
{
    private const CSRF_COOKIE_NAME = 'bd_csrf_sid';

    public static function sendSecurityHeaders(bool $isJson = true): void
    {
        if ($isJson) {
            header('Content-Type: application/json; charset=UTF-8');
        }
        header('X-Content-Type-Options: nosniff');
        header('X-Frame-Options: DENY');
        header('Referrer-Policy: strict-origin-when-cross-origin');
        header('Permissions-Policy: camera=(), microphone=(), geolocation=(), payment=()');
        header("Content-Security-Policy: default-src 'none'; frame-ancestors 'none'; base-uri 'none'");
        header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
        header('Pragma: no-cache');

        if (self::isHttps()) {
            header('Strict-Transport-Security: max-age=31536000; includeSubDomains');
        }
    }

    public static function isHttps(): bool
    {
        if (!empty($_SERVER['HTTPS']) && strtolower((string)$_SERVER['HTTPS']) !== 'off') {
            return true;
        }
        if (isset($_SERVER['SERVER_PORT']) && (int)$_SERVER['SERVER_PORT'] === 443) {
            return true;
        }
        if (!empty($_SERVER['HTTP_X_FORWARDED_PROTO']) && strtolower((string)$_SERVER['HTTP_X_FORWARDED_PROTO']) === 'https') {
            return true;
        }
        return false;
    }

    public static function handleCorsAndPreflight(array $config): bool
    {
        $origin = isset($_SERVER['HTTP_ORIGIN']) ? rtrim(trim((string)$_SERVER['HTTP_ORIGIN']), '/') : '';
        $host = $_SERVER['HTTP_HOST'] ?? '';
        $scheme = self::isHttps() ? 'https' : 'http';
        $sameOrigin = $host !== '' ? ($scheme . '://' . $host) : '';

        $allowedOrigins = $config['security']['allowed_origins'] ?? [];
        if ($sameOrigin !== '') {
            $allowedOrigins[] = $sameOrigin;
        }
        if (!empty($config['app']['url'])) {
            $allowedOrigins[] = $config['app']['url'];
        }

        // In local dev allow localhost Vite port cleanly when APP_ENV !== production
        $isDev = ($config['app']['env'] ?? 'production') !== 'production';

        $originAllowed = false;
        if ($origin !== '') {
            if (in_array($origin, $allowedOrigins, true)) {
                $originAllowed = true;
            } elseif ($isDev && (str_starts_with($origin, 'http://localhost:') || str_starts_with($origin, 'http://127.0.0.1:'))) {
                $originAllowed = true;
            }
        }

        if ($originAllowed) {
            header('Access-Control-Allow-Origin: ' . $origin);
            header('Vary: Origin');
            header('Access-Control-Allow-Credentials: true');
            header('Access-Control-Allow-Methods: GET, POST, OPTIONS');
            header('Access-Control-Allow-Headers: Content-Type, Accept, X-CSRF-Token');
        } elseif ($origin !== '') {
            // Cross-origin request from untrusted domain -> deny preflight/write cleanly
            header('Vary: Origin');
        }

        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'OPTIONS') {
            if ($origin !== '' && !$originAllowed) {
                http_response_code(403);
                echo json_encode(['success' => false, 'error' => 'Origin not permitted.']);
                return true;
            }
            http_response_code(204);
            return true;
        }

        return false;
    }

    public static function getClientIp(): string
    {
        $candidates = [
            $_SERVER['HTTP_CF_CONNECTING_IP'] ?? null,
            $_SERVER['REMOTE_ADDR'] ?? null,
        ];

        // Only inspect X-Forwarded-For as fallback if REMOTE_ADDR is private/proxy
        if (!empty($_SERVER['HTTP_X_FORWARDED_FOR'])) {
            $parts = explode(',', (string)$_SERVER['HTTP_X_FORWARDED_FOR']);
            $candidates[] = trim($parts[0]);
        }

        foreach ($candidates as $ip) {
            if (is_string($ip) && filter_var(trim($ip), FILTER_VALIDATE_IP)) {
                return trim($ip);
            }
        }

        return '0.0.0.0';
    }

    private static function getCsrfSecret(array $config, Logger $logger): string
    {
        $secret = trim((string)($config['security']['csrf_secret'] ?? ''));
        if ($secret === '' || str_contains($secret, 'REPLACE_WITH_')) {
            $logger->warning('security', 'CSRF_SECRET is unset or placeholder; deriving temporary machine fallback key.');
            $material = __FILE__ . '|' . ($config['db']['name'] ?? '') . '|' . ($config['db']['pass'] ?? '');
            return hash('sha256', $material);
        }
        return $secret;
    }

    /**
     * Generates a signed CSRF token paired with an HttpOnly SameSite=Lax cookie.
     */
    public static function issueCsrfToken(array $config, Logger $logger): string
    {
        $sid = $_COOKIE[self::CSRF_COOKIE_NAME] ?? '';
        if (!is_string($sid) || !preg_match('/^[a-f0-9]{32}$/', $sid)) {
            $sid = bin2hex(random_bytes(16));
            setcookie(self::CSRF_COOKIE_NAME, $sid, [
                'expires' => time() + (int)($config['security']['csrf_ttl_seconds'] ?? 7200),
                'path' => '/',
                'secure' => self::isHttps(),
                'httponly' => true,
                'samesite' => 'Lax',
            ]);
        }

        $timestamp = (string)time();
        $nonce = bin2hex(random_bytes(12));
        $secret = self::getCsrfSecret($config, $logger);
        $payload = $sid . '.' . $timestamp . '.' . $nonce;
        $sig = hash_hmac('sha256', $payload, $secret);

        return $timestamp . '.' . $nonce . '.' . $sig;
    }

    /**
     * Verifies X-CSRF-Token header (or _csrf field) against signed cookie & origin.
     */
    public static function verifyCsrfToken(array $config, array $body, Logger $logger): bool
    {
        // Verify Origin or Referer matches allowed origin/same-host when present
        $host = $_SERVER['HTTP_HOST'] ?? '';
        $origin = isset($_SERVER['HTTP_ORIGIN']) ? rtrim(trim((string)$_SERVER['HTTP_ORIGIN']), '/') : '';
        if ($origin !== '') {
            $scheme = self::isHttps() ? 'https' : 'http';
            $sameOrigin = $host !== '' ? ($scheme . '://' . $host) : '';
            $allowed = $config['security']['allowed_origins'] ?? [];
            if ($sameOrigin !== '') {
                $allowed[] = $sameOrigin;
            }
            if (!empty($config['app']['url'])) {
                $allowed[] = $config['app']['url'];
            }
            $isDev = ($config['app']['env'] ?? 'production') !== 'production';
            $devAllowed = $isDev && (str_starts_with($origin, 'http://localhost:') || str_starts_with($origin, 'http://127.0.0.1:'));

            if (!$devAllowed && !in_array($origin, $allowed, true)) {
                $logger->warning('security', 'Rejected request due to untrusted Origin header', ['origin' => $origin]);
                return false;
            }
        }

        $sid = $_COOKIE[self::CSRF_COOKIE_NAME] ?? '';
        $token = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? ($body['_csrf'] ?? '');

        if (!is_string($sid) || !preg_match('/^[a-f0-9]{32}$/', $sid)) {
            return false;
        }
        if (!is_string($token) || substr_count($token, '.') !== 2) {
            return false;
        }

        [$timestamp, $nonce, $sig] = explode('.', $token, 3);
        if (!ctype_digit($timestamp) || !preg_match('/^[a-f0-9]{24}$/', $nonce) || !preg_match('/^[a-f0-9]{64}$/', $sig)) {
            return false;
        }

        $ttl = (int)($config['security']['csrf_ttl_seconds'] ?? 7200);
        $age = time() - (int)$timestamp;
        if ($age < -60 || $age > $ttl) {
            return false;
        }

        $secret = self::getCsrfSecret($config, $logger);
        $expected = hash_hmac('sha256', $sid . '.' . $timestamp . '.' . $nonce, $secret);

        return hash_equals($expected, $sig);
    }

    /**
     * Checks whether the hidden honeypot field was populated by an automated bot.
     */
    public static function isHoneypotTriggered(array $body): bool
    {
        foreach (['website', 'hp', 'honeypot', 'company_url'] as $field) {
            if (isset($body[$field]) && trim((string)$body[$field]) !== '') {
                return true;
            }
        }
        return false;
    }

    /**
     * Persistent IP-based sliding/fixed-window rate limiting using MySQL,
     * with atomic file fallback inside private storage if DB is unavailable.
     */
    public static function enforceRateLimit(?PDO $pdo, string $ip, string $scope, array $config, Logger $logger): bool
    {
        $maxAttempts = (int)($config['security']['rate_limit_max_attempts'] ?? 6);
        $window = (int)($config['security']['rate_limit_window_seconds'] ?? 300);
        $rateKey = hash('sha256', $scope . '|' . $ip);
        $now = time();

        if ($pdo instanceof PDO) {
            try {
                // Opportunistic cleanup of expired buckets
                if (random_int(1, 20) === 1) {
                    $delStmt = $pdo->prepare('DELETE FROM `api_rate_limits` WHERE `expires_at` < :now');
                    $delStmt->execute([':now' => $now]);
                }

                $stmt = $pdo->prepare('SELECT `attempts`, `window_start`, `expires_at` FROM `api_rate_limits` WHERE `rate_key` = :k LIMIT 1');
                $stmt->execute([':k' => $rateKey]);
                $row = $stmt->fetch();

                if (!$row || (int)$row['expires_at'] < $now) {
                    $up = $pdo->prepare(
                        'INSERT INTO `api_rate_limits` (`rate_key`, `attempts`, `window_start`, `expires_at`)
                         VALUES (:k, 1, :ws, :exp)
                         ON DUPLICATE KEY UPDATE `attempts` = 1, `window_start` = :ws2, `expires_at` = :exp2'
                    );
                    $exp = $now + $window;
                    $up->execute([
                        ':k' => $rateKey,
                        ':ws' => $now,
                        ':exp' => $exp,
                        ':ws2' => $now,
                        ':exp2' => $exp,
                    ]);
                    return true;
                }

                $attempts = (int)$row['attempts'] + 1;
                $upd = $pdo->prepare('UPDATE `api_rate_limits` SET `attempts` = :att WHERE `rate_key` = :k');
                $upd->execute([':att' => $attempts, ':k' => $rateKey]);

                if ($attempts > $maxAttempts) {
                    $logger->warning('security', 'Rate limit exceeded (DB)', ['scope' => $scope, 'ip' => $ip, 'attempts' => $attempts]);
                    return false;
                }
                return true;
            } catch (Throwable $e) {
                $logger->warning('security', 'Rate limit DB check failed; falling back to file limiter', ['err' => $e->getMessage()]);
            }
        }

        // File fallback inside private storage
        $dir = rtrim((string)($config['app']['private_root'] ?? ''), '/\\') . '/storage/rate_limits';
        if (!is_dir($dir)) {
            @mkdir($dir, 0750, true);
        }
        $file = $dir . '/' . $rateKey . '.json';
        $fp = @fopen($file, 'c+');
        if ($fp === false) {
            return true;
        }
        if (flock($fp, LOCK_EX)) {
            $raw = stream_get_contents($fp);
            $data = $raw ? json_decode($raw, true) : null;
            if (!is_array($data) || ($data['expires_at'] ?? 0) < $now) {
                $data = ['attempts' => 1, 'expires_at' => $now + $window];
            } else {
                $data['attempts'] = (int)($data['attempts'] ?? 0) + 1;
            }
            ftruncate($fp, 0);
            rewind($fp);
            fwrite($fp, json_encode($data));
            fflush($fp);
            flock($fp, LOCK_UN);
            fclose($fp);

            if ($data['attempts'] > $maxAttempts) {
                $logger->warning('security', 'Rate limit exceeded (File)', ['scope' => $scope, 'ip' => $ip]);
                return false;
            }
        } else {
            fclose($fp);
        }

        return true;
    }

    public static function generateReferenceCode(string $prefix = 'BD'): string
    {
        $alphabet = '23456789ABCDEFGHJKLMNPQRSTUVWXYZ';
        $len = strlen($alphabet);
        $code = $prefix . '-';
        for ($i = 0; $i < 8; $i++) {
            $code .= $alphabet[random_int(0, $len - 1)];
        }
        return $code;
    }

    public static function escapeHtml(?string $value): string
    {
        return htmlspecialchars((string)$value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }

    public static function sanitizeHeaderValue(?string $value): string
    {
        return trim(str_replace(["\r", "\n", "\0", '%0a', '%0d', '%0A', '%0D'], '', (string)$value));
    }
}
