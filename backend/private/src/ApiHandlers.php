<?php
declare(strict_types=1);

namespace BrightonDecor;

use Throwable;

/**
 * Shared request handlers for Appointment Bookings and Contact Enquiries.
 */
final class ApiHandlers
{
    public static function readJsonBody(array $config): array
    {
        $maxBytes = (int)($config['security']['max_payload_bytes'] ?? 8 * 1024 * 1024);
        $contentLength = isset($_SERVER['CONTENT_LENGTH']) ? (int)$_SERVER['CONTENT_LENGTH'] : 0;
        if ($contentLength > $maxBytes) {
            self::jsonResponse(413, [
                'success' => false,
                'error' => 'Request payload exceeds maximum allowed size.',
            ]);
        }

        $raw = file_get_contents('php://input');
        if ($raw === false || trim($raw) === '') {
            self::jsonResponse(400, [
                'success' => false,
                'error' => 'Empty request body. JSON payload is required.',
            ]);
        }

        if (strlen($raw) > $maxBytes) {
            self::jsonResponse(413, [
                'success' => false,
                'error' => 'Request payload exceeds maximum allowed size.',
            ]);
        }

        $decoded = json_decode($raw, true);
        if (!is_array($decoded)) {
            self::jsonResponse(400, [
                'success' => false,
                'error' => 'Invalid JSON request body.',
            ]);
        }

        return $decoded;
    }

    public static function handleAppointment(array $config, Logger $logger, ?array $preDecodedBody = null): void
    {
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
            self::jsonResponse(405, ['success' => false, 'error' => 'Method Not Allowed. Use POST.']);
        }

        $body = $preDecodedBody ?? self::readJsonBody($config);
        $clientIp = Security::getClientIp();

        // 1. Silent Honeypot Filter
        if (Security::isHoneypotTriggered($body)) {
            $logger->warning('security', 'Honeypot triggered on appointments', ['ip' => $clientIp]);
            self::jsonResponse(200, [
                'success' => true,
                'referenceId' => Security::generateReferenceCode('BD'),
                'status' => 'pending_confirmation',
                'message' => 'Your appointment request has been received.',
            ]);
        }

        // 2. CSRF Verification
        if (!Security::verifyCsrfToken($config, $body, $logger)) {
            self::jsonResponse(403, [
                'success' => false,
                'error' => 'Security verification failed or session expired. Please refresh and try again.',
            ]);
        }

        // 3. Database Connection & Rate Limiting
        try {
            $pdo = Database::getConnection($config['db'], $logger);
        } catch (Throwable $e) {
            self::jsonResponse(503, [
                'success' => false,
                'error' => 'Our booking service is temporarily unavailable. Please call ' . $config['app']['business_phone'] . ' directly.',
            ]);
        }

        if (!Security::enforceRateLimit($pdo, $clientIp, 'appointments', $config, $logger)) {
            self::jsonResponse(429, [
                'success' => false,
                'error' => 'Too many booking requests from your network. Please wait a few minutes before trying again.',
            ]);
        }

        // 4. Server-Side Input Validation
        $validation = Validator::validateAppointment($body, $config);
        if (!$validation['valid']) {
            $firstError = reset($validation['errors']) ?: 'Please review the highlighted fields.';
            self::jsonResponse(422, [
                'success' => false,
                'error' => $firstError,
                'errors' => $validation['errors'],
            ]);
        }

        $data = $validation['data'];
        $repo = new Repository($pdo);

        // 5. Duplicate Submission Prevention
        $submissionHash = hash(
            'sha256',
            $data['customer_email'] . '|' . $data['preferred_date'] . '|' . $data['preferred_time'] . '|' . strtolower($data['service_type'])
        );
        $duplicateWindow = (int)($config['security']['duplicate_window_seconds'] ?? 300);
        $existingRef = $repo->findRecentDuplicateAppointment($submissionHash, $duplicateWindow);
        if ($existingRef !== null) {
            self::jsonResponse(409, [
                'success' => false,
                'referenceId' => $existingRef,
                'error' => 'An appointment request with these same details was already submitted (Reference: ' . $existingRef . '). Our team will contact you to confirm.',
            ]);
        }

        // 6. Save to MySQL via Prepared Statements
        $referenceCode = Security::generateReferenceCode('BD');
        $userAgent = mb_substr((string)($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 255);

        $record = [
            'reference_code' => $referenceCode,
            'lead_type' => $data['lead_type'],
            'customer_name' => $data['customer_name'],
            'customer_email' => $data['customer_email'],
            'customer_phone' => $data['customer_phone'],
            'service_type' => $data['service_type'],
            'preferred_date' => $data['preferred_date'],
            'preferred_time' => $data['preferred_time'],
            'property_address' => $data['property_address'],
            'notes' => $data['notes'],
            'room_look_json' => $data['room_look_json'],
            'room_look_array' => $data['room_look_array'],
            'has_screenshot' => $data['screenshot_binary'] !== null ? 1 : 0,
            'screenshot_binary' => $data['screenshot_binary'],
            'submission_hash' => $submissionHash,
            'client_ip' => $clientIp,
            'user_agent' => $userAgent,
        ];

        $insertId = $repo->insertAppointment($record);

        // 7. Send Admin & Customer SMTP Emails
        $mailer = new Mailer($config, $logger);
        $mailResult = $mailer->sendAppointmentEmails($record);
        $repo->updateAppointmentEmailStatus($insertId, $mailResult['adminSent'], $mailResult['customerSent']);

        self::jsonResponse(201, [
            'success' => true,
            'referenceId' => $referenceCode,
            'status' => 'pending_confirmation',
            'emailDispatched' => $mailResult['customerSent'],
            'appointment' => [
                'service' => $data['service_type'],
                'preferredDate' => $data['preferred_date'],
                'preferredTime' => $data['preferred_time'],
            ],
            'message' => 'Your appointment request has been received (Status: Pending Confirmation). Our team will contact you to confirm your appointment.',
        ]);
    }

