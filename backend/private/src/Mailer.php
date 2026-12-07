<?php
declare(strict_types=1);

namespace BrightonDecor;

use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception as PHPMailerException;

/**
 * Authenticated SMTP Mailer using PHPMailer.
 * Dispatches responsive HTML Admin notifications and Customer acknowledgements.
 */
final class Mailer
{
    private array $config;
    private Logger $logger;

    public function __construct(array $config, Logger $logger)
    {
        $this->config = $config;
        $this->logger = $logger;
    }

    private function createConfiguredMailer(): PHPMailer
    {
        $smtp = $this->config['smtp'];

        $host = trim((string)($smtp['host'] ?? ''));
        $port = (int)($smtp['port'] ?? 465);
        $enc = strtolower(trim((string)($smtp['encryption'] ?? 'ssl')));
        $user = trim((string)($smtp['username'] ?? ''));
        $pass = (string)($smtp['password'] ?? '');
        $fromEmail = Security::sanitizeHeaderValue($smtp['from_email'] ?? $user);
        $fromName = Security::sanitizeHeaderValue($smtp['from_name'] ?? 'Brighton Decor');

        if ($host === '' || $user === '' || $pass === '' || str_contains($pass, 'REPLACE_WITH_')) {
            throw new PHPMailerException('SMTP credentials are not configured.');
        }

        $mail = new PHPMailer(true);
        $mail->CharSet = PHPMailer::CHARSET_UTF8;
        $mail->isSMTP();
        $mail->Host = $host;
        $mail->SMTPAuth = true;
        $mail->Username = $user;
        $mail->Password = $pass;
        $mail->Port = $port;
        $mail->Timeout = 15;

        if ($enc === 'tls' || $enc === 'starttls') {
            $mail->SMTPSecure = PHPMailer::ENCRYPTION_STARTTLS;
        } else {
            $mail->SMTPSecure = PHPMailer::ENCRYPTION_SMTPS;
        }

        $mail->setFrom($fromEmail, $fromName);
        $mail->isHTML(true);

        return $mail;
    }

    /**
     * Send Admin + Customer emails for an appointment request.
     *
     * @return array{adminSent: bool, customerSent: bool}
     */
    public function sendAppointmentEmails(array $data): array
    {
        $adminSent = false;
        $customerSent = false;
        $adminEmail = Security::sanitizeHeaderValue($this->config['smtp']['admin_email'] ?? '');
        $ref = Security::escapeHtml($data['reference_code']);

        // 1. Admin Notification Email
        if ($adminEmail !== '' && filter_var($adminEmail, FILTER_VALIDATE_EMAIL)) {
            try {
                $mail = $this->createConfiguredMailer();
                $mail->addAddress($adminEmail, 'Brighton Decor Admin');
                $mail->addReplyTo(
                    Security::sanitizeHeaderValue($data['customer_email']),
                    Security::sanitizeHeaderValue($data['customer_name'])
                );
                $mail->Subject = sprintf(
                    '[%s] New Appointment Request (%s) - %s',
                    Security::sanitizeHeaderValue($data['reference_code']),
                    Security::sanitizeHeaderValue($data['preferred_date']),
                    Security::sanitizeHeaderValue($data['customer_name'])
                );

                if (!empty($data['screenshot_binary'])) {
                    $mail->addStringAttachment(
                        $data['screenshot_binary'],
                        'room-design-' . preg_replace('/[^A-Za-z0-9_-]/', '', $data['reference_code']) . '.png',
                        PHPMailer::ENCODING_BASE64,
                        'image/png'
                    );
                }

                $mail->Body = $this->buildAdminAppointmentHtml($data);
                $mail->AltBody = $this->buildAdminAppointmentText($data);
                $mail->send();
                $adminSent = true;
                $this->logger->info('mail', 'Admin appointment email sent', ['ref' => $data['reference_code']]);
            } catch (PHPMailerException $e) {
                $this->logger->error('mail', 'Admin appointment email failed', ['ref' => $data['reference_code'], 'error' => $e->getMessage()]);
            }
        } else {
            $this->logger->warning('mail', 'ADMIN_EMAIL missing/invalid; admin notification skipped', ['ref' => $data['reference_code']]);
        }

        // 2. Customer Acknowledgement Email (NEVER claims confirmed!)
        try {
            $mail = $this->createConfiguredMailer();
            $mail->addAddress(
                Security::sanitizeHeaderValue($data['customer_email']),
                Security::sanitizeHeaderValue($data['customer_name'])
            );
            if ($adminEmail !== '' && filter_var($adminEmail, FILTER_VALIDATE_EMAIL)) {
                $mail->addReplyTo($adminEmail, Security::sanitizeHeaderValue($this->config['app']['business_name'] ?? 'Brighton Decor'));
            }
            $mail->Subject = sprintf(
                'Brighton Decor - Appointment Request Received (%s)',
                Security::sanitizeHeaderValue($data['reference_code'])
            );
            $mail->Body = $this->buildCustomerAppointmentHtml($data);
            $mail->AltBody = $this->buildCustomerAppointmentText($data);
            $mail->send();
            $customerSent = true;
            $this->logger->info('mail', 'Customer appointment acknowledgement sent', ['ref' => $data['reference_code']]);
        } catch (PHPMailerException $e) {
            $this->logger->error('mail', 'Customer appointment email failed', ['ref' => $data['reference_code'], 'error' => $e->getMessage()]);
        }

        return ['adminSent' => $adminSent, 'customerSent' => $customerSent];
    }

