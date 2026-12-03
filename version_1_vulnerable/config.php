<?php
/**
 * VERSION 1 – Vulnerable Face Recognition (simulasi untuk penelitian).
 *
 * Konfigurasi ini sengaja terpisah dari Version 2 agar kedua versi tidak
 * tercampur. Kerentanan HANYA pada mekanisme autentikasi wajah: tidak ada
 * Liveness Detection. Database, session, dan bagian lain tetap aman.
 */
declare(strict_types=1);

return [
    'version' => 1,
    'label' => 'Version 1',
    'name' => 'Vulnerable Face Recognition',
    'endpoint' => '/v1/authenticate',     // endpoint Python khusus Version 1
    'requires_liveness' => false,
    'summary' => 'Hanya mencocokkan wajah dengan template tersimpan. Tanpa liveness detection.',
];
