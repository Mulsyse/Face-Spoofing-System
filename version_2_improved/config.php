<?php
/**
 * VERSION 2 – Improved Face Recognition (dengan Liveness Detection).
 *
 * Terpisah dari Version 1. Pencocokan wajah memakai modul Python yang SAMA
 * dengan Version 1 (model, threshold, metrik jarak identik) agar perbandingan adil.
 */
declare(strict_types=1);

return [
    'version' => 2,
    'label' => 'Version 2',
    'name' => 'Improved Face Recognition',
    'endpoint' => '/v2/authenticate',     // endpoint Python khusus Version 2
    'requires_liveness' => true,
    'summary' => 'Liveness (kedip/toleh acak + anti-spoof) dulu, baru pencocokan identitas.',
];
