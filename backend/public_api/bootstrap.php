<?php
declare(strict_types=1);

use BrightonDecor\Logger;
use BrightonDecor\Security;

/**
 * Public API Bootstrapper.
 * Resolves the private directory (outside public_html on Hostinger),
 * loads configuration & autoloader, configures safe error handling,
 * and applies strict security headers + CORS.
 */
$candidatePrivatePaths = [
    dirname(__DIR__, 2) . '/brighton_private', // Recommended Hostinger path: sibling to public_html
    dirname(__DIR__, 1) . '/brighton_private', // Fallback if placed at domain root
    dirname(__DIR__) . '/private',             // Local repo / standalone backend folder
];

$privateRoot = null;
foreach ($candidatePrivatePaths as $candidate) {
    if (is_file($candidate . '/config/config.php')) {
        $privateRoot = $candidate;
        break;
    }
}

if ($privateRoot === null) {
    http_response_code(500);
    header('Content-Type: application/json; charset=UTF-8');
    echo json_encode([
        'success' => false,
        'error' => 'Server configuration error.',
    ]);
    exit;
}

require_once $privateRoot . '/vendor/autoload.php';
$config = require $privateRoot . '/config/config.php';
$logger = new Logger($config['app']['logs_dir']);

// Hide raw PHP errors/stack traces from API responses
@ini_set('display_errors', '0');
@ini_set('log_errors', '1');

set_exception_handler(static function (Throwable $e) use ($logger): void {
    $logger->error('app', 'Unhandled API exception', [
        'type' => get_class($e),
        'message' => $e->getMessage(),
        'file' => basename($e->getFile()),
        'line' => $e->getLine(),
    ]);
    if (!headers_sent()) {
        http_response_code(500);
        header('Content-Type: application/json; charset=UTF-8');
    }
    echo json_encode([
        'success' => false,
        'error' => 'An unexpected server error occurred. Please try again later.',
    ]);
    exit;
});

Security::sendSecurityHeaders(true);

if (Security::handleCorsAndPreflight($config)) {
    exit;
}
