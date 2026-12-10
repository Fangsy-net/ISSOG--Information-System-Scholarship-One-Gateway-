<?php
require_once __DIR__ . "/../config/database.php";
require_once __DIR__ . "/../includes/helpers.php";

if (isset($_SESSION['id_user'], $_SESSION['role'])) {
    if ($_SESSION['role'] === 'admin') {
        redirect("../admin/dashboard.php");
    }
    redirect("../applicant/dashboard.php");
}

$error = "";
$nama = "";
$email = "";

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    $nama = trim($_POST['nama'] ?? '');
    $email = trim($_POST['email'] ?? '');
    $password = $_POST['password'] ?? '';
    $konfirmasi = $_POST['konfirmasi'] ?? '';

    if (!verify_csrf()) {
        $error = "Permintaan tidak valid. Silakan muat ulang halaman.";
    } elseif ($nama === '' || $email === '') {
        $error = "Nama lengkap dan email wajib diisi.";
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $error = "Format email tidak valid.";
    } elseif ($password !== $konfirmasi) {
        $error = "Konfirmasi password tidak sesuai!";
    } elseif (strlen($password) < 8) {
        $error = "Password minimal 8 karakter!";
    } else {
        try {
            $cek = mysqli_prepare($conn, "SELECT id_user FROM users WHERE email = ?");
            mysqli_stmt_bind_param($cek, "s", $email);
            mysqli_stmt_execute($cek);
            $hasil = mysqli_stmt_get_result($cek);
            $exists = mysqli_num_rows($hasil) > 0;
            mysqli_stmt_close($cek);

            if ($exists) {
                $error = "Email sudah terdaftar!";
            } else {
                $hash = password_hash($password, PASSWORD_DEFAULT);
                $role = "applicant";

                $query = mysqli_prepare(
                    $conn,
                    "INSERT INTO users (nama, email, password, role) VALUES (?, ?, ?, ?)"
                );
                mysqli_stmt_bind_param($query, "ssss", $nama, $email, $hash, $role);
                mysqli_stmt_execute($query);
                mysqli_stmt_close($query);

                redirect("login.php?registered=1");
            }
        } catch (mysqli_sql_exception $e) {
            $error = "Registrasi gagal. Silakan coba lagi.";
        }
    }
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Registrasi - Sistem Informasi Beasiswa</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="../assets/css/style.css" rel="stylesheet">
</head>
<body class="auth-body">
<div class="auth-card">
    <h2 class="h4 fw-bold mb-1">Registrasi Pendaftar</h2>
    <p class="muted mb-3">Buat akun mahasiswa untuk mendaftar beasiswa</p>

    <?php if ($error): ?>
        <div class="alert alert-error"><?= e($error) ?></div>
    <?php endif; ?>

    <form method="POST">
        <?= csrf_field() ?>
        <div class="form-group">
            <label for="nama">Nama Lengkap</label>
            <input type="text" id="nama" name="nama" value="<?= e($nama) ?>" required>
        </div>
        <div class="form-group">
            <label for="email">Email</label>
            <input type="email" id="email" name="email" value="<?= e($email) ?>" required>
        </div>
        <div class="form-group">
            <label for="password">Password (minimal 8 karakter)</label>
            <div class="password-wrap">
                <input type="password" id="password" name="password" minlength="8" required>
                <button type="button" class="toggle-password" data-target="password">Lihat</button>
            </div>
        </div>
        <div class="form-group">
            <label for="konfirmasi">Konfirmasi Password</label>
            <div class="password-wrap">
                <input type="password" id="konfirmasi" name="konfirmasi" minlength="8" required>
                <button type="button" class="toggle-password" data-target="konfirmasi">Lihat</button>
            </div>
            <div id="password-match-hint" class="small mt-1"></div>
        </div>
        <button class="btn w-100 mt-2" type="submit">Daftar</button>
    </form>

    <div class="text-center mt-3 small">
        Sudah punya akun? <a href="login.php" class="fw-semibold text-decoration-none">Login</a>
    </div>
</div>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script src="../assets/js/app.js"></script>
</body>
</html>
