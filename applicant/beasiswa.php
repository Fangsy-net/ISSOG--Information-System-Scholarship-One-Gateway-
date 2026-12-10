<?php
require_once __DIR__ . "/../config/database.php";
require_once __DIR__ . "/../includes/helpers.php";
require_once __DIR__ . "/../includes/layout.php";

require_role('applicant', '..');

$id_user = (int) $_SESSION['id_user'];

// Ambil ID applicant berdasarkan akun yang login
$stmt = mysqli_prepare($conn, "SELECT id_applicant FROM applicants WHERE id_user = ?");
mysqli_stmt_bind_param($stmt, "i", $id_user);
mysqli_stmt_execute($stmt);
$data_applicant = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
mysqli_stmt_close($stmt);

if (!$data_applicant) {
    set_flash('warning', 'Profil mahasiswa belum ditemukan. Silakan lengkapi profil terlebih dahulu.');
    redirect('profil.php');
}

$id_applicant = (int) $data_applicant['id_applicant'];

// Proses mulai pendaftaran
if ($_SERVER["REQUEST_METHOD"] === "POST") {
    if (!verify_csrf()) {
        set_flash('error', 'Permintaan tidak valid. Silakan coba lagi.');
        redirect('beasiswa.php');
    }

    $id_scholarship = (int) ($_POST['id_scholarship'] ?? 0);

    // Pastikan beasiswa masih dibuka & dalam periode pendaftaran
    $stmt = mysqli_prepare(
        $conn,
        "SELECT id_scholarship FROM scholarships
         WHERE id_scholarship = ?
           AND status = 'dibuka'
           AND (tanggal_mulai IS NULL OR tanggal_mulai <= CURDATE())
           AND (tanggal_selesai IS NULL OR tanggal_selesai >= CURDATE())"
    );
    mysqli_stmt_bind_param($stmt, "i", $id_scholarship);
    mysqli_stmt_execute($stmt);
    $beasiswa_tersedia = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
    mysqli_stmt_close($stmt);

    if (!$beasiswa_tersedia) {
        set_flash('error', 'Beasiswa tidak tersedia, belum dibuka, atau periode pendaftaran sudah berakhir.');
        redirect('beasiswa.php');
    }

    // Cek apakah mahasiswa sudah pernah mendaftar
    $stmt = mysqli_prepare(
        $conn,
        "SELECT id_application FROM applications WHERE id_applicant = ? AND id_scholarship = ?"
    );
    mysqli_stmt_bind_param($stmt, "ii", $id_applicant, $id_scholarship);
    mysqli_stmt_execute($stmt);
    $sudah_daftar = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
    mysqli_stmt_close($stmt);

    if ($sudah_daftar) {
        set_flash('warning', 'Anda sudah pernah memulai pendaftaran beasiswa ini.');
        redirect('dokumen.php');
    }

    try {
        $stmt = mysqli_prepare(
            $conn,
            "INSERT INTO applications (id_applicant, id_scholarship) VALUES (?, ?)"
        );
        mysqli_stmt_bind_param($stmt, "ii", $id_applicant, $id_scholarship);
        mysqli_stmt_execute($stmt);
        mysqli_stmt_close($stmt);

        set_flash('success', 'Pendaftaran berhasil dibuat (status: Draft). Silakan unggah dokumen persyaratan lalu ajukan pendaftaran.');
        redirect('dokumen.php');
    } catch (mysqli_sql_exception $e) {
        set_flash('error', 'Gagal membuat pendaftaran. Silakan coba lagi.');
        redirect('beasiswa.php');
    }
}

// Ambil pendaftaran yang sudah dimiliki applicant
$existing_apps = [];
$stmt = mysqli_prepare($conn, "SELECT id_scholarship, status FROM applications WHERE id_applicant = ?");
mysqli_stmt_bind_param($stmt, "i", $id_applicant);
mysqli_stmt_execute($stmt);
$res_apps = mysqli_stmt_get_result($stmt);
while ($a = mysqli_fetch_assoc($res_apps)) {
    $existing_apps[(int) $a['id_scholarship']] = $a['status'];
}
mysqli_stmt_close($stmt);

// Ambil persyaratan per beasiswa
$reqs_by_scholarship = [];
$res_reqs = mysqli_query(
    $conn,
    "SELECT sr.id_scholarship, r.nama_persyaratan, sr.wajib
     FROM scholarship_requirements sr
     JOIN requirements r ON sr.id_requirement = r.id_requirement
     ORDER BY sr.wajib DESC, sr.id_scholarship_requirement ASC"
);
while ($req = mysqli_fetch_assoc($res_reqs)) {
    $reqs_by_scholarship[(int) $req['id_scholarship']][] = $req;
}