    /**
     * Send Admin + Customer emails for a contact / quote / team / 3D studio enquiry.
     *
     * @return array{adminSent: bool, customerSent: bool}
     */
    public function sendContactEmails(array $data): array
    {
        $adminSent = false;
        $customerSent = false;
        $adminEmail = Security::sanitizeHeaderValue($this->config['smtp']['admin_email'] ?? '');

        // 1. Admin Notification Email
        if ($adminEmail !== '' && filter_var($adminEmail, FILTER_VALIDATE_EMAIL)) {
            try {
                $mail = $this->createConfiguredMailer();
                $mail->addAddress($adminEmail, 'Brighton Decor Admin');
                $mail->addReplyTo(
                    Security::sanitizeHeaderValue($data['customer_email']),
                    Security::sanitizeHeaderValue($data['customer_name'])
                );
                $mail->Subject = sprintf(
                    '[%s] %s - %s',
                    Security::sanitizeHeaderValue($data['reference_code']),
                    Security::sanitizeHeaderValue($data['subject']),
                    Security::sanitizeHeaderValue($data['customer_name'])
                );

                if (!empty($data['screenshot_binary'])) {
                    $mail->addStringAttachment(
                        $data['screenshot_binary'],
                        'room-design-' . preg_replace('/[^A-Za-z0-9_-]/', '', $data['reference_code']) . '.png',
                        PHPMailer::ENCODING_BASE64,
                        'image/png'
                    );
                }

                $mail->Body = $this->buildAdminContactHtml($data);
                $mail->AltBody = $this->buildAdminContactText($data);
                $mail->send();
                $adminSent = true;
                $this->logger->info('mail', 'Admin contact email sent', ['ref' => $data['reference_code']]);
            } catch (PHPMailerException $e) {
                $this->logger->error('mail', 'Admin contact email failed', ['ref' => $data['reference_code'], 'error' => $e->getMessage()]);
            }
        } else {
            $this->logger->warning('mail', 'ADMIN_EMAIL missing/invalid; admin notification skipped', ['ref' => $data['reference_code']]);
        }

        // 2. Customer Acknowledgement Email
        try {
            $mail = $this->createConfiguredMailer();
            $mail->addAddress(
                Security::sanitizeHeaderValue($data['customer_email']),
                Security::sanitizeHeaderValue($data['customer_name'])
            );
            if ($adminEmail !== '' && filter_var($adminEmail, FILTER_VALIDATE_EMAIL)) {
                $mail->addReplyTo($adminEmail, Security::sanitizeHeaderValue($this->config['app']['business_name'] ?? 'Brighton Decor'));
            }
            $mail->Subject = sprintf(
                'Brighton Decor - Enquiry Received (%s)',
                Security::sanitizeHeaderValue($data['reference_code'])
            );
            $mail->Body = $this->buildCustomerContactHtml($data);
            $mail->AltBody = $this->buildCustomerContactText($data);
            $mail->send();
            $customerSent = true;
            $this->logger->info('mail', 'Customer contact acknowledgement sent', ['ref' => $data['reference_code']]);
        } catch (PHPMailerException $e) {
            $this->logger->error('mail', 'Customer contact email failed', ['ref' => $data['reference_code'], 'error' => $e->getMessage()]);
        }

        return ['adminSent' => $adminSent, 'customerSent' => $customerSent];
    }

