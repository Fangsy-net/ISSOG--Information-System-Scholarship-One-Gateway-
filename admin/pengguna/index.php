<?php
require_once __DIR__ . "/../../config/database.php";
require_once __DIR__ . "/../../includes/helpers.php";
require_once __DIR__ . "/../../includes/layout.php";

require_role('admin', '../..');

$search_q = trim($_GET['q'] ?? '');
$filter_role = $_GET['role'] ?? 'all';
$query_suffix = '?q=' . urlencode($search_q) . '&role=' . urlencode($filter_role);
$error = "";

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf()) {
        set_flash('error', 'Permintaan tidak valid. Silakan coba lagi.');
        redirect('index.php' . $query_suffix);
    }

    $action = $_POST['action'] ?? 'save';

    if ($action === 'delete') {
        $id_user = (int) ($_POST['id_user'] ?? 0);
        if ($id_user === (int) $_SESSION['id_user']) {
            set_flash('error', 'Anda tidak dapat menghapus akun yang sedang digunakan.');
            redirect('index.php' . $query_suffix);
        }

        try {
            $stmt = mysqli_prepare($conn, "DELETE FROM users WHERE id_user = ?");
            mysqli_stmt_bind_param($stmt, "i", $id_user);
            mysqli_stmt_execute($stmt);
            mysqli_stmt_close($stmt);
            set_flash('success', 'Pengguna berhasil dihapus.');
        } catch (mysqli_sql_exception $e) {
            set_flash('error', 'Pengguna tidak dapat dihapus karena sudah memiliki riwayat pendaftaran beasiswa.');
        }
        redirect('index.php' . $query_suffix);
    }

    // Create / Update user
    $id_user = (int) ($_POST['id_user'] ?? 0);
    $nama = trim($_POST['nama'] ?? '');
    $email = trim($_POST['email'] ?? '');
    $role = $_POST['role'] ?? 'applicant';
    $password = $_POST['password'] ?? '';

    if ($nama === '' || $email === '') {
        $error = "Nama dan email wajib diisi.";
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $error = "Format email tidak valid.";
    } elseif (!in_array($role, ['admin', 'applicant'], true)) {
        $error = "Role pengguna tidak valid.";
    } elseif ($id_user === (int) $_SESSION['id_user'] && $role !== 'admin') {
        $error = "Anda tidak dapat mengubah role akun Anda sendiri dari Admin.";
    } elseif ($id_user === 0 && strlen($password) < 8) {
        $error = "Password untuk pengguna baru minimal 8 karakter.";
    } elseif ($id_user > 0 && $password !== '' && strlen($password) < 8) {
        $error = "Password baru minimal 8 karakter.";
    } else {
        try {
            if ($id_user > 0) {
                if ($password !== '') {
                    $hash = password_hash($password, PASSWORD_DEFAULT);
                    $stmt = mysqli_prepare(
                        $conn,
                        "UPDATE users SET nama = ?, email = ?, role = ?, password = ? WHERE id_user = ?"
                    );
                    mysqli_stmt_bind_param($stmt, "ssssi", $nama, $email, $role, $hash, $id_user);
                } else {
                    $stmt = mysqli_prepare(
                        $conn,
                        "UPDATE users SET nama = ?, email = ?, role = ? WHERE id_user = ?"
                    );
                    mysqli_stmt_bind_param($stmt, "sssi", $nama, $email, $role, $id_user);
                }
                mysqli_stmt_execute($stmt);
                mysqli_stmt_close($stmt);

                if ($id_user === (int) $_SESSION['id_user']) {
                    $_SESSION['nama'] = $nama;
                }
                set_flash('success', 'Data pengguna berhasil diperbarui.');
            } else {
                $hash = password_hash($password, PASSWORD_DEFAULT);
                $stmt = mysqli_prepare(
                    $conn,
                    "INSERT INTO users (nama, email, password, role) VALUES (?, ?, ?, ?)"
                );
                mysqli_stmt_bind_param($stmt, "ssss", $nama, $email, $hash, $role);
                mysqli_stmt_execute($stmt);
                mysqli_stmt_close($stmt);
                set_flash('success', 'Pengguna baru berhasil ditambahkan.');
            }
            redirect('index.php' . $query_suffix);
        } catch (mysqli_sql_exception $e) {
            if ((int) $e->getCode() === 1062) {
                $error = "Email sudah digunakan oleh pengguna lain.";
            } else {
                $error = "Gagal menyimpan data pengguna.";
            }
        }
    }
}

