<?php
/** Helper HTTP: output, JSON, CSRF, header keamanan. */
declare(strict_types=1);

/** Input pengguna tidak valid (pesan aman untuk ditampilkan). */
final class InputException extends RuntimeException
{
}

function e(?string $s): string
{
    return htmlspecialchars((string) $s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function app_url(string $path = ''): string
{
    return BASE_URL . '/' . ltrim($path, '/');
}

function redirect(string $path): never
{
    header('Location: ' . app_url($path));
    exit;
}

function client_ip(): string
{
    // Sengaja hanya REMOTE_ADDR: header X-Forwarded-For bisa dipalsukan klien.
    return substr((string) ($_SERVER['REMOTE_ADDR'] ?? '0.0.0.0'), 0, 45);
}

function send_security_headers(): void
{
    header('X-Content-Type-Options: nosniff');
    header('X-Frame-Options: DENY');
    header('Referrer-Policy: no-referrer');
    header('Permissions-Policy: camera=(self), microphone=(), geolocation=()');
    header("Content-Security-Policy: default-src 'self'; script-src 'self' https://cdn.jsdelivr.net; "
        . "style-src 'self' https://cdn.jsdelivr.net; img-src 'self' data: blob:; media-src 'self' blob:; "
        . "connect-src 'self'; frame-ancestors 'none'; base-uri 'self'; form-action 'self'");
}

function json_out(array $data, int $status = 200): never
{
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
    exit;
}

function json_error(string $code, string $message, int $status): never
{
    json_out(['ok' => false, 'code' => $code, 'message' => $message], $status);
}

/** Awal setiap endpoint JSON: batasi metode HTTP. */
function api_guard(array $methods = ['POST']): void
{
    header('Cache-Control: no-store');
    if (!in_array($_SERVER['REQUEST_METHOD'] ?? '', $methods, true)) {
        header('Allow: ' . implode(', ', $methods));
        json_error('method_not_allowed', 'Metode tidak diizinkan.', 405);
    }
}

function read_json_body(int $maxBytes = 25 * 1024 * 1024): array
{
    $ctype = strtolower((string) ($_SERVER['CONTENT_TYPE'] ?? ''));
    if (!str_contains($ctype, 'application/json')) {
        json_error('bad_request', 'Content-Type harus application/json.', 415);
    }
    $raw = file_get_contents('php://input', false, null, 0, $maxBytes + 1);
    if ($raw === false || $raw === '') {
        json_error('bad_request', 'Body kosong.', 400);
    }
    if (strlen($raw) > $maxBytes) {
        json_error('payload_too_large', 'Permintaan terlalu besar.', 413);
    }
    try {
        $data = json_decode($raw, true, 16, JSON_THROW_ON_ERROR);
    } catch (JsonException) {
        json_error('bad_request', 'JSON tidak valid.', 400);
    }
    if (!is_array($data)) {
        json_error('bad_request', 'JSON tidak valid.', 400);
    }
    return $data;
}

function csrf_token(): string
{
    if (empty($_SESSION['csrf'])) {
        $_SESSION['csrf'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf'];
}

/** Token boleh lewat header X-CSRF-Token (fetch) atau field csrf_token (form). */
function csrf_verify(): void
{
    $sent = (string) ($_SERVER['HTTP_X_CSRF_TOKEN'] ?? ($_POST['csrf_token'] ?? ''));
    $real = (string) ($_SESSION['csrf'] ?? '');
    if ($real === '' || $sent === '' || !hash_equals($real, $sent)) {
        if (defined('IS_API')) {
            json_error('csrf', 'Sesi tidak valid. Muat ulang halaman lalu coba lagi.', 403);
        }
        http_response_code(403);
        exit('Permintaan tidak valid.');
    }
}
