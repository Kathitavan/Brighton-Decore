<?php
declare(strict_types=1);

namespace BrightonDecor;

use DateTimeImmutable;
use DateTimeZone;

/**
 * Strict server-side input validation & sanitization.
 * Never trusts client-side validation alone.
 */
final class Validator
{
    public const ALLOWED_APPOINTMENT_TYPES = ['measurement', '3d_studio', 'consultation'];
    public const ALLOWED_CONTACT_TYPES = ['general', 'quote', 'team', '3d_studio'];
    public const ALLOWED_TIME_WINDOWS = [
        'Morning (9:00 AM - 12:00 PM)',
        'Afternoon (12:00 PM - 3:00 PM)',
        'Late Afternoon (3:00 PM - 5:00 PM)',
        'Flexible / Any Time',
    ];

    /**
     * Validate Appointment / Free Site Measurement booking payload.
     *
     * @return array{valid: bool, errors: array<string, string>, data: array<string, mixed>}
     */
    public static function validateAppointment(array $input, array $config): array
    {
        $errors = [];

        $name = self::cleanText($input['name'] ?? '', 100);
        if (mb_strlen($name) < 2 || mb_strlen($name) > 100 || !preg_match('/^[\p{L}\p{M}0-9\s.\'\-&,]{2,100}$/u', $name)) {
            $errors['name'] = 'Please enter a valid full name (2-100 characters).';
        }

        $email = self::cleanEmail($input['email'] ?? '');
        if ($email === null) {
            $errors['email'] = 'Please enter a valid email address.';
        }

        $phone = self::cleanPhone($input['phone'] ?? '');
        if ($phone === null) {
            $errors['phone'] = 'Please enter a valid phone number (7-20 digits) so we can confirm your appointment.';
        }

        $rawType = self::cleanText($input['type'] ?? 'measurement', 30);
        $leadType = in_array($rawType, self::ALLOWED_APPOINTMENT_TYPES, true) ? $rawType : 'measurement';

        $serviceType = self::cleanText($input['serviceName'] ?? ($input['service'] ?? 'Free Site Measurement'), 120);
        if ($serviceType === '') {
            $serviceType = 'Free Site Measurement';
        }

        // Appointment Date validation: YYYY-MM-DD, not in the past, not > 365 days ahead
        $rawDate = trim((string)($input['preferredDate'] ?? ''));
        $tzName = (string)($config['app']['timezone'] ?? 'America/Regina');
        $tz = new DateTimeZone($tzName);
        $today = new DateTimeImmutable('today', $tz);
        $maxDate = $today->modify('+365 days');
        $preferredDate = null;

        if ($rawDate === '' || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $rawDate)) {
            $errors['preferredDate'] = 'Please select a valid preferred appointment date (YYYY-MM-DD).';
        } else {
            $dt = DateTimeImmutable::createFromFormat('!Y-m-d', $rawDate, $tz);
            $dtErrors = DateTimeImmutable::getLastErrors();
            $hasDateErrors = is_array($dtErrors) && (($dtErrors['warning_count'] ?? 0) > 0 || ($dtErrors['error_count'] ?? 0) > 0);
            if (!$dt || $hasDateErrors || $dt->format('Y-m-d') !== $rawDate) {
                $errors['preferredDate'] = 'The selected appointment date is not a valid calendar date.';
            } elseif ($dt < $today) {
                $errors['preferredDate'] = 'Appointment date cannot be in the past. Please select today or a future date.';
            } elseif ($dt > $maxDate) {
                $errors['preferredDate'] = 'Appointment date must be within the next 12 months.';
            } else {
                $preferredDate = $dt->format('Y-m-d');
            }
        }

        $preferredTime = self::cleanText($input['preferredTime'] ?? '', 60);
        if ($preferredTime === '') {
            $errors['preferredTime'] = 'Please select a preferred appointment time window.';
        } elseif (!in_array($preferredTime, self::ALLOWED_TIME_WINDOWS, true)) {
            $errors['preferredTime'] = 'Please select a valid preferred time window.';
        }

        $propertyAddress = self::cleanText($input['propertyAddress'] ?? ($input['address'] ?? ''), 255);
        $notes = self::cleanMultiline($input['message'] ?? '', 2500);

        $roomLook = null;
        if (isset($input['roomLook']) && is_array($input['roomLook'])) {
            $roomLook = self::sanitizeRoomLook($input['roomLook']);
        }

