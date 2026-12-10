<?php
require_once __DIR__ . "/../../config/database.php";
require_once __DIR__ . "/../../includes/helpers.php";
require_once __DIR__ . "/../../includes/layout.php";

require_role('admin', '../..');

$selected_scholarship = isset($_GET['id_scholarship']) ? (int) $_GET['id_scholarship'] : 0;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf()) {
        set_flash('error', 'Permintaan tidak valid. Silakan coba lagi.');
        redirect('index.php' . ($selected_scholarship ? '?id_scholarship=' . $selected_scholarship : ''));
    }

    $action = $_POST['action'] ?? '';

    if ($action === 'add_master_criteria') {
        $nama = trim($_POST['nama_kriteria'] ?? '');
        $deskripsi = trim($_POST['deskripsi'] ?? '');
        if ($nama === '') {
            set_flash('error', 'Nama kriteria wajib diisi.');
        } else {
            $stmt = mysqli_prepare($conn, "INSERT INTO criteria (nama_kriteria, deskripsi) VALUES (?, ?)");
            mysqli_stmt_bind_param($stmt, "ss", $nama, $deskripsi);
            mysqli_stmt_execute($stmt);
            mysqli_stmt_close($stmt);
            set_flash('success', 'Master kriteria berhasil ditambahkan.');
        }
        redirect('index.php' . ($selected_scholarship ? '?id_scholarship=' . $selected_scholarship : ''));
    }

    if ($action === 'delete_master_criteria') {
        $id_criteria = (int) ($_POST['id_criteria'] ?? 0);
        try {
            $stmt = mysqli_prepare($conn, "DELETE FROM criteria WHERE id_criteria = ?");
            mysqli_stmt_bind_param($stmt, "i", $id_criteria);
            mysqli_stmt_execute($stmt);
            mysqli_stmt_close($stmt);
            set_flash('success', 'Master kriteria berhasil dihapus.');
        } catch (mysqli_sql_exception $e) {
            set_flash('error', 'Kriteria tidak dapat dihapus karena sedang digunakan pada program beasiswa.');
        }
        redirect('index.php' . ($selected_scholarship ? '?id_scholarship=' . $selected_scholarship : ''));
    }

    if ($action === 'save_scholarship_criteria') {
        $id_sc = (int) ($_POST['id_scholarship_criteria'] ?? 0);
        $id_scholarship = (int) ($_POST['id_scholarship'] ?? 0);
        $id_criteria = (int) ($_POST['id_criteria'] ?? 0);
        $bobot = (float) ($_POST['bobot'] ?? 0);
        $atribut = $_POST['atribut'] ?? '';
        $urutan = (int) ($_POST['urutan'] ?? 1);

        if ($id_scholarship <= 0 || $id_criteria <= 0) {
            set_flash('error', 'Program beasiswa dan kriteria wajib dipilih.');
        } elseif ($bobot <= 0 || $bobot > 1) {
            set_flash('error', 'Bobot harus bernilai lebih dari 0 dan maksimal 1 (contoh: 0.30).');
        } elseif (!in_array($atribut, ['benefit', 'cost'], true)) {
            set_flash('error', 'Atribut harus Benefit atau Cost.');
        } else {
            try {
                if ($id_sc > 0) {
                    $stmt = mysqli_prepare(
                        $conn,
                        "UPDATE scholarship_criteria
                         SET id_criteria = ?, bobot = ?, atribut = ?, urutan = ?
                         WHERE id_scholarship_criteria = ?"
                    );
                    mysqli_stmt_bind_param($stmt, "idsii", $id_criteria, $bobot, $atribut, $urutan, $id_sc);
                    mysqli_stmt_execute($stmt);
                    mysqli_stmt_close($stmt);
                    set_flash('success', 'Bobot kriteria berhasil diperbarui.');
                } else {
                    $stmt = mysqli_prepare(
                        $conn,
                        "INSERT INTO scholarship_criteria (id_scholarship, id_criteria, bobot, atribut, urutan)
                         VALUES (?, ?, ?, ?, ?)"
                    );
                    mysqli_stmt_bind_param($stmt, "iidsi", $id_scholarship, $id_criteria, $bobot, $atribut, $urutan);
                    mysqli_stmt_execute($stmt);
                    mysqli_stmt_close($stmt);
                    set_flash('success', 'Kriteria berhasil ditambahkan ke program beasiswa.');
                }
            } catch (mysqli_sql_exception $e) {
                if ((int) $e->getCode() === 1062) {
                    set_flash('warning', 'Kriteria tersebut sudah ada pada program beasiswa ini.');
                } else {
                    set_flash('error', 'Gagal menyimpan kriteria beasiswa.');
                }
            }
        }
        redirect('index.php?id_scholarship=' . $id_scholarship);
    }

    if ($action === 'delete_scholarship_criteria') {
        $id_sc = (int) ($_POST['id_scholarship_criteria'] ?? 0);
        $id_scholarship = (int) ($_POST['id_scholarship'] ?? 0);
        try {
            $stmt = mysqli_prepare($conn, "DELETE FROM scholarship_criteria WHERE id_scholarship_criteria = ?");
            mysqli_stmt_bind_param($stmt, "i", $id_sc);
            mysqli_stmt_execute($stmt);
            mysqli_stmt_close($stmt);
            set_flash('success', 'Kriteria berhasil dihapus dari beasiswa.');
        } catch (mysqli_sql_exception $e) {
            set_flash('error', 'Kriteria tidak dapat dihapus karena sudah memiliki nilai penilaian pendaftar.');
        }
        redirect('index.php?id_scholarship=' . $id_scholarship);
    }
}

