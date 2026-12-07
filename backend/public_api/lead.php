<?php
declare(strict_types=1);

require_once __DIR__ . '/bootstrap.php';

use BrightonDecor\ApiHandlers;

/**
 * Backward-compatible unified lead endpoint (/api/lead).
 * Routes appointment-type leads to appointments table and enquiry/quote/team/3d leads to contact_messages.
 */
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
    ApiHandlers::jsonResponse(405, ['success' => false, 'error' => 'Method Not Allowed. Use POST.']);
}

$body = ApiHandlers::readJsonBody($config);
$type = isset($body['type']) && is_string($body['type']) ? trim($body['type']) : 'general';

if (in_array($type, ['measurement', 'consultation'], true)) {
    ApiHandlers::handleAppointment($config, $logger, $body);
} else {
    ApiHandlers::handleContact($config, $logger, $body);
}
