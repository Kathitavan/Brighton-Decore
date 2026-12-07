<?php
declare(strict_types=1);

require_once __DIR__ . '/bootstrap.php';

use BrightonDecor\ApiHandlers;
use BrightonDecor\Security;

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'GET') {
    ApiHandlers::jsonResponse(405, [
        'success' => false,
        'error' => 'Method Not Allowed. Use GET.',
    ]);
}

$token = Security::issueCsrfToken($config, $logger);

ApiHandlers::jsonResponse(200, [
    'success' => true,
    'csrfToken' => $token,
]);
