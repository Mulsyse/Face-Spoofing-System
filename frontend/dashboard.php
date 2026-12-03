<?php
declare(strict_types=1);
require_once __DIR__ . '/../backend/php/includes/bootstrap.php';
require_once __DIR__ . '/partials/layout.php';

$user = require_login_page();
$loginTime = (string) ($_SESSION['login_time'] ?? '-');
$version = version_label((int) ($_SESSION['login_version'] ?? 1));
$recent = fetch_history((int) $user['id'], 5, 0)['rows'];

dashboard_start('Dashboard', 'dashboard', $user);
?>
<h1 class="h3 page-title mb-4">Dashboard</h1>

<div class="card mb-4"><div class="card-body">
  <div class="row g-4 align-items-center">
    <div class="col-auto">
      <img class="avatar" src="<?= e(app_url('backend/php/api/face_image.php')) ?>" alt="Foto profil wajah">
    </div>
    <div class="col">
      <div class="h4 mb-1 text-navy"><?= e($user['name']) ?></div>
      <div class="text-muted-2 mb-2">@<?= e($user['username']) ?></div>
      <span class="pill pill-green">Login aktif</span>
      <span class="pill <?= $version === 'Version 2' ? 'pill-blue' : 'pill-red' ?> ms-1"><?= e($version) ?></span>
    </div>
  </div>
</div></div>

<div class="row g-3 mb-4">
  <?php foreach ([
      ['Nama pengguna', $user['name']],
      ['Username', $user['username']],
      ['Status login', 'Berhasil – session aktif'],
      ['Waktu login', $loginTime],
      ['Versi sistem yang digunakan', $version . ($version === 'Version 2' ? ' (dengan Liveness)' : ' (tanpa Liveness)')],
      ['Terdaftar sejak', $user['created_at']],
  ] as [$l, $v]): ?>
    <div class="col-sm-6 col-lg-4"><div class="card h-100"><div class="card-body">
      <div class="stat-label"><?= e($l) ?></div><div class="stat-value"><?= e((string) $v) ?></div>
    </div></div></div>
  <?php endforeach; ?>
</div>

<div class="card mb-4">
  <div class="card-header d-flex justify-content-between align-items-center">
    <span>Aktivitas terakhir</span>
    <a class="btn btn-sm btn-outline-primary" href="<?= e(app_url('frontend/history.php')) ?>">Lihat semua</a>
  </div>
  <div class="table-responsive"><table class="table table-sm align-middle mb-0">
    <thead><tr><th>Waktu</th><th>Status</th><th>Versi</th><th>Jenis</th></tr></thead>
    <tbody>
    <?php foreach ($recent as $r): ?>
      <tr><td class="text-nowrap"><?= e($r['login_time']) ?></td>
          <td><?= status_pill($r['login_status']) ?></td>
          <td><?= e($r['recognition_version']) ?></td>
          <td><?= e(attempt_label($r['attempt_type'])) ?></td></tr>
    <?php endforeach; ?>
    <?php if (!$recent): ?><tr><td colspan="4" class="text-center text-muted-2 py-3">Belum ada aktivitas.</td></tr><?php endif; ?>
    </tbody></table></div>
</div>

<div class="d-flex gap-2">
  <a class="btn btn-primary" href="<?= e(app_url('frontend/security.php')) ?>">Buka Security Testing</a>
</div>
<?php dashboard_end(); ?>
