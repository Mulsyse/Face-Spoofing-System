<?php
/** VERSION 2: menyusun permintaan ke Python (challenge acak server + rangkaian frame). */
declare(strict_types=1);

const V2_MIN_FRAMES = 24;
const V2_MAX_FRAMES = 200;
const V2_MAX_FRAME_CHARS = 2_900_000;

/**
 * @param array<string,mixed> $input     body JSON dari browser
 * @param list<list<float>>   $templates template wajah pengguna (sudah didekripsi)
 * @return array<string,mixed>
 * @throws InputException
 */
function v2_build_request(array $input, array $templates): array
{
    // Urutan aksi ditentukan SERVER; klien tidak bisa memilih/menyederhanakannya.
    $steps = consume_challenge($input['challenge_id'] ?? null);

    $frames = $input['frames'] ?? null;
    if (!is_array($frames) || !array_is_list($frames) || count($frames) < V2_MIN_FRAMES || count($frames) > V2_MAX_FRAMES) {
        throw new InputException('Jumlah frame pemindaian tidak valid. Ulangi pemindaian.');
    }
    $clean = [];
    foreach ($frames as $f) {
        if (!is_array($f) || !isset($f['s'], $f['i']) || !is_int($f['s']) || $f['s'] < -1 || $f['s'] >= count($steps)) {
            throw new InputException('Format frame tidak valid.');
        }
        if (!is_string($f['i']) || strlen($f['i']) > V2_MAX_FRAME_CHARS
            || !preg_match('#^data:image/jpeg;base64,#', $f['i'])) {
            throw new InputException('Frame harus berupa JPEG base64 dengan ukuran wajar.');
        }
        $clean[] = ['s' => $f['s'], 'i' => substr($f['i'], strlen('data:image/jpeg;base64,'))];
    }
    return ['steps' => $steps, 'frames' => $clean, 'templates' => $templates];
}
