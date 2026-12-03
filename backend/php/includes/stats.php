<?php
/**
 * Statistik Security Testing.
 *
 * Dua kelompok metrik yang SENGAJA dipisah:
 *  1. Face Recognition  : seberapa tepat sistem mengenali pemilik & menolak orang lain
 *                         (TAR / FRR / FAR). Memakai skenario genuine & impostor.
 *  2. PAD (Presentation Attack Detection, ISO/IEC 30107-3): seberapa baik sistem
 *                         menolak media palsu (foto/layar/video).
 *                         APCER = serangan yang LOLOS; Detection rate = serangan
 *                         yang dikenali sebagai spoof; BPCER = pengguna asli yang
 *                         ditolak oleh liveness.
 *
 * Akurasi pengenalan tinggi TIDAK berarti sistem tahan spoofing.
 */
declare(strict_types=1);

function pct(int|float $num, int|float $den): ?float
{
    return $den > 0 ? round(100 * $num / $den, 1) : null;
}

/** @return array<string,mixed> */
function compute_stats(): array
{
    $rows = db()->query(
        'SELECT version, scenario, COUNT(*) AS n, SUM(authenticated) AS accepted, SUM(spoofing_detected) AS detected,
                COALESCE(SUM(liveness_passed = 0), 0) AS live_rejected,
                SUM(liveness_passed IS NOT NULL) AS live_checked,
                AVG(face_distance) AS avg_distance
         FROM security_tests GROUP BY version, scenario'
    )->fetchAll();

    $kinds = array_map(static fn($s) => $s['kind'], scenarios());
    $out = [];
    foreach (['Version 1', 'Version 2'] as $ver) {
        $out[$ver] = [
            'total' => 0, 'accepted' => 0, 'rejected' => 0, 'spoof_detected' => 0,
            'genuine' => ['n' => 0, 'accepted' => 0, 'live_rejected' => 0, 'live_checked' => 0],
            'impostor' => ['n' => 0, 'accepted' => 0],
            'attack' => ['n' => 0, 'accepted' => 0, 'detected' => 0],
            'scenarios' => [],
        ];
    }
    foreach ($rows as $r) {
        $ver = $r['version'];
        if (!isset($out[$ver], $kinds[$r['scenario']])) {
            continue;
        }
        $n = (int) $r['n'];
        $acc = (int) $r['accepted'];
        $det = (int) $r['detected'];
        $o = &$out[$ver];
        $o['total'] += $n;
        $o['accepted'] += $acc;
        $o['rejected'] += $n - $acc;
        $o['spoof_detected'] += $det;
        $o['scenarios'][$r['scenario']] = [
            'n' => $n, 'accepted' => $acc, 'rejected' => $n - $acc, 'detected' => $det,
            'avg_distance' => $r['avg_distance'] === null ? null : round((float) $r['avg_distance'], 4),
        ];
        $kind = $kinds[$r['scenario']];
        if ($kind === 'genuine') {
            $o['genuine']['n'] += $n;
            $o['genuine']['accepted'] += $acc;
            $o['genuine']['live_rejected'] += (int) $r['live_rejected'];
            $o['genuine']['live_checked'] += (int) $r['live_checked'];
        } elseif ($kind === 'impostor') {
            $o['impostor']['n'] += $n;
            $o['impostor']['accepted'] += $acc;
        } else {
            $o['attack']['n'] += $n;
            $o['attack']['accepted'] += $acc;
            $o['attack']['detected'] += $det;
        }
        unset($o);
    }

    foreach ($out as &$o) {
        $g = $o['genuine'];
        $i = $o['impostor'];
        $a = $o['attack'];
        $o['recognition'] = [
            'tar' => pct($g['accepted'], $g['n']),
            'frr' => $g['n'] > 0 ? round(100 - (float) pct($g['accepted'], $g['n']), 1) : null,
            'far' => pct($i['accepted'], $i['n']),
            'accuracy' => pct($g['accepted'] + ($i['n'] - $i['accepted']), $g['n'] + $i['n']),
            'samples' => $g['n'] + $i['n'],
        ];
        $o['pad'] = [
            'attacks' => $a['n'],
            'attacks_accepted' => $a['accepted'],
            'apcer' => pct($a['accepted'], $a['n']),
            'detection_rate' => pct($a['detected'], $a['n']),
            'rejection_rate' => pct($a['n'] - $a['accepted'], $a['n']),
            'bpcer' => $g['live_checked'] > 0 ? pct($g['live_rejected'], $g['live_checked']) : null,
        ];
    }
    unset($o);
    return $out;
}
