<?php
/**
 * Klien HTTP ke layanan Python (Flask).
 *
 * PHP TIDAK PERNAH memanggil Python lewat exec()/shell_exec(): komunikasi hanya
 * lewat HTTP ke 127.0.0.1 dengan header X-API-Key. Tidak ada input pengguna yang
 * menjadi bagian dari perintah, URL, atau path.
 */
declare(strict_types=1);

final class FaceApiException extends RuntimeException
{
}

/**
 * @return array{0:int,1:array} [http_status, body]
 */
function face_api_post(string $path, array $payload, int $timeout = 120): array
{
    if (!preg_match('#^/(enroll|v1/authenticate|v2/authenticate)$#', $path)) {
        throw new LogicException('Path layanan wajah tidak diizinkan.');
    }
    $base = rtrim(env('PYTHON_API_URL', 'http://127.0.0.1:5000'), '/');
    $host = parse_url($base, PHP_URL_HOST);
    if (!in_array($host, ['127.0.0.1', 'localhost', '::1', '[::1]'], true)) {
        throw new LogicException('PYTHON_API_URL harus mengarah ke localhost.');
    }

    $body = json_encode($payload, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES);
    $ch = curl_init($base . $path);
    curl_setopt_array($ch, [
        CURLOPT_POST => true,
        CURLOPT_POSTFIELDS => $body,
        CURLOPT_HTTPHEADER => [
            'Content-Type: application/json',
            'X-API-Key: ' . env('FACE_API_KEY'),
        ],
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_CONNECTTIMEOUT => 3,
        CURLOPT_TIMEOUT => $timeout,
        CURLOPT_FOLLOWLOCATION => false,
        CURLOPT_PROTOCOLS => CURLPROTO_HTTP | CURLPROTO_HTTPS,
    ]);
    $resp = curl_exec($ch);
    $status = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
    $err = curl_errno($ch);
    curl_close($ch);

    if ($resp === false || $status === 0) {
        throw new FaceApiException(
            'Layanan Face Recognition (Python) tidak dapat dihubungi. Pastikan "python app.py" sedang berjalan.'
            . ($err ? " (cURL #$err)" : '')
        );
    }
    $data = json_decode((string) $resp, true);
    if (!is_array($data)) {
        throw new FaceApiException('Respons layanan wajah tidak valid.');
    }
    return [$status, $data];
}
