<?php
require_once __DIR__ . "/../../config/database.php";
require_once __DIR__ . "/../../includes/helpers.php";
require_once __DIR__ . "/../../includes/layout.php";

require_role('admin', '../..');

$filter_scholarship = isset($_GET['id_scholarship']) ? (int) $_GET['id_scholarship'] : 0;
$filter_status = $_GET['status'] ?? 'all';
$search_q = trim($_GET['q'] ?? '');
$allowed_app_statuses = ['draft', 'submitted', 'revision', 'verified', 'rejected', 'assessed'];

$query_suffix = '?id_scholarship=' . $filter_scholarship . '&status=' . urlencode($filter_status) . '&q=' . urlencode($search_q);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf()) {
        set_flash('error', 'Permintaan tidak valid. Silakan coba lagi.');
        redirect('index.php' . $query_suffix);
    }

    $action = $_POST['action'] ?? 'verify_doc';

    if ($action === 'verify_app') {
        $id_application = (int) ($_POST['id_application'] ?? 0);
        $new_status = $_POST['app_status'] ?? '';
        $catatan_admin = trim($_POST['catatan_admin'] ?? '');

        if (!in_array($new_status, ['submitted', 'revision', 'verified', 'rejected'], true)) {
            set_flash('error', 'Status pendaftaran tidak valid.');
            redirect('index.php' . $query_suffix);
        }

        // Jika akan diset verified, pastikan semua syarat wajib sudah diunggah & valid
        if ($new_status === 'verified') {
            $sql_chk = "SELECT COUNT(*) AS belum_valid
                        FROM applications a
                        JOIN scholarship_requirements sr ON sr.id_scholarship = a.id_scholarship
                        LEFT JOIN application_documents ad
                            ON ad.id_application = a.id_application
                            AND ad.id_scholarship_requirement = sr.id_scholarship_requirement
                        WHERE a.id_application = ?
                          AND sr.wajib = 1
                          AND (ad.id_document IS NULL OR ad.status_verifikasi <> 'valid')";
            $stmt_chk = mysqli_prepare($conn, $sql_chk);
            mysqli_stmt_bind_param($stmt_chk, "i", $id_application);
            mysqli_stmt_execute($stmt_chk);
            $chk = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt_chk));
            mysqli_stmt_close($stmt_chk);

            if ((int) ($chk['belum_valid'] ?? 0) > 0) {
                set_flash('error', 'Semua dokumen wajib harus berstatus Valid sebelum pendaftaran dapat diverifikasi.');
                redirect('index.php' . $query_suffix);
            }
        }

        $stmt = mysqli_prepare($conn, "UPDATE applications SET status = ?, catatan_admin = ? WHERE id_application = ?");
        mysqli_stmt_bind_param($stmt, "ssi", $new_status, $catatan_admin, $id_application);
        mysqli_stmt_execute($stmt);
        mysqli_stmt_close($stmt);

        set_flash('success', 'Status pendaftaran mahasiswa berhasil diperbarui.');
        redirect('index.php' . $query_suffix);
    }

    // Verifikasi dokumen individual
    $id_document = (int) ($_POST['id_document'] ?? 0);
    $status = $_POST['status_verifikasi'] ?? '';
    $catatan = trim($_POST['catatan'] ?? '');

    if (!in_array($status, ['valid', 'invalid'], true)) {
        set_flash('error', 'Status verifikasi dokumen tidak valid.');
    } else {
        $stmt = mysqli_prepare(
            $conn,
            "UPDATE application_documents SET status_verifikasi = ?, catatan = ? WHERE id_document = ?"
        );
        mysqli_stmt_bind_param($stmt, "ssi", $status, $catatan, $id_document);
        mysqli_stmt_execute($stmt);
        mysqli_stmt_close($stmt);
        set_flash('success', 'Status dokumen berhasil diperbarui.');
    }
    redirect('index.php' . $query_suffix);
}

// Daftar beasiswa untuk filter
$beasiswa_list = [];
$res_b = mysqli_query($conn, "SELECT id_scholarship, nama_beasiswa FROM scholarships ORDER BY id_scholarship DESC");
while ($b = mysqli_fetch_assoc($res_b)) {
    $beasiswa_list[] = $b;
}

// Ambil daftar pendaftaran + profil mahasiswa
$where = [];
$types = "";
$params = [];