// Pencarian program beasiswa
$search_q = trim($_GET['q'] ?? '');
if ($search_q !== '') {
    $like = '%' . $search_q . '%';
    $stmt_b = mysqli_prepare(
        $conn,
        "SELECT * FROM scholarships
         WHERE status = 'dibuka'
           AND (nama_beasiswa LIKE ? OR penyelenggara LIKE ? OR deskripsi LIKE ?)
         ORDER BY id_scholarship DESC"
    );
    mysqli_stmt_bind_param($stmt_b, "sss", $like, $like, $like);
    mysqli_stmt_execute($stmt_b);
    $result = mysqli_stmt_get_result($stmt_b);
} else {
    $result = mysqli_query(
        $conn,
        "SELECT * FROM scholarships WHERE status = 'dibuka' ORDER BY id_scholarship DESC"
    );
}

$today = date('Y-m-d');

render_header('Daftar Program Beasiswa', 'applicant', 'beasiswa', '..');
?>

<div class="card">
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2">
        <div>
            <h2 class="mb-1">Program Beasiswa Tersedia</h2>
            <p class="muted mb-0">Pilih program beasiswa yang sedang dibuka, lalu unggah dokumen persyaratan di halaman Unggah Dokumen.</p>
        </div>
        <form method="GET" class="inline-actions">
            <input type="search" name="q" value="<?= e($search_q) ?>"
                   placeholder="Cari nama atau penyelenggara..." style="width:240px;">
            <button class="btn btn-sm" type="submit">Cari</button>
            <?php if ($search_q !== ''): ?>
                <a class="btn btn-sm btn-secondary" href="beasiswa.php">Reset</a>
            <?php endif; ?>
        </form>
    </div>
</div>

<?php if (mysqli_num_rows($result) > 0): ?>
    <?php while ($row = mysqli_fetch_assoc($result)): ?>
        <?php
        $sid = (int) $row['id_scholarship'];
        $mulai = $row['tanggal_mulai'];
        $selesai = $row['tanggal_selesai'];
        $in_period = (empty($mulai) || $mulai <= $today) && (empty($selesai) || $selesai >= $today);
        $reqs = $reqs_by_scholarship[$sid] ?? [];
        $app_status = $existing_apps[$sid] ?? null;
        ?>
        <div class="card">
            <div style="display:flex; justify-content:space-between; align-items:flex-start; gap:12px; flex-wrap:wrap;">
                <div>
                    <h3 style="margin-bottom:4px;"><?= e($row['nama_beasiswa']) ?></h3>
                    <p class="muted" style="margin:0 0 10px;">Penyelenggara: <strong><?= e($row['penyelenggara']) ?></strong></p>
                </div>
                <div>
                    <?php if ($app_status): ?>
                        <span class="badge <?= badge_class($app_status) ?>">Sudah Daftar: <?= e(label_status($app_status)) ?></span>
                    <?php elseif (!$in_period): ?>
                        <span class="badge badge-danger">Di Luar Periode Pendaftaran</span>
                    <?php else: ?>
                        <span class="badge badge-success">Pendaftaran Dibuka</span>
                    <?php endif; ?>
                </div>
            </div>

            <p><?= nl2br(e($row['deskripsi'])) ?></p>

            <p class="muted">
                <strong>Kuota:</strong> <?= (int) $row['kuota'] ?> &nbsp;|&nbsp;
                <strong>Periode:</strong> <?= e($mulai ?: '-') ?> s/d <?= e($selesai ?: '-') ?>
            </p>

            <div style="margin-bottom:14px;">
                <strong>Persyaratan Dokumen:</strong>
                <?php if (empty($reqs)): ?>
                    <span class="muted">Belum ada persyaratan dokumen yang ditetapkan.</span>
                <?php else: ?>
                    <ul style="margin:6px 0 0 18px; padding:0;">
                        <?php foreach ($reqs as $r): ?>
                            <li>
                                <?= e($r['nama_persyaratan']) ?>
                                <span class="muted">(<?= $r['wajib'] ? 'Wajib' : 'Opsional' ?>)</span>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                <?php endif; ?>
            </div>

            <?php if ($app_status): ?>
                <a class="btn btn-secondary" href="dokumen.php">Kelola Dokumen & Status</a>
            <?php elseif ($in_period): ?>
                <form method="POST">
                    <?= csrf_field() ?>
                    <input type="hidden" name="id_scholarship" value="<?= $sid ?>">
                    <button class="btn" type="submit">Mulai Pendaftaran</button>
                </form>
            <?php else: ?>
                <button class="btn btn-secondary" type="button" disabled>Periode Tidak Aktif</button>
            <?php endif; ?>
        </div>
    <?php endwhile; ?>
<?php else: ?>
    <div class="card">
        <p class="muted">Belum ada program beasiswa yang dibuka saat ini.</p>
    </div>
<?php endif; ?>

<?php render_footer(); ?>
