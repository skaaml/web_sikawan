<?php
require_once __DIR__ . '/../auth_check.php';
require_role(['admin'], '../login.php', '../warga_dashboard.php');
require_once __DIR__ . '/../config/database.php';

$pesanSukses = '';
$pesanError = '';

$editId = 0;
$username = '';
$email = '';
$role = '';
$statusAktif = 'aktif';

$allowedRoles = ['admin', 'warga'];
$allowedStatus = ['aktif', 'nonaktif'];

if (isset($_GET['edit']) && ctype_digit($_GET['edit'])) {
    $idCalonEdit = (int) $_GET['edit'];
    $stmtEdit = $pdo->prepare('SELECT id_user, username, email, role, status_aktif FROM users WHERE id_user = :id_user LIMIT 1');
    $stmtEdit->execute(['id_user' => $idCalonEdit]);
    $dataEdit = $stmtEdit->fetch();

    if ($dataEdit) {
        $editId = (int) $dataEdit['id_user'];
        $username = $dataEdit['username'];
        $email = $dataEdit['email'] ?? '';
        $role = $dataEdit['role'];
        $statusAktif = $dataEdit['status_aktif'];
    } else {
        $pesanError = 'Data user yang ingin diedit tidak ditemukan.';
    }
}

if (isset($_GET['hapus']) && ctype_digit($_GET['hapus'])) {
    $hapusId = (int) $_GET['hapus'];

    if (isset($_SESSION['id_user']) && (int) $_SESSION['id_user'] === $hapusId) {
        $pesanError = 'Akun yang sedang digunakan tidak bisa dihapus.';
    } else {
        try {
            $stmtHapus = $pdo->prepare('DELETE FROM users WHERE id_user = :id_user');
            $stmtHapus->execute(['id_user' => $hapusId]);

            if ($stmtHapus->rowCount() > 0) {
                header('Location: users.php?status=deleted');
                exit;
            }
            $pesanError = 'Data user tidak ditemukan atau sudah dihapus.';
        } catch (PDOException $e) {
            if ($e->getCode() === '23000') {
                $pesanError = 'Data user tidak bisa dihapus karena masih terhubung dengan data warga, transaksi, atau data lainnya.';
            } else {
                $pesanError = 'Gagal menghapus data user: ' . $e->getMessage();
            }
        }
    }
}

