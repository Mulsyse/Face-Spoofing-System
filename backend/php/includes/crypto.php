<?php
/**
 * Enkripsi template wajah (embedding) dengan AES-256-GCM.
 *
 * Template wajah adalah data biometrik. Di database ia disimpan terenkripsi;
 * kunci (FACE_DATA_KEY) ada di .env, bukan di database. Username dipakai sebagai
 * AAD sehingga template tidak dapat ditukar ke akun lain tanpa terdeteksi.
 */
declare(strict_types=1);

function face_key(): string
{
    $key = base64_decode(env('FACE_DATA_KEY'), true);
    if ($key === false || strlen($key) !== 32) {
        throw new RuntimeException('FACE_DATA_KEY harus base64 dari 32 byte.');
    }
    return $key;
}

function encrypt_face_templates(array $embeddings, string $username): string
{
    $json = json_encode($embeddings, JSON_THROW_ON_ERROR);
    $iv = random_bytes(12);
    $tag = '';
    $cipher = openssl_encrypt($json, 'aes-256-gcm', face_key(), OPENSSL_RAW_DATA, $iv, $tag, 'user:' . strtolower($username), 16);
    if ($cipher === false) {
        throw new RuntimeException('Enkripsi template wajah gagal.');
    }
    return 'v1:' . base64_encode($iv . $tag . $cipher);
}

/** @return list<list<float>>|null null jika rusak / kunci salah */
function decrypt_face_templates(string $stored, string $username): ?array
{
    if (!str_starts_with($stored, 'v1:')) {
        return null;
    }
    $raw = base64_decode(substr($stored, 3), true);
    if ($raw === false || strlen($raw) < 12 + 16 + 2) {
        return null;
    }
    $iv = substr($raw, 0, 12);
    $tag = substr($raw, 12, 16);
    $cipher = substr($raw, 28);
    $json = openssl_decrypt($cipher, 'aes-256-gcm', face_key(), OPENSSL_RAW_DATA, $iv, $tag, 'user:' . strtolower($username));
    if ($json === false) {
        return null;
    }
    $data = json_decode($json, true);
    return is_array($data) && $data !== [] ? $data : null;
}