$edit_user = null;
if (isset($_GET['edit'])) {
    $edit_id = (int) $_GET['edit'];
    $stmt = mysqli_prepare($conn, "SELECT id_user, nama, email, role FROM users WHERE id_user = ?");
    mysqli_stmt_bind_param($stmt, "i", $edit_id);
    mysqli_stmt_execute($stmt);
    $edit_user = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
    mysqli_stmt_close($stmt);
}

// Query daftar pengguna dengan pencarian & filter
$where = [];
$types = "";
$params = [];

if ($search_q !== '') {
    $where[] = "(u.nama LIKE ? OR u.email LIKE ? OR ap.nim LIKE ?)";
    $like = '%' . $search_q . '%';
    $types .= "sss";
    $params[] = $like;
    $params[] = $like;
    $params[] = $like;
}
if (in_array($filter_role, ['admin', 'applicant'], true)) {
    $where[] = "u.role = ?";
    $types .= "s";
    $params[] = $filter_role;
}

$sql = "SELECT u.id_user, u.nama, u.email, u.role, u.created_at, ap.nim, ap.program_studi
        FROM users u
        LEFT JOIN applicants ap ON ap.id_user = u.id_user";
if (!empty($where)) {
    $sql .= " WHERE " . implode(" AND ", $where);
}
$sql .= " ORDER BY u.id_user DESC";

$stmt = mysqli_prepare($conn, $sql);
if (!empty($params)) {
    mysqli_stmt_bind_param($stmt, $types, ...$params);
}
mysqli_stmt_execute($stmt);
$users_res = mysqli_stmt_get_result($stmt);
$users = [];
while ($row = mysqli_fetch_assoc($users_res)) {
    $users[] = $row;
}
mysqli_stmt_close($stmt);

render_header('Manajemen Pengguna', 'admin', 'pengguna', '../..');
?>

<div class="card">
    <h2 class="h4 fw-bold mb-3"><?= $edit_user ? 'Edit Pengguna' : 'Tambah Pengguna Baru' ?></h2>

    <?php if ($error): ?>
        <div class="alert alert-error"><?= e($error) ?></div>
    <?php endif; ?>

    <form method="POST">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="save">
        <input type="hidden" name="id_user" value="<?= (int) ($edit_user['id_user'] ?? 0) ?>">

        <div class="form-row">
            <div class="form-group">
                <label for="nama">Nama Lengkap</label>
                <input type="text" id="nama" name="nama"
                       value="<?= e($_POST['nama'] ?? $edit_user['nama'] ?? '') ?>" required>
            </div>
            <div class="form-group">
                <label for="email">Email</label>
                <input type="email" id="email" name="email"
                       value="<?= e($_POST['email'] ?? $edit_user['email'] ?? '') ?>" required>
            </div>
            <div class="form-group">
                <label for="role">Role</label>
                <?php $cur_role = $_POST['role'] ?? $edit_user['role'] ?? 'applicant'; ?>
                <select id="role" name="role" required>
                    <option value="applicant" <?= $cur_role === 'applicant' ? 'selected' : '' ?>>Applicant (Pendaftar)</option>
                    <option value="admin" <?= $cur_role === 'admin' ? 'selected' : '' ?>>Admin</option>
                </select>
            </div>
            <div class="form-group">
                <label for="user_password">
                    Password <?= $edit_user ? '(Kosongkan jika tidak diubah)' : '(Minimal 8 karakter)' ?>
                </label>
                <div class="password-wrap">
                    <input type="password" id="user_password" name="password"
                           <?= $edit_user ? '' : 'minlength="8" required' ?>>
                    <button type="button" class="toggle-password" data-target="user_password">Lihat</button>
                </div>
            </div>
        </div>

        <div class="inline-actions">
            <button class="btn" type="submit"><?= $edit_user ? 'Simpan Perubahan' : 'Tambah Pengguna' ?></button>
            <?php if ($edit_user): ?>
                <a class="btn btn-secondary" href="index.php<?= e($query_suffix) ?>">Batal Edit</a>
            <?php endif; ?>
        </div>
    </form>
