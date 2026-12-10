<?php
session_start();
require_once __DIR__ . '/config/database.php';

//Jika sudah login, diarahkan sesuai role
if (!empty($_SESSION['user_id']) && !empty($_SESSION['role'])) {
    if ($_SESSION['role'] === 'admin') {
        header('Location: admin/dashboard.php');
        exit;
    }
    header('Location: warga/dashboard.php');
    exit;
}

$pesanError = '';
$pesanInfo = '';
$identifier = '';

if (isset($_GET['logout']) && $_GET['logout'] === '1') {
    $pesanInfo = 'Anda telah keluar dari sistem.';
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $identifier = trim($_POST['identifier'] ?? '');
    $password = $_POST['password'] ?? '';

    if ($identifier === '' || $password === '') {
        $pesanError = 'Username/Email dan Password wajib diisi.';
    } else {
        try {
            $stmt = $pdo->prepare('
                SELECT id_user, username, email, password_hash, role, status_aktif
                FROM users
                WHERE username = :username OR email = :email
                LIMIT 1
            ');
            $stmt->execute([
                'username' => $identifier,
                'email' => $identifier,
            ]);
            $user = $stmt->fetch();

            if (!$user || !password_verify($password, $user['password_hash'])) {
                $pesanError = 'Username/Email atau Password salah.';
            } elseif ($user['status_aktif'] !== 'aktif') {
                $pesanError = 'Akun Anda sedang nonaktif. Silakan hubungi admin.';
            } else {
                session_regenerate_id(true);
                $_SESSION['user_id'] = (int) $user['id_user'];
                $_SESSION['username'] = $user['username'];
                $_SESSION['email'] = $user['email'];
                $_SESSION['role'] = $user['role'];
                $_SESSION['status_aktif'] = $user['status_aktif'];

                if ($user['role'] === 'admin') {
                    header('Location: admin/dashboard.php');
                } else {
                    header('Location: warga/dashboard.php');
                }
                exit;
            }
        } catch (PDOException $e) {
            $pesanError = 'Gagal memproses login: ' . $e->getMessage();
        }
    }
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Login</title>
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

        <h2 class="auth-title">Login</h2>
        <p class="auth-subtitle">Sistem Informasi Pengelolaan Kas dan Iuran Warga</p>

        <?php if ($pesanInfo !== ''): ?>
            <div class="auth-alert-success"><?= htmlspecialchars($pesanInfo) ?></div>
        <?php endif; ?>

        <?php if ($pesanError !== ''): ?>
            <div class="auth-alert-error"><?= htmlspecialchars($pesanError) ?></div>
        <?php endif; ?>

        <form method="POST" action="">
            <div class="auth-form-group">
                <label for="identifier">Username atau Email *</label>
                <input
                    type="text"
                    id="identifier"
                    name="identifier"
                    value="<?= htmlspecialchars($identifier) ?>"
                    placeholder="Contoh: Adiputra_Jaya atau adiputra@gmail.com"
                    required
                >
            </div>

            <div class="auth-form-group">
                <label for="password">Password *</label>
                <input
                    type="password"
                    id="password"
                    name="password"
                    placeholder="Masukkan password"
                    required
                >
            </div>

            <button type="submit" class="auth-btn-primary">Masuk</button>
        </form>

        <p class="auth-footer-text">
            Belum punya akun? <a href="register.php" class="auth-btn-register">Register</a>
        </p>
    </div>
</body>
</html>