<?php
/** Validasi gambar dari webcam (data-URL JPEG/PNG) dan penyimpanan gambar wajah. */
declare(strict_types=1);

const IMG_MAX_BYTES = 2 * 1024 * 1024;
const IMG_MIN_SIDE = 120;
const IMG_MAX_SIDE = 1920;

/**
 * @return array{0:string,1:string} [bytes mentah, base64 murni]
 * @throws InputException
 */
function parse_image_data_url(mixed $value): array
{
    if (!is_string($value) || $value === '' || strlen($value) > (int) (IMG_MAX_BYTES * 1.4) + 64) {
        throw new InputException('Gambar tidak valid atau terlalu besar.');
    }
    if (!preg_match('#^data:image/(jpeg|png);base64,([A-Za-z0-9+/]+={0,2})$#', $value, $m)) {
        throw new InputException('Format gambar harus JPEG atau PNG (base64).');
    }
    $raw = base64_decode($m[2], true);
    if ($raw === false || strlen($raw) > IMG_MAX_BYTES) {
        throw new InputException('Gambar tidak valid atau terlalu besar.');
    }
    $info = @getimagesizefromstring($raw);
    if ($info === false || !in_array($info[2], [IMAGETYPE_JPEG, IMAGETYPE_PNG], true)) {
        throw new InputException('Berkas bukan gambar JPEG/PNG yang valid.');
    }
    [$w, $h] = $info;
    if (min($w, $h) < IMG_MIN_SIDE || max($w, $h) > IMG_MAX_SIDE) {
        throw new InputException('Dimensi gambar di luar batas yang diizinkan.');
    }
    return [$raw, $m[2]];
}

/**
 * Simpan gambar wajah profil. Gambar di-encode ulang lewat GD (membuang metadata
 * & payload tersembunyi) dan diberi nama acak. Folder uploads/ dilindungi
 * .htaccess; satu-satunya akses lewat api/face_image.php (hanya pemilik).
 */
function store_face_image(string $rawBytes): string
{
    $img = @imagecreatefromstring($rawBytes);
    if ($img === false) {
        throw new InputException('Gambar tidak dapat diproses.');
    }
    if (!is_dir(UPLOAD_DIR) && !mkdir(UPLOAD_DIR, 0750, true) && !is_dir(UPLOAD_DIR)) {
        throw new RuntimeException('Folder uploads/faces tidak dapat dibuat.');
    }
    $name = bin2hex(random_bytes(16)) . '.jpg';
    $path = UPLOAD_DIR . DIRECTORY_SEPARATOR . $name;
    $ok = imagejpeg($img, $path, 90);
    imagedestroy($img);
    if (!$ok) {
        throw new RuntimeException('Gagal menyimpan gambar wajah.');
    }
    @chmod($path, 0640);
    return $name;
}

function delete_face_image(string $name): void
{
    if (preg_match('/^[a-f0-9]{32}\.jpg$/', $name)) {
        @unlink(UPLOAD_DIR . DIRECTORY_SEPARATOR . $name);
    }
}
