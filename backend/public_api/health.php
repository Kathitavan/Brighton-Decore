<?php
declare(strict_types=1);

require_once __DIR__ . '/bootstrap.php';

use BrightonDecor\ApiHandlers;
use BrightonDecor\Database;

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'GET') {
    ApiHandlers::jsonResponse(405, ['success' => false, 'error' => 'Method Not Allowed.']);
}

$dbStatus = 'not_checked';
if (isset($_GET['check']) && $_GET['check'] === 'db') {
    try {
        $pdo = Database::getConnection($config['db'], $logger);
        $pdo->query('SELECT 1');
        $dbStatus = 'connected';
    } catch (Throwable $e) {
        $dbStatus = 'unavailable';
    }
}

ApiHandlers::jsonResponse(200, [
    'status' => 'ok',
    'service' => 'brighton-decor-api',
    'php' => PHP_MAJOR_VERSION . '.' . PHP_MINOR_VERSION,
    'database' => $dbStatus,
    'timestamp' => gmdate('c'),
]);
