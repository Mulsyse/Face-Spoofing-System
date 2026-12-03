<?php
/**
 * Challenge liveness Version 2: urutan aksi acak dari SERVER.
 *
 * - Dibuat dengan random_int (CSPRNG), 4 langkah, tanpa aksi yang sama berurutan,
 *   dan ketiga aksi (kedip, toleh kiri, toleh kanan) selalu muncul = 18 kemungkinan.
 * - Terikat ke session, sekali pakai, kedaluwarsa 90 detik.
 *   Rekaman lama (replay) tidak cocok dengan urutan baru kecuali kebetulan sama.
 */
declare(strict_types=1);

const CHALLENGE_TTL = 90;
const CHALLENGE_ACTIONS = ['blink', 'turn_left', 'turn_right'];
const CHALLENGE_LENGTH = 4;

/** @return array{challenge_id:string,steps:list<string>,ttl:int} */
function issue_challenge(): array
{
    do {
        $steps = [];
        for ($i = 0; $i < CHALLENGE_LENGTH; $i++) {
            do {
                $a = CHALLENGE_ACTIONS[random_int(0, count(CHALLENGE_ACTIONS) - 1)];
            } while ($i > 0 && $a === $steps[$i - 1]);
            $steps[] = $a;
        }
    } while (count(array_unique($steps)) < count(CHALLENGE_ACTIONS));

    $id = bin2hex(random_bytes(16));
    $_SESSION['challenge'] = ['id' => $id, 'steps' => $steps, 'issued' => time()];
    return ['challenge_id' => $id, 'steps' => $steps, 'ttl' => CHALLENGE_TTL];
}

/**
 * Ambil sekaligus hanguskan challenge (sekali pakai).
 *
 * @return list<string>
 * @throws InputException
 */
function consume_challenge(mixed $id): array
{
    $ch = $_SESSION['challenge'] ?? null;
    unset($_SESSION['challenge']);
    if (!is_array($ch) || !is_string($id) || !hash_equals((string) $ch['id'], $id)) {
        throw new InputException('Challenge tidak valid atau sudah dipakai. Mulai pemindaian ulang.');
    }
    if (time() - (int) $ch['issued'] > CHALLENGE_TTL) {
        throw new InputException('Challenge kedaluwarsa. Mulai pemindaian ulang.');
    }
    return $ch['steps'];
}