if ($filter_scholarship > 0) {
    $where[] = "a.id_scholarship = ?";
    $types .= "i";
    $params[] = $filter_scholarship;
}
if ($filter_status !== 'all' && in_array($filter_status, $allowed_app_statuses, true)) {
    $where[] = "a.status = ?";
    $types .= "s";
    $params[] = $filter_status;
}
if ($search_q !== '') {
    $where[] = "(u.nama LIKE ? OR ap.nim LIKE ? OR s.nama_beasiswa LIKE ?)";
    $like = '%' . $search_q . '%';
    $types .= "sss";
    $params[] = $like;
    $params[] = $like;
    $params[] = $like;
}

$sql_apps = "SELECT
                a.id_application,
                a.id_scholarship,
                a.status,
                a.catatan_admin,
                a.tanggal_daftar,
                s.nama_beasiswa,
                ap.nim,
                ap.program_studi,
                ap.semester,
                ap.ipk,
                u.nama
             FROM applications a
             JOIN applicants ap ON a.id_applicant = ap.id_applicant
             JOIN users u ON ap.id_user = u.id_user
             JOIN scholarships s ON a.id_scholarship = s.id_scholarship";
if (!empty($where)) {
    $sql_apps .= " WHERE " . implode(" AND ", $where);
}
$sql_apps .= " ORDER BY FIELD(a.status, 'submitted', 'revision', 'verified', 'assessed', 'draft', 'rejected'), a.id_application DESC";

$stmt_apps = mysqli_prepare($conn, $sql_apps);
if (!empty($params)) {
    mysqli_stmt_bind_param($stmt_apps, $types, ...$params);
}
mysqli_stmt_execute($stmt_apps);
$res_apps = mysqli_stmt_get_result($stmt_apps);
$applications = [];
while ($row = mysqli_fetch_assoc($res_apps)) {
    $applications[] = $row;
}
mysqli_stmt_close($stmt_apps);

// Prepared statement dokumen per aplikasi
$sql_docs = "SELECT
                sr.id_scholarship_requirement,
                sr.wajib,
                r.nama_persyaratan,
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
$stmt_docs = mysqli_prepare($conn, $sql_docs);

render_header('Verifikasi Berkas Mahasiswa', 'admin', 'verifikasi', '../..');
?>

<div class="card">
    <div style="display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:12px;">
        <div>
            <h2 style="margin-bottom:4px;">Verifikasi Dokumen & Pendaftaran</h2>
            <p class="muted" style="margin:0;">Periksa dokumen pendaftar, berikan catatan bila perlu, lalu tetapkan status pendaftaran menjadi Terverifikasi / Revisi / Ditolak.</p>
        </div>
        <form method="GET" class="inline-actions">
            <input type="search" name="q" value="<?= e($search_q) ?>"
                   placeholder="Cari nama, NIM, beasiswa..." style="width:210px;">
            <select name="id_scholarship" style="width:auto; min-width:180px;">
                <option value="0">Semua Beasiswa</option>
                <?php foreach ($beasiswa_list as $b): ?>
                    <option value="<?= (int) $b['id_scholarship'] ?>"
                        <?= $filter_scholarship === (int) $b['id_scholarship'] ? 'selected' : '' ?>>
                        <?= e($b['nama_beasiswa']) ?>
                    </option>
                <?php endforeach; ?>
            </select>
            <select name="status" style="width:auto; min-width:150px;">
                <option value="all" <?= $filter_status === 'all' ? 'selected' : '' ?>>Semua Status</option>
                <?php foreach ($allowed_app_statuses as $st): ?>
                    <option value="<?= e($st) ?>" <?= $filter_status === $st ? 'selected' : '' ?>>
                        <?= e(label_status($st)) ?>
                    </option>
                <?php endforeach; ?>
            </select>
            <button class="btn btn-sm" type="submit">Cari</button>
            <?php if ($search_q !== '' || $filter_scholarship > 0 || $filter_status !== 'all'): ?>
                <a class="btn btn-sm btn-secondary" href="index.php">Reset</a>
            <?php endif; ?>
        </form>
    </div>
</div>

<?php if (empty($applications)): ?>
    <div class="card">
        <p class="muted">Tidak ada data pendaftaran yang sesuai dengan filter.</p>
    </div>