</div>

<div class="card">
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
        <h3 class="h5 fw-bold mb-0">Daftar Pengguna (<?= count($users) ?>)</h3>
        <form method="GET" class="inline-actions">
            <input type="search" name="q" value="<?= e($search_q) ?>"
                   placeholder="Cari nama, email, atau NIM..." style="width:240px;">
            <select name="role" style="width:auto;">
                <option value="all" <?= $filter_role === 'all' ? 'selected' : '' ?>>Semua Role</option>
                <option value="admin" <?= $filter_role === 'admin' ? 'selected' : '' ?>>Admin</option>
                <option value="applicant" <?= $filter_role === 'applicant' ? 'selected' : '' ?>>Applicant</option>
            </select>
            <button class="btn btn-sm" type="submit">Cari</button>
            <?php if ($search_q !== '' || $filter_role !== 'all'): ?>
                <a class="btn btn-sm btn-secondary" href="index.php">Reset</a>
            <?php endif; ?>
        </form>
    </div>

    <div class="table-wrap">
        <table>
            <thead>
                <tr>
                    <th>No</th>
                    <th>Nama</th>
                    <th>Email</th>
                    <th>Role</th>
                    <th>Profil Mahasiswa</th>
                    <th>Terdaftar</th>
                    <th>Aksi</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($users)): ?>
                    <tr><td colspan="7" class="muted">Tidak ada pengguna yang cocok dengan pencarian.</td></tr>
                <?php else: ?>
                    <?php $no = 1; ?>
                    <?php foreach ($users as $u): ?>
                        <tr>
                            <td><?= $no++ ?></td>
                            <td><strong><?= e($u['nama']) ?></strong></td>
                            <td><?= e($u['email']) ?></td>
                            <td>
                                <span class="badge <?= $u['role'] === 'admin' ? 'badge-info' : 'badge-neutral' ?>">
                                    <?= e(ucfirst($u['role'])) ?>
                                </span>
                            </td>
                            <td>
                                <?php if (!empty($u['nim'])): ?>
                                    NIM: <?= e($u['nim']) ?>
                                    <div class="muted"><?= e($u['program_studi']) ?></div>
                                <?php else: ?>
                                    <span class="muted">-</span>
                                <?php endif; ?>
                            </td>
                            <td><?= e($u['created_at']) ?></td>
                            <td>
                                <div class="inline-actions">
                                    <a class="btn btn-sm btn-secondary"
                                       href="?edit=<?= (int) $u['id_user'] ?>&q=<?= urlencode($search_q) ?>&role=<?= urlencode($filter_role) ?>">
                                        Edit
                                    </a>
                                    <?php if ((int) $u['id_user'] !== (int) $_SESSION['id_user']): ?>
                                        <form method="POST" action="index.php<?= e($query_suffix) ?>"
                                              onsubmit="return confirm('Hapus pengguna ini?');">
                                            <?= csrf_field() ?>
                                            <input type="hidden" name="action" value="delete">
                                            <input type="hidden" name="id_user" value="<?= (int) $u['id_user'] ?>">
                                            <button class="btn btn-sm btn-danger" type="submit">Hapus</button>
                                        </form>
                                    <?php endif; ?>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<?php render_footer(); ?>