    private function renderRoomLookRows(?array $roomLook): string
    {
        if (!is_array($roomLook) || $roomLook === []) {
            return '';
        }
        $e = static fn(?string $v): string => Security::escapeHtml($v);
        $rows = '';
        $rows .= '<tr><td style="padding:8px 12px;color:#A8A29E;">Blinds:</td><td style="padding:8px 12px;color:#FFFFFF;">' . $e((string)($roomLook['blindType'] ?? 'none')) . '</td></tr>';
        $rows .= '<tr><td style="padding:8px 12px;color:#A8A29E;">Curtain Color:</td><td style="padding:8px 12px;color:#FFFFFF;">' . $e((string)($roomLook['curtainColor'] ?? 'none')) . '</td></tr>';
        $rows .= '<tr><td style="padding:8px 12px;color:#A8A29E;">Flooring:</td><td style="padding:8px 12px;color:#FFFFFF;">' . $e((string)($roomLook['floorType'] ?? 'standard')) . '</td></tr>';
        $rows .= '<tr><td style="padding:8px 12px;color:#A8A29E;">Wall Tone:</td><td style="padding:8px 12px;color:#FFFFFF;">' . $e((string)($roomLook['wallColor'] ?? '')) . '</td></tr>';
        $rows .= '<tr><td style="padding:8px 12px;color:#A8A29E;">Lighting Mode:</td><td style="padding:8px 12px;color:#FFFFFF;">' . $e((string)($roomLook['lightMode'] ?? 'bright')) . '</td></tr>';
        if (!empty($roomLook['sofaStyle']) || !empty($roomLook['sofaColor'])) {
            $rows .= '<tr><td style="padding:8px 12px;color:#A8A29E;">Seating:</td><td style="padding:8px 12px;color:#FFFFFF;">' . $e((string)($roomLook['sofaStyle'] ?? 'modern')) . ' (' . $e((string)($roomLook['sofaColor'] ?? '')) . ')</td></tr>';
        }
        if (!empty($roomLook['configUrl'])) {
            $rows .= '<tr><td style="padding:8px 12px;color:#A8A29E;">3D Config Link:</td><td style="padding:8px 12px;color:#C9A55A;word-break:break-all;">' . $e((string)$roomLook['configUrl']) . '</td></tr>';
        }
        return $rows;
    }

