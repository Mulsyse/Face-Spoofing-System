<?php
/**
 * GET: statistik agregat Security Testing (tanpa data pribadi/biometrik)
 * + daftar pengujian terbaru MILIK PENGGUNA YANG LOGIN.
 */
declare(strict_types=1);
define('IS_API', true);
require_once __DIR__ . '/../includes/bootstrap.php';

api_guard(['GET']);
$user = require_login_api();
json_out([
    'ok' => true,
    'stats' => compute_stats(),
    'recent' => fetch_recent_tests((int) $user['id'], 12),
]);
