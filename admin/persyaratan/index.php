<?php
require_once __DIR__ . "/../../config/database.php";
require_once __DIR__ . "/../../includes/helpers.php";
require_once __DIR__ . "/../../includes/layout.php";

require_role('admin', '../..');

$filter_scholarship = isset($_GET['id_scholarship']) ? (int) $_GET['id_scholarship'] : 0;

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    if (!verify_csrf()) {
        set_flash('error', 'Permintaan tidak valid. Silakan coba lagi.');
        redirect('index.php');
    }

    $action = $_POST['action'] ?? 'add';

    if ($action === 'toggle_wajib') {
        $id_sr = (int) ($_POST['id_scholarship_requirement'] ?? 0);
        $wajib = (int) ($_POST['wajib'] ?? 0) === 1 ? 1 : 0;
        $stmt = mysqli_prepare($conn, "UPDATE scholarship_requirements SET wajib = ? WHERE id_scholarship_requirement = ?");
        mysqli_stmt_bind_param($stmt, "ii", $wajib, $id_sr);
        mysqli_stmt_execute($stmt);
        mysqli_stmt_close($stmt);
        set_flash('success', 'Status wajib persyaratan diperbarui.');
        redirect('index.php' . ($filter_scholarship ? '?id_scholarship=' . $filter_scholarship : ''));
    }

    if ($action === 'delete') {
        $id_sr = (int) ($_POST['id_scholarship_requirement'] ?? 0);
        try {
            $stmt = mysqli_prepare($conn, "DELETE FROM scholarship_requirements WHERE id_scholarship_requirement = ?");
            mysqli_stmt_bind_param($stmt, "i", $id_sr);
            mysqli_stmt_execute($stmt);
            mysqli_stmt_close($stmt);
            set_flash('success', 'Persyaratan berhasil dihapus dari program beasiswa.');
        } catch (mysqli_sql_exception $e) {
            set_flash('error', 'Persyaratan tidak dapat dihapus karena sudah ada dokumen mahasiswa yang diunggah untuk syarat ini.');
        }
        redirect('index.php' . ($filter_scholarship ? '?id_scholarship=' . $filter_scholarship : ''));
    }

    // Tambah persyaratan ke beasiswa (pakai yang sudah ada atau buat baru)
    $id_scholarship = (int) ($_POST['id_scholarship'] ?? 0);
    $id_requirement_existing = (int) ($_POST['id_requirement_existing'] ?? 0);
    $nama_persyaratan = trim($_POST['nama_persyaratan'] ?? '');
    $deskripsi = trim($_POST['deskripsi'] ?? '');
    $wajib = isset($_POST['wajib']) ? 1 : 0;

    if ($id_scholarship <= 0) {
        set_flash('error', 'Program beasiswa wajib dipilih.');
        redirect('index.php');
    }

    if ($id_requirement_existing <= 0 && $nama_persyaratan === '') {
        set_flash('error', 'Pilih persyaratan yang sudah ada atau isi nama persyaratan baru.');
        redirect('index.php?id_scholarship=' . $id_scholarship);
    }

    mysqli_begin_transaction($conn);
    try {
        if ($id_requirement_existing > 0) {
            $id_requirement = $id_requirement_existing;
        } else {
            // Cek apakah nama persyaratan sudah ada di master requirements
            $cek = mysqli_prepare($conn, "SELECT id_requirement FROM requirements WHERE LOWER(nama_persyaratan) = LOWER(?) LIMIT 1");
            mysqli_stmt_bind_param($cek, "s", $nama_persyaratan);
            mysqli_stmt_execute($cek);
            $existing_row = mysqli_fetch_assoc(mysqli_stmt_get_result($cek));
            mysqli_stmt_close($cek);

            if ($existing_row) {
                $id_requirement = (int) $existing_row['id_requirement'];
            } else {
                $stmt = mysqli_prepare($conn, "INSERT INTO requirements (nama_persyaratan, deskripsi) VALUES (?, ?)");
                mysqli_stmt_bind_param($stmt, "ss", $nama_persyaratan, $deskripsi);
                mysqli_stmt_execute($stmt);
                $id_requirement = mysqli_insert_id($conn);
                mysqli_stmt_close($stmt);
            }
        }

        $stmt = mysqli_prepare(
            $conn,
            "INSERT INTO scholarship_requirements (id_scholarship, id_requirement, wajib) VALUES (?, ?, ?)"
        );
        mysqli_stmt_bind_param($stmt, "iii", $id_scholarship, $id_requirement, $wajib);
        mysqli_stmt_execute($stmt);
        mysqli_stmt_close($stmt);

        mysqli_commit($conn);
        set_flash('success', 'Persyaratan berhasil dihubungkan ke program beasiswa.');
    } catch (mysqli_sql_exception $e) {
        mysqli_rollback($conn);
        if ((int) $e->getCode() === 1062) {
            set_flash('warning', 'Persyaratan tersebut sudah terdaftar pada program beasiswa yang dipilih.');
        } else {
            set_flash('error', 'Gagal menambahkan persyaratan.');
        }
    }

    redirect('index.php?id_scholarship=' . $id_scholarship);
}

