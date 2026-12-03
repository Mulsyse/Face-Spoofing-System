<?php
/** Akses database: seluruhnya prepared statements. */
declare(strict_types=1);

function version_label(int $version): string
{
    return $version === 2 ? 'Version 2' : 'Version 1';
}

function find_user_by_username(string $username): ?array
{
    $st = db()->prepare('SELECT id, name, username, password, face_data, face_image_path, created_at FROM users WHERE username = ? LIMIT 1');
    $st->execute([$username]);
    return $st->fetch() ?: null;
}

function find_user_by_id(int $id): ?array
{
    $st = db()->prepare('SELECT id, name, username, password, face_data, face_image_path, created_at FROM users WHERE id = ? LIMIT 1');
    $st->execute([$id]);
    return $st->fetch() ?: null;
}

function create_user(string $name, string $username, string $passwordHash, string $faceData, string $imageFile): int
{
    $st = db()->prepare('INSERT INTO users (name, username, password, face_data, face_image_path) VALUES (?, ?, ?, ?, ?)');
    $st->execute([$name, $username, $passwordHash, $faceData, $imageFile]);
    return (int) db()->lastInsertId();
}

/** @param array<string,mixed> $r */
function insert_login_log(array $r): int
{
    $st = db()->prepare(
        'INSERT INTO login_logs
         (user_id, attempted_username, login_time, login_status, recognition_version, attempt_type, spoofing_detected, detection_result, ip_address)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)'
    );
    $st->execute([
        $r['user_id'],
        $r['username'],
        date('Y-m-d H:i:s'),
        $r['status'],
        version_label((int) $r['version']),
        $r['attempt_type'],
        $r['spoofing_detected'] ? 1 : 0,
        $r['detection_result'],
        client_ip(),
    ]);
    return (int) db()->lastInsertId();
}

function mark_logout(int $logId, int $userId): void
{
    $st = db()->prepare('UPDATE login_logs SET logout_time = ? WHERE id = ? AND user_id = ? AND logout_time IS NULL');
    $st->execute([date('Y-m-d H:i:s'), $logId, $userId]);
}

/** Pembatasan percobaan login (anti brute-force). Hanya login normal, bukan pengujian. */
function is_rate_limited(string $username, string $ip): bool
{
    $since = date('Y-m-d H:i:s', time() - RATE_WINDOW_SECONDS);

    $st = db()->prepare("SELECT COUNT(*) FROM login_logs WHERE attempt_type = 'normal_login' AND login_status = 'Gagal' AND attempted_username = ? AND login_time >= ?");
    $st->execute([$username, $since]);
    if ((int) $st->fetchColumn() >= RATE_MAX_FAILS_PER_USER) {
        return true;
    }
    $st = db()->prepare("SELECT SUM(login_status = 'Gagal'), COUNT(*) FROM login_logs WHERE attempt_type = 'normal_login' AND ip_address = ? AND login_time >= ?");
    $st->execute([$ip, $since]);
    [$fails, $all] = array_map('intval', $st->fetch(PDO::FETCH_NUM) ?: [0, 0]);
    return $fails >= RATE_MAX_FAILS_PER_IP || $all >= RATE_MAX_ATTEMPTS_PER_IP;
}

function count_user_tests_since(int $userId, int $seconds): int
{
    $st = db()->prepare('SELECT COUNT(*) FROM login_logs WHERE user_id = ? AND attempt_type LIKE ? AND login_time >= ?');
    $st->execute([$userId, 'test\\_%', date('Y-m-d H:i:s', time() - $seconds)]);
    return (int) $st->fetchColumn();
}

/** @return array{rows:list<array>,total:int} riwayat milik satu pengguna */
function fetch_history(int $userId, int $limit, int $offset): array
{
    $st = db()->prepare('SELECT COUNT(*) FROM login_logs WHERE user_id = ?');
    $st->execute([$userId]);
    $total = (int) $st->fetchColumn();

    $st = db()->prepare(
        'SELECT l.id, u.name, l.attempted_username, l.login_time, l.logout_time, l.login_status,
                l.recognition_version, l.attempt_type, l.spoofing_detected, l.detection_result
         FROM login_logs l JOIN users u ON u.id = l.user_id
         WHERE l.user_id = ? ORDER BY l.login_time DESC, l.id DESC LIMIT ? OFFSET ?'
    );
    $st->bindValue(1, $userId, PDO::PARAM_INT);
    $st->bindValue(2, $limit, PDO::PARAM_INT);
    $st->bindValue(3, $offset, PDO::PARAM_INT);
    $st->execute();
    return ['rows' => $st->fetchAll(), 'total' => $total];
}

/** @param array<string,mixed> $t */
function insert_security_test(array $t): int
{
    $st = db()->prepare(
        'INSERT INTO security_tests
         (user_id, login_log_id, version, scenario, expected_outcome, authenticated, spoofing_detected,
          liveness_passed, recognition_match, face_distance, verdict, detection_result, created_at)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
    );
    $st->execute([
        $t['user_id'], $t['login_log_id'], version_label((int) $t['version']), $t['scenario'], $t['expected'],
        $t['authenticated'] ? 1 : 0, $t['spoofing_detected'] ? 1 : 0,
        $t['liveness_passed'] === null ? null : ($t['liveness_passed'] ? 1 : 0),
        $t['recognition_match'] === null ? null : ($t['recognition_match'] ? 1 : 0),
        $t['face_distance'], $t['verdict'], $t['detection_result'], date('Y-m-d H:i:s'),
    ]);
    return (int) db()->lastInsertId();
}

function fetch_recent_tests(int $userId, int $limit = 15): array
{
    $st = db()->prepare(
        'SELECT version, scenario, authenticated, spoofing_detected, liveness_passed, face_distance, verdict, created_at
         FROM security_tests WHERE user_id = ? ORDER BY id DESC LIMIT ?'
    );
    $st->bindValue(1, $userId, PDO::PARAM_INT);
    $st->bindValue(2, $limit, PDO::PARAM_INT);
    $st->execute();
    return $st->fetchAll();
}
