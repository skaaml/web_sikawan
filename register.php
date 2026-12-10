<?php
session_start();
require_once __DIR__ . '/config/database.php';

//Jika sudah login, diarahkan ke halaman sesuai role
if (!empty($_SESSION['user_id']) && !empty($_SESSION['role'])) {
    if ($_SESSION['role'] === 'admin') {
        header('Location: admin/dashboard.php');
        exit;
    }
    if ($_SESSION['role'] === 'warga') {
        header('Location: warga/dashboard.php');
        exit;
    }
}

$pesanSukses = '';
$pesanError = '';

$username = '';
$email = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $username = trim($_POST['username'] ?? '');
    $email = trim($_POST['email'] ?? '');
    $password = $_POST['password'] ?? '';
    $konfirmasiPassword = $_POST['konfirmasi_password'] ?? '';

    if ($username === '' || $email === '' || $password === '' || $konfirmasiPassword === '') {
        $pesanError = 'Semua kolom wajib diisi.';
    } elseif (!preg_match('/^[a-zA-Z0-9_.-]{4,30}$/', $username)) {
        $pesanError = 'Username harus 4–30 karakter hanya boleh satu kata, dua kata menyatu, atau ditambah angka, titik (.), underscore (_), maupun strip (-).';
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $pesanError = 'Format email tidak valid.';
    } elseif (strlen($password) < 6) {
        $pesanError = 'Password minimal 6 karakter.';
    } elseif ($password !== $konfirmasiPassword) {
        $pesanError = 'Konfirmasi password tidak cocok.';
    } else {
        try {
            $cekUsername = $pdo->prepare('SELECT id_user FROM users WHERE username = :username LIMIT 1');
            $cekUsername->execute(['username' => $username]);

            $cekEmail = $pdo->prepare('SELECT id_user FROM users WHERE email = :email LIMIT 1');
            $cekEmail->execute(['email' => $email]);

            if ($cekUsername->fetch()) {
                $pesanError = 'Username sudah digunakan.';
            } elseif ($cekEmail->fetch()) {
                $pesanError = 'Email sudah terdaftar.';
            } else {
                $passwordHash = password_hash($password, PASSWORD_DEFAULT);

                $stmt = $pdo->prepare("
                    INSERT INTO users (username, email, password_hash, role, status_aktif)
                    VALUES (:username, :email, :password_hash, 'warga', 'nonaktif')
                ");
                $stmt->execute([
                    'username' => $username,
                    'email' => $email,
                    'password_hash' => $passwordHash,
                ]);

                $pesanSukses = 'Pendaftaran berhasil! Akun Anda berstatus nonaktif dan menunggu persetujuan admin sebelum bisa login.';
                $username = '';
                $email = '';
            }
        } catch (PDOException $e) {
            if ($e->getCode() === '23000') {
                $pesanError = 'Username atau email sudah terdaftar.';
            } else {
                $pesanError = 'Gagal mendaftar: ' . $e->getMessage();
            }
        }
    }
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Register</title>
    <link rel="stylesheet" href="assets/css/auth.css?v=4">
</head>
<body class="auth-body">
    <div class="auth-card">
        <div class="auth-brand">
            <div class="auth-logo-box" title="Logo SIKAWAN">
                <span class="auth-logo-placeholder">LOGO</span>
            </div>
            <span class="auth-brand-name">SIKAWAN</span>
        </div>

        <h2 class="auth-title">Register</h2>
        <p class="auth-subtitle">Akun baru akan aktif setelah disetujui admin</p>

        <?php if ($pesanSukses !== ''): ?>
            <div class="auth-alert-success"><?= htmlspecialchars($pesanSukses) ?></div>
        <?php endif; ?>

        <?php if ($pesanError !== ''): ?>
            <div class="auth-alert-error"><?= htmlspecialchars($pesanError) ?></div>
        <?php endif; ?>

        <form method="POST" action="">
            <div class="auth-form-group">
                <label for="username">Username *</label>
                <input
                    type="text"
                    id="username"
                    name="username"
                    maxlength="30"
                    pattern="[a-zA-Z0-9_.-]{4,30}"
                    value="<?= htmlspecialchars($username) ?>"
                    placeholder="Contoh: Sienna_Putri"
                    required
                >
                <small class="auth-help-text">
                    4–30 karakter, boleh satu kata, dua kata menyatu, atau ditambah titik (.), underscore (_), maupun strip (-).
                </small>
            </div>

            <div class="auth-form-group">
                <label for="email">Email *</label>
                <input
                    type="email"
                    id="email"
                    name="email"
                    maxlength="100"
                    value="<?= htmlspecialchars($email) ?>"
                    placeholder="Contoh: sienna@gmail.com"
                    required
                >
            </div>

            <div class="auth-form-group">
                <label for="password">Password *</label>
                <input
                    type="password"
                    id="password"
                    name="password"
                    minlength="6"
                    placeholder="Minimal 6 karakter"
                    required
                >
            </div>

            <div class="auth-form-group">
                <label for="konfirmasi_password">Konfirmasi Password *</label>
                <input
                    type="password"
                    id="konfirmasi_password"
                    name="konfirmasi_password"
                    minlength="6"
                    placeholder="Ulangi password"
                    required
                >
            </div>

            <button type="submit" class="auth-btn-primary">Daftar</button>
        </form>

        <p class="auth-footer-text">
            Sudah punya akun? <a href="login.php">Login</a>
        </p>
    </div>
</body>
</html>