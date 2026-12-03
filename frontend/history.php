<?php
declare(strict_types=1);
require_once __DIR__ . '/../backend/php/includes/bootstrap.php';
require_once __DIR__ . '/partials/layout.php';

$user = require_login_page();
$perPage = 15;
$page = max(1, (int) ($_GET['page'] ?? 1));
$data = fetch_history((int) $user['id'], $perPage, ($page - 1) * $perPage);
$pages = max(1, (int) ceil($data['total'] / $perPage));

dashboard_start('Riwayat Login', 'history', $user);
?>
<h1 class="h3 page-title mb-1">Riwayat login &amp; logout</h1>
<p class="text-muted-2 mb-4">Semua percobaan autentikasi pada akun Anda, termasuk pengujian di Security Testing.</p>

<div class="card">
  <div class="table-responsive"><table class="table table-hover align-middle mb-0">
    <thead><tr>
      <th>Nama</th><th>Waktu percobaan</th><th>Status</th><th>Versi</th><th>Jenis percobaan</th><th>Deteksi spoofing</th><th>Logout</th><th>Hasil pemeriksaan</th>
    </tr></thead>
    <tbody>
    <?php foreach ($data['rows'] as $r):
        $d = json_decode((string) $r['detection_result'], true);
        $msg = is_array($d) ? (string) ($d['message'] ?? '') : '';
        $dist = is_array($d) && isset($d['recognition']['distance']) ? ' (jarak ' . $d['recognition']['distance'] . ')' : '';
    ?>
      <tr>
        <td><?= e($r['name']) ?></td>
        <td class="text-nowrap"><?= e($r['login_time']) ?></td>
        <td><?= status_pill($r['login_status']) ?></td>
        <td><?= e($r['recognition_version']) ?></td>
        <td><?= e(attempt_label($r['attempt_type'])) ?></td>
        <td><?= (int) $r['spoofing_detected'] === 1 ? '<span class="pill pill-green">Terdeteksi</span>' : '<span class="pill pill-gray">Tidak</span>' ?></td>
        <td class="text-nowrap"><?= $r['logout_time'] ? e($r['logout_time']) : '<span class="text-muted-2">–</span>' ?></td>
        <td class="small text-muted-2"><?= e($msg . $dist) ?></td>
      </tr>
    <?php endforeach; ?>
    <?php if (!$data['rows']): ?><tr><td colspan="8" class="text-center text-muted-2 py-4">Belum ada riwayat.</td></tr><?php endif; ?>
    </tbody></table></div>
</div>

<?php if ($pages > 1): ?>
<nav class="mt-3" aria-label="Halaman riwayat"><ul class="pagination mb-0">
  <?php for ($i = 1; $i <= $pages; $i++): ?>
    <li class="page-item<?= $i === $page ? ' active' : '' ?>"><a class="page-link" href="?page=<?= $i ?>"><?= $i ?></a></li>
  <?php endfor; ?>
</ul></nav>
<?php endif; ?>
<?php dashboard_end(); ?>
