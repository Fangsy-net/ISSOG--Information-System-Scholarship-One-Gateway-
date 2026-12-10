<?php
require_once __DIR__ . "/../../config/database.php";
require_once __DIR__ . "/../../includes/helpers.php";
require_once __DIR__ . "/../../includes/layout.php";

require_role('admin', '../..');

$error = "";

// Handle POST: create, update, delete
if ($_SERVER["REQUEST_METHOD"] === "POST") {
    if (!verify_csrf()) {
        set_flash('error', 'Permintaan tidak valid. Silakan coba lagi.');
        redirect('index.php');
    }

    $action = $_POST['action'] ?? 'save';

    if ($action === 'delete') {
        $id_scholarship = (int) ($_POST['id_scholarship'] ?? 0);
        mysqli_begin_transaction($conn);
        try {
            // Ambil daftar file dokumen yang terkait dengan pendaftaran beasiswa ini
            $files_to_delete = [];
            $stmt_files = mysqli_prepare(
                $conn,
                "SELECT ad.path_file
                 FROM application_documents ad
                 JOIN applications a ON ad.id_application = a.id_application
                 WHERE a.id_scholarship = ?"
            );
            mysqli_stmt_bind_param($stmt_files, "i", $id_scholarship);
            mysqli_stmt_execute($stmt_files);
            $res_files = mysqli_stmt_get_result($stmt_files);
            while ($f = mysqli_fetch_assoc($res_files)) {
                if (!empty($f['path_file'])) {
                    $files_to_delete[] = $f['path_file'];
                }
            }
            mysqli_stmt_close($stmt_files);

            // Hapus pendaftaran terkait terlebih dahulu (cascade ke dokumen, nilai, dan hasil seleksi)
            $stmt_apps = mysqli_prepare($conn, "DELETE FROM applications WHERE id_scholarship = ?");
            mysqli_stmt_bind_param($stmt_apps, "i", $id_scholarship);
            mysqli_stmt_execute($stmt_apps);
            mysqli_stmt_close($stmt_apps);

            // Hapus program beasiswa (cascade ke persyaratan dan kriteria beasiswa)
            $stmt = mysqli_prepare($conn, "DELETE FROM scholarships WHERE id_scholarship = ?");
            mysqli_stmt_bind_param($stmt, "i", $id_scholarship);
            mysqli_stmt_execute($stmt);
            mysqli_stmt_close($stmt);

            mysqli_commit($conn);

            $base_dir = realpath(__DIR__ . "/../../uploads/dokumen");
            foreach ($files_to_delete as $rel_path) {
                $file_path = realpath(__DIR__ . "/../../" . $rel_path);
                if ($base_dir && $file_path && strpos($file_path, $base_dir) === 0 && is_file($file_path)) {
                    unlink($file_path);
                }
            }

            set_flash('success', 'Program beasiswa beserta data pendaftaran terkait berhasil dihapus.');
        } catch (mysqli_sql_exception $e) {
            mysqli_rollback($conn);
            set_flash('error', 'Gagal menghapus program beasiswa.');
        }
        redirect('index.php');
    }

    $id_scholarship = (int) ($_POST['id_scholarship'] ?? 0);
    $nama_beasiswa = trim($_POST['nama_beasiswa'] ?? '');
    $deskripsi = trim($_POST['deskripsi'] ?? '');
    $penyelenggara = trim($_POST['penyelenggara'] ?? '');
    $kuota = (int) ($_POST['kuota'] ?? 0);
    $tanggal_mulai = $_POST['tanggal_mulai'] ?? '';
    $tanggal_selesai = $_POST['tanggal_selesai'] ?? '';
    $status = $_POST['status'] ?? 'draft';

    if ($nama_beasiswa === '' || $deskripsi === '' || $penyelenggara === '') {
        $error = "Nama beasiswa, deskripsi, dan penyelenggara wajib diisi.";
    } elseif ($kuota < 1) {
        $error = "Kuota minimal 1.";
    } elseif (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $tanggal_mulai) || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $tanggal_selesai)) {
        $error = "Tanggal mulai dan tanggal selesai wajib valid.";
    } elseif ($tanggal_selesai < $tanggal_mulai) {
        $error = "Tanggal selesai tidak boleh lebih awal dari tanggal mulai.";
    } elseif (!in_array($status, ['draft', 'dibuka', 'ditutup'], true)) {
        $error = "Status beasiswa tidak valid.";
    } else {
        try {
            if ($id_scholarship > 0) {
                $sql = "UPDATE scholarships
                        SET nama_beasiswa = ?, deskripsi = ?, penyelenggara = ?, kuota = ?,
                            tanggal_mulai = ?, tanggal_selesai = ?, status = ?
                        WHERE id_scholarship = ?";
                $stmt = mysqli_prepare($conn, $sql);
                mysqli_stmt_bind_param(
                    $stmt,
                    "sssisssi",
                    $nama_beasiswa, $deskripsi, $penyelenggara, $kuota,
                    $tanggal_mulai, $tanggal_selesai, $status, $id_scholarship
                );
                mysqli_stmt_execute($stmt);
                mysqli_stmt_close($stmt);
                set_flash('success', 'Program beasiswa berhasil diperbarui.');
            } else {
                $sql = "INSERT INTO scholarships
                        (nama_beasiswa, deskripsi, penyelenggara, kuota, tanggal_mulai, tanggal_selesai, status)
                        VALUES (?, ?, ?, ?, ?, ?, ?)";
                $stmt = mysqli_prepare($conn, $sql);
                mysqli_stmt_bind_param(
                    $stmt,
                    "sssisss",
                    $nama_beasiswa, $deskripsi, $penyelenggara, $kuota,
                    $tanggal_mulai, $tanggal_selesai, $status
                );
                mysqli_stmt_execute($stmt);
                mysqli_stmt_close($stmt);
                set_flash('success', 'Program beasiswa berhasil ditambahkan.');
            }
            redirect('index.php');
        } catch (mysqli_sql_exception $e) {
            $error = "Gagal menyimpan data beasiswa.";
        }
    }
}

