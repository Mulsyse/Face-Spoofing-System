<?php
/** Session aman + guard akses. */
declare(strict_types=1);

function start_secure_session(): void
{
    if (session_status() === PHP_SESSION_ACTIVE) {
        return;
    }
    $https = !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off';
    ini_set('session.use_strict_mode', '1');
    ini_set('session.use_only_cookies', '1');
    ini_set('session.use_trans_sid', '0');
    session_name('FRAS_SESSID');
    session_set_cookie_params([
        'lifetime' => 0,
        'path' => BASE_URL === '' ? '/' : BASE_URL,
        'secure' => $https,
        'httponly' => true,
        'samesite' => 'Strict',
    ]);
    session_start();

    $now = time();
    if (isset($_SESSION['last_activity']) && ($now - (int) $_SESSION['last_activity']) > SESSION_IDLE_SECONDS) {
        $_SESSION = [];
        session_regenerate_id(true);
    }
    $_SESSION['last_activity'] = $now;
}

function destroy_session(): void
{
    $_SESSION = [];
    if (ini_get('session.use_cookies')) {
        $p = session_get_cookie_params();
        setcookie(session_name(), '', [
            'expires' => time() - 3600,
            'path' => $p['path'],
            'secure' => $p['secure'],
            'httponly' => true,
            'samesite' => 'Strict',
        ]);
    }
    session_destroy();
}

/** Dipanggil setelah autentikasi berhasil: cegah session fixation. */
function login_user(int $userId, int $logId, int $version): void
{
    session_regenerate_id(true);
    $_SESSION['user_id'] = $userId;
    $_SESSION['login_log_id'] = $logId;
    $_SESSION['login_version'] = $version;
    $_SESSION['login_time'] = date('Y-m-d H:i:s');
    $_SESSION['csrf'] = bin2hex(random_bytes(32));
}

function current_user(): ?array
{
    static $cache = null;
    if ($cache !== null) {
        return $cache ?: null;
    }
    $id = (int) ($_SESSION['user_id'] ?? 0);
    if ($id <= 0) {
        $cache = false;
        return null;
    }
    $user = find_user_by_id($id);
    if (!$user) {
        $_SESSION = [];
        $cache = false;
        return null;
    }
    $cache = $user;
    return $user;
}

/** Untuk halaman: arahkan ke login jika belum masuk. */
function require_login_page(): array
{
    $user = current_user();
    if (!$user) {
        redirect('frontend/login.php');
    }
    header('Cache-Control: no-store');
    return $user;
}

/** Untuk endpoint JSON: balas 401 jika belum masuk. */
function require_login_api(): array
{
    $user = current_user();
    if (!$user) {
        json_error('unauthenticated', 'Anda harus login terlebih dahulu.', 401);
    }
    return $user;
}
