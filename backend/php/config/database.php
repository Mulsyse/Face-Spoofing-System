<?php
/**
 * Koneksi MySQL via PDO. Semua query di aplikasi memakai prepared statements
 * asli (ATTR_EMULATE_PREPARES = false).
 *
 * Ubah kredensial di backend/.env (DB_HOST, DB_PORT, DB_NAME, DB_USER, DB_PASS)
 * atau lewat environment variable server/hosting dengan nama yang sama.
 * XAMPP default: user "root" tanpa password.
 *
 * Database MySQL terkelola (cloud) biasanya mewajibkan TLS: set DB_SSL=1 dan
 * DB_SSL_CA ke path file sertifikat CA dari penyedia (mis. ca.pem).
 */
declare(strict_types=1);

function db(): PDO
{
    static $pdo = null;
    if ($pdo instanceof PDO) {
        return $pdo;
    }
    $dsn = sprintf(
        'mysql:host=%s;port=%d;dbname=%s;charset=utf8mb4',
        env('DB_HOST', '127.0.0.1'),
        (int) env('DB_PORT', '3306'),
        env('DB_NAME', 'face_spoofing_db')
    );
    $options = [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
    ];
    if (env('DB_SSL', '0') === '1') {
        $ca = env('DB_SSL_CA');
        if ($ca === '' || !is_file($ca)) {
            throw new RuntimeException('DB_SSL=1 membutuhkan DB_SSL_CA yang menunjuk ke berkas sertifikat CA.');
        }
        $options[PDO::MYSQL_ATTR_SSL_CA] = $ca;
        $options[PDO::MYSQL_ATTR_SSL_VERIFY_SERVER_CERT] = true;
    }
    $pdo = new PDO($dsn, env('DB_USER', 'root'), env('DB_PASS', ''), $options);
    return $pdo;
}
