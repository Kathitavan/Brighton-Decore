<?php
declare(strict_types=1);

/**
 * Lightweight PSR-4 Autoloader (Works out-of-the-box on Hostinger without Composer CLI).
 * If Composer vendor/autoload.php is generated, you may replace or chain it safely.
 */
spl_autoload_register(static function (string $class): void {
    $prefixes = [
        'PHPMailer\\PHPMailer\\' => __DIR__ . '/phpmailer/src/',
        'BrightonDecor\\' => dirname(__DIR__) . '/src/',
    ];

    foreach ($prefixes as $prefix => $baseDir) {
        $len = strlen($prefix);
        if (strncmp($prefix, $class, $len) !== 0) {
            continue;
        }
        $relativeClass = substr($class, $len);
        $file = $baseDir . str_replace('\\', '/', $relativeClass) . '.php';
        if (is_file($file)) {
            require_once $file;
        }
        return;
    }
});