    private function buildAdminAppointmentHtml(array $d): string
    {
        $e = static fn(?string $v): string => Security::escapeHtml($v);
        $notesHtml = $d['notes'] !== '' ? nl2br($e($d['notes'])) : '<em>No additional notes provided.</em>';
        $roomRows = $this->renderRoomLookRows($d['room_look_array'] ?? null);

        return '<!DOCTYPE html><html><body style="margin:0;padding:24px;background:#0A0908;font-family:-apple-system,BlinkMacSystemFont,Segoe UI,Roboto,Arial,sans-serif;color:#F5F2EA;">
<table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="max-width:640px;margin:0 auto;background:#12100E;border:1px solid #C9A55A44;border-radius:14px;overflow:hidden;">
  <tr><td style="background:#1A1714;padding:24px 28px;border-bottom:1px solid #C9A55A33;">
    <table width="100%"><tr>
      <td><h1 style="margin:0;font-size:20px;color:#FFFFFF;letter-spacing:0.06em;">BRIGHTON DECOR LTD</h1>
      <p style="margin:4px 0 0;font-size:11px;letter-spacing:0.18em;text-transform:uppercase;color:#C9A55A;">New Appointment Booking Request</p></td>
      <td align="right"><span style="display:inline-block;padding:6px 12px;border-radius:999px;border:1px solid #C9A55A;color:#C9A55A;font-family:monospace;font-size:13px;font-weight:700;">' . $e($d['reference_code']) . '</span></td>
    </tr></table>
  </td></tr>
  <tr><td style="padding:28px;">
    <div style="background:#1C1916;border-left:4px solid #C9A55A;padding:14px 18px;border-radius:8px;margin-bottom:20px;">
      <div style="font-size:11px;text-transform:uppercase;letter-spacing:0.14em;color:#A8A29E;">Status: Pending Confirmation</div>
      <div style="font-size:17px;font-weight:700;color:#FFFFFF;margin-top:4px;">' . $e($d['service_type']) . '</div>
    </div>
    <table width="100%" cellspacing="0" cellpadding="0" style="background:#161411;border-radius:8px;margin-bottom:20px;font-size:14px;">
      <tr><td style="padding:10px 14px;width:150px;color:#A8A29E;">Customer Name:</td><td style="padding:10px 14px;color:#FFF;font-weight:600;">' . $e($d['customer_name']) . '</td></tr>
      <tr><td style="padding:10px 14px;color:#A8A29E;">Email:</td><td style="padding:10px 14px;"><a href="mailto:' . $e($d['customer_email']) . '" style="color:#C9A55A;">' . $e($d['customer_email']) . '</a></td></tr>
      <tr><td style="padding:10px 14px;color:#A8A29E;">Phone:</td><td style="padding:10px 14px;color:#C9A55A;font-weight:600;">' . $e($d['customer_phone']) . '</td></tr>
      <tr><td style="padding:10px 14px;color:#A8A29E;">Preferred Date:</td><td style="padding:10px 14px;color:#FFF;font-weight:700;">' . $e($d['preferred_date']) . '</td></tr>
      <tr><td style="padding:10px 14px;color:#A8A29E;">Preferred Time:</td><td style="padding:10px 14px;color:#FFF;font-weight:700;">' . $e($d['preferred_time']) . '</td></tr>
      ' . (!empty($d['property_address']) ? '<tr><td style="padding:10px 14px;color:#A8A29E;">Address / Area:</td><td style="padding:10px 14px;color:#FFF;">' . $e($d['property_address']) . '</td></tr>' : '') . '
      ' . $roomRows . '
    </table>
    <div style="font-size:12px;text-transform:uppercase;letter-spacing:0.15em;color:#C9A55A;margin-bottom:8px;">Project Notes</div>
    <div style="background:#161411;border:1px solid #2B2620;border-radius:8px;padding:14px;font-size:14px;line-height:1.6;color:#E7E5E4;">' . $notesHtml . '</div>
  </td></tr>
  <tr><td style="background:#0E0C0A;padding:14px 28px;font-size:11px;color:#78716C;text-align:center;">
    ' . $e($this->config['app']['business_name']) . ' · ' . $e($this->config['app']['business_address']) . '
  </td></tr>
</table></body></html>';
    }

