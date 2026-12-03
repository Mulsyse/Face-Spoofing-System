<?php
/** VERSION 1: menyusun permintaan ke Python (satu gambar, tanpa challenge). */
declare(strict_types=1);

/**
 * @param array<string,mixed> $input     body JSON dari browser
 * @param list<list<float>>   $templates template wajah pengguna (sudah didekripsi)
 * @return array<string,mixed>
 * @throws InputException
 */
function v1_build_request(array $input, array $templates): array
{
    [, $b64] = parse_image_data_url($input['image'] ?? null);
    return ['image' => $b64, 'templates' => $templates];
}
