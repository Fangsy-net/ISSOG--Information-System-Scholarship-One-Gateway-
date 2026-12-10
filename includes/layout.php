<?php

function render_header(string $title, string $role, string $active, string $base): void
{
    $GLOBALS['layout_base'] = $base;
    $flash = get_flash();
    $nama = $_SESSION['nama'] ?? 'Pengguna';

    if ($role === 'admin') {
        $nav_items = [
            'dashboard' => ['label' => 'Dashboard', 'href' => $base . '/admin/dashboard.php'],
            'pengguna' => ['label' => 'Pengguna', 'href' => $base . '/admin/pengguna/index.php'],
            'beasiswa' => ['label' => 'Beasiswa', 'href' => $base . '/admin/beasiswa/index.php'],
            'persyaratan' => ['label' => 'Persyaratan', 'href' => $base . '/admin/persyaratan/index.php'],
            'verifikasi' => ['label' => 'Verifikasi', 'href' => $base . '/admin/verifikasi/index.php'],
            'kriteria' => ['label' => 'Kriteria', 'href' => $base . '/admin/kriteria/index.php'],
            'seleksi' => ['label' => 'Seleksi', 'href' => $base . '/admin/seleksi/index.php'],
            'laporan' => ['label' => 'Laporan', 'href' => $base . '/admin/laporan/index.php'],
        ];
        $brand_label = 'ISSOG Admin';
        $home_href = $base . '/admin/dashboard.php';
    } else {
        $nav_items = [
            'dashboard' => ['label' => 'Dashboard', 'href' => $base . '/applicant/dashboard.php'],
            'profil' => ['label' => 'Profil Saya', 'href' => $base . '/applicant/profil.php'],
            'beasiswa' => ['label' => 'Program Beasiswa', 'href' => $base . '/applicant/beasiswa.php'],
            'dokumen' => ['label' => 'Unggah Dokumen', 'href' => $base . '/applicant/dokumen.php'],
            'hasil' => ['label' => 'Hasil Seleksi', 'href' => $base . '/applicant/hasil.php'],
        ];
        $brand_label = 'ISSOG Pendaftar';
        $home_href = $base . '/applicant/dashboard.php';
    }
    ?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= e($title) ?> - Sistem Informasi Beasiswa</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="<?= e($base) ?>/assets/css/style.css" rel="stylesheet">
</head>
<body>
<nav class="navbar navbar-expand-lg navbar-dark bg-dark shadow-sm no-print">
    <div class="container-fluid px-3 px-lg-4">
        <a class="navbar-brand fw-bold" href="<?= e($home_href) ?>"><?= e($brand_label) ?></a>
        <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#mainNav"
                aria-controls="mainNav" aria-expanded="false" aria-label="Toggle navigation">
            <span class="navbar-toggler-icon"></span>
        </button>
        <div class="collapse navbar-collapse" id="mainNav">
            <ul class="navbar-nav me-auto mb-2 mb-lg-0">
                <?php foreach ($nav_items as $key => $item): ?>
                    <li class="nav-item">
                        <a class="nav-link <?= $active === $key ? 'active fw-semibold bg-primary rounded px-2 text-white' : '' ?>"
                           href="<?= e($item['href']) ?>">
                            <?= e($item['label']) ?>
                        </a>
                    </li>
                <?php endforeach; ?>
            </ul>
            <div class="d-flex align-items-center gap-3 text-light small">
                <span><?= e($nama) ?></span>
                <a class="btn btn-danger btn-sm" href="<?= e($base) ?>/auth/logout.php">Logout</a>
            </div>
        </div>
    </div>
</nav>
<main class="container py-4">
    <?php if ($flash): ?>
        <?php
        $alert_class = match ($flash['type']) {
            'success' => 'alert-success',
            'warning' => 'alert-warning',
            'info' => 'alert-info',
            default => 'alert-error',
        };
        ?>
        <div class="alert <?= $alert_class ?> alert-auto-dismiss"><?= e($flash['message']) ?></div>
    <?php endif; ?>
<?php
}

function render_footer(?string $base = null): void
{
    $base = $base ?? ($GLOBALS['layout_base'] ?? '..');
    ?>
</main>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script src="<?= e($base) ?>/assets/js/app.js"></script>
</body>
</html>
<?php
}