// Mode edit
$edit_data = null;
if (isset($_GET['edit'])) {
    $edit_id = (int) $_GET['edit'];
    $stmt = mysqli_prepare($conn, "SELECT * FROM scholarships WHERE id_scholarship = ?");
    mysqli_stmt_bind_param($stmt, "i", $edit_id);
    mysqli_stmt_execute($stmt);
    $edit_data = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
    mysqli_stmt_close($stmt);
}

// Pencarian & filter daftar beasiswa
$search_q = trim($_GET['q'] ?? '');
$filter_status = $_GET['status'] ?? 'all';

$where = [];
$types = "";
$params = [];
if ($search_q !== '') {
    $where[] = "(nama_beasiswa LIKE ? OR penyelenggara LIKE ? OR deskripsi LIKE ?)";
    $like = '%' . $search_q . '%';
    $types .= "sss";
    $params[] = $like;
    $params[] = $like;
    $params[] = $like;
}
if (in_array($filter_status, ['draft', 'dibuka', 'ditutup'], true)) {
    $where[] = "status = ?";
    $types .= "s";
    $params[] = $filter_status;
}

$sql_list = "SELECT * FROM scholarships";
if (!empty($where)) {
    $sql_list .= " WHERE " . implode(" AND ", $where);
}
$sql_list .= " ORDER BY id_scholarship DESC";

$stmt_list = mysqli_prepare($conn, $sql_list);
if (!empty($params)) {
    mysqli_stmt_bind_param($stmt_list, $types, ...$params);
}
mysqli_stmt_execute($stmt_list);
$result = mysqli_stmt_get_result($stmt_list);

render_header('Kelola Program Beasiswa', 'admin', 'beasiswa', '../..');
?>

