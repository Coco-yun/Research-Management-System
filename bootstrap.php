<?php
declare(strict_types=1);
define('ROOT', __DIR__);

spl_autoload_register(static function (string $class): void {
    if (strpos($class, 'App\\') === 0) {
        $file = ROOT . '/app/' . str_replace('\\', '/', substr($class, 4)) . '.php';
        if (is_file($file)) {
            require $file;
        }
    }
});

function env(string $key, string $default = ''): string
{
    static $values = null;
    if ($values === null) {
        $file = ROOT . '/.env';
        $values = is_file($file) ? parse_ini_file($file, false, INI_SCANNER_RAW) : [];
        if ($values === false) {
            throw new RuntimeException('Invalid .env file');
        }
    }
    $fromProcess = getenv($key);
    return $fromProcess !== false ? $fromProcess : (string)($values[$key] ?? $default);
}

if (PHP_SAPI !== 'cli') {
    ini_set('session.use_strict_mode', '1');
    ini_set('session.use_only_cookies', '1');
    ini_set('session.gc_maxlifetime', '28800');
    session_set_cookie_params([
        'httponly' => true,
        'samesite' => 'Lax',
        'secure' => !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off',
        'path' => '/',
    ]);
    if (session_status() !== PHP_SESSION_ACTIVE) {
        session_start();
    }
    header('X-Content-Type-Options: nosniff');
    header('X-Frame-Options: DENY');
    header('Referrer-Policy: same-origin');
    header('Cache-Control: no-store');
}
