<?php
declare(strict_types=1);

namespace BrightonDecor;

use PDO;
use PDOException;
use RuntimeException;

/**
 * Secure PDO MySQL Connection Manager.
 * Uses native prepared statements (EMULATE_PREPARES = false) and utf8mb4.
 */
final class Database
{
    private static ?PDO $instance = null;

    public static function getConnection(array $dbConfig, Logger $logger): PDO
    {
        if (self::$instance instanceof PDO) {
            return self::$instance;
        }

        $host = trim((string)($dbConfig['host'] ?? ''));
        $port = (int)($dbConfig['port'] ?? 3306);
        $name = trim((string)($dbConfig['name'] ?? ''));
        $user = trim((string)($dbConfig['user'] ?? ''));
        $pass = (string)($dbConfig['pass'] ?? '');
        $charset = (string)($dbConfig['charset'] ?? 'utf8mb4');

        if ($host === '' || $name === '' || $user === '' || str_contains($pass, 'REPLACE_WITH_')) {
            $logger->error('db', 'Database credentials are missing or still set to placeholders.');
            throw new RuntimeException('Database service is not configured.');
        }

        $dsn = sprintf('mysql:host=%s;port=%d;dbname=%s;charset=%s', $host, $port, $name, $charset);

        $options = [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
            PDO::ATTR_TIMEOUT => 8,
        ];

        try {
            self::$instance = new PDO($dsn, $user, $pass, $options);
            return self::$instance;
        } catch (PDOException $e) {
            // Never leak connection string, username, password, or SQLSTATE to callers
            $logger->error('db', 'PDO connection failed', ['code' => $e->getCode(), 'error' => $e->getMessage()]);
            throw new RuntimeException('Database connection unavailable.');
        }
    }
}