    public static function handleContact(array $config, Logger $logger, ?array $preDecodedBody = null): void
    {
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
            self::jsonResponse(405, ['success' => false, 'error' => 'Method Not Allowed. Use POST.']);
        }

        $body = $preDecodedBody ?? self::readJsonBody($config);
        $clientIp = Security::getClientIp();

        // 1. Silent Honeypot Filter
        if (Security::isHoneypotTriggered($body)) {
            $logger->warning('security', 'Honeypot triggered on contact', ['ip' => $clientIp]);
            self::jsonResponse(200, [
                'success' => true,
                'referenceId' => Security::generateReferenceCode('ENQ'),
                'message' => 'Your enquiry has been received.',
            ]);
        }

        // 2. CSRF Verification
        if (!Security::verifyCsrfToken($config, $body, $logger)) {
            self::jsonResponse(403, [
                'success' => false,
                'error' => 'Security verification failed or session expired. Please refresh and try again.',
            ]);
        }

        // 3. Database Connection & Rate Limiting
        try {
            $pdo = Database::getConnection($config['db'], $logger);
        } catch (Throwable $e) {
            self::jsonResponse(503, [
                'success' => false,
                'error' => 'Our enquiry service is temporarily unavailable. Please call ' . $config['app']['business_phone'] . ' directly.',
            ]);
        }

        if (!Security::enforceRateLimit($pdo, $clientIp, 'contact', $config, $logger)) {
            self::jsonResponse(429, [
                'success' => false,
                'error' => 'Too many enquiries from your network. Please wait a few minutes before trying again.',
            ]);
        }

        // 4. Server-Side Input Validation
        $validation = Validator::validateContact($body, $config);
        if (!$validation['valid']) {
            $firstError = reset($validation['errors']) ?: 'Please review the highlighted fields.';
            self::jsonResponse(422, [
                'success' => false,
                'error' => $firstError,
                'errors' => $validation['errors'],
            ]);
        }

        $data = $validation['data'];
        $repo = new Repository($pdo);

        // 5. Duplicate Submission Prevention
        $submissionHash = hash(
            'sha256',
            $data['customer_email'] . '|' . strtolower($data['subject']) . '|' . strtolower($data['message'])
        );
        $duplicateWindow = (int)($config['security']['duplicate_window_seconds'] ?? 300);
        $existingRef = $repo->findRecentDuplicateContact($submissionHash, $duplicateWindow);
        if ($existingRef !== null) {
            self::jsonResponse(409, [
                'success' => false,
                'referenceId' => $existingRef,
                'error' => 'This enquiry was already submitted recently (Reference: ' . $existingRef . '). Our team will reply shortly.',
            ]);
        }

        // 6. Save to MySQL via Prepared Statements
        $referenceCode = Security::generateReferenceCode('ENQ');
        $userAgent = mb_substr((string)($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 255);

        $record = [
            'reference_code' => $referenceCode,
            'inquiry_type' => $data['inquiry_type'],
            'customer_name' => $data['customer_name'],
            'customer_email' => $data['customer_email'],
            'customer_phone' => $data['customer_phone'],
            'subject' => $data['subject'],
            'service_interest' => $data['service_interest'],
            'product_id' => $data['product_id'],
            'product_name' => $data['product_name'],
            'message' => $data['message'],
            'room_look_json' => $data['room_look_json'],
            'room_look_array' => $data['room_look_array'],
            'has_screenshot' => $data['screenshot_binary'] !== null ? 1 : 0,
            'screenshot_binary' => $data['screenshot_binary'],
            'submission_hash' => $submissionHash,
            'client_ip' => $clientIp,
            'user_agent' => $userAgent,
        ];

        $insertId = $repo->insertContactMessage($record);

        // 7. Send Admin & Customer SMTP Emails
        $mailer = new Mailer($config, $logger);
        $mailResult = $mailer->sendContactEmails($record);
        $repo->updateContactEmailStatus($insertId, $mailResult['adminSent'], $mailResult['customerSent']);

        self::jsonResponse(201, [
            'success' => true,
            'referenceId' => $referenceCode,
            'emailDispatched' => $mailResult['customerSent'],
            'message' => 'Thank you for reaching out. Your enquiry has been saved and our team will respond within 1 business day.',
        ]);
    }

    public static function jsonResponse(int $statusCode, array $payload): never
    {
        http_response_code($statusCode);
        echo json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        exit;
    }
}