// Ambil beasiswa
$beasiswa_list = [];
$res_b = mysqli_query($conn, "SELECT id_scholarship, nama_beasiswa FROM scholarships ORDER BY id_scholarship DESC");
while ($b = mysqli_fetch_assoc($res_b)) {
    $beasiswa_list[] = $b;
}
if ($selected_scholarship === 0 && !empty($beasiswa_list)) {
    $selected_scholarship = (int) $beasiswa_list[0]['id_scholarship'];
}

// Ambil master kriteria
$criteria_list = [];
$res_c = mysqli_query($conn, "SELECT * FROM criteria ORDER BY id_criteria ASC");
while ($c = mysqli_fetch_assoc($res_c)) {
    $criteria_list[] = $c;
}

// Mode edit kriteria beasiswa
$edit_sc = null;
if (isset($_GET['edit_sc'])) {
    $edit_id = (int) $_GET['edit_sc'];
    $stmt = mysqli_prepare($conn, "SELECT * FROM scholarship_criteria WHERE id_scholarship_criteria = ?");
    mysqli_stmt_bind_param($stmt, "i", $edit_id);
    mysqli_stmt_execute($stmt);
    $edit_sc = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
    mysqli_stmt_close($stmt);
    if ($edit_sc) {
        $selected_scholarship = (int) $edit_sc['id_scholarship'];
    }
}

// Ambil kriteria untuk beasiswa terpilih
$sc_list = [];
$total_bobot = 0.0;
if ($selected_scholarship > 0) {
    $stmt = mysqli_prepare(
        $conn,
        "SELECT sc.*, c.nama_kriteria, c.deskripsi
         FROM scholarship_criteria sc
         JOIN criteria c ON sc.id_criteria = c.id_criteria
         WHERE sc.id_scholarship = ?
         ORDER BY sc.urutan ASC, sc.id_scholarship_criteria ASC"
    );
    mysqli_stmt_bind_param($stmt, "i", $selected_scholarship);
    mysqli_stmt_execute($stmt);
    $res_sc = mysqli_stmt_get_result($stmt);
    while ($row = mysqli_fetch_assoc($res_sc)) {
        $sc_list[] = $row;
        $total_bobot += (float) $row['bobot'];
    }
    mysqli_stmt_close($stmt);
}

render_header('Kriteria & Bobot Penilaian', 'admin', 'kriteria', '../..');
?>