<?php else: ?>
    <?php foreach ($applications as $app): ?>
        <?php
        $id_app = (int) $app['id_application'];
        $id_sch = (int) $app['id_scholarship'];
        mysqli_stmt_bind_param($stmt_docs, "ii", $id_app, $id_sch);
        mysqli_stmt_execute($stmt_docs);
        $res_docs = mysqli_stmt_get_result($stmt_docs);
        $docs = [];
        while ($d = mysqli_fetch_assoc($res_docs)) {
            $docs[] = $d;
        }
        ?>
        <div class="card">
            <div style="display:flex; justify-content:space-between; align-items:flex-start; flex-wrap:wrap; gap:10px; margin-bottom:12px;">
                <div>
                    <h3 style="margin-bottom:4px;"><?= e($app['nama']) ?> (NIM: <?= e($app['nim']) ?>)</h3>
                    <div class="muted">
                        <strong>Beasiswa:</strong> <?= e($app['nama_beasiswa']) ?> &nbsp;|&nbsp;
                        <strong>Prodi:</strong> <?= e($app['program_studi']) ?> &nbsp;|&nbsp;
                        <strong>Semester:</strong> <?= (int) $app['semester'] ?> &nbsp;|&nbsp;
                        <strong>IPK:</strong> <?= e(number_format((float) $app['ipk'], 2)) ?>
                    </div>
                </div>
                <span class="badge <?= badge_class($app['status']) ?>"><?= e(label_status($app['status'])) ?></span>
            </div>

            <div class="table-wrap">
                <table>
                    <thead>
                        <tr>
                            <th>Persyaratan</th>
                            <th>File Dokumen</th>
                            <th>Status</th>
                            <th>Verifikasi & Catatan Dokumen</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($docs)): ?>
                            <tr><td colspan="4" class="muted">Belum ada persyaratan yang ditetapkan untuk beasiswa ini.</td></tr>
                        <?php else: ?>
                            <?php foreach ($docs as $d): ?>
                                <tr>
                                    <td>
                                        <strong><?= e($d['nama_persyaratan']) ?></strong>
                                        <span class="badge <?= $d['wajib'] ? 'badge-warning' : 'badge-neutral' ?>">
                                            <?= $d['wajib'] ? 'Wajib' : 'Opsional' ?>
                                        </span>
                                    </td>
                                    <td>
                                        <?php if (!empty($d['id_document'])): ?>
                                            <a href="../../view_dokumen.php?id=<?= (int) $d['id_document'] ?>" target="_blank">
                                                <?= e($d['nama_file']) ?>
                                            </a>
                                        <?php else: ?>
                                            <span class="muted">Belum diunggah</span>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <?php if (!empty($d['status_verifikasi'])): ?>
                                            <span class="badge <?= badge_class($d['status_verifikasi']) ?>">
                                                <?= e(label_status($d['status_verifikasi'])) ?>
                                            </span>
                                        <?php else: ?>
                                            <span class="muted">-</span>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <?php if (!empty($d['id_document'])): ?>
                                            <form method="POST" action="index.php<?= e($query_suffix) ?>" class="inline-actions">
                                                <?= csrf_field() ?>
                                                <input type="hidden" name="action" value="verify_doc">
                                                <input type="hidden" name="id_document" value="<?= (int) $d['id_document'] ?>">
                                                <input type="text" name="catatan" value="<?= e($d['catatan'] ?? '') ?>"
                                                       placeholder="Catatan dokumen (opsional)" style="max-width:210px;">
                                                <button class="btn btn-sm btn-success" type="submit" name="status_verifikasi" value="valid">Setujui</button>
                                                <button class="btn btn-sm btn-danger" type="submit" name="status_verifikasi" value="invalid">Tolak</button>
                                            </form>
                                        <?php else: ?>
                                            <span class="muted">Menunggu unggahan</span>
                                        <?php endif; ?>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>

            <div style="margin-top:16px; padding-top:14px; border-top:1px solid #e5e7eb;">
                <form method="POST" action="index.php<?= e($query_suffix) ?>">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="verify_app">
                    <input type="hidden" name="id_application" value="<?= $id_app ?>">
                    <div class="form-row" style="align-items:end;">
                        <div class="form-group" style="margin-bottom:0;">
                            <label>Catatan Admin untuk Pendaftar</label>
                            <input type="text" name="catatan_admin" value="<?= e($app['catatan_admin'] ?? '') ?>"
                                   placeholder="Contoh: Berkas lengkap, atau mohon perbaiki dokumen KTM">
                        </div>
                        <div class="inline-actions">
                            <button class="btn btn-success btn-sm" type="submit" name="app_status" value="verified">
                                Verifikasi Lulus Berkas
                            </button>
                            <button class="btn btn-warning btn-sm" type="submit" name="app_status" value="revision">
                                Minta Revisi
                            </button>
                            <button class="btn btn-danger btn-sm" type="submit" name="app_status" value="rejected">
                                Tolak Pendaftaran
                            </button>
                        </div>
                    </div>
                </form>
            </div>
        </div>
    <?php endforeach; ?>
<?php endif; ?>

<?php
mysqli_stmt_close($stmt_docs);
render_footer();
?>
