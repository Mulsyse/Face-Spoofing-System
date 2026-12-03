<?php
declare(strict_types=1);
require_once __DIR__ . '/../backend/php/includes/bootstrap.php';
require_once __DIR__ . '/partials/layout.php';

if (current_user()) {
    redirect('frontend/dashboard.php');
}
$flash = null;
if (isset($_GET['registered'])) {
    $flash = ['success', 'Registrasi berhasil. Silakan login dengan wajah Anda.'];
} elseif (isset($_GET['logged_out'])) {
    $flash = ['info', 'Anda telah logout.'];
}
page_head('Login');
?>
<main class="container-xl py-4 px-3 px-lg-4">
  <div class="d-flex justify-content-between align-items-center mb-4">
    <a class="d-flex align-items-center gap-2 text-navy fw-bold text-decoration-none" href="<?= e(app_url('frontend/')) ?>">
      <span class="brand-mark"><?= brand_icon() ?></span> FRAS</a>
    <a class="btn btn-outline-secondary btn-sm" href="<?= e(app_url('frontend/register.php')) ?>">Belum punya akun? Register</a>
  </div>

  <?php if ($flash): ?><div class="alert alert-<?= e($flash[0]) ?>" role="status"><?= e($flash[1]) ?></div><?php endif; ?>

  <h1 class="h3 page-title mb-3">Login dengan wajah</h1>
  <div class="row g-4">
    <div class="col-lg-5">
      <div class="card"><div class="card-body">
        <form id="login-form" novalidate autocomplete="off">
          <div class="mb-3">
            <div class="form-label">Versi sistem</div>
            <div class="seg" role="radiogroup" aria-label="Versi sistem">
              <input type="radio" name="version" id="v1" value="1"><label for="v1">Version 1</label>
              <input type="radio" name="version" id="v2" value="2" checked><label for="v2">Version 2</label>
            </div>
            <div class="note mt-2" id="version-note"></div>
          </div>
          <div class="mb-3">
            <label class="form-label" for="username">Username</label>
            <input class="form-control" id="username" name="username" maxlength="50" required autocomplete="username">
          </div>
          <div class="mb-3">
            <label class="form-label" for="password">Password</label>
            <input class="form-control" id="password" name="password" type="password" maxlength="72" required autocomplete="current-password">
            <div class="note mt-1">Login memakai dua faktor: password dan wajah.</div>
          </div>
          <div class="d-grid gap-2">
            <button class="btn btn-navy" id="btn-cam" type="button">Aktifkan kamera</button>
            <button class="btn btn-primary" id="btn-scan" type="submit" disabled>Pindai wajah &amp; login</button>
          </div>
        </form>
        <div id="result" class="result-box mt-3" hidden aria-live="polite"></div>
      </div></div>
    </div>
    <div class="col-lg-7">
      <div class="card"><div class="card-body">
        <?php camera_panel(); ?>
        <p class="note text-center mt-3 mb-0">Pratinjau tampil seperti cermin. Di Version 2, ikuti instruksi di bagian bawah video.</p>
      </div></div>
    </div>
  </div>
</main>
<?php page_foot(['camera', 'scan', 'login']); ?>
