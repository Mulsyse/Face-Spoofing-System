<?php
/**
 * GET: gambar wajah profil MILIK PENGGUNA YANG SEDANG LOGIN.
 * Tidak menerima parameter id/nama berkas, sehingga tidak mungkin meminta
 * gambar pengguna lain. Folder uploads/ sendiri ditutup .htaccess.
 */
declare(strict_types=1);
define('IS_API', true);
require_once __DIR__ . '/../includes/bootstrap.php';

api_guard(['GET']);
$user = require_login_api();

$name = basename((string) $user['face_image_path']);
$base = realpath(UPLOAD_DIR);
$path = $base === false ? false : realpath($base . DIRECTORY_SEPARATOR . $name);
if ($path === false || !str_starts_with($path, $base . DIRECTORY_SEPARATOR) || !is_file($path)) {
    json_error('not_found', 'Gambar tidak ditemukan.', 404);
}

header('Content-Type: image/jpeg');
header('Content-Length: ' . filesize($path));
header('Cache-Control: private, no-store');
readfile($path);
exit;