    private function buildAdminAppointmentText(array $d): string
    {
        return "BRIGHTON DECOR LTD - NEW APPOINTMENT REQUEST\n"
            . "Reference: {$d['reference_code']} (Status: Pending Confirmation)\n"
            . "Service: {$d['service_type']}\n"
            . "Preferred Date: {$d['preferred_date']}\n"
            . "Preferred Time: {$d['preferred_time']}\n"
            . "Name: {$d['customer_name']}\n"
            . "Email: {$d['customer_email']}\n"
            . "Phone: {$d['customer_phone']}\n"
            . ($d['property_address'] ? "Address: {$d['property_address']}\n" : '')
            . "Notes:\n{$d['notes']}\n";
    }

    private function buildCustomerAppointmentHtml(array $d): string
    {
        $e = static fn(?string $v): string => Security::escapeHtml($v);
        $year = date('Y');

        return '<!DOCTYPE html><html><body style="margin:0;padding:24px;background:#F4F1EA;font-family:-apple-system,BlinkMacSystemFont,Segoe UI,Roboto,Arial,sans-serif;color:#2B1F17;">
<table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="max-width:600px;margin:0 auto;background:#FAF8F5;border:1px solid #E7DFC6;border-radius:14px;overflow:hidden;">
  <tr><td style="background:#2B1F17;padding:28px 32px;text-align:center;">
    <h1 style="margin:0;font-size:22px;color:#FAF8F5;letter-spacing:0.08em;font-family:Georgia,serif;">BRIGHTON DECOR</h1>
    <p style="margin:6px 0 0;font-size:11px;letter-spacing:0.22em;text-transform:uppercase;color:#B89656;">Appointment Request Acknowledgement</p>
  </td></tr>
  <tr><td style="padding:32px;">
    <p style="font-size:16px;margin-top:0;">Dear ' . $e($d['customer_name']) . ',</p>
    <p style="font-size:14px;line-height:1.7;color:#574B40;">
      Thank you for requesting an appointment with <strong>Brighton Decor Ltd</strong>. We have received your request details below.
      Please note that your appointment is currently <strong>pending confirmation</strong> — our team will contact you shortly to confirm your exact appointment slot.
    </p>
    <div style="background:#F1ECE1;border:1px dashed #B89656;border-radius:10px;padding:18px;text-align:center;margin:22px 0;">
      <div style="font-size:11px;text-transform:uppercase;letter-spacing:0.18em;color:#7A6958;">Booking Reference (Pending Confirmation)</div>
      <div style="font-size:22px;font-weight:700;font-family:monospace;color:#2B1F17;margin-top:4px;">' . $e($d['reference_code']) . '</div>
    </div>
    <table width="100%" cellspacing="0" cellpadding="0" style="background:#FFFFFF;border:1px solid #E7DFC6;border-radius:8px;font-size:13px;margin-bottom:22px;">
      <tr><td style="padding:10px 14px;width:140px;color:#7A6958;">Service:</td><td style="padding:10px 14px;font-weight:600;">' . $e($d['service_type']) . '</td></tr>
      <tr><td style="padding:10px 14px;color:#7A6958;">Requested Date:</td><td style="padding:10px 14px;font-weight:600;">' . $e($d['preferred_date']) . '</td></tr>
      <tr><td style="padding:10px 14px;color:#7A6958;">Requested Time:</td><td style="padding:10px 14px;font-weight:600;">' . $e($d['preferred_time']) . '</td></tr>
      <tr><td style="padding:10px 14px;color:#7A6958;">Phone:</td><td style="padding:10px 14px;">' . $e($d['customer_phone']) . '</td></tr>
    </table>
    <p style="font-size:13px;line-height:1.6;color:#574B40;">
      Need to adjust your request? Reply to this email or call us directly at <strong>' . $e($this->config['app']['business_phone']) . '</strong>.
    </p>
  </td></tr>
  <tr><td style="background:#F1ECE1;padding:14px 32px;font-size:11px;color:#8F8170;text-align:center;">
    ' . $e($this->config['app']['business_name']) . ' · ' . $e($this->config['app']['business_address']) . ' · &copy; ' . $year . '
  </td></tr>
</table></body></html>';
    }