<div class="card">
    <div style="display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:12px;">
        <div>
            <h2 style="margin-bottom:4px;">Kriteria & Bobot Penilaian (SAW)</h2>
            <p class="muted" style="margin:0;">Atur kriteria penilaian, atribut (Benefit/Cost), dan bobot (total ideal = 1.00) untuk setiap program beasiswa.</p>
        </div>
        <form method="GET" class="inline-actions">
            <select name="id_scholarship" onchange="this.form.submit()" style="width:auto; min-width:220px;">
                <?php if (empty($beasiswa_list)): ?>
                    <option value="0">Belum ada beasiswa</option>
                <?php else: ?>
                    <?php foreach ($beasiswa_list as $b): ?>
                        <option value="<?= (int) $b['id_scholarship'] ?>"
                            <?= $selected_scholarship === (int) $b['id_scholarship'] ? 'selected' : '' ?>>
                            <?= e($b['nama_beasiswa']) ?>
                        </option>
                    <?php endforeach; ?>
                <?php endif; ?>
            </select>
        </form>
    </div>
</div>

<?php if ($selected_scholarship > 0): ?>
    <div class="card">
        <h3><?= $edit_sc ? 'Edit Bobot Kriteria Beasiswa' : 'Tambah Kriteria ke Beasiswa' ?></h3>
        <form method="POST">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="save_scholarship_criteria">
            <input type="hidden" name="id_scholarship_criteria" value="<?= (int) ($edit_sc['id_scholarship_criteria'] ?? 0) ?>">
            <input type="hidden" name="id_scholarship" value="<?= $selected_scholarship ?>">

            <div class="form-row">
                <div class="form-group">
                    <label>Kriteria</label>
                    <select name="id_criteria" required>
                        <option value="">-- Pilih Kriteria --</option>
                        <?php foreach ($criteria_list as $c): ?>
                            <option value="<?= (int) $c['id_criteria'] ?>"
                                <?= ((int) ($edit_sc['id_criteria'] ?? 0) === (int) $c['id_criteria']) ? 'selected' : '' ?>>
                                <?= e($c['nama_kriteria']) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-group">
                    <label>Bobot (0.01 - 1.00)</label>
                    <input type="number" name="bobot" step="0.01" min="0.01" max="1"
                           value="<?= e($edit_sc['bobot'] ?? '0.20') ?>" required>
                </div>
                <div class="form-group">
                    <label>Atribut</label>
                    <?php $atr = $edit_sc['atribut'] ?? 'benefit'; ?>
                    <select name="atribut" required>
                        <option value="benefit" <?= $atr === 'benefit' ? 'selected' : '' ?>>Benefit (semakin besar semakin baik)</option>
                        <option value="cost" <?= $atr === 'cost' ? 'selected' : '' ?>>Cost (semakin kecil semakin baik)</option>
                    </select>
                </div>
                <div class="form-group">
                    <label>Urutan</label>
                    <input type="number" name="urutan" min="1" value="<?= e($edit_sc['urutan'] ?? (count($sc_list) + 1)) ?>" required>
                </div>
            </div>

            <div class="inline-actions">
                <button class="btn" type="submit"><?= $edit_sc ? 'Simpan Perubahan' : 'Tambahkan Kriteria' ?></button>
                <?php if ($edit_sc): ?>
                    <a class="btn btn-secondary" href="index.php?id_scholarship=<?= $selected_scholarship ?>">Batal</a>
                <?php endif; ?>
            </div>
        </form>
    </div>

    <div class="card">
        <div style="display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:10px; margin-bottom:12px;">
            <h3 style="margin:0;">Daftar Kriteria Beasiswa Terpilih</h3>
            <div>
                Total Bobot:
                <span class="badge <?= abs($total_bobot - 1.0) < 0.001 ? 'badge-success' : 'badge-warning' ?>">
                    <?= e(number_format($total_bobot, 4)) ?>
                </span>
            </div>
        </div>
        <?php if (!empty($sc_list) && abs($total_bobot - 1.0) >= 0.001): ?>
            <div class="alert alert-warning">
                Total bobot saat ini adalah <?= e(number_format($total_bobot, 4)) ?> (disarankan 1.0000). Jika dihitung, sistem akan menormalisasi bobot secara proporsional.
            </div>
        <?php endif; ?>

        <?php if (empty($sc_list)): ?>
            <p class="muted">Belum ada kriteria penilaian yang diatur untuk beasiswa ini.</p>
        <?php else: ?>
            <div class="table-wrap">
                <table>
                    <thead>
                        <tr>
                            <th>Urutan</th>
                            <th>Nama Kriteria</th>
                            <th>Bobot</th>
                            <th>Atribut</th>
                            <th>Aksi</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($sc_list as $sc): ?>
                            <tr>
                                <td><?= (int) $sc['urutan'] ?></td>
                                <td>
                                    <strong><?= e($sc['nama_kriteria']) ?></strong>
                                    <?php if (!empty($sc['deskripsi'])): ?>
                                        <div class="muted"><?= e($sc['deskripsi']) ?></div>
                                    <?php endif; ?>
                                </td>
                                <td><?= e(number_format((float) $sc['bobot'], 4)) ?></td>
                                <td>
                                    <span class="badge <?= $sc['atribut'] === 'benefit' ? 'badge-info' : 'badge-warning' ?>">
                                        <?= e(ucfirst($sc['atribut'])) ?>
                                    </span>
                                </td>
                                <td>
                                    <div class="inline-actions">
                                        <a class="btn btn-sm btn-secondary"
                                           href="?id_scholarship=<?= $selected_scholarship ?>&edit_sc=<?= (int) $sc['id_scholarship_criteria'] ?>">
                                            Edit
                                        </a>
                                        <form method="POST" onsubmit="return confirm('Hapus kriteria ini dari beasiswa?');">
                                            <?= csrf_field() ?>
                                            <input type="hidden" name="action" value="delete_scholarship_criteria">
                                            <input type="hidden" name="id_scholarship_criteria" value="<?= (int) $sc['id_scholarship_criteria'] ?>">
                                            <input type="hidden" name="id_scholarship" value="<?= $selected_scholarship ?>">
                                            <button class="btn btn-sm btn-danger" type="submit">Hapus</button>
                                        </form>
                                    </div>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </div>
