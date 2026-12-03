<?php
declare(strict_types=1);
require_once __DIR__ . '/../backend/php/includes/bootstrap.php';
require_once __DIR__ . '/partials/layout.php';

if (current_user()) {
    redirect('frontend/dashboard.php');
}
page_head('Register');
?>
<main class="container-xl py-4 px-3 px-lg-4">
  <div class="d-flex justify-content-between align-items-center mb-4">
    <a class="d-flex align-items-center gap-2 text-navy fw-bold text-decoration-none" href="<?= e(app_url('frontend/')) ?>">
      <span class="brand-mark"><?= brand_icon() ?></span> FRAS</a>
    <a class="btn btn-outline-secondary btn-sm" href="<?= e(app_url('frontend/login.php')) ?>">Sudah punya akun? Login</a>
  </div>

  <h1 class="h3 page-title mb-3">Buat akun</h1>
  <div class="row g-4">
    <div class="col-lg-5">
      <div class="card"><div class="card-header">1. Data akun</div><div class="card-body">
        <form id="reg-form" novalidate autocomplete="off">
          <div class="mb-3">
            <label class="form-label" for="name">Nama lengkap</label>
            <input class="form-control" id="name" name="name" maxlength="100" required autocomplete="name">
            <div class="invalid-feedback" data-error-for="name"></div>
          </div>
          <div class="mb-3">
            <label class="form-label" for="username">Username</label>
            <input class="form-control" id="username" name="username" maxlength="50" required autocomplete="username">
            <div class="invalid-feedback" data-error-for="username"></div>
          </div>
          <div class="mb-3">
            <label class="form-label" for="password">Password</label>
            <input class="form-control" type="password" id="password" name="password" maxlength="72" required autocomplete="new-password">
            <div class="form-text">Minimal 8 karakter, mengandung huruf dan angka.</div>
            <div class="invalid-feedback" data-error-for="password"></div>
          </div>
          <div class="mb-3">
            <label class="form-label" for="password_confirm">Konfirmasi password</label>
            <input class="form-control" type="password" id="password_confirm" name="password_confirm" maxlength="72" required autocomplete="new-password">
            <div class="invalid-feedback" data-error-for="password_confirm"></div>
          </div>
          <button class="btn btn-primary w-100" id="btn-submit" type="submit" disabled>Daftar</button>
          <p class="note mt-3 mb-0">Yang disimpan: hash password, template wajah <em>terenkripsi</em> (bukan foto), dan satu foto profil
            yang hanya bisa Anda lihat sendiri.</p>
        </form>
      </div></div>
    </div>

    <div class="col-lg-7">
      <div class="card"><div class="card-header">2. Pemindaian wajah (3 foto)</div><div class="card-body">
        <?php camera_panel(); ?>
        <div class="d-flex flex-wrap gap-2 justify-content-center my-3">
          <button class="btn btn-navy" id="btn-cam" type="button">Aktifkan kamera</button>
          <button class="btn btn-primary" id="btn-shots" type="button" disabled>Ambil 3 foto</button>
        </div>
        <div class="thumbs" id="thumbs" aria-label="Foto yang diambil"></div>
        <p class="note text-center mt-3 mb-0">Gunakan pencahayaan merata, wajah di dalam oval, tanpa masker/kacamata gelap. Hanya satu orang di depan kamera.</p>
      </div></div>
    </div>
  </div>
</main>
<?php page_foot(['camera', 'scan', 'register']); ?>
