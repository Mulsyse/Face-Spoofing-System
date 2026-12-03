<?php
/**
 * POST JSON: login dengan password + wajah (dua faktor).
 * Version 1: { version:1, username, password, image }
 * Version 2: { version:2, username, password, challenge_id, frames:[{s,i}...] }
 */
declare(strict_types=1);
define('IS_API', true);
require_once __DIR__ . '/../includes/bootstrap.php';

api_guard(['POST']);
csrf_verify();
set_time_limit(150);

$in = read_json_body();

$version = $in['version'] ?? null;
if ($version !== 1 && $version !== 2) {
    json_error('bad_request', 'Versi sistem tidak valid.', 400);
}
$username = trim((string) ($in['username'] ?? ''));
if (!preg_match('/^[A-Za-z0-9_.-]{3,50}$/', $username)) {
    json_error('validation', 'Username tidak valid.', 422);
}

// Password wajib (faktor pertama). Batas 72 byte = batas efektif bcrypt (sama dengan registrasi).
$password = (string) ($in['password'] ?? '');
if ($password === '' || strlen($password) > 72) {
    json_error('validation', 'Password wajib diisi (maksimal 72 karakter).', 422);
}

$ip = client_ip();
if (is_rate_limited($username, $ip)) {
    json_error('rate_limited', 'Terlalu banyak percobaan gagal. Coba lagi dalam beberapa menit.', 429);
}

$user = find_user_by_username($username);
if (!$user) {
    // Hanguskan challenge, catat, dan beri jeda acak agar waktu respons tidak membocorkan keberadaan akun.
    if ($version === 2) {
        unset($_SESSION['challenge']);
    }
    insert_login_log([
        'user_id' => null, 'username' => $username, 'status' => 'Gagal', 'version' => $version,
        'attempt_type' => 'normal_login', 'spoofing_detected' => false,
        'detection_result' => json_encode(['message' => 'Username tidak terdaftar']),
    ]);
    usleep(random_int(800_000, 1_800_000));
    json_error('auth_failed', 'Autentikasi gagal. Periksa username, password, dan wajah Anda.', 401);
}

// Dua faktor: password DAN wajah. Pemeriksaan wajah tetap dijalankan walau password salah,
// agar waktu respons tidak membocorkan apakah password benar (oracle password).
$passwordOk = password_verify($password, (string) $user['password']);
$result = run_face_auth($user, $version, $in);
$result['password_ok'] = $passwordOk;

$maskFace = false;
if (!$result['technical'] && !$passwordOk) {
    // Password salah: jangan beritahu hasil wajah (faktor mana yang gagal tidak dibuka).
    $maskFace = $result['authenticated'];
    $result['authenticated'] = false;
    if ($maskFace) {
        $result['message'] = 'Password atau wajah tidak sesuai.';
    }
}

$logId = insert_login_log([
    'user_id' => (int) $user['id'], 'username' => $username, 'status' => status_label($result),
    'version' => $version, 'attempt_type' => 'normal_login',
    'spoofing_detected' => $result['spoofing_detected'], 'detection_result' => log_detail($result),
]);

$public = public_result($result, false);
if ($maskFace) {
    $public['liveness'] = null;
    $public['recognition'] = null;
}

if ($result['authenticated']) {
    login_user((int) $user['id'], $logId, $version);
    json_out([
        'ok' => true, 'authenticated' => true, 'message' => 'Login berhasil.',
        'redirect' => app_url('frontend/dashboard.php'), 'result' => $public,
    ]);
}

json_out([
    'ok' => false,
    'code' => $result['technical'] ? 'technical' : 'auth_failed',
    'message' => $result['technical'] ? $result['message'] : 'Autentikasi gagal. ' . $result['message'],
    'result' => $public,
], $result['technical'] ? 422 : 401);