    private function buildCustomerAppointmentText(array $d): string
    {
        return "Dear {$d['customer_name']},\n\n"
            . "Thank you for requesting an appointment with Brighton Decor Ltd.\n"
            . "Reference: {$d['reference_code']}\n"
            . "Status: Pending Confirmation (Our team will contact you to confirm your appointment.)\n\n"
            . "Submitted Details:\n"
            . "- Service: {$d['service_type']}\n"
            . "- Preferred Date: {$d['preferred_date']}\n"
            . "- Preferred Time: {$d['preferred_time']}\n"
            . "- Phone: {$d['customer_phone']}\n\n"
            . "If you need immediate assistance, call {$this->config['app']['business_phone']}.\n";
    }

    private function buildAdminContactHtml(array $d): string
    {
        $e = static fn(?string $v): string => Security::escapeHtml($v);
        $msgHtml = nl2br($e($d['message']));
        $roomRows = $this->renderRoomLookRows($d['room_look_array'] ?? null);

        return '<!DOCTYPE html><html><body style="margin:0;padding:24px;background:#0A0908;font-family:-apple-system,BlinkMacSystemFont,Segoe UI,Roboto,Arial,sans-serif;color:#F5F2EA;">
<table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="max-width:640px;margin:0 auto;background:#12100E;border:1px solid #C9A55A44;border-radius:14px;overflow:hidden;">
  <tr><td style="background:#1A1714;padding:24px 28px;border-bottom:1px solid #C9A55A33;">
    <table width="100%"><tr>
      <td><h1 style="margin:0;font-size:20px;color:#FFFFFF;letter-spacing:0.06em;">BRIGHTON DECOR LTD</h1>
      <p style="margin:4px 0 0;font-size:11px;letter-spacing:0.18em;text-transform:uppercase;color:#C9A55A;">New Website Enquiry (' . $e($d['inquiry_type']) . ')</p></td>
      <td align="right"><span style="display:inline-block;padding:6px 12px;border-radius:999px;border:1px solid #C9A55A;color:#C9A55A;font-family:monospace;font-size:13px;font-weight:700;">' . $e($d['reference_code']) . '</span></td>
    </tr></table>
  </td></tr>
  <tr><td style="padding:28px;">
    <table width="100%" cellspacing="0" cellpadding="0" style="background:#161411;border-radius:8px;margin-bottom:20px;font-size:14px;">
      <tr><td style="padding:10px 14px;width:150px;color:#A8A29E;">Subject:</td><td style="padding:10px 14px;color:#FFF;font-weight:700;">' . $e($d['subject']) . '</td></tr>
      <tr><td style="padding:10px 14px;color:#A8A29E;">Customer Name:</td><td style="padding:10px 14px;color:#FFF;font-weight:600;">' . $e($d['customer_name']) . '</td></tr>
      <tr><td style="padding:10px 14px;color:#A8A29E;">Email:</td><td style="padding:10px 14px;"><a href="mailto:' . $e($d['customer_email']) . '" style="color:#C9A55A;">' . $e($d['customer_email']) . '</a></td></tr>
      <tr><td style="padding:10px 14px;color:#A8A29E;">Phone:</td><td style="padding:10px 14px;color:#C9A55A;">' . $e($d['customer_phone'] ?? 'Not provided') . '</td></tr>
      ' . (!empty($d['product_name']) ? '<tr><td style="padding:10px 14px;color:#A8A29E;">Product:</td><td style="padding:10px 14px;color:#FFF;">' . $e($d['product_name']) . (!empty($d['product_id']) ? ' (' . $e($d['product_id']) . ')' : '') . '</td></tr>' : '') . '
      ' . (!empty($d['service_interest']) ? '<tr><td style="padding:10px 14px;color:#A8A29E;">Service:</td><td style="padding:10px 14px;color:#FFF;">' . $e($d['service_interest']) . '</td></tr>' : '') . '
      ' . $roomRows . '
    </table>
    <div style="font-size:12px;text-transform:uppercase;letter-spacing:0.15em;color:#C9A55A;margin-bottom:8px;">Message</div>
    <div style="background:#161411;border:1px solid #2B2620;border-radius:8px;padding:14px;font-size:14px;line-height:1.6;color:#E7E5E4;">' . $msgHtml . '</div>
  </td></tr>
  <tr><td style="background:#0E0C0A;padding:14px 28px;font-size:11px;color:#78716C;text-align:center;">
    ' . $e($this->config['app']['business_name']) . ' · ' . $e($this->config['app']['business_address']) . '
  </td></tr>
</table></body></html>';
    }

