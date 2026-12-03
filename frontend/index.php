<?php
declare(strict_types=1);
require_once __DIR__ . '/../backend/php/includes/bootstrap.php';
require_once __DIR__ . '/partials/layout.php';

$loggedIn = current_user() !== null;
page_head('Beranda');
?>
<header class="hero">
  <div class="container-xl py-4 py-lg-5 px-3 px-lg-4">
    <nav class="d-flex justify-content-between align-items-center mb-5">
      <span class="d-flex align-items-center gap-2 fw-bold"><span class="brand-mark"><?= brand_icon() ?></span> FRAS</span>
      <span class="d-flex gap-2">
        <?php if ($loggedIn): ?>
          <a class="btn btn-light btn-sm" href="<?= e(app_url('frontend/dashboard.php')) ?>">Dashboard</a>
        <?php else: ?>
          <a class="btn btn-outline-light btn-sm" href="<?= e(app_url('frontend/login.php')) ?>">Login</a>
          <a class="btn btn-primary btn-sm" href="<?= e(app_url('frontend/register.php')) ?>">Register</a>
        <?php endif; ?>
      </span>
    </nav>
    <div class="row align-items-center pb-3">
      <div class="col-lg-8">
        <h1 class="display-5 fw-bold mb-3">Face Recognition Authentication System</h1>
        <p class="lead mb-4">Aplikasi demonstrasi autentikasi dengan pengenalan wajah untuk menganalisis kerentanan
          <strong>Face Spoofing</strong> dan membandingkan sistem <em>sebelum</em> dan <em>sesudah</em> penerapan
          Liveness Detection.</p>
        <div class="d-flex flex-wrap gap-2">
          <a class="btn btn-primary btn-lg" href="<?= e(app_url('frontend/login.php')) ?>">Login</a>
          <a class="btn btn-outline-light btn-lg" href="<?= e(app_url('frontend/register.php')) ?>">Register</a>
        </div>
      </div>
    </div>
  </div>
</header>

<main class="container-xl py-5 px-3 px-lg-4">
  <h2 class="h4 text-navy fw-bold mb-3">Dua versi sistem</h2>
  <div class="row g-4 mb-5">
    <div class="col-md-6">
      <div class="card version-card v1"><div class="card-body">
        <span class="pill pill-red mb-2">Version 1</span>
        <h3 class="h5 text-navy">Vulnerable Face Recognition</h3>
        <p class="text-muted-2">Simulasi sistem yang hanya mencocokkan wajah dengan data tersimpan.</p>
        <ul>
          <li>OpenCV + DeepFace (Facenet512, jarak cosine)</li>
          <li>Tanpa Liveness Detection</li>
          <li>Foto cetak, layar HP, atau monitor berpotensi diterima</li>
          <li>Kerentanan hanya pada mekanisme wajah (database &amp; session tetap aman)</li>
        </ul>
      </div></div>
    </div>
    <div class="col-md-6">
      <div class="card version-card"><div class="card-body">
        <span class="pill pill-blue mb-2">Version 2</span>
        <h3 class="h5 text-navy">Improved Face Recognition</h3>
        <p class="text-muted-2">Pengembangan V1 dengan pemeriksaan keaktifan wajah sebelum pencocokan.</p>
        <ul>
          <li>Model &amp; threshold pencocokan sama persis dengan V1 (perbandingan adil)</li>
          <li>Instruksi acak dari server: berkedip, toleh kiri, toleh kanan</li>
          <li>Anti-spoofing: frame statis, moiré/glare/blur, model opsional</li>
          <li>Pencocokan identitas hanya setelah liveness lolos</li>
        </ul>
      </div></div>
    </div>
  </div>

  <h2 class="h4 text-navy fw-bold mb-3">Fitur</h2>
  <div class="row g-3 mb-4">
    <?php foreach ([
        ['Register wajah', 'Daftar dengan nama, username, password, dan 3 foto wajah dari webcam.'],
        ['Login wajah', 'Masuk dengan username + pemindaian wajah; pilih Version 1 atau 2.'],
        ['Riwayat login', 'Setiap percobaan tercatat: status, versi, jenis, dan deteksi spoofing.'],
        ['Security Testing', 'Uji foto cetak, layar HP, monitor, video, dan orang lain; statistik otomatis.'],
    ] as [$t, $d]): ?>
      <div class="col-sm-6 col-lg-3"><div class="card h-100"><div class="card-body">
        <h3 class="h6 text-navy"><?= e($t) ?></h3><p class="small text-muted-2 mb-0"><?= e($d) ?></p>
      </div></div></div>
    <?php endforeach; ?>
  </div>

  <div class="alert alert-warning mb-0" role="note">
    <strong>Catatan keterbatasan:</strong> Liveness Detection pada Version 2 mempersulit serangan foto/layar/video
    sederhana, tetapi <strong>tidak menjamin kebal</strong> terhadap semua serangan (mis. deepfake real-time,
    kamera virtual, atau video yang direspons manual). Proyek ini untuk demonstrasi dan penelitian.
  </div>
</main>
<?php page_foot(); ?>
