<?php
declare(strict_types=1);

namespace BrightonDecor;

use PDO;

/**
 * PDO Data Access Repository for appointments and contact_messages.
 * Every query strictly uses native PDO prepared statements.
 */
final class Repository
{
    private PDO $pdo;

    public function __construct(PDO $pdo)
    {
        $this->pdo = $pdo;
    }

    /**
     * Checks whether a nearly identical appointment request was already submitted recently.
     */
    public function findRecentDuplicateAppointment(string $submissionHash, int $windowSeconds): ?string
    {
        $cutoff = date('Y-m-d H:i:s', time() - $windowSeconds);
        $stmt = $this->pdo->prepare(
            'SELECT `reference_code` FROM `appointments`
             WHERE `submission_hash` = :hash AND `created_at` >= :cutoff
             ORDER BY `id` DESC LIMIT 1'
        );
        $stmt->execute([
            ':hash' => $submissionHash,
            ':cutoff' => $cutoff,
        ]);
        $row = $stmt->fetch();
        return $row ? (string)$row['reference_code'] : null;
    }

    /**
     * Checks whether an identical contact message was already submitted recently.
     */
    public function findRecentDuplicateContact(string $submissionHash, int $windowSeconds): ?string
    {
        $cutoff = date('Y-m-d H:i:s', time() - $windowSeconds);
        $stmt = $this->pdo->prepare(
            'SELECT `reference_code` FROM `contact_messages`
             WHERE `submission_hash` = :hash AND `created_at` >= :cutoff
             ORDER BY `id` DESC LIMIT 1'
        );
        $stmt->execute([
            ':hash' => $submissionHash,
            ':cutoff' => $cutoff,
        ]);
        $row = $stmt->fetch();
        return $row ? (string)$row['reference_code'] : null;
    }

    public function insertAppointment(array $record): int
    {
        $stmt = $this->pdo->prepare(
            'INSERT INTO `appointments` (
                `reference_code`, `lead_type`, `customer_name`, `customer_email`, `customer_phone`,
                `service_type`, `preferred_date`, `preferred_time`, `property_address`, `notes`,
                `room_look_json`, `has_screenshot`, `status`, `submission_hash`,
                `client_ip`, `user_agent`
            ) VALUES (
                :reference_code, :lead_type, :customer_name, :customer_email, :customer_phone,
                :service_type, :preferred_date, :preferred_time, :property_address, :notes,
                :room_look_json, :has_screenshot, :status, :submission_hash,
                :client_ip, :user_agent
            )'
        );

        $stmt->bindValue(':reference_code', $record['reference_code'], PDO::PARAM_STR);
        $stmt->bindValue(':lead_type', $record['lead_type'], PDO::PARAM_STR);
        $stmt->bindValue(':customer_name', $record['customer_name'], PDO::PARAM_STR);
        $stmt->bindValue(':customer_email', $record['customer_email'], PDO::PARAM_STR);
        $stmt->bindValue(':customer_phone', $record['customer_phone'], PDO::PARAM_STR);
        $stmt->bindValue(':service_type', $record['service_type'], PDO::PARAM_STR);
        $stmt->bindValue(':preferred_date', $record['preferred_date'], PDO::PARAM_STR);
        $stmt->bindValue(':preferred_time', $record['preferred_time'], PDO::PARAM_STR);
        $stmt->bindValue(':property_address', $record['property_address'], $record['property_address'] === null ? PDO::PARAM_NULL : PDO::PARAM_STR);
        $stmt->bindValue(':notes', $record['notes'], PDO::PARAM_STR);
        $stmt->bindValue(':room_look_json', $record['room_look_json'], $record['room_look_json'] === null ? PDO::PARAM_NULL : PDO::PARAM_STR);
        $stmt->bindValue(':has_screenshot', (int)$record['has_screenshot'], PDO::PARAM_INT);
        $stmt->bindValue(':status', 'pending_confirmation', PDO::PARAM_STR);
        $stmt->bindValue(':submission_hash', $record['submission_hash'], PDO::PARAM_STR);
        $stmt->bindValue(':client_ip', $record['client_ip'], PDO::PARAM_STR);
        $stmt->bindValue(':user_agent', $record['user_agent'], PDO::PARAM_STR);