if (isset($_GET['status']) && $_GET['status'] === 'deleted') {
    $pesanSukses = 'Data user berhasil dihapus.';
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $aksi = $_POST['aksi'] ?? 'tambah';
    $postId = isset($_POST['id_user']) && ctype_digit($_POST['id_user']) ? (int) $_POST['id_user'] : 0;

    $username = trim($_POST['username'] ?? '');
    $email = trim($_POST['email'] ?? '');
    $password = $_POST['password'] ?? '';
    $role = trim($_POST['role'] ?? '');
    $statusAktif = trim($_POST['status_aktif'] ?? 'aktif');

    if ($aksi === 'update' && $postId > 0) {
        $editId = $postId;
    }

    $passwordWajib = ($aksi !== 'update' || $postId <= 0);

    if ($username === '' || $email === '' || ($passwordWajib && $password === '') || $role === '' || $statusAktif === '') {
        $pesanError = $passwordWajib
            ? 'Username, Email, Password, Role, dan Status wajib diisi.'
            : 'Username, Email, Role, dan Status wajib diisi.';
    } elseif (!preg_match('/^[a-zA-Z0-9_.-]{4,30}$/', $username)) {
        $pesanError = 'Username harus 4–30 karakter hanya boleh satu kata, dua kata menyatu, atau ditambah angka, titik (.), underscore (_), maupun strip (-).';
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $pesanError = 'Format email tidak valid.';
    } elseif ($password !== '' && strlen($password) < 6) {
        $pesanError = 'Password minimal 6 karakter.';
    } elseif (!in_array($role, $allowedRoles, true)) {
        $pesanError = 'Role tidak valid.';
    } elseif (!in_array($statusAktif, $allowedStatus, true)) {
        $pesanError = 'Status tidak valid.';
    } else {
        try {
            if ($aksi === 'update' && $postId > 0) {
                $cekUsername = $pdo->prepare('SELECT id_user FROM users WHERE username = :username AND id_user != :id_user LIMIT 1');
                $cekUsername->execute([
                    'username' => $username,
                    'id_user' => $postId,
                ]);

                $cekEmail = $pdo->prepare('SELECT id_user FROM users WHERE email = :email AND id_user != :id_user LIMIT 1');
                $cekEmail->execute([
                    'email' => $email,
                    'id_user' => $postId,
                ]);

                if ($cekUsername->fetch()) {
                    $pesanError = 'Username tersebut sudah digunakan oleh user lain.';
                } elseif ($cekEmail->fetch()) {
                    $pesanError = 'Email tersebut sudah terdaftar pada user lain.';
                } else {
                    if ($password !== '') {
                        $passwordHash = password_hash($password, PASSWORD_DEFAULT);
                        $stmt = $pdo->prepare('
                            UPDATE users
                            SET username = :username,
                                email = :email,
                                password_hash = :password_hash,
                                role = :role,
                                status_aktif = :status_aktif
                            WHERE id_user = :id_user
                        ');
                        $stmt->execute([
                            'username' => $username,
                            'email' => $email,
                            'password_hash' => $passwordHash,
                            'role' => $role,
                            'status_aktif' => $statusAktif,
                            'id_user' => $postId,
                        ]);
                    } else {
                        $stmt = $pdo->prepare('
                            UPDATE users
                            SET username = :username,
                                email = :email,
                                role = :role,
                                status_aktif = :status_aktif
                            WHERE id_user = :id_user
                        ');
                        $stmt->execute([
                            'username' => $username,
                            'email' => $email,
                            'role' => $role,
                            'status_aktif' => $statusAktif,
                            'id_user' => $postId,
                        ]);
                    }

                    $pesanSukses = 'Data user berhasil diperbarui.';
                    $editId = 0;
                    $username = '';
                    $email = '';
                    $role = '';
                    $statusAktif = 'aktif';
                }
            } else {
                $cekUsername = $pdo->prepare('SELECT id_user FROM users WHERE username = :username LIMIT 1');
                $cekUsername->execute(['username' => $username]);

                $cekEmail = $pdo->prepare('SELECT id_user FROM users WHERE email = :email LIMIT 1');
                $cekEmail->execute(['email' => $email]);

                if ($cekUsername->fetch()) {
                    $pesanError = 'Username tersebut sudah digunakan.';
                } elseif ($cekEmail->fetch()) {
                    $pesanError = 'Email tersebut sudah terdaftar.';
                } else {
                    $passwordHash = password_hash($password, PASSWORD_DEFAULT);

                    $stmt = $pdo->prepare('
                        INSERT INTO users (username, email, password_hash, role, status_aktif)
                        VALUES (:username, :email, :password_hash, :role, :status_aktif)
                    ');
                    $stmt->execute([
                        'username' => $username,
                        'email' => $email,
                        'password_hash' => $passwordHash,
                        'role' => $role,
                        'status_aktif' => $statusAktif,
                    ]);

                    $pesanSukses = 'Data user berhasil disimpan ke database.';
                    $username = '';
                    $email = '';
                    $role = '';
                    $statusAktif = 'aktif';
                }
            }
        } catch (PDOException $e) {
            if ($e->getCode() === '23000') {
                $pesanError = 'Username atau email tersebut sudah terdaftar.';
            } else {
                $pesanError = 'Gagal menyimpan data: ' . $e->getMessage();
            }
        }
    }
}

$daftarUsers = $pdo->query('
    SELECT id_user, username, email, role, status_aktif, created_at
    FROM users
    ORDER BY id_user ASC
')->fetchAll();
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Users</title>
    <link rel="stylesheet" href="../assets/css/users.css?v=3">
</head>
<body class="dash-body">
    <div class="dash-wrapper">
        <?php require_once __DIR__ . '/partials/navbar.php'; ?>

        <main class="dash-container">
            <div class="dash-page-heading">
                <span class="dash-kicker">Manajemen Akses</span>
                <h1 class="dash-title"><?= $editId > 0 ? 'Edit Data User' : 'Users' ?></h1>
                <p class="dash-subtitle">
                    Kelola akun pengguna, role akses, dan status keaktifan sistem
                </p>
            </div>

            <?php if ($pesanSukses !== ''): ?>
                <div class="dash-alert-success"><?= htmlspecialchars($pesanSukses) ?></div>
            <?php endif; ?>

            <?php if ($pesanError !== ''): ?>
                <div class="dash-alert-error"><?= htmlspecialchars($pesanError) ?></div>
            <?php endif; ?>

            <section class="dash-card">
                <div class="dash-card-top">
                    <div>
                        <h2 class="dash-section-title"><?= $editId > 0 ? 'Form Edit User' : 'Form Input Users' ?></h2>
                        <p class="dash-card-caption">Lengkapi kolom bertanda bintang (*)</p>
                    </div>
                    <?php if ($editId > 0): ?>
                        <span class="dash-card-tag">Mode Edit</span>
                    <?php endif; ?>
                </div>

                <form method="POST" action="">
                    <input type="hidden" name="aksi" value="<?= $editId > 0 ? 'update' : 'tambah' ?>">
                    <input type="hidden" name="id_user" value="<?= $editId ?>">

                    <div class="dash-form-group">
                        <label for="username">Username *</label>
                        <input
                            type="text"
                            id="username"
                            name="username"
                            maxlength="30"
                            pattern="[a-zA-Z0-9_.-]{4,30}"
                            value="<?= htmlspecialchars($username) ?>"
                            placeholder="Contoh: eleanor_adiputra"
                            required
                        >
                        <small class="dash-help-text">
                            4–30 karakter, boleh satu kata, dua kata menyatu, atau ditambah titik (.), underscore (_), maupun strip (-).
                        </small>
                    </div>

                    <div class="dash-form-group">
                        <label for="email">Email *</label>
                        <input
                            type="email"
                            id="email"
                            name="email"
                            maxlength="100"
                            value="<?= htmlspecialchars($email) ?>"
                            placeholder="Contoh: eleanor123@gmail.com"
                            required
                        >
                    </div>

                    <div class="dash-form-group">
                        <label for="password">Password <?= $editId > 0 ? '(Kosongkan jika tidak diubah)' : '*' ?></label>
                        <input
                            type="password"
                            id="password"
                            name="password"
                            minlength="6"
                            placeholder="<?= $editId > 0 ? 'Isi hanya jika ingin ganti password (min. 6 karakter)' : 'Minimal 6 karakter' ?>"
                            <?= $editId > 0 ? '' : 'required' ?>
                        >
                    </div>

                    <div class="dash-form-group">
                        <label for="role">Role *</label>
                        <select id="role" name="role" required>
                            <option value="">-- Pilih Role --</option>
                            <option value="admin" <?= $role === 'admin' ? 'selected' : '' ?>>Admin</option>
                            <option value="warga" <?= $role === 'warga' ? 'selected' : '' ?>>Warga</option>
                        </select>
                    </div>

                    <div class="dash-form-group">
                        <label for="status_aktif">Status *</label>
                        <select id="status_aktif" name="status_aktif" required>
                            <option value="aktif" <?= $statusAktif === 'aktif' ? 'selected' : '' ?>>Aktif</option>
                            <option value="nonaktif" <?= $statusAktif === 'nonaktif' ? 'selected' : '' ?>>Nonaktif</option>
                        </select>
                    </div>

                    <div class="dash-form-actions">
                        <button type="submit" class="dash-btn-primary">
                            <?= $editId > 0 ? 'Update' : 'Simpan' ?>
                        </button>

                        <?php if ($editId > 0): ?>
                            <a href="users.php" class="dash-btn-cancel">Cancel</a>
                        <?php endif; ?>

                        <a href="dashboard.php" class="dash-btn-cancel">Back</a>
                    </div>
                </form>
            </section>

            <section class="dash-card">
                <div class="dash-card-top">
                    <div>
                        <h2 class="dash-section-title">Daftar Data Users</h2>
                        <p class="dash-card-caption">Seluruh akun pengguna yang terdaftar di sistem</p>
                    </div>
                    <span class="dash-card-tag"><?= count($daftarUsers) ?> Data</span>
                </div>

                <div class="dash-table-responsive">
                    <table class="dash-table dash-table-users">
                        <thead>
                            <tr>
                                <th>No</th>
                                <th>Username</th>
                                <th>Email</th>
                                <th>Role</th>
                                <th>Status</th>
                                <th>Dibuat Pada</th>
                                <th>Aksi</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (empty($daftarUsers)): ?>
                                <tr>
                                    <td colspan="7" class="dash-table-empty">Belum ada data user.</td>
                                </tr>
                            <?php else: ?>
                                <?php foreach ($daftarUsers as $index => $user): ?>
                                    <tr>
                                        <td><?= $index + 1 ?></td>
                                        <td><?= htmlspecialchars($user['username']) ?></td>
                                        <td><?= htmlspecialchars($user['email'] ?? '-') ?></td>
                                        <td><?= htmlspecialchars(ucfirst($user['role'])) ?></td>
                                        <td><?= htmlspecialchars(ucfirst($user['status_aktif'])) ?></td>
                                        <td><?= htmlspecialchars($user['created_at'] ?? '-') ?></td>
                                        <td class="dash-aksi-cell">
                                            <a href="users.php?edit=<?= (int) $user['id_user'] ?>" class="dash-btn-sm dash-btn-edit">Edit</a>
                                            <a
                                                href="users.php?hapus=<?= (int) $user['id_user'] ?>"
                                                class="dash-btn-sm dash-btn-delete"
                                                onclick="return confirm('Yakin ingin menghapus data user ini?');"
                                            >Hapus</a>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </section>
        </main>
    </div>
</body>
</html>