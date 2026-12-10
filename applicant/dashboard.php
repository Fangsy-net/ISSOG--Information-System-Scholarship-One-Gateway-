<?php
require_once __DIR__ . "/../config/database.php";
require_once __DIR__ . "/../includes/helpers.php";
require_once __DIR__ . "/../includes/layout.php";

require_role('applicant', '..');

$id_user = (int) $_SESSION['id_user'];

// Cek profil applicant
$stmt = mysqli_prepare($conn, "SELECT * FROM applicants WHERE id_user = ?");
mysqli_stmt_bind_param($stmt, "i", $id_user);
mysqli_stmt_execute($stmt);
$applicant = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
mysqli_stmt_close($stmt);

$applications = [];
if ($applicant) {
    $id_applicant = (int) $applicant['id_applicant'];
    $sql = "SELECT a.id_application, a.status, a.tanggal_daftar,
                   s.nama_beasiswa, s.penyelenggara, s.status AS scholarship_status,
                   s.tanggal_mulai, s.tanggal_selesai,
                   sr.nilai_preferensi, sr.peringkat, sr.keputusan
            FROM applications a
            JOIN scholarships s ON a.id_scholarship = s.id_scholarship
            LEFT JOIN selection_results sr ON a.id_application = sr.id_application
            WHERE a.id_applicant = ?
            ORDER BY a.id_application DESC";
    $stmt = mysqli_prepare($conn, $sql);
    mysqli_stmt_bind_param($stmt, "i", $id_applicant);
    mysqli_stmt_execute($stmt);
    $res = mysqli_stmt_get_result($stmt);
    while ($row = mysqli_fetch_assoc($res)) {
        $applications[] = $row;
    }
    mysqli_stmt_close($stmt);
}

$open_count_row = mysqli_fetch_assoc(mysqli_query(
    $conn,
    "SELECT COUNT(*) AS total FROM scholarships
     WHERE status = 'dibuka'
     AND (tanggal_mulai IS NULL OR tanggal_mulai <= CURDATE())
     AND (tanggal_selesai IS NULL OR tanggal_selesai >= CURDATE())"
));
$open_scholarships = (int) ($open_count_row['total'] ?? 0);

render_header('Dashboard Pendaftar', 'applicant', 'dashboard', '..');
?>

<div class="card">
    <h2>Selamat datang, <?= e($_SESSION['nama']) ?>!</h2>
    <p class="muted">Ikuti tahapan pendaftaran beasiswa berikut secara berurutan.</p>
    <div class="inline-actions">
        <a class="btn <?= $applicant ? 'btn-secondary' : '' ?>" href="profil.php">1. Lengkapi Profil</a>
        <a class="btn" href="beasiswa.php">2. Pilih Program Beasiswa</a>
        <a class="btn" href="dokumen.php">3. Unggah Dokumen & Ajukan</a>
        <a class="btn btn-secondary" href="hasil.php">4. Lihat Hasil Seleksi</a>
    </div>
</div>

<?php if (!$applicant): ?>
    <div class="alert alert-warning">
        Profil mahasiswa Anda belum diisi. Silakan lengkapi data di halaman <a href="profil.php">Profil Saya</a> sebelum mendaftar beasiswa.
    </div>
<?php endif; ?>

<div class="grid">
    <div class="stat-card">
        <div class="stat-label">Status Profil</div>
        <div class="stat-value" style="font-size:1.3rem;">
            <?= $applicant ? 'Lengkap' : 'Belum Lengkap' ?>
        </div>
    </div>
    <div class="stat-card">
        <div class="stat-label">Beasiswa Sedang Dibuka</div>
        <div class="stat-value"><?= $open_scholarships ?></div>
    </div>
    <div class="stat-card">
        <div class="stat-label">Pendaftaran Saya</div>
        <div class="stat-value"><?= count($applications) ?></div>
    </div>
</div>

<div class="card">
    <h3>Riwayat Pendaftaran Beasiswa</h3>
    <?php if (empty($applications)): ?>
        <p class="muted">Anda belum mendaftar pada program beasiswa apa pun. <a href="beasiswa.php">Lihat program beasiswa dibuka</a>.</p>
    <?php else: ?>
        <div class="table-wrap">
            <table>
                <thead>
                    <tr>
                        <th>Program Beasiswa</th>
                        <th>Penyelenggara</th>
                        <th>Status Pendaftaran</th>
                        <th>Keputusan Seleksi</th>
                        <th>Aksi</th>
                    </tr>
                </thead>
                <tbody>
                    <?php $today = date('Y-m-d'); ?>
                    <?php foreach ($applications as $app): ?>
                        <?php
                        $is_open = ($app['scholarship_status'] === 'dibuka')
                            && (empty($app['tanggal_mulai']) || $app['tanggal_mulai'] <= $today)
                            && (empty($app['tanggal_selesai']) || $app['tanggal_selesai'] >= $today);
                        ?>
                        <tr>
                            <td>
                                <?= e($app['nama_beasiswa']) ?>
                                <?php if ($app['scholarship_status'] !== 'dibuka'): ?>
                                    <div><span class="badge <?= badge_class($app['scholarship_status']) ?>">Program <?= e(label_status($app['scholarship_status'])) ?></span></div>
                                <?php endif; ?>
                            </td>
                            <td><?= e($app['penyelenggara']) ?></td>
                            <td><span class="badge <?= badge_class($app['status']) ?>"><?= e(label_status($app['status'])) ?></span></td>
                            <td>
                                <?php if ($app['keputusan']): ?>
                                    <span class="badge <?= badge_class($app['keputusan']) ?>">
                                        <?= e(label_status($app['keputusan'])) ?>
                                    </span>
                                    (Peringkat #<?= (int) $app['peringkat'] ?>)
                                <?php else: ?>
                                    <span class="muted">Belum tersedia</span>
                                <?php endif; ?>
                            </td>
                            <td>
                                <?php if ($is_open && in_array($app['status'], ['draft', 'revision'], true)): ?>
                                    <a class="btn btn-sm" href="dokumen.php">Lengkapi / Ajukan</a>
                                <?php else: ?>
                                    <a class="btn btn-sm btn-secondary" href="dokumen.php">Lihat Berkas</a>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</div>

<?php render_footer(); ?>
