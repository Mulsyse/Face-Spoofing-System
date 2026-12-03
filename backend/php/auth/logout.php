<?php
/** POST (form): akhiri session, catat waktu logout, kembali ke halaman login. */
declare(strict_types=1);
require_once __DIR__ . '/../includes/bootstrap.php';

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    redirect('frontend/dashboard.php');
}
csrf_verify();  // cegah logout paksa lewat CSRF

$userId = (int) ($_SESSION['user_id'] ?? 0);
$logId = (int) ($_SESSION['login_log_id'] ?? 0);
if ($userId > 0 && $logId > 0) {
    mark_logout($logId, $userId);
}
destroy_session();
redirect('frontend/login.php?logged_out=1');
