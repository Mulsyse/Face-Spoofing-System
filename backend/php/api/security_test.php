<?php
/**
 * POST JSON: jalankan satu pengujian pada AKUN SENDIRI (pengguna yang login).
 * Body: { version:1|2, scenario, + image (V1) | challenge_id & frames (V2) }
 *
 * - Memakai jalur autentikasi yang SAMA dengan login normal (run_face_auth).
 * - Tidak membuat/mengubah session: ini pengujian, bukan login.
 * - Verdict dihitung otomatis dari hasil sistem.
 * - Kegagalan teknis (wajah tak terbaca, dsb.) dicatat di log tetapi TIDAK
 *   disimpan sebagai data uji agar statistik tidak tercemar.
 */
declare(strict_types=1);
define('IS_API', true);
require_once __DIR__ . '/../includes/bootstrap.php';

api_guard(['POST']);
$user = require_login_api();
csrf_verify();
set_time_limit(150);

$in = read_json_body();
$version = $in['version'] ?? null;
$scenario = $in['scenario'] ?? null;
if (($version !== 1 && $version !== 2) || !is_string($scenario) || !isset(scenarios()[$scenario])) {
    json_error('bad_request', 'Versi atau skenario tidak valid.', 400);
}
if (count_user_tests_since((int) $user['id'], 600) >= 60) {
    json_error('rate_limited', 'Terlalu banyak pengujian dalam 10 menit terakhir.', 429);
}

$result = run_face_auth($user, $version, $in);
$logId = insert_login_log([
    'user_id' => (int) $user['id'], 'username' => (string) $user['username'], 'status' => status_label($result),
    'version' => $version, 'attempt_type' => 'test_' . $scenario,
    'spoofing_detected' => $result['spoofing_detected'], 'detection_result' => log_detail($result),
]);

$response = [
    'ok' => true,
    'stored' => false,
    'expected' => expected_text($scenario, $version),
    'result' => public_result($result, true),
];

if (!$result['technical']) {
    $verdict = scenario_verdict($scenario, $result['authenticated'], $result['spoofing_detected']);
    $lv = $result['liveness'];
    $rc = $result['recognition'];
    insert_security_test([
        'user_id' => (int) $user['id'], 'login_log_id' => $logId, 'version' => $version, 'scenario' => $scenario,
        'expected' => $response['expected'], 'authenticated' => $result['authenticated'],
        'spoofing_detected' => $result['spoofing_detected'],
        'liveness_passed' => ($lv['checked'] ?? false) ? (bool) ($lv['passed'] ?? false) : null,
        'recognition_match' => ($rc['performed'] ?? false) ? (bool) ($rc['match'] ?? false) : null,
        'face_distance' => isset($rc['distance']) ? (float) $rc['distance'] : null,
        'verdict' => $verdict, 'detection_result' => log_detail($result),
    ]);
    $response['stored'] = true;
    $response['verdict'] = $verdict;
    $response['stats'] = compute_stats();
}

json_out($response);
