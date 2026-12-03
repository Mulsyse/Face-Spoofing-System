<?php
/** Kerangka halaman bersama (head, sidebar, foot). */
declare(strict_types=1);

const BS_CSS_CDN = 'https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css';
const BS_JS_CDN = 'https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js';

function asset(string $path): string
{
    return e(app_url('frontend/assets/' . ltrim($path, '/')));
}

function page_head(string $title, string $bodyClass = ''): void
{
    $css = USE_LOCAL_VENDOR ? asset('vendor/bootstrap.min.css') : e(BS_CSS_CDN);
    echo '<!doctype html><html lang="id"><head><meta charset="utf-8">'
        . '<meta name="viewport" content="width=device-width, initial-scale=1">'
        . '<meta name="csrf" content="' . e(csrf_token()) . '">'
        . '<title>' . e($title) . ' · Face Recognition Authentication System</title>'
        . '<link rel="stylesheet" href="' . $css . '">'
        . '<link rel="stylesheet" href="' . asset('css/app.css') . '">'
        . '</head><body class="' . e($bodyClass) . '" data-base="' . e(BASE_URL) . '">';
}

/** @param list<string> $scripts nama berkas di assets/js (tanpa .js) */
function page_foot(array $scripts = []): void
{
    $js = USE_LOCAL_VENDOR ? asset('vendor/bootstrap.bundle.min.js') : e(BS_JS_CDN);
    echo '<script src="' . $js . '"></script><script src="' . asset('js/common.js') . '"></script>';
    foreach ($scripts as $s) {
        if (preg_match('/^[a-z_]+$/', $s)) {
            echo '<script src="' . asset('js/' . $s . '.js') . '"></script>';
        }
    }
    echo '</body></html>';
}

function brand_icon(): string
{
    return '<svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" '
        . 'stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M4 8V6a2 2 0 0 1 2-2h2M16 4h2a2 2 0 0 1 2 2v2M20 16v2a2 2 0 0 1-2 2h-2M8 20H6a2 2 0 0 1-2-2v-2"/>'
        . '<circle cx="9" cy="10" r=".6"/><circle cx="15" cy="10" r=".6"/><path d="M9 15c1 1 5 1 6 0"/></svg>';
}

/** Mulai halaman dashboard: sidebar + area konten. Tutup dengan dashboard_end(). */
function dashboard_start(string $title, string $active, array $user): void
{
    page_head($title);
    $items = [
        'dashboard' => ['Dashboard', 'dashboard.php'],
        'history' => ['Riwayat Login', 'history.php'],
        'security' => ['Security Testing', 'security.php'],
    ];
    echo '<div class="layout">';
    echo '<aside class="sidebar offcanvas-lg offcanvas-start d-flex flex-column p-3" tabindex="-1" id="sidebar" aria-label="Menu">';
    echo '<div class="d-flex align-items-center gap-2 mb-4 mt-1"><span class="brand-mark">' . brand_icon() . '</span>'
        . '<span class="brand">FRAS<br><small class="fw-normal brand-sub">Face Auth System</small></span></div>';
    echo '<nav class="nav flex-column gap-1 mb-auto">';
    foreach ($items as $key => [$label, $href]) {
        $cls = 'nav-link' . ($key === $active ? ' active' : '');
        echo '<a class="' . $cls . '" href="' . e(app_url('frontend/' . $href)) . '"'
            . ($key === $active ? ' aria-current="page"' : '') . '>' . e($label) . '</a>';
    }
    echo '</nav>';
    echo '<div class="border-top border-secondary pt-3 mt-3"><div class="small mb-2 side-user">Masuk sebagai<br><strong class="text-white">'
        . e($user['name']) . '</strong></div>'
        . '<form method="post" action="' . e(app_url('backend/php/auth/logout.php')) . '">'
        . '<input type="hidden" name="csrf_token" value="' . e(csrf_token()) . '">'
        . '<button class="btn btn-outline-light btn-sm w-100" type="submit">Logout</button></form></div>';
    echo '</aside>';
    echo '<div class="content"><div class="d-lg-none bg-white border-bottom px-3 py-2 d-flex align-items-center gap-2">'
        . '<button class="btn btn-navy btn-sm" type="button" data-bs-toggle="offcanvas" data-bs-target="#sidebar" aria-controls="sidebar">Menu</button>'
        . '<strong class="text-navy">' . e($title) . '</strong></div>';
    echo '<main class="container-xl py-4 px-3 px-lg-4">';
}

function dashboard_end(array $scripts = []): void
{
    echo '</main></div></div>';
    page_foot($scripts);
}

/** Bagian kamera + indikator status (dipakai register/login/security). */
function camera_panel(): void
{
    echo '<div class="cam" id="cam">'
        . '<video id="video" autoplay muted playsinline></video>'
        . '<div class="guide" aria-hidden="true"></div>'
        . '<span class="badge badge-status text-bg-secondary" data-scan-badge role="status">Kamera mati</span>'
        . '<div class="cam-placeholder" data-scan-placeholder>Tekan “Aktifkan kamera” untuk memulai pratinjau.</div>'
        . '<div class="instruction" data-scan-instruction aria-live="polite"></div></div>'
        . '<div class="progress progress-cam mt-2" role="progressbar" aria-label="Kemajuan pemindaian">'
        . '<div class="progress-bar scan-bar" data-scan-progress></div></div>';
}

/** Lencana status login. */
function status_pill(string $status): string
{
    $cls = ['Berhasil' => 'pill-green', 'Gagal' => 'pill-red', 'Error Teknis' => 'pill-amber'][$status] ?? 'pill-gray';
    return '<span class="pill ' . $cls . '">' . e($status) . '</span>';
}

/** Label ramah untuk kolom attempt_type. */
function attempt_label(string $type): string
{
    if ($type === 'normal_login') {
        return 'Login normal';
    }
    if (str_starts_with($type, 'test_')) {
        $key = substr($type, 5);
        $sc = scenarios();
        return 'Pengujian: ' . ($sc[$key]['label'] ?? $key);
    }
    return $type;
}
