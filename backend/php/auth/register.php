<?php
/**
 * POST JSON: registrasi akun + enrollment wajah.
 * Body: { name, username, password, password_confirm, images:[3 data-URL JPEG/PNG] }
 */
declare(strict_types=1);
define('IS_API', true);
require_once __DIR__ . '/../includes/bootstrap.php';

api_guard(['POST']);
csrf_verify();
set_time_limit(150);

$in = read_json_body(12 * 1024 * 1024);

// Throttle sederhana per session (enrollment mahal secara komputasi).
if (time() - (int) ($_SESSION['reg_last'] ?? 0) < 3) {
    json_error('too_fast', 'Terlalu cepat. Tunggu beberapa detik.', 429);
}
$_SESSION['reg_last'] = time();

$name = trim((string) ($in['name'] ?? ''));
$username = trim((string) ($in['username'] ?? ''));
$password = (string) ($in['password'] ?? '');
$confirm = (string) ($in['password_confirm'] ?? '');

$errors = [];
if (!preg_match('/^[\p{L}\p{M}][\p{L}\p{M} .\'-]{1,99}$/u', $name)) {
    $errors['name'] = 'Nama lengkap 2-100 karakter (huruf, spasi, titik, apostrof, strip).';
}
if (!preg_match('/^[A-Za-z0-9_.-]{3,50}$/', $username)) {
    $errors['username'] = 'Username 3-50 karakter: huruf, angka, titik, underscore, strip.';
}
if (strlen($password) < 8 || strlen($password) > 72
    || !preg_match('/[A-Za-z]/', $password) || !preg_match('/\d/', $password)) {
    $errors['password'] = 'Password 8-72 karakter dan mengandung huruf serta angka.';
} elseif (strcasecmp($password, $username) === 0) {
    $errors['password'] = 'Password tidak boleh sama dengan username.';
}
if (!hash_equals($password, $confirm)) {
    $errors['password_confirm'] = 'Konfirmasi password tidak sama.';
}
if ($errors) {
    json_out(['ok' => false, 'code' => 'validation', 'message' => 'Periksa kembali isian formulir.', 'errors' => $errors], 422);
}

$images = $in['images'] ?? null;
if (!is_array($images) || !array_is_list($images) || count($images) !== 3) {
    json_error('validation', 'Dibutuhkan tepat 3 foto wajah.', 422);
}
$raws = [];
$b64s = [];
try {
    foreach ($images as $img) {
        [$raws[], $b64s[]] = parse_image_data_url($img);
    }
} catch (InputException $e) {
    json_error('validation', $e->getMessage(), 422);
}

if (find_user_by_username($username)) {
    json_out(['ok' => false, 'code' => 'username_taken', 'message' => 'Username sudah dipakai.', 'errors' => ['username' => 'Username sudah dipakai.']], 409);
}

try {
    [$status, $data] = face_api_post('/enroll', ['images' => $b64s]);
} catch (FaceApiException $e) {
    json_error('face_service', $e->getMessage(), 503);
}
if (($data['ok'] ?? false) !== true) {
    $msg = $status < 500 && isset($data['message']) ? (string) $data['message'] : 'Layanan wajah mengalami kesalahan.';
    json_error('face_enroll_failed', $msg, $status >= 500 ? 502 : 422);
}
$emb = $data['embeddings'] ?? null;
if (!is_array($emb) || count($emb) !== 3) {
    json_error('face_enroll_failed', 'Respons enrollment tidak valid.', 502);
}

$encrypted = encrypt_face_templates($emb, $username);
$file = store_face_image($raws[0]);

try {
    create_user($name, $username, password_hash($password, PASSWORD_DEFAULT), $encrypted, $file);
} catch (PDOException $e) {
    delete_face_image($file);
    if ($e->getCode() === '23000') {  // pelanggaran UNIQUE (balapan registrasi)
        json_error('username_taken', 'Username sudah dipakai.', 409);
    }
    throw $e;
}

json_out(['ok' => true, 'message' => 'Registrasi berhasil. Silakan login.', 'redirect' => app_url('frontend/login.php?registered=1')], 201);
