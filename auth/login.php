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
$email = "";
$flash = get_flash();

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    $email = trim($_POST['email'] ?? '');
    $password = $_POST['password'] ?? '';

    if (!verify_csrf()) {
        $error = "Permintaan tidak valid. Silakan muat ulang halaman.";
    } elseif ($email === '' || $password === '') {
        $error = "Email dan password wajib diisi.";
    } else {
        $query = mysqli_prepare($conn, "SELECT id_user, nama, password, role FROM users WHERE email = ?");
        mysqli_stmt_bind_param($query, "s", $email);
        mysqli_stmt_execute($query);
        $result = mysqli_stmt_get_result($query);
        $user = mysqli_fetch_assoc($result);
        mysqli_stmt_close($query);

        if ($user && password_verify($password, $user['password'])) {
            session_regenerate_id(true);
            unset($_SESSION['csrf_token']);

            $_SESSION['id_user'] = (int) $user['id_user'];
            $_SESSION['nama'] = $user['nama'];
            $_SESSION['role'] = $user['role'];

            if ($user['role'] === 'admin') {
                redirect("../admin/dashboard.php");
            }
            redirect("../applicant/dashboard.php");
        } else {
            $error = "Email atau password salah!";
        }
    }
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Login - Sistem Informasi Beasiswa</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="../assets/css/style.css" rel="stylesheet">
</head>
<body class="auth-body">
<div class="auth-card">
    <h2 class="h4 fw-bold mb-1">Login Beasiswa</h2>
    <p class="muted mb-3">Sistem Informasi Pendaftaran &amp; Seleksi Beasiswa</p>

    <?php if (isset($_GET['registered'])): ?>
        <div class="alert alert-success">Registrasi berhasil! Silakan login.</div>
    <?php endif; ?>

    <?php if ($flash): ?>
        <div class="alert <?= $flash['type'] === 'success' ? 'alert-success' : 'alert-error' ?>">
            <?= e($flash['message']) ?>
        </div>
    <?php endif; ?>

    <?php if ($error): ?>
        <div class="alert alert-error"><?= e($error) ?></div>
    <?php endif; ?>

    <form method="POST">
        <?= csrf_field() ?>
        <div class="form-group">
            <label for="email">Email</label>
            <input type="email" id="email" name="email" value="<?= e($email) ?>" required>
        </div>
        <div class="form-group">
            <label for="password">Password</label>
            <div class="password-wrap">
                <input type="password" id="password" name="password" required>
                <button type="button" class="toggle-password" data-target="password">Lihat</button>
            </div>
        </div>
        <button class="btn w-100 mt-2" type="submit">Login</button>
    </form>

    <div class="text-center mt-3 small">
        Belum punya akun? <a href="register.php" class="fw-semibold text-decoration-none">Daftar di sini</a>
    </div>
</div>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script src="../assets/js/app.js"></script>
</body>
</html>
