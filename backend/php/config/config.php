<?php
/**
 * Konfigurasi aplikasi PHP. Nilai dibaca dari backend/.env (file yang sama
 * dengan layanan Python) sehingga kunci API & parameter tidak tersebar.
 */
declare(strict_types=1);

define('APP_ROOT', dirname(__DIR__, 3));      // .../Face-Spoofing-System
define('BACKEND_DIR', dirname(__DIR__, 2));   // .../backend
define('UPLOAD_DIR', APP_ROOT . '/uploads/faces');

function env(string $key, string $default = ''): string
{
    static $vars = null;
    if ($vars === null) {
        $vars = [];
        $file = BACKEND_DIR . '/.env';
        if (is_file($file)) {
            foreach (file($file, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [] as $line) {
                $line = trim($line);
                if ($line === '' || $line[0] === '#' || !str_contains($line, '=')) {
                    continue;
                }
                [$k, $v] = explode('=', $line, 2);
                $vars[trim($k)] = trim(trim($v), "\"'");
            }
        }
    }
    if (array_key_exists($key, $vars)) {
        return $vars[$key];
    }
    $fromEnv = getenv($key);
    return $fromEnv === false ? $default : (string) $fromEnv;
}

define('APP_DEBUG', env('APP_DEBUG', '0') === '1');
define('BASE_URL', rtrim(env('APP_BASE_URL', '/Face-Spoofing-System'), '/'));
define('USE_LOCAL_VENDOR', env('USE_LOCAL_VENDOR', '0') === '1');
define('SESSION_IDLE_SECONDS', 1800);
define('RATE_WINDOW_SECONDS', 900);
define('RATE_MAX_FAILS_PER_USER', 5);
define('RATE_MAX_FAILS_PER_IP', 20);
define('RATE_MAX_ATTEMPTS_PER_IP', 60);

date_default_timezone_set(env('APP_TIMEZONE', 'Asia/Jakarta'));

ini_set('display_errors', APP_DEBUG ? '1' : '0');
ini_set('log_errors', '1');
error_reporting(E_ALL);
