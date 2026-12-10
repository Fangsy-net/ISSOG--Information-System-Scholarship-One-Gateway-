<?php
require_once __DIR__ . "/../config/database.php";
require_once __DIR__ . "/../includes/helpers.php";
require_once __DIR__ . "/../includes/layout.php";

require_role('applicant', '..');

$id_user = (int) $_SESSION['id_user'];

// Ambil ID applicant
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

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf()) {
        set_flash('error', 'Permintaan tidak valid. Silakan coba lagi.');
        redirect('dokumen.php');
    }

    $action = $_POST['action'] ?? 'upload';
    $id_application = (int) ($_POST['id_application'] ?? 0);

    // Pastikan pendaftaran milik mahasiswa yang login
    $stmt = mysqli_prepare(
        $conn,
        "SELECT a.id_application, a.id_scholarship, a.status,
                s.status AS scholarship_status, s.tanggal_mulai, s.tanggal_selesai
         FROM applications a
         JOIN scholarships s ON a.id_scholarship = s.id_scholarship
         WHERE a.id_application = ? AND a.id_applicant = ?"
    );
    mysqli_stmt_bind_param($stmt, "ii", $id_application, $id_applicant);
    mysqli_stmt_execute($stmt);
    $application = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
    mysqli_stmt_close($stmt);

    if (!$application) {
        set_flash('error', 'Pendaftaran tidak ditemukan.');
        redirect('dokumen.php');
    }

    $today = date('Y-m-d');
    $scholarship_open = ($application['scholarship_status'] === 'dibuka')
        && (empty($application['tanggal_mulai']) || $application['tanggal_mulai'] <= $today)
        && (empty($application['tanggal_selesai']) || $application['tanggal_selesai'] >= $today);

    if ($action === 'submit_application') {
        if (!in_array($application['status'], ['draft', 'revision'], true)) {
            set_flash('warning', 'Pendaftaran ini sudah diajukan sebelumnya.');
            redirect('dokumen.php');
        }
        if (!$scholarship_open) {
            set_flash('error', 'Beasiswa sudah ditutup atau di luar periode pendaftaran.');
            redirect('dokumen.php');
        }

        // Cek seluruh syarat wajib sudah diunggah & tidak ada dokumen berstatus invalid
        $sql_cek = "SELECT sr.id_scholarship_requirement, sr.wajib, r.nama_persyaratan,
                           ad.id_document, ad.status_verifikasi
                    FROM scholarship_requirements sr
                    JOIN requirements r ON sr.id_requirement = r.id_requirement
                    LEFT JOIN application_documents ad
                        ON ad.id_scholarship_requirement = sr.id_scholarship_requirement
                        AND ad.id_application = ?
                    WHERE sr.id_scholarship = ?";
        $stmt_cek = mysqli_prepare($conn, $sql_cek);
        mysqli_stmt_bind_param($stmt_cek, "ii", $id_application, $application['id_scholarship']);
        mysqli_stmt_execute($stmt_cek);
        $res_cek = mysqli_stmt_get_result($stmt_cek);

        $missing = [];
        $invalid_docs = [];
        while ($req = mysqli_fetch_assoc($res_cek)) {
            if ((int) $req['wajib'] === 1 && empty($req['id_document'])) {
                $missing[] = $req['nama_persyaratan'];
            }
            if ($req['status_verifikasi'] === 'invalid') {
                $invalid_docs[] = $req['nama_persyaratan'];
            }
        }
        mysqli_stmt_close($stmt_cek);

        if (!empty($missing)) {
            set_flash('error', 'Lengkapi dokumen wajib berikut sebelum mengajukan: ' . implode(', ', $missing));
            redirect('dokumen.php');
        }
        if (!empty($invalid_docs)) {
            set_flash('error', 'Perbaiki (unggah ulang) dokumen yang ditolak admin terlebih dahulu: ' . implode(', ', $invalid_docs));
            redirect('dokumen.php');
        }

        $stmt_sub = mysqli_prepare($conn, "UPDATE applications SET status = 'submitted' WHERE id_application = ?");
        mysqli_stmt_bind_param($stmt_sub, "i", $id_application);
        mysqli_stmt_execute($stmt_sub);
        mysqli_stmt_close($stmt_sub);

        set_flash('success', 'Pendaftaran berhasil diajukan! Menunggu verifikasi dari admin.');
        redirect('dokumen.php');
    }

    if ($action === 'delete_document') {
        if (!in_array($application['status'], ['draft', 'revision'], true)) {
            set_flash('error', 'Dokumen tidak dapat dihapus karena pendaftaran sudah diajukan atau diproses.');
            redirect('dokumen.php');
        }
        if (!$scholarship_open) {
            set_flash('error', 'Dokumen tidak dapat dihapus karena periode beasiswa sudah berakhir atau ditutup.');
            redirect('dokumen.php');
        }

        $id_document = (int) ($_POST['id_document'] ?? 0);
        $stmt = mysqli_prepare(
            $conn,
            "SELECT id_document, path_file, status_verifikasi
             FROM application_documents
             WHERE id_document = ? AND id_application = ?"
        );
        mysqli_stmt_bind_param($stmt, "ii", $id_document, $id_application);
        mysqli_stmt_execute($stmt);
        $dokumen = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
        mysqli_stmt_close($stmt);

        if (!$dokumen) {
            set_flash('error', 'Dokumen tidak ditemukan.');
            redirect('dokumen.php');
        }

        if ($dokumen['status_verifikasi'] === 'valid') {
            set_flash('warning', 'Dokumen yang sudah diverifikasi valid oleh admin tidak dapat dihapus.');
            redirect('dokumen.php');
        }

        try {
            $stmt = mysqli_prepare(
                $conn,
                "DELETE FROM application_documents WHERE id_document = ? AND id_application = ?"
            );
            mysqli_stmt_bind_param($stmt, "ii", $id_document, $id_application);
            mysqli_stmt_execute($stmt);
            mysqli_stmt_close($stmt);

            if (!empty($dokumen['path_file'])) {
                $base_dir = realpath(__DIR__ . "/../uploads/dokumen");
                $file_lama = realpath(__DIR__ . "/../" . $dokumen['path_file']);
                if ($base_dir && $file_lama && strpos($file_lama, $base_dir) === 0 && is_file($file_lama)) {
                    unlink($file_lama);
                }
            }

            set_flash('success', 'Dokumen berhasil dihapus.');
        } catch (mysqli_sql_exception $e) {
            set_flash('error', 'Gagal menghapus dokumen.');
        }

        redirect('dokumen.php');
    }

    // Action: upload dokumen
    if (!in_array($application['status'], ['draft', 'revision'], true)) {
        set_flash('error', 'Dokumen tidak dapat diubah karena pendaftaran sudah diajukan atau diproses.');
        redirect('dokumen.php');
    }
    if (!$scholarship_open) {
        set_flash('error', 'Dokumen tidak dapat diunggah karena periode beasiswa sudah berakhir atau ditutup.');
        redirect('dokumen.php');
    }

    $id_requirement = (int) ($_POST['id_scholarship_requirement'] ?? 0);

    $stmt = mysqli_prepare(
        $conn,
        "SELECT id_scholarship_requirement FROM scholarship_requirements
         WHERE id_scholarship_requirement = ? AND id_scholarship = ?"
    );
    mysqli_stmt_bind_param($stmt, "ii", $id_requirement, $application['id_scholarship']);
    mysqli_stmt_execute($stmt);
    $requirement = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
    mysqli_stmt_close($stmt);

    if (!$requirement) {
        set_flash('error', 'Persyaratan tidak valid untuk beasiswa ini.');
        redirect('dokumen.php');
    }

    // Cek dokumen lama
    $stmt = mysqli_prepare(
        $conn,
        "SELECT id_document, path_file, status_verifikasi
         FROM application_documents
         WHERE id_application = ? AND id_scholarship_requirement = ?"
    );
    mysqli_stmt_bind_param($stmt, "ii", $id_application, $id_requirement);
    mysqli_stmt_execute($stmt);
    $dokumen_lama = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
    mysqli_stmt_close($stmt);

    if ($dokumen_lama && $dokumen_lama['status_verifikasi'] === 'valid') {
        set_flash('warning', 'Dokumen ini sudah diverifikasi valid oleh admin dan tidak dapat ditimpa.');
        redirect('dokumen.php');
    }

    if (!isset($_FILES['dokumen']) || $_FILES['dokumen']['error'] !== UPLOAD_ERR_OK) {
        set_flash('error', 'File gagal diunggah. Periksa kembali file yang dipilih.');
        redirect('dokumen.php');
    }

    $file = $_FILES['dokumen'];
    if ($file['size'] > 2 * 1024 * 1024) {
        set_flash('error', 'Ukuran file maksimal 2 MB.');
        redirect('dokumen.php');
    }

    $finfo = new finfo(FILEINFO_MIME_TYPE);
    $mime = $finfo->file($file['tmp_name']);
    $format = [
        'application/pdf' => 'pdf',
        'image/jpeg' => 'jpg',
        'image/png' => 'png',
    ];

    if (!isset($format[$mime])) {
        set_flash('error', 'Format file harus PDF, JPG, JPEG, atau PNG.');
        redirect('dokumen.php');
    }

    $folder = __DIR__ . "/../uploads/dokumen/";
    if (!is_dir($folder)) {
        mkdir($folder, 0755, true);
    }

    $nama_baru = bin2hex(random_bytes(16)) . "." . $format[$mime];
    $tujuan = $folder . $nama_baru;
    $path_database = "uploads/dokumen/" . $nama_baru;

    if (!move_uploaded_file($file['tmp_name'], $tujuan)) {
        set_flash('error', 'Gagal memindahkan file ke folder penyimpanan.');
        redirect('dokumen.php');
    }

    try {
        if ($dokumen_lama) {
            $stmt = mysqli_prepare(
                $conn,
                "UPDATE application_documents
                 SET nama_file = ?, path_file = ?, status_verifikasi = 'pending', catatan = NULL, uploaded_at = NOW()
                 WHERE id_document = ?"
            );
            mysqli_stmt_bind_param($stmt, "ssi", $file['name'], $path_database, $dokumen_lama['id_document']);
        } else {
            $stmt = mysqli_prepare(
                $conn,
                "INSERT INTO application_documents
                 (id_application, id_scholarship_requirement, nama_file, path_file, status_verifikasi)
                 VALUES (?, ?, ?, ?, 'pending')"
            );
            mysqli_stmt_bind_param($stmt, "iiss", $id_application, $id_requirement, $file['name'], $path_database);
        }

        mysqli_stmt_execute($stmt);
        mysqli_stmt_close($stmt);

        if ($dokumen_lama && !empty($dokumen_lama['path_file'])) {
            $file_lama = __DIR__ . "/../" . $dokumen_lama['path_file'];
            if (is_file($file_lama)) {
                unlink($file_lama);
            }
        }

        set_flash('success', 'Dokumen berhasil diunggah.');
    } catch (mysqli_sql_exception $e) {
        if (is_file($tujuan)) {
            unlink($tujuan);
        }
        set_flash('error', 'Gagal menyimpan data dokumen ke database.');
    }

    redirect('dokumen.php');
}

