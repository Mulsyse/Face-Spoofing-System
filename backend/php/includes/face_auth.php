<?php
/**
 * Orkestrasi autentikasi wajah. Dipakai bersama oleh login normal dan
 * Security Testing, sehingga keduanya melewati jalur kode yang sama.
 *
 * Kode khusus versi berada di folder terpisah (version_1_vulnerable /
 * version_2_improved); file ini hanya memilih berdasarkan daftar putih.
 */
declare(strict_types=1);

/** @return array<string,mixed> */
function version_config(int $version): array
{
    return match ($version) {
        1 => require APP_ROOT . '/version_1_vulnerable/config.php',
        2 => require APP_ROOT . '/version_2_improved/config.php',
        default => throw new InvalidArgumentException('Versi tidak dikenal.'),
    };
}

/** Hasil kegagalan teknis (bukan keputusan keamanan). */
function technical_result(string $message, ?string $code = null): array
{
    return [
        'authenticated' => false, 'technical' => true, 'message' => $message, 'code' => $code,
        'spoofing_detected' => false, 'liveness' => null, 'recognition' => null,
    ];
}

/**
 * Jalankan autentikasi wajah untuk $user memakai $version.
 *
 * @param array<string,mixed> $user  baris tabel users
 * @param array<string,mixed> $input body JSON dari browser
 * @return array<string,mixed>
 */
function run_face_auth(array $user, int $version, array $input): array
{
    $cfg = version_config($version);

    $templates = decrypt_face_templates((string) $user['face_data'], (string) $user['username']);
    if ($templates === null) {
        return technical_result('Template wajah akun tidak dapat dibaca. Daftarkan ulang akun.', 'template_unreadable');
    }

    try {
        if ($version === 1) {
            require_once APP_ROOT . '/version_1_vulnerable/authenticator.php';
            $payload = v1_build_request($input, $templates);
        } else {
            require_once APP_ROOT . '/version_2_improved/authenticator.php';
            $payload = v2_build_request($input, $templates);
        }
    } catch (InputException $e) {
        return technical_result($e->getMessage(), 'bad_input');
    }

    try {
        [$status, $data] = face_api_post($cfg['endpoint'], $payload);
    } catch (FaceApiException $e) {
        return technical_result($e->getMessage(), 'service_unreachable');
    }

    if (($data['ok'] ?? false) !== true) {
        $code = (string) ($data['code'] ?? 'error');
        $safe = $status < 500 || $code === 'liveness_unavailable';
        $msg = $safe && isset($data['message']) ? (string) $data['message'] : 'Layanan wajah mengalami kesalahan.';
        return technical_result($msg, $code);
    }

    $liveness = is_array($data['liveness'] ?? null) ? $data['liveness'] : null;
    $recognition = is_array($data['recognition'] ?? null) ? $data['recognition'] : null;
    return [
        'authenticated' => ($data['authenticated'] ?? false) === true,
        'technical' => ($data['technical'] ?? false) === true,
        'message' => (string) ($data['message'] ?? ''),
        'code' => $liveness['failure_code'] ?? null,
        'spoofing_detected' => $version === 2 && (($liveness['spoofing_detected'] ?? false) === true),
        'liveness' => $liveness,
        'recognition' => $recognition,
    ];
}

/**
 * Bentuk hasil yang aman dikirim ke browser.
 * Login normal: ringkas (tanpa jarak/ambang/sinyal, agar tidak membantu penyerang
 * menyetel serangan). Security Testing ($detailed): lengkap untuk analisis.
 *
 * @param array<string,mixed> $r
 * @return array<string,mixed>
 */
function public_result(array $r, bool $detailed): array
{
    $lv = $r['liveness'];
    $rc = $r['recognition'];
    $out = [
        'authenticated' => $r['authenticated'],
        'technical' => $r['technical'],
        'message' => $r['message'],
        'spoofing_detected' => $r['spoofing_detected'],
        'liveness' => $lv === null ? null : [
            'checked' => (bool) ($lv['checked'] ?? false),
            'passed' => $lv['passed'] ?? null,
            'steps' => array_map(
                static fn($s) => ['action' => $s['action'] ?? '', 'passed' => (bool) ($s['passed'] ?? false)],
                is_array($lv['steps'] ?? null) ? $lv['steps'] : []
            ),
        ],
        'recognition' => $rc === null ? null : [
            'performed' => (bool) ($rc['performed'] ?? false),
            'match' => $rc['match'] ?? null,
        ],
    ];
    if ($detailed) {
        if ($lv !== null) {
            $out['liveness']['failure_code'] = $lv['failure_code'] ?? null;
            $out['liveness']['presence_ratio'] = $lv['presence_ratio'] ?? null;
            $out['liveness']['steps'] = $lv['steps'] ?? [];
            $out['liveness']['signals'] = $lv['signals'] ?? [];
        }
        if ($rc !== null) {
            $out['recognition'] += [
                'distance' => $rc['distance'] ?? null,
                'threshold' => $rc['threshold'] ?? null,
                'frames_used' => $rc['frames_used'] ?? null,
            ];
        }
    }
    return $out;
}

/** Ringkasan JSON untuk kolom detection_result (tanpa gambar/embedding). */
function log_detail(array $r): string
{
    return json_encode([
        'message' => $r['message'],
        'code' => $r['code'],
        'technical' => $r['technical'],
        'password_ok' => $r['password_ok'] ?? null,   // null = tidak diperiksa (mis. Security Testing)
        'liveness' => $r['liveness'],
        'recognition' => $r['recognition'],
    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE) ?: '{}';
}

function status_label(array $r): string
{
    return $r['authenticated'] ? 'Berhasil' : ($r['technical'] ? 'Error Teknis' : 'Gagal');
}
