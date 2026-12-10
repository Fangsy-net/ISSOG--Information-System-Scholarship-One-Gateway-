<?php
require_once __DIR__ . "/../config/database.php";
require_once __DIR__ . "/../includes/helpers.php";
require_once __DIR__ . "/../includes/layout.php";

require_role('admin', '..');

$stats = [
    'total_beasiswa' => 0,
    'beasiswa_dibuka' => 0,
    'total_pendaftar' => 0,
    'perlu_verifikasi' => 0,
    'siap_dinilai' => 0,
];

$q1 = mysqli_fetch_assoc(mysqli_query($conn, "SELECT COUNT(*) AS c FROM scholarships"));
$stats['total_beasiswa'] = (int) ($q1['c'] ?? 0);

$q2 = mysqli_fetch_assoc(mysqli_query($conn, "SELECT COUNT(*) AS c FROM scholarships WHERE status = 'dibuka'"));
$stats['beasiswa_dibuka'] = (int) ($q2['c'] ?? 0);

$q3 = mysqli_fetch_assoc(mysqli_query($conn, "SELECT COUNT(*) AS c FROM applications"));
$stats['total_pendaftar'] = (int) ($q3['c'] ?? 0);

$q4 = mysqli_fetch_assoc(mysqli_query($conn, "SELECT COUNT(*) AS c FROM applications WHERE status = 'submitted'"));
$stats['perlu_verifikasi'] = (int) ($q4['c'] ?? 0);

$q5 = mysqli_fetch_assoc(mysqli_query($conn, "SELECT COUNT(*) AS c FROM applications WHERE status = 'verified'"));
$stats['siap_dinilai'] = (int) ($q5['c'] ?? 0);

$recent_apps = mysqli_query(
    $conn,
    "SELECT a.id_application, a.status, a.tanggal_daftar, u.nama, ap.nim, s.nama_beasiswa
     FROM applications a
     JOIN applicants ap ON a.id_applicant = ap.id_applicant
     JOIN users u ON ap.id_user = u.id_user
     JOIN scholarships s ON a.id_scholarship = s.id_scholarship
     ORDER BY a.id_application DESC
     LIMIT 10"
);

render_header('Dashboard Admin', 'admin', 'dashboard', '..');
?>

<div class="card">
    <h2>Dashboard Admin</h2>
    <p class="muted">Selamat datang, <strong><?= e($_SESSION['nama']) ?></strong>! Kelola program beasiswa, persyaratan, verifikasi berkas, kriteria penilaian, dan hasil seleksi.</p>
    <div class="inline-actions">
        <a class="btn" href="pengguna/index.php">Manajemen Pengguna</a>
        <a class="btn" href="beasiswa/index.php">Kelola Beasiswa</a>
        <a class="btn" href="persyaratan/index.php">Kelola Persyaratan</a>
        <a class="btn" href="verifikasi/index.php">Verifikasi Berkas</a>
        <a class="btn" href="kriteria/index.php">Kriteria & Bobot</a>
        <a class="btn btn-success" href="seleksi/index.php">Penilaian & Seleksi</a>
        <a class="btn btn-info" href="laporan/index.php">Laporan & Rekap</a>
    </div>
</div>

<div class="grid">
    <div class="stat-card">
        <div class="stat-label">Total Program Beasiswa</div>
        <div class="stat-value"><?= $stats['total_beasiswa'] ?></div>
    </div>
    <div class="stat-card">
        <div class="stat-label">Beasiswa Dibuka</div>
        <div class="stat-value"><?= $stats['beasiswa_dibuka'] ?></div>
    </div>
    <div class="stat-card">
        <div class="stat-label">Total Pendaftaran</div>
        <div class="stat-value"><?= $stats['total_pendaftar'] ?></div>
    </div>
    <div class="stat-card">
        <div class="stat-label">Menunggu Verifikasi</div>
        <div class="stat-value"><?= $stats['perlu_verifikasi'] ?></div>
    </div>
    <div class="stat-card">
        <div class="stat-label">Siap Dinilai</div>
        <div class="stat-value"><?= $stats['siap_dinilai'] ?></div>
    </div>
</div>

<div class="card">
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
        <h3 class="mb-0">Pendaftaran Terbaru</h3>
        <input type="search" data-table-search="#recent-apps-table"
               placeholder="Cari cepat mahasiswa / NIM / beasiswa..." style="max-width:280px;">
    </div>
    <?php if (mysqli_num_rows($recent_apps) === 0): ?>
        <p class="muted">Belum ada data pendaftaran masuk.</p>
    <?php else: ?>
        <div class="table-wrap">
            <table id="recent-apps-table">
                <thead>
                    <tr>
                        <th>Mahasiswa</th>
                        <th>NIM</th>
                        <th>Beasiswa</th>
                        <th>Tanggal Daftar</th>
                        <th>Status</th>
                    </tr>
                </thead>
                <tbody>
                    <?php while ($row = mysqli_fetch_assoc($recent_apps)): ?>
                        <tr>
                            <td><?= e($row['nama']) ?></td>
                            <td><?= e($row['nim']) ?></td>
                            <td><?= e($row['nama_beasiswa']) ?></td>
                            <td><?= e($row['tanggal_daftar']) ?></td>
                            <td><span class="badge <?= badge_class($row['status']) ?>"><?= e(label_status($row['status'])) ?></span></td>
                        </tr>
                    <?php endwhile; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</div>

<?php render_footer(); ?>
