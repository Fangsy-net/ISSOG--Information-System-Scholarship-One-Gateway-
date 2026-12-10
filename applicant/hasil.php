<?php
require_once __DIR__ . "/../config/database.php";
require_once __DIR__ . "/../includes/helpers.php";
require_once __DIR__ . "/../includes/layout.php";

require_role('applicant', '..');

$id_user = (int) $_SESSION['id_user'];

$stmt = mysqli_prepare($conn, "SELECT id_applicant FROM applicants WHERE id_user = ?");
mysqli_stmt_bind_param($stmt, "i", $id_user);
mysqli_stmt_execute($stmt);
$data = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
mysqli_stmt_close($stmt);

if (!$data) {
    set_flash('warning', 'Profil mahasiswa belum ditemukan. Silakan lengkapi profil terlebih dahulu.');
    redirect('profil.php');
}

$id_applicant = (int) $data['id_applicant'];

$sql = "SELECT
            a.id_application,
            a.tanggal_daftar,
            a.status,
            a.catatan_admin,
            s.nama_beasiswa,
            s.penyelenggara,
            s.kuota,
            sr.nilai_preferensi,
            sr.peringkat,
            sr.keputusan,
            sr.tanggal_hasil
        FROM applications a
        JOIN scholarships s ON a.id_scholarship = s.id_scholarship
        LEFT JOIN selection_results sr ON a.id_application = sr.id_application
        WHERE a.id_applicant = ?
        ORDER BY a.id_application DESC";

$stmt = mysqli_prepare($conn, $sql);
mysqli_stmt_bind_param($stmt, "i", $id_applicant);
mysqli_stmt_execute($stmt);
$res = mysqli_stmt_get_result($stmt);
$rows = [];
while ($r = mysqli_fetch_assoc($res)) {
    $rows[] = $r;
}
mysqli_stmt_close($stmt);

render_header('Hasil Seleksi Beasiswa', 'applicant', 'hasil', '..');
?>

<div class="card">
    <h2>Status & Hasil Seleksi Beasiswa</h2>
    <p class="muted">Pantau status pendaftaran, catatan verifikasi admin, serta peringkat dan keputusan seleksi akhir Anda.</p>
</div>

<div class="card">
    <?php if (empty($rows)): ?>
        <p class="muted">Anda belum memiliki pendaftaran beasiswa. <a href="beasiswa.php">Daftar beasiswa sekarang</a>.</p>
    <?php else: ?>
        <div class="table-wrap">
            <table>
                <thead>
                    <tr>
                        <th>Program Beasiswa</th>
                        <th>Tanggal Daftar</th>
                        <th>Status Berkas</th>
                        <th>Catatan Admin</th>
                        <th>Nilai Preferensi</th>
                        <th>Peringkat</th>
                        <th>Keputusan Akhir</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($rows as $row): ?>
                        <tr>
                            <td>
                                <strong><?= e($row['nama_beasiswa']) ?></strong>
                                <div class="muted"><?= e($row['penyelenggara']) ?> (Kuota: <?= (int) $row['kuota'] ?>)</div>
                            </td>
                            <td><?= e($row['tanggal_daftar']) ?></td>
                            <td>
                                <span class="badge <?= badge_class($row['status']) ?>">
                                    <?= e(label_status($row['status'])) ?>
                                </span>
                            </td>
                            <td><?= !empty($row['catatan_admin']) ? e($row['catatan_admin']) : '<span class="muted">-</span>' ?></td>
                            <td>
                                <?= $row['nilai_preferensi'] !== null ? e(number_format((float) $row['nilai_preferensi'], 4)) : '<span class="muted">-</span>' ?>
                            </td>
                            <td>
                                <?= $row['peringkat'] !== null ? '#' . (int) $row['peringkat'] : '<span class="muted">-</span>' ?>
                            </td>
                            <td>
                                <?php if ($row['keputusan']): ?>
                                    <span class="badge <?= badge_class($row['keputusan']) ?>">
                                        <?= e(label_status($row['keputusan'])) ?>
                                    </span>
                                <?php else: ?>
                                    <span class="muted">Belum diumumkan</span>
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
