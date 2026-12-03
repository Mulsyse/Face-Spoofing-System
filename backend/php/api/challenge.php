<?php
/** POST: terbitkan challenge liveness acak untuk Version 2 (terikat ke session). */
declare(strict_types=1);
define('IS_API', true);
require_once __DIR__ . '/../includes/bootstrap.php';

api_guard(['POST']);
csrf_verify();
json_out(['ok' => true] + issue_challenge());