        $stmt->execute();
        return (int)$this->pdo->lastInsertId();
    }

    public function updateAppointmentEmailStatus(int $id, bool $adminSent, bool $customerSent): void
    {
        $stmt = $this->pdo->prepare(
            'UPDATE `appointments`
             SET `admin_email_sent` = :admin_sent, `customer_email_sent` = :customer_sent
             WHERE `id` = :id'
        );
        $stmt->execute([
            ':admin_sent' => $adminSent ? 1 : 0,
            ':customer_sent' => $customerSent ? 1 : 0,
            ':id' => $id,
        ]);
    }

    public function insertContactMessage(array $record): int
    {
        $stmt = $this->pdo->prepare(
            'INSERT INTO `contact_messages` (
                `reference_code`, `inquiry_type`, `customer_name`, `customer_email`, `customer_phone`,
                `subject`, `service_interest`, `product_id`, `product_name`, `message`,
                `room_look_json`, `has_screenshot`, `status`, `submission_hash`,
                `client_ip`, `user_agent`
            ) VALUES (
                :reference_code, :inquiry_type, :customer_name, :customer_email, :customer_phone,
                :subject, :service_interest, :product_id, :product_name, :message,
                :room_look_json, :has_screenshot, :status, :submission_hash,
                :client_ip, :user_agent
            )'
        );

        $stmt->bindValue(':reference_code', $record['reference_code'], PDO::PARAM_STR);
        $stmt->bindValue(':inquiry_type', $record['inquiry_type'], PDO::PARAM_STR);
        $stmt->bindValue(':customer_name', $record['customer_name'], PDO::PARAM_STR);
        $stmt->bindValue(':customer_email', $record['customer_email'], PDO::PARAM_STR);
        $stmt->bindValue(':customer_phone', $record['customer_phone'], $record['customer_phone'] === null ? PDO::PARAM_NULL : PDO::PARAM_STR);
        $stmt->bindValue(':subject', $record['subject'], PDO::PARAM_STR);
        $stmt->bindValue(':service_interest', $record['service_interest'], $record['service_interest'] === null ? PDO::PARAM_NULL : PDO::PARAM_STR);
        $stmt->bindValue(':product_id', $record['product_id'], $record['product_id'] === null ? PDO::PARAM_NULL : PDO::PARAM_STR);
        $stmt->bindValue(':product_name', $record['product_name'], $record['product_name'] === null ? PDO::PARAM_NULL : PDO::PARAM_STR);
        $stmt->bindValue(':message', $record['message'], PDO::PARAM_STR);
        $stmt->bindValue(':room_look_json', $record['room_look_json'], $record['room_look_json'] === null ? PDO::PARAM_NULL : PDO::PARAM_STR);
        $stmt->bindValue(':has_screenshot', (int)$record['has_screenshot'], PDO::PARAM_INT);
        $stmt->bindValue(':status', 'new', PDO::PARAM_STR);
        $stmt->bindValue(':submission_hash', $record['submission_hash'], PDO::PARAM_STR);
        $stmt->bindValue(':client_ip', $record['client_ip'], PDO::PARAM_STR);
        $stmt->bindValue(':user_agent', $record['user_agent'], PDO::PARAM_STR);

        $stmt->execute();
        return (int)$this->pdo->lastInsertId();
    }

    public function updateContactEmailStatus(int $id, bool $adminSent, bool $customerSent): void
    {
        $stmt = $this->pdo->prepare(
            'UPDATE `contact_messages`
             SET `admin_email_sent` = :admin_sent, `customer_email_sent` = :customer_sent
             WHERE `id` = :id'
        );
        $stmt->execute([
            ':admin_sent' => $adminSent ? 1 : 0,
            ':customer_sent' => $customerSent ? 1 : 0,
            ':id' => $id,
        ]);
    }
}
