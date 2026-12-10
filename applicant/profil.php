<?php
require_once __DIR__ . "/../config/database.php";
require_once __DIR__ . "/../includes/helpers.php";
require_once __DIR__ . "/../includes/layout.php";

require_role('applicant', '..');

$id_user = (int) $_SESSION['id_user'];
$error = "";

// Ambil data profil
$query = mysqli_prepare($conn, "SELECT * FROM applicants WHERE id_user = ?");
mysqli_stmt_bind_param($query, "i", $id_user);
mysqli_stmt_execute($query);
$profil = mysqli_fetch_assoc(mysqli_stmt_get_result($query));
mysqli_stmt_close($query);

// Simpan profil
if ($_SERVER["REQUEST_METHOD"] === "POST") {
    $nim = trim($_POST['nim'] ?? '');
    $tempat_lahir = trim($_POST['tempat_lahir'] ?? '');
    $tanggal_lahir = $_POST['tanggal_lahir'] ?? '';
    $jenis_kelamin = $_POST['jenis_kelamin'] ?? '';
    $alamat = trim($_POST['alamat'] ?? '');
    $no_hp = trim($_POST['no_hp'] ?? '');
    $program_studi = trim($_POST['program_studi'] ?? '');
    $semester = (int) ($_POST['semester'] ?? 0);
    $ipk_raw = $_POST['ipk'] ?? '';
    $ipk = (float) $ipk_raw;
    $nama_universitas = trim($_POST['nama_universitas'] ?? '');

    // Keep submitted values on validation error
    $form_data = [
        'nim' => $nim,
        'tempat_lahir' => $tempat_lahir,
        'tanggal_lahir' => $tanggal_lahir,
        'jenis_kelamin' => $jenis_kelamin,
        'alamat' => $alamat,
        'no_hp' => $no_hp,
        'program_studi' => $program_studi,
        'semester' => $semester,
        'ipk' => $ipk_raw,
        'nama_universitas' => $nama_universitas,
    ];

    if (!verify_csrf()) {
        $error = "Permintaan tidak valid. Silakan muat ulang halaman.";
    } elseif (
        $nim === '' || $tempat_lahir === '' || $tanggal_lahir === '' ||
        $alamat === '' || $no_hp === '' || $program_studi === '' || $nama_universitas === ''
    ) {
        $error = "Semua kolom wajib diisi.";
    } elseif (!in_array($jenis_kelamin, ['L', 'P'], true)) {
        $error = "Jenis kelamin tidak valid.";
    } elseif (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $tanggal_lahir)) {
        $error = "Format tanggal lahir tidak valid.";
    } elseif ($semester < 1 || $semester > 14) {
        $error = "Semester harus antara 1 sampai 14.";
    } elseif (!is_numeric($ipk_raw) || $ipk < 0 || $ipk > 4) {
        $error = "IPK harus bernilai antara 0.00 sampai 4.00.";
    } else {
        try {
            if ($profil) {
                $sql = "UPDATE applicants SET
                        nim = ?, tempat_lahir = ?, tanggal_lahir = ?,
                        jenis_kelamin = ?, alamat = ?, no_hp = ?,
                        program_studi = ?, semester = ?, ipk = ?, nama_universitas = ?
                        WHERE id_user = ?";
                $stmt = mysqli_prepare($conn, $sql);
                mysqli_stmt_bind_param(
                    $stmt,
                    "sssssssidsi",
                    $nim, $tempat_lahir, $tanggal_lahir,
                    $jenis_kelamin, $alamat, $no_hp,
                    $program_studi, $semester, $ipk, $nama_universitas, $id_user
                );
            } else {
                $sql = "INSERT INTO applicants
                        (id_user, nim, tempat_lahir, tanggal_lahir,
                        jenis_kelamin, alamat, no_hp, program_studi,
                        semester, ipk, nama_universitas)
                        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)";
                $stmt = mysqli_prepare($conn, $sql);
                mysqli_stmt_bind_param(
                    $stmt,
                    "isssssssids",
                    $id_user, $nim, $tempat_lahir, $tanggal_lahir,
                    $jenis_kelamin, $alamat, $no_hp,
                    $program_studi, $semester, $ipk, $nama_universitas
                );
            }

            mysqli_stmt_execute($stmt);
            mysqli_stmt_close($stmt);

            set_flash('success', 'Profil mahasiswa berhasil disimpan!');
            redirect('profil.php');
        } catch (mysqli_sql_exception $e) {
            if ((int) $e->getCode() === 1062) {
                $error = "NIM sudah digunakan oleh pendaftar lain.";
            } else {
                $error = "Gagal menyimpan profil. Periksa kembali data Anda.";
            }
        }
    }

    $profil = $form_data;
} else {
    $profil = $profil ?: [];
}