<div class="card">
    <h2><?= $edit_data ? 'Edit Program Beasiswa' : 'Tambah Program Beasiswa' ?></h2>

    <?php if ($error): ?>
        <div class="alert alert-error"><?= e($error) ?></div>
    <?php endif; ?>

    <form method="POST">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="save">
        <input type="hidden" name="id_scholarship" value="<?= (int) ($edit_data['id_scholarship'] ?? 0) ?>">

        <div class="form-row">
            <div class="form-group">
                <label for="nama_beasiswa">Nama Beasiswa</label>
                <input type="text" id="nama_beasiswa" name="nama_beasiswa"
                       value="<?= e($_POST['nama_beasiswa'] ?? $edit_data['nama_beasiswa'] ?? '') ?>" required>
            </div>
            <div class="form-group">
                <label for="penyelenggara">Penyelenggara</label>
                <input type="text" id="penyelenggara" name="penyelenggara"
                       value="<?= e($_POST['penyelenggara'] ?? $edit_data['penyelenggara'] ?? '') ?>" required>
            </div>
        </div>

        <div class="form-group">
            <label for="deskripsi">Deskripsi</label>
            <textarea id="deskripsi" name="deskripsi" required><?= e($_POST['deskripsi'] ?? $edit_data['deskripsi'] ?? '') ?></textarea>
        </div>

        <div class="form-row">
            <div class="form-group">
                <label for="kuota">Kuota</label>
                <input type="number" id="kuota" name="kuota" min="1"
                       value="<?= e($_POST['kuota'] ?? $edit_data['kuota'] ?? '') ?>" required>
            </div>
            <div class="form-group">
                <label for="tanggal_mulai">Tanggal Mulai</label>
                <input type="date" id="tanggal_mulai" name="tanggal_mulai"
                       value="<?= e($_POST['tanggal_mulai'] ?? $edit_data['tanggal_mulai'] ?? '') ?>" required>
            </div>
            <div class="form-group">
                <label for="tanggal_selesai">Tanggal Selesai</label>
                <input type="date" id="tanggal_selesai" name="tanggal_selesai"
                       value="<?= e($_POST['tanggal_selesai'] ?? $edit_data['tanggal_selesai'] ?? '') ?>" required>
            </div>
            <div class="form-group">
                <label for="status">Status</label>
                <?php $cur_status = $_POST['status'] ?? $edit_data['status'] ?? 'dibuka'; ?>
                <select id="status" name="status" required>
                    <option value="draft" <?= $cur_status === 'draft' ? 'selected' : '' ?>>Draft</option>
                    <option value="dibuka" <?= $cur_status === 'dibuka' ? 'selected' : '' ?>>Dibuka</option>
                    <option value="ditutup" <?= $cur_status === 'ditutup' ? 'selected' : '' ?>>Ditutup</option>
                </select>
            </div>
        </div>

        <div class="inline-actions">
            <button class="btn" type="submit"><?= $edit_data ? 'Simpan Perubahan' : 'Simpan Beasiswa' ?></button>
            <?php if ($edit_data): ?>
                <a class="btn btn-secondary" href="index.php">Batal Edit</a>
            <?php endif; ?>
        </div>
    </form>
</div>

<div class="card">
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
        <h3 class="mb-0">Daftar Program Beasiswa</h3>
        <form method="GET" class="inline-actions">
            <input type="search" name="q" value="<?= e($search_q) ?>"
                   placeholder="Cari nama / penyelenggara..." style="width:220px;">
            <select name="status" style="width:auto;">
                <option value="all" <?= $filter_status === 'all' ? 'selected' : '' ?>>Semua Status</option>
                <option value="dibuka" <?= $filter_status === 'dibuka' ? 'selected' : '' ?>>Dibuka</option>
                <option value="draft" <?= $filter_status === 'draft' ? 'selected' : '' ?>>Draft</option>
                <option value="ditutup" <?= $filter_status === 'ditutup' ? 'selected' : '' ?>>Ditutup</option>
            </select>
            <button class="btn btn-sm" type="submit">Cari</button>
            <?php if ($search_q !== '' || $filter_status !== 'all'): ?>
                <a class="btn btn-sm btn-secondary" href="index.php">Reset</a>
            <?php endif; ?>
        </form>
    </div>
    <div class="table-wrap">
        <table>
            <thead>
                <tr>
                    <th>No</th>
                    <th>Nama Beasiswa</th>
                    <th>Penyelenggara</th>
                    <th>Kuota</th>
                    <th>Periode</th>
                    <th>Status</th>
                    <th>Aksi</th>
                </tr>
            </thead>
            <tbody>
                <?php $no = 1; ?>
                <?php while ($row = mysqli_fetch_assoc($result)): ?>
                    <tr>
                        <td><?= $no++ ?></td>
                        <td>
                            <strong><?= e($row['nama_beasiswa']) ?></strong>
                            <div class="muted"><?= e($row['deskripsi']) ?></div>
                        </td>
                        <td><?= e($row['penyelenggara']) ?></td>
                        <td><?= (int) $row['kuota'] ?></td>
                        <td><?= e($row['tanggal_mulai']) ?> s/d <?= e($row['tanggal_selesai']) ?></td>
                        <td><span class="badge <?= badge_class($row['status']) ?>"><?= e(label_status($row['status'])) ?></span></td>
                        <td>
                            <div class="inline-actions">
                                <a class="btn btn-sm btn-secondary" href="?edit=<?= (int) $row['id_scholarship'] ?>">Edit</a>
                                <form method="POST" onsubmit="return confirm('Hapus program beasiswa ini? Seluruh data pendaftaran dan dokumen terkait juga akan ikut terhapus.');">
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="action" value="delete">
                                    <input type="hidden" name="id_scholarship" value="<?= (int) $row['id_scholarship'] ?>">
                                    <button class="btn btn-sm btn-danger" type="submit">Hapus</button>
                                </form>
                            </div>
                        </td>
                    </tr>
                <?php endwhile; ?>
            </tbody>
        </table>
    </div>
</div>

<?php render_footer(); ?>