    private function buildAdminContactText(array $d): string
    {
        return "BRIGHTON DECOR LTD - NEW ENQUIRY\n"
            . "Reference: {$d['reference_code']}\n"
            . "Type: {$d['inquiry_type']}\n"
            . "Subject: {$d['subject']}\n"
            . "Name: {$d['customer_name']}\n"
            . "Email: {$d['customer_email']}\n"
            . "Phone: " . ($d['customer_phone'] ?? 'Not provided') . "\n\n"
            . "Message:\n{$d['message']}\n";
    }

    private function buildCustomerContactHtml(array $d): string
    {
        $e = static fn(?string $v): string => Security::escapeHtml($v);
        $year = date('Y');

        return '<!DOCTYPE html><html><body style="margin:0;padding:24px;background:#F4F1EA;font-family:-apple-system,BlinkMacSystemFont,Segoe UI,Roboto,Arial,sans-serif;color:#2B1F17;">
<table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="max-width:600px;margin:0 auto;background:#FAF8F5;border:1px solid #E7DFC6;border-radius:14px;overflow:hidden;">
  <tr><td style="background:#2B1F17;padding:28px 32px;text-align:center;">
    <h1 style="margin:0;font-size:22px;color:#FAF8F5;letter-spacing:0.08em;font-family:Georgia,serif;">BRIGHTON DECOR</h1>
    <p style="margin:6px 0 0;font-size:11px;letter-spacing:0.22em;text-transform:uppercase;color:#B89656;">Enquiry Acknowledgement</p>
  </td></tr>
  <tr><td style="padding:32px;">
    <p style="font-size:16px;margin-top:0;">Dear ' . $e($d['customer_name']) . ',</p>
    <p style="font-size:14px;line-height:1.7;color:#574B40;">
      Thank you for contacting <strong>Brighton Decor Ltd</strong>. We have received your message regarding <strong>' . $e($d['subject']) . '</strong> and a specialist from our team will respond within 1 business day.
    </p>
    <div style="background:#F1ECE1;border:1px dashed #B89656;border-radius:10px;padding:18px;text-align:center;margin:22px 0;">
      <div style="font-size:11px;text-transform:uppercase;letter-spacing:0.18em;color:#7A6958;">Enquiry Reference</div>
      <div style="font-size:22px;font-weight:700;font-family:monospace;color:#2B1F17;margin-top:4px;">' . $e($d['reference_code']) . '</div>
    </div>
    <p style="font-size:13px;line-height:1.6;color:#574B40;">
      For urgent enquiries, please call us at <strong>' . $e($this->config['app']['business_phone']) . '</strong>.
    </p>
  </td></tr>
  <tr><td style="background:#F1ECE1;padding:14px 32px;font-size:11px;color:#8F8170;text-align:center;">
    ' . $e($this->config['app']['business_name']) . ' · ' . $e($this->config['app']['business_address']) . ' · &copy; ' . $year . '
  </td></tr>
</table></body></html>';
    }

    private function buildCustomerContactText(array $d): string
    {
        return "Dear {$d['customer_name']},\n\n"
            . "Thank you for contacting Brighton Decor Ltd.\n"
            . "We have received your enquiry regarding: {$d['subject']}\n"
            . "Reference: {$d['reference_code']}\n\n"
            . "A member of our team will respond within 1 business day.\n"
            . "Phone: {$this->config['app']['business_phone']}\n";
    }
}