// Ambil semua pendaftaran milik mahasiswa (sertakan id_scholarship langsung!)
$sql = "SELECT
            a.id_application,
            a.id_scholarship,
            a.status,
            a.catatan_admin,
            s.nama_beasiswa,
            s.status AS scholarship_status,
            s.tanggal_mulai,
            s.tanggal_selesai
        FROM applications a
        JOIN scholarships s ON a.id_scholarship = s.id_scholarship
        WHERE a.id_applicant = ?
        ORDER BY a.id_application DESC";

$stmt = mysqli_prepare($conn, $sql);
mysqli_stmt_bind_param($stmt, "i", $id_applicant);
mysqli_stmt_execute($stmt);
$res_apps = mysqli_stmt_get_result($stmt);
$pendaftaran = [];
while ($row = mysqli_fetch_assoc($res_apps)) {
    $pendaftaran[] = $row;
}
mysqli_stmt_close($stmt);

$today = date('Y-m-d');

render_header('Unggah Dokumen Persyaratan', 'applicant', 'dokumen', '..');
?>

<div class="card">
    <h2>Unggah Dokumen Persyaratan</h2>
    <p class="muted">Unggah seluruh dokumen wajib (PDF/JPG/PNG, maks. 2 MB), lalu klik <strong>Ajukan Pendaftaran</strong> agar berkas diverifikasi oleh admin.</p>
