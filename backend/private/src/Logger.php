<?php
declare(strict_types=1);

namespace BrightonDecor;

/**
 * Private file logger writing exclusively inside private storage/logs/.
 * Sanitizes control characters to prevent log injection.
 */
final class Logger
{
    private string $logsDir;

    public function __construct(string $logsDir)
    {
        $this->logsDir = rtrim($logsDir, '/\\');
        if (!is_dir($this->logsDir)) {
            @mkdir($this->logsDir, 0750, true);
        }
    }

    public function error(string $channel, string $message, array $context = []): void
    {
        $this->write('ERROR', $channel, $message, $context);
    }

    public function warning(string $channel, string $message, array $context = []): void
    {
        $this->write('WARN', $channel, $message, $context);
    }

    public function info(string $channel, string $message, array $context = []): void
    {
        $this->write('INFO', $channel, $message, $context);
    }

    private function write(string $level, string $channel, string $message, array $context): void
    {
        $safeChannel = preg_replace('/[^a-zA-Z0-9_-]/', '', $channel) ?: 'app';
        $logFile = $this->logsDir . '/' . $safeChannel . '.log';

        // Strip CR/LF from message to prevent log forging
        $cleanMessage = str_replace(["\r", "\n"], ' ', $message);

        // Redact sensitive keys if accidentally passed
        $safeContext = $this->redact($context);
        $contextJson = $safeContext !== []
            ? ' ' . json_encode($safeContext, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)
            : '';

        $entry = sprintf(
            "[%s] [%s] %s%s\n",
            date('Y-m-d H:i:s T'),
            $level,
            $cleanMessage,
            $contextJson
        );

        @file_put_contents($logFile, $entry, FILE_APPEND | LOCK_EX);
    }

    private function redact(array $context): array
    {
        $sensitiveKeys = ['pass', 'password', 'secret', 'token', 'smtp_password', 'db_pass', 'screenshotBase64'];
        $cleaned = [];
        foreach ($context as $k => $v) {
            $lowerKey = strtolower((string)$k);
            $isSensitive = false;
            foreach ($sensitiveKeys as $needle) {
                if (str_contains($lowerKey, $needle)) {
                    $isSensitive = true;
                    break;
                }
            }
            if ($isSensitive) {
                $cleaned[$k] = '[REDACTED]';
            } elseif (is_array($v)) {
                $cleaned[$k] = $this->redact($v);
            } elseif (is_string($v)) {
                $cleaned[$k] = str_replace(["\r", "\n"], ' ', mb_substr($v, 0, 500));
            } else {
                $cleaned[$k] = $v;
            }
        }
        return $cleaned;
    }
}