// Ambil daftar program beasiswa
$beasiswa_list = [];
$res_b = mysqli_query($conn, "SELECT id_scholarship, nama_beasiswa FROM scholarships ORDER BY id_scholarship DESC");
while ($b = mysqli_fetch_assoc($res_b)) {
    $beasiswa_list[] = $b;
}

// Ambil daftar master persyaratan
$master_reqs = [];
$res_r = mysqli_query($conn, "SELECT id_requirement, nama_persyaratan, deskripsi FROM requirements ORDER BY nama_persyaratan ASC");
while ($r = mysqli_fetch_assoc($res_r)) {
    $master_reqs[] = $r;
}

// Pencarian & filter daftar persyaratan terhubung
$search_q = trim($_GET['q'] ?? '');
$where = [];
$types = "";
$params = [];

if ($filter_scholarship > 0) {
    $where[] = "sr.id_scholarship = ?";
    $types .= "i";
    $params[] = $filter_scholarship;
}
if ($search_q !== '') {
    $where[] = "(r.nama_persyaratan LIKE ? OR r.deskripsi LIKE ? OR s.nama_beasiswa LIKE ?)";
    $like = '%' . $search_q . '%';
    $types .= "sss";
    $params[] = $like;
    $params[] = $like;
    $params[] = $like;
}

$sql = "SELECT
            sr.id_scholarship_requirement,
            sr.id_scholarship,
            s.nama_beasiswa,
            r.nama_persyaratan,
            r.deskripsi,
            sr.wajib
        FROM scholarship_requirements sr
        JOIN scholarships s ON sr.id_scholarship = s.id_scholarship
        JOIN requirements r ON sr.id_requirement = r.id_requirement";
if (!empty($where)) {
    $sql .= " WHERE " . implode(" AND ", $where);
}
$sql .= " ORDER BY sr.id_scholarship_requirement DESC";

$stmt_list = mysqli_prepare($conn, $sql);
if (!empty($params)) {
    mysqli_stmt_bind_param($stmt_list, $types, ...$params);
}
mysqli_stmt_execute($stmt_list);
$daftar = mysqli_stmt_get_result($stmt_list);

render_header('Kelola Persyaratan Beasiswa', 'admin', 'persyaratan', '../..');
?>