function nilai($profil, $kolom): string
{
    return e($profil[$kolom] ?? '');
}

render_header('Profil Mahasiswa', 'applicant', 'profil', '..');
?>

<div class="card">
    <h2>Profil Mahasiswa</h2>
    <p class="muted">Nama Akun: <strong><?= e($_SESSION['nama']) ?></strong></p>

    <?php if ($error): ?>
        <div class="alert alert-error"><?= e($error) ?></div>
    <?php endif; ?>

    <form method="POST">
        <?= csrf_field() ?>

        <div class="form-row">
            <div class="form-group">
                <label for="nim">NIM</label>
                <input type="text" id="nim" name="nim" value="<?= nilai($profil, 'nim') ?>" required>
            </div>
            <div class="form-group">
                <label for="jenis_kelamin">Jenis Kelamin</label>
                <select id="jenis_kelamin" name="jenis_kelamin" required>
                    <option value="">-- Pilih --</option>
                    <option value="L" <?= ($profil['jenis_kelamin'] ?? '') === 'L' ? 'selected' : '' ?>>Laki-laki</option>
                    <option value="P" <?= ($profil['jenis_kelamin'] ?? '') === 'P' ? 'selected' : '' ?>>Perempuan</option>
                </select>
            </div>
        </div>

        <div class="form-row">
            <div class="form-group">
                <label for="tempat_lahir">Tempat Lahir</label>
                <input type="text" id="tempat_lahir" name="tempat_lahir" value="<?= nilai($profil, 'tempat_lahir') ?>" required>
            </div>
            <div class="form-group">
                <label for="tanggal_lahir">Tanggal Lahir</label>
                <input type="date" id="tanggal_lahir" name="tanggal_lahir" value="<?= nilai($profil, 'tanggal_lahir') ?>" required>
            </div>
        </div>

        <div class="form-group">
            <label for="alamat">Alamat</label>
            <textarea id="alamat" name="alamat" required><?= nilai($profil, 'alamat') ?></textarea>
        </div>

        <div class="form-row">
            <div class="form-group">
                <label for="no_hp">Nomor HP</label>
                <input type="text" id="no_hp" name="no_hp" value="<?= nilai($profil, 'no_hp') ?>" required>
            </div>
            <div class="form-group">
                <label for="nama_universitas">Nama Universitas</label>
                <input type="text" id="nama_universitas" name="nama_universitas" value="<?= nilai($profil, 'nama_universitas') ?>" required>
            </div>
        </div>

        <div class="form-row">
            <div class="form-group">
                <label for="program_studi">Program Studi</label>
                <input type="text" id="program_studi" name="program_studi" value="<?= nilai($profil, 'program_studi') ?>" required>
            </div>
            <div class="form-group">
                <label for="semester">Semester</label>
                <input type="number" id="semester" name="semester" min="1" max="14" value="<?= nilai($profil, 'semester') ?>" required>
            </div>
            <div class="form-group">
                <label for="ipk">IPK</label>
                <input type="number" id="ipk" name="ipk" min="0" max="4" step="0.01"
                       value="<?= isset($profil['ipk']) && $profil['ipk'] !== '' ? e(number_format((float) $profil['ipk'], 2, '.', '')) : '' ?>" required>
            </div>
        </div>

        <div class="inline-actions">
            <button class="btn" type="submit">Simpan Profil</button>
            <a class="btn btn-secondary" href="beasiswa.php">Lanjut ke Program Beasiswa</a>
        </div>
    </form>
</div>

<?php render_footer(); ?>