        $screenshotBinary = null;
        if (isset($input['screenshotBase64']) && is_string($input['screenshotBase64']) && trim($input['screenshotBase64']) !== '') {
            $screenshotBinary = self::validatePngBase64(
                $input['screenshotBase64'],
                (int)($config['security']['max_screenshot_bytes'] ?? 5 * 1024 * 1024),
                $errors
            );
        }

        return [
            'valid' => $errors === [],
            'errors' => $errors,
            'data' => [
                'lead_type' => $leadType,
                'customer_name' => $name,
                'customer_email' => $email ?? '',
                'customer_phone' => $phone ?? '',
                'service_type' => $serviceType,
                'preferred_date' => $preferredDate ?? '',
                'preferred_time' => $preferredTime,
                'property_address' => $propertyAddress !== '' ? $propertyAddress : null,
                'notes' => $notes,
                'room_look_json' => $roomLook !== null ? json_encode($roomLook, JSON_UNESCAPED_SLASHES) : null,
                'room_look_array' => $roomLook,
                'screenshot_binary' => $screenshotBinary,
            ],
        ];
    }

    /**
     * Validate Contact / Quote / Enquiry / 3D Studio payload.
     *
     * @return array{valid: bool, errors: array<string, string>, data: array<string, mixed>}
     */
    public static function validateContact(array $input, array $config): array
    {
        $errors = [];

        $rawType = self::cleanText($input['type'] ?? 'general', 30);
        $inquiryType = in_array($rawType, self::ALLOWED_CONTACT_TYPES, true) ? $rawType : 'general';

        $name = self::cleanText($input['name'] ?? '', 100);
        if (mb_strlen($name) < 2 || mb_strlen($name) > 100 || !preg_match('/^[\p{L}\p{M}0-9\s.\'\-&,]{2,100}$/u', $name)) {
            $errors['name'] = 'Please enter a valid full name (2-100 characters).';
        }

        $email = self::cleanEmail($input['email'] ?? '');
        if ($email === null) {
            $errors['email'] = 'Please enter a valid email address.';
        }

        // Phone is optional on general contact unless provided; if provided, must be valid
        $rawPhone = trim((string)($input['phone'] ?? ''));
        $phone = null;
        if ($rawPhone !== '') {
            $phone = self::cleanPhone($rawPhone);
            if ($phone === null) {
                $errors['phone'] = 'Please enter a valid phone number (7-20 digits) or leave blank.';
            }
        }

        $serviceInterest = self::cleanText($input['service'] ?? ($input['serviceName'] ?? ''), 120);
        $productId = self::cleanText($input['productId'] ?? '', 80);
        $productName = self::cleanText($input['productName'] ?? '', 120);

        $subject = self::cleanText($input['subject'] ?? '', 180);
        if ($subject === '') {
            if ($inquiryType === 'quote' && $productName !== '') {
                $subject = 'Product Quote Request: ' . $productName;
            } elseif ($inquiryType === '3d_studio') {
                $subject = '3D Room Studio Design Consultation';
            } elseif ($inquiryType === 'team') {
                $subject = 'Custom Fabrication Team Inquiry';
            } elseif ($serviceInterest !== '') {
                $subject = $serviceInterest;
            }
        }

        if (mb_strlen($subject) < 3 || mb_strlen($subject) > 180) {
            $errors['subject'] = 'Please enter a subject (3-180 characters).';
        }

        $message = self::cleanMultiline($input['message'] ?? '', 3000);
        if (mb_strlen($message) < 10) {
            $errors['message'] = 'Please enter a detailed message (at least 10 characters).';
        }

        $roomLook = null;
        if ($inquiryType === '3d_studio' && isset($input['roomLook']) && is_array($input['roomLook'])) {
            $roomLook = self::sanitizeRoomLook($input['roomLook']);
        }

        $screenshotBinary = null;
        if ($inquiryType === '3d_studio' && isset($input['screenshotBase64']) && is_string($input['screenshotBase64']) && trim($input['screenshotBase64']) !== '') {
            $screenshotBinary = self::validatePngBase64(
                $input['screenshotBase64'],
                (int)($config['security']['max_screenshot_bytes'] ?? 5 * 1024 * 1024),
                $errors
            );
        }

        return [
            'valid' => $errors === [],
            'errors' => $errors,
            'data' => [
                'inquiry_type' => $inquiryType,
                'customer_name' => $name,
                'customer_email' => $email ?? '',
                'customer_phone' => $phone,
                'subject' => $subject,
                'service_interest' => $serviceInterest !== '' ? $serviceInterest : null,
                'product_id' => $productId !== '' ? $productId : null,
                'product_name' => $productName !== '' ? $productName : null,
                'message' => $message,
                'room_look_json' => $roomLook !== null ? json_encode($roomLook, JSON_UNESCAPED_SLASHES) : null,
                'room_look_array' => $roomLook,
                'screenshot_binary' => $screenshotBinary,
            ],
        ];
    }

    private static function cleanText(mixed $val, int $maxLen): string
    {
        if (!is_string($val) && !is_numeric($val)) {
            return '';
        }
        $str = trim((string)$val);
        // Remove invisible control chars
        $str = (string)preg_replace('/[\x00-\x1F\x7F]/u', ' ', $str);
        $str = (string)preg_replace('/\s+/u', ' ', $str);
        return mb_substr(trim($str), 0, $maxLen);
    }

    private static function cleanMultiline(mixed $val, int $maxLen): string
    {
        if (!is_string($val) && !is_numeric($val)) {
            return '';
        }
        $str = str_replace(["\r\n", "\r"], "\n", trim((string)$val));
        $str = (string)preg_replace('/[\x00-\x09\x0B\x0C\x0E-\x1F\x7F]/u', '', $str);
        return mb_substr(trim($str), 0, $maxLen);
    }

    private static function cleanEmail(mixed $val): ?string
    {
        if (!is_string($val)) {
            return null;
        }
        $email = trim(str_replace(["\r", "\n", "\0"], '', $val));
        if ($email === '' || strlen($email) > 191) {
            return null;
        }
        if (filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
            return null;
        }
        return strtolower($email);
    }

    private static function cleanPhone(mixed $val): ?string
    {
        if (!is_string($val) && !is_numeric($val)) {
            return null;
        }
        $raw = trim((string)$val);
        if (!preg_match('/^[0-9+\-\s().]{7,25}$/', $raw)) {
            return null;
        }
        $digits = preg_replace('/\D/', '', $raw);
        if ($digits === null || strlen($digits) < 7 || strlen($digits) > 15) {
            return null;
        }
        return mb_substr($raw, 0, 30);
    }

    private static function sanitizeRoomLook(array $roomLook): array
    {
        $allowedKeys = [
            'blindType' => 30,
            'blindOpen' => 10,
            'curtainColor' => 30,
            'curtainOpen' => 10,
            'floorType' => 30,
            'wallColor' => 20,
            'sofaColor' => 20,
            'sofaStyle' => 30,
            'rugColor' => 20,
            'rugPattern' => 30,
            'lightMode' => 20,
            'ceilingLightOn' => 1,
            'floorLampOn' => 1,
            'fanOn' => 1,
            'plantOn' => 1,
            'decorOn' => 1,
            'configUrl' => 500,
        ];
        $clean = [];
        foreach ($allowedKeys as $key => $maxLen) {
            if (array_key_exists($key, $roomLook)) {
                $v = $roomLook[$key];
                if (is_bool($v)) {
                    $clean[$key] = $v;
                } elseif (is_numeric($v)) {
                    $clean[$key] = (float)$v;
                } elseif (is_string($v)) {
                    $clean[$key] = self::cleanText($v, $maxLen);
                }
            }
        }
        return $clean;
    }

    private static function validatePngBase64(string $raw, int $maxBytes, array &$errors): ?string
    {
        if (!preg_match('/^data:image\/(png|jpeg);base64,([A-Za-z0-9+\/=]+)$/', trim($raw), $m)) {
            $errors['screenshotBase64'] = 'Invalid 3D render image format.';
            return null;
        }

        $decoded = base64_decode($m[2], true);
        if ($decoded === false || strlen($decoded) === 0) {
            $errors['screenshotBase64'] = 'Invalid encoded 3D render image.';
            return null;
        }

        if (strlen($decoded) > $maxBytes) {
            $errors['screenshotBase64'] = '3D render image exceeds maximum 5MB size limit.';
            return null;
        }

        // Verify actual magic bytes (PNG or JPEG)
        $isPng = str_starts_with($decoded, "\x89PNG\r\n\x1a\n");
        $isJpeg = str_starts_with($decoded, "\xFF\xD8\xFF");
        if (!$isPng && !$isJpeg) {
            $errors['screenshotBase64'] = 'Uploaded image content failed signature verification.';
            return null;
        }

        return $decoded;
    }
}