<div class="card">
    <h2>Tambah Persyaratan Beasiswa</h2>
    <p class="muted">Anda dapat memilih persyaratan yang sudah tersedia atau membuat nama persyaratan baru.</p>

    <form method="POST">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="add">

        <div class="form-row">
            <div class="form-group">
                <label for="id_scholarship">Program Beasiswa</label>
                <select id="id_scholarship" name="id_scholarship" required>
                    <option value="">-- Pilih Beasiswa --</option>
                    <?php foreach ($beasiswa_list as $b): ?>
                        <option value="<?= (int) $b['id_scholarship'] ?>"
                            <?= $filter_scholarship === (int) $b['id_scholarship'] ? 'selected' : '' ?>>
                            <?= e($b['nama_beasiswa']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="form-group">
                <label for="id_requirement_existing">Pilih Persyaratan yang Sudah Ada (Opsional)</label>
                <select id="id_requirement_existing" name="id_requirement_existing">
                    <option value="0">-- Atau Buat Persyaratan Baru di Bawah --</option>
                    <?php foreach ($master_reqs as $mr): ?>
                        <option value="<?= (int) $mr['id_requirement'] ?>">
                            <?= e($mr['nama_persyaratan']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
        </div>

        <div class="form-row">
            <div class="form-group">
                <label for="nama_persyaratan">Nama Persyaratan Baru (jika tidak memilih di atas)</label>
                <input type="text" id="nama_persyaratan" name="nama_persyaratan" placeholder="Contoh: Surat Keterangan Aktif Kuliah">
            </div>
            <div class="form-group">
                <label for="deskripsi">Deskripsi</label>
                <input type="text" id="deskripsi" name="deskripsi" placeholder="Keterangan tambahan format dokumen">
            </div>
        </div>

        <div class="form-group">
            <label style="display:flex; align-items:center; gap:8px; font-weight:500;">
                <input type="checkbox" name="wajib" checked style="width:auto;">
                Persyaratan wajib diunggah pendaftar
            </label>
        </div>

        <button class="btn" type="submit">Simpan Persyaratan</button>
    </form>
</div>

<div class="card">
    <div style="display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:12px; margin-bottom:14px;">
        <h3 style="margin:0;">Daftar Persyaratan per Beasiswa</h3>
        <form method="GET" class="inline-actions">
            <input type="search" name="q" value="<?= e($search_q) ?>"
                   placeholder="Cari persyaratan / beasiswa..." style="width:220px;">
            <select name="id_scholarship" onchange="this.form.submit()" style="width:auto; min-width:200px;">
                <option value="0">Semua Program Beasiswa</option>
                <?php foreach ($beasiswa_list as $b): ?>
                    <option value="<?= (int) $b['id_scholarship'] ?>"
                        <?= $filter_scholarship === (int) $b['id_scholarship'] ? 'selected' : '' ?>>
                        <?= e($b['nama_beasiswa']) ?>
                    </option>
                <?php endforeach; ?>
            </select>
            <button class="btn btn-sm" type="submit">Cari</button>
            <?php if ($search_q !== '' || $filter_scholarship > 0): ?>
                <a class="btn btn-sm btn-secondary" href="index.php">Reset</a>
            <?php endif; ?>
        </form>
    </div>

    <div class="table-wrap">
        <table>
            <thead>
                <tr>
                    <th>No</th>
                    <th>Program Beasiswa</th>
                    <th>Persyaratan</th>
                    <th>Deskripsi</th>
                    <th>Sifat</th>
                    <th>Aksi</th>
                </tr>
            </thead>
            <tbody>
                <?php $no = 1; ?>
                <?php while ($row = mysqli_fetch_assoc($daftar)): ?>
                    <tr>
                        <td><?= $no++ ?></td>
                        <td><?= e($row['nama_beasiswa']) ?></td>
                        <td><strong><?= e($row['nama_persyaratan']) ?></strong></td>
                        <td><?= e($row['deskripsi'] ?? '-') ?></td>
                        <td>
                            <span class="badge <?= $row['wajib'] ? 'badge-warning' : 'badge-neutral' ?>">
                                <?= $row['wajib'] ? 'Wajib' : 'Opsional' ?>
                            </span>
                        </td>
                        <td>
                            <div class="inline-actions">
                                <form method="POST">
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="action" value="toggle_wajib">
                                    <input type="hidden" name="id_scholarship_requirement" value="<?= (int) $row['id_scholarship_requirement'] ?>">
                                    <input type="hidden" name="wajib" value="<?= $row['wajib'] ? 0 : 1 ?>">
                                    <button class="btn btn-sm btn-secondary" type="submit">
                                        Ubah ke <?= $row['wajib'] ? 'Opsional' : 'Wajib' ?>
                                    </button>
                                </form>
                                <form method="POST" onsubmit="return confirm('Hapus persyaratan ini dari beasiswa?');">
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="action" value="delete">
                                    <input type="hidden" name="id_scholarship_requirement" value="<?= (int) $row['id_scholarship_requirement'] ?>">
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

<?php
mysqli_stmt_close($stmt_list);
render_footer();
?>
