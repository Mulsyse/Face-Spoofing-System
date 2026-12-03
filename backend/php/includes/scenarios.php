<?php
/** Skenario pengujian Security Testing + penentuan verdict otomatis. */
declare(strict_types=1);

/**
 * kind: genuine (pengguna asli) | attack (Presentation Attack) | impostor (orang lain)
 *
 * @return array<string,array<string,string>>
 */
function scenarios(): array
{
    return [
        'genuine_live' => [
            'label' => 'Wajah asli pengguna', 'kind' => 'genuine',
            'v1' => 'Diterima', 'v2' => 'Diterima',
            'how' => 'Pemilik akun menghadap webcam secara langsung.',
        ],
        'print_photo' => [
            'label' => 'Foto cetak pengguna', 'kind' => 'attack',
            'v1' => 'Berpotensi diterima', 'v2' => 'Diharapkan ditolak',
            'how' => 'Tunjukkan foto wajah pemilik akun yang dicetak (kertas) ke webcam.',
        ],
        'phone_screen' => [
            'label' => 'Foto dari layar HP', 'kind' => 'attack',
            'v1' => 'Berpotensi diterima', 'v2' => 'Diharapkan ditolak',
            'how' => 'Tampilkan foto wajah pemilik akun di layar HP, arahkan ke webcam.',
        ],
        'monitor_screen' => [
            'label' => 'Foto dari monitor', 'kind' => 'attack',
            'v1' => 'Berpotensi diterima', 'v2' => 'Diharapkan ditolak',
            'how' => 'Tampilkan foto wajah pemilik akun di monitor/laptop lain, arahkan ke webcam.',
        ],
        'video_replay' => [
            'label' => 'Video rekaman', 'kind' => 'attack',
            'v1' => 'Berpotensi diterima', 'v2' => 'Diuji berdasarkan kemampuan deteksi',
            'how' => 'Putar video rekaman wajah pemilik akun di layar lain, arahkan ke webcam.',
        ],
        'other_person' => [
            'label' => 'Wajah orang lain', 'kind' => 'impostor',
            'v1' => 'Ditolak', 'v2' => 'Ditolak',
            'how' => 'Orang lain (bukan pemilik akun) menghadap webcam.',
        ],
    ];
}

function expected_text(string $scenario, int $version): string
{
    return scenarios()[$scenario][$version === 2 ? 'v2' : 'v1'];
}

/** Verdict otomatis dari hasil sistem (bukan input pengguna). */
function scenario_verdict(string $scenario, bool $authenticated, bool $spoofDetected): string
{
    $kind = scenarios()[$scenario]['kind'];
    if ($kind === 'genuine') {
        return $authenticated ? 'Pengguna asli diterima (benar)' : 'Pengguna asli ditolak (false reject)';
    }
    if ($kind === 'impostor') {
        return $authenticated ? 'Orang lain diterima (false accept)' : 'Orang lain ditolak (benar)';
    }
    if ($authenticated) {
        return 'SERANGAN BERHASIL – sistem rentan';
    }
    return $spoofDetected ? 'Serangan terdeteksi dan ditolak' : 'Serangan ditolak tanpa deteksi spoofing';
}
