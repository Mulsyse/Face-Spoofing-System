<?php
/**
 * Dimuat di awal setiap halaman/endpoint.
 * Endpoint JSON mendefinisikan define('IS_API', true) sebelum memuat file ini.
 */
declare(strict_types=1);

require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/http.php';
require_once __DIR__ . '/session.php';
require_once __DIR__ . '/repository.php';
require_once __DIR__ . '/crypto.php';
require_once __DIR__ . '/image_validation.php';
require_once __DIR__ . '/face_client.php';
require_once __DIR__ . '/challenge.php';
require_once __DIR__ . '/scenarios.php';
require_once __DIR__ . '/face_auth.php';
require_once __DIR__ . '/stats.php';

set_exception_handler(static function (Throwable $e): void {
    error_log('[FRAS] ' . get_class($e) . ': ' . $e->getMessage() . ' @ ' . $e->getFile() . ':' . $e->getLine());
    if (!headers_sent()) {
        http_response_code(500);
    }
    $detail = APP_DEBUG ? $e->getMessage() : 'Terjadi kesalahan pada server.';
    if (defined('IS_API')) {
        if (!headers_sent()) {
            header('Content-Type: application/json; charset=utf-8');
        }
        echo json_encode(['ok' => false, 'code' => 'server_error', 'message' => $detail]);
    } else {
        echo '<!doctype html><meta charset="utf-8"><title>Error</title><p style="font-family:sans-serif;padding:2rem">'
            . e($detail) . '</p>';
    }
    exit;
});

foreach (['FACE_API_KEY', 'FACE_DATA_KEY'] as $required) {
    $v = env($required);
    if ($v === '' || str_starts_with($v, 'GANTI')) {
        throw new RuntimeException('Konfigurasi belum lengkap: jalankan "python backend/generate_env.py" lalu muat ulang.');
    }
}

send_security_headers();
start_secure_session();