</div>

<?php if (empty($pendaftaran)): ?>
    <div class="card">
        <p class="muted">Belum ada pendaftaran beasiswa. <a href="beasiswa.php">Pilih program beasiswa terlebih dahulu</a>.</p>
    </div>
<?php else: ?>
    <?php
    $sql_req = "SELECT
                    sr.id_scholarship_requirement,
                    r.nama_persyaratan,
                    r.deskripsi,
                    sr.wajib,
                    ad.id_document,
                    ad.nama_file,
                    ad.status_verifikasi,
                    ad.catatan
                FROM scholarship_requirements sr
                JOIN requirements r ON sr.id_requirement = r.id_requirement
                LEFT JOIN application_documents ad
                    ON ad.id_scholarship_requirement = sr.id_scholarship_requirement
                    AND ad.id_application = ?
                WHERE sr.id_scholarship = ?
                ORDER BY sr.wajib DESC, sr.id_scholarship_requirement ASC";
    $stmt_req = mysqli_prepare($conn, $sql_req);
    ?>

    <?php foreach ($pendaftaran as $p): ?>
        <?php
        $id_app = (int) $p['id_application'];
        $id_sch = (int) $p['id_scholarship'];
        $can_edit = in_array($p['status'], ['draft', 'revision'], true)
            && $p['scholarship_status'] === 'dibuka'
            && (empty($p['tanggal_mulai']) || $p['tanggal_mulai'] <= $today)
            && (empty($p['tanggal_selesai']) || $p['tanggal_selesai'] >= $today);

        mysqli_stmt_bind_param($stmt_req, "ii", $id_app, $id_sch);
        mysqli_stmt_execute($stmt_req);
        $res_req = mysqli_stmt_get_result($stmt_req);
        $persyaratan_list = [];
        while ($r = mysqli_fetch_assoc($res_req)) {
            $persyaratan_list[] = $r;
        }
        ?>

        <div class="card">
            <div style="display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:10px; margin-bottom:10px;">
                <h3 style="margin:0;"><?= e($p['nama_beasiswa']) ?></h3>
                <span class="badge <?= badge_class($p['status']) ?>"><?= e(label_status($p['status'])) ?></span>
            </div>

            <?php if (!empty($p['catatan_admin'])): ?>
                <div class="alert alert-info">
                    <strong>Catatan Admin:</strong> <?= e($p['catatan_admin']) ?>
                </div>
            <?php endif; ?>

            <?php if (empty($persyaratan_list)): ?>
                <p class="muted">Belum ada persyaratan dokumen untuk program beasiswa ini.</p>
            <?php else: ?>
                <div class="table-wrap">
                    <table>
                        <thead>
                            <tr>
                                <th>Persyaratan</th>
                                <th>Dokumen Saat Ini</th>
                                <th>Status Verifikasi</th>
                                <th>Unggah / Ganti File</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($persyaratan_list as $r): ?>
                                <tr>
                                    <td>
                                        <strong><?= e($r['nama_persyaratan']) ?></strong>
                                        <span class="badge <?= $r['wajib'] ? 'badge-warning' : 'badge-neutral' ?>">
                                            <?= $r['wajib'] ? 'Wajib' : 'Opsional' ?>
                                        </span>
                                        <?php if (!empty($r['deskripsi'])): ?>
                                            <div class="muted"><?= e($r['deskripsi']) ?></div>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <?php if (!empty($r['id_document'])): ?>
                                            <a href="../view_dokumen.php?id=<?= (int) $r['id_document'] ?>" target="_blank">
                                                <?= e($r['nama_file']) ?>
                                            </a>
                                        <?php else: ?>
                                            <span class="muted">Belum diunggah</span>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <?php if (!empty($r['status_verifikasi'])): ?>
                                            <span class="badge <?= badge_class($r['status_verifikasi']) ?>">
                                                <?= e(label_status($r['status_verifikasi'])) ?>
                                            </span>
                                            <?php if (!empty($r['catatan'])): ?>
                                                <div class="muted" style="margin-top:4px;">Catatan: <?= e($r['catatan']) ?></div>
                                            <?php endif; ?>
                                        <?php else: ?>
                                            <span class="muted">-</span>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <?php if ($can_edit && $r['status_verifikasi'] !== 'valid'): ?>
                                            <div class="inline-actions">
                                                <form method="POST" enctype="multipart/form-data" class="inline-actions">
                                                    <?= csrf_field() ?>
                                                    <input type="hidden" name="action" value="upload">
                                                    <input type="hidden" name="id_application" value="<?= $id_app ?>">
                                                    <input type="hidden" name="id_scholarship_requirement" value="<?= (int) $r['id_scholarship_requirement'] ?>">
                                                    <input type="file" name="dokumen" accept=".pdf,.jpg,.jpeg,.png" required style="max-width:220px;">
                                                    <button class="btn btn-sm" type="submit">Unggah</button>
                                                </form>
                                                <?php if (!empty($r['id_document'])): ?>
                                                    <form method="POST" onsubmit="return confirm('Hapus dokumen ini?');">
                                                        <?= csrf_field() ?>
                                                        <input type="hidden" name="action" value="delete_document">
                                                        <input type="hidden" name="id_application" value="<?= $id_app ?>">
                                                        <input type="hidden" name="id_document" value="<?= (int) $r['id_document'] ?>">
                                                        <button class="btn btn-sm btn-danger" type="submit">Hapus</button>
                                                    </form>
                                                <?php endif; ?>
                                            </div>
                                        <?php elseif ($r['status_verifikasi'] === 'valid'): ?>
                                            <span class="muted">Sudah valid</span>
                                        <?php else: ?>
                                            <span class="muted">Terkunci</span>
                                        <?php endif; ?>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>

            <?php if ($can_edit): ?>
                <form method="POST" style="margin-top:16px;">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="submit_application">
                    <input type="hidden" name="id_application" value="<?= $id_app ?>">
                    <button class="btn btn-success" type="submit"
                            onclick="return confirm('Ajukan pendaftaran sekarang? Pastikan semua dokumen wajib sudah benar.');">
                        Ajukan Pendaftaran (Submit)
                    </button>
                </form>
            <?php endif; ?>
        </div>
    <?php endforeach; ?>

    <?php mysqli_stmt_close($stmt_req); ?>
<?php endif; ?>

<?php render_footer(); ?>
