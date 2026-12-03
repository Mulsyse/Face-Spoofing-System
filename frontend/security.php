<?php
declare(strict_types=1);
require_once __DIR__ . '/../backend/php/includes/bootstrap.php';
require_once __DIR__ . '/partials/layout.php';

$user = require_login_page();
$sc = scenarios();
$scJson = json_encode($sc, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);

dashboard_start('Security Testing', 'security', $user);
?>
<h1 class="h3 page-title mb-1">Security Testing</h1>
<p class="text-muted-2 mb-3">Uji kedua versi terhadap serangan Face Spoofing pada <strong>akun Anda sendiri</strong>
  (@<?= e($user['username']) ?>). Verdict dan statistik dihitung otomatis dari hasil sistem dan disimpan ke database.</p>

<div class="alert alert-info" role="note">
  <strong>Etika pengujian:</strong> hanya gunakan foto/video wajah Anda sendiri atau orang yang memberi izin.
  <strong>Face Recognition Accuracy</strong> (mengenali pemilik) dan <strong>PAD Performance</strong> (menolak media palsu)
  adalah dua hal berbeda dan dilaporkan terpisah.
</div>

<script type="application/json" id="scenario-data"><?= $scJson ?></script>

<div class="row g-4 mb-4">
  <div class="col-xl-6">
    <div class="card h-100"><div class="card-header">Pengaturan pengujian</div><div class="card-body">
      <form id="test-form" novalidate>
        <div class="mb-3">
          <div class="form-label">Versi yang diuji</div>
          <div class="seg" role="radiogroup" aria-label="Versi yang diuji">
            <input type="radio" name="version" id="v1" value="1" checked><label for="v1">Version 1 · Vulnerable</label>
            <input type="radio" name="version" id="v2" value="2"><label for="v2">Version 2 · Improved</label>
          </div>
        </div>
        <div class="form-label">Skenario</div>
        <div class="d-grid gap-2 mb-3">
          <?php $first = true; foreach ($sc as $key => $s): ?>
            <label class="scenario">
              <input type="radio" name="scenario" value="<?= e($key) ?>"<?= $first ? ' checked' : '' ?>>
              <span class="fw-semibold"><?= e($s['label']) ?></span>
              <span class="d-block small text-muted-2 ms-4">V1: <?= e($s['v1']) ?> · V2: <?= e($s['v2']) ?></span>
            </label>
          <?php $first = false; endforeach; ?>
        </div>
        <div class="note mb-1"><strong>Cara:</strong> <span id="how"></span></div>
        <div class="note mb-3"><strong>Harapan:</strong> <span id="expected"></span></div>
        <div class="d-grid gap-2">
          <button class="btn btn-navy" id="btn-cam" type="button">Aktifkan kamera</button>
          <button class="btn btn-primary" id="btn-run" type="submit" disabled>Jalankan pengujian</button>
        </div>
      </form>
    </div></div>
  </div>
  <div class="col-xl-6">
    <div class="card h-100"><div class="card-header">Kamera &amp; hasil</div><div class="card-body">
      <?php camera_panel(); ?>
      <div id="verdict" class="alert mt-3 mb-3" hidden role="status"></div>
      <div id="result" class="result-box mt-3" hidden aria-live="polite"></div>
    </div></div>
  </div>
</div>

<h2 class="h5 text-navy fw-bold mb-3">Statistik pengujian</h2>
<div class="row g-4 mb-4" id="stats"><div class="col-12 text-muted-2">Memuat statistik…</div></div>

<div class="card mb-4">
  <div class="card-header">Pengujian terbaru Anda</div>
  <div class="table-responsive"><table class="table table-sm align-middle mb-0">
    <thead><tr><th>Waktu</th><th>Versi</th><th>Skenario</th><th>Jarak</th><th>Verdict</th></tr></thead>
    <tbody id="recent-body"></tbody></table></div>
</div>

<div class="card"><div class="card-header">Cara membaca &amp; keterbatasan</div><div class="card-body small">
  <ul class="mb-2">
    <li><strong>TAR/FRR/FAR</strong> memakai skenario “wajah asli” dan “orang lain”. Untuk V2, FRR juga memuat pengguna asli yang gagal liveness.</li>
    <li><strong>APCER</strong> = persentase serangan yang berhasil lolos (makin kecil makin baik). <strong>Deteksi spoofing</strong> = serangan yang dikenali sebagai media palsu. V1 selalu 0% karena memang tidak memeriksa.</li>
    <li>Hasil bergantung pada webcam, cahaya, kualitas foto/layar, dan jumlah sampel. Lakukan puluhan percobaan per skenario sebelum menarik kesimpulan.</li>
    <li>V2 <strong>tidak kebal</strong>: deepfake real-time, kamera virtual, atau video yang direspons manual dapat lolos.</li>
  </ul>
</div></div>
<?php dashboard_end(['camera', 'scan', 'security']); ?>