<?php endif; ?>

<div class="card">
    <h3>Master Kriteria</h3>
    <form method="POST" style="margin-bottom:16px;">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="add_master_criteria">
        <div class="form-row" style="align-items:end;">
            <div class="form-group" style="margin-bottom:0;">
                <label>Nama Kriteria Baru</label>
                <input type="text" name="nama_kriteria" placeholder="Contoh: Keaktifan Organisasi" required>
            </div>
            <div class="form-group" style="margin-bottom:0;">
                <label>Deskripsi</label>
                <input type="text" name="deskripsi" placeholder="Penjelasan singkat kriteria">
            </div>
            <div>
                <button class="btn" type="submit">Tambah Master Kriteria</button>
            </div>
        </div>
    </form>

    <div class="table-wrap">
        <table>
            <thead>
                <tr>
                    <th>No</th>
                    <th>Nama Kriteria</th>
                    <th>Deskripsi</th>
                    <th>Aksi</th>
                </tr>
            </thead>
            <tbody>
                <?php $no = 1; ?>
                <?php foreach ($criteria_list as $c): ?>
                    <tr>
                        <td><?= $no++ ?></td>
                        <td><strong><?= e($c['nama_kriteria']) ?></strong></td>
                        <td><?= e($c['deskripsi'] ?? '-') ?></td>
                        <td>
                            <form method="POST" onsubmit="return confirm('Hapus master kriteria ini?');">
                                <?= csrf_field() ?>
                                <input type="hidden" name="action" value="delete_master_criteria">
                                <input type="hidden" name="id_criteria" value="<?= (int) $c['id_criteria'] ?>">
                                <button class="btn btn-sm btn-danger" type="submit">Hapus</button>
                            </form>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>

<?php render_footer(); ?>
