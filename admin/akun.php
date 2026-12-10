<?php
require_once __DIR__ . '/../auth_check.php';
require_role(['admin'], '../login.php', '../warga_dashboard.php');
require_once __DIR__ . '/../config/database.php';

$pesanSukses = '';
$pesanError = '';

$rawUserId = $_SESSION['user_id'] ?? ($_SESSION['id_user'] ?? '');
$idUser = is_scalar($rawUserId) && ctype_digit((string) $rawUserId)
    ? (int) $rawUserId
    : 0;

if ($idUser <= 0) {
    header('Location: ../login.php');
    exit;
}

$stmtUser = $pdo->prepare('SELECT id_user, username, email, role, status_aktif FROM users WHERE id_user = :id_user LIMIT 1');
$stmtUser->execute(['id_user' => $idUser]);
$userData = $stmtUser->fetch();

if (!$userData) {
    header('Location: ../logout.php');
    exit;
}

$akunUsername = $userData['username'];
$akunEmail = $userData['email'] ?? '';

$folderUpload = __DIR__ . '/../uploads/profil';

function getFotoAdminPath(string $folderUpload, int $idUser): string
{
    $pattern = glob($folderUpload . '/admin_' . $idUser . '_*.*');
    if (empty($pattern)) {
        return '';
    }
    usort($pattern, static fn($a, $b) => filemtime($b) <=> filemtime($a));
    return '../uploads/profil/' . basename($pattern[0]);
}

function hapusSemuaFotoAdmin(string $folderUpload, int $idUser, ?string $kecualiPath = null): void
{
    $fotoList = glob($folderUpload . '/admin_' . $idUser . '_*.*');
    if (empty($fotoList)) {
        return;
    }

    $kecualiReal = ($kecualiPath !== null && is_file($kecualiPath)) ? realpath($kecualiPath) : false;

    foreach ($fotoList as $fotoItem) {
        if (!is_file($fotoItem)) {
            continue;
        }
        $itemReal = realpath($fotoItem);
        if ($kecualiReal !== false && $itemReal !== false && $itemReal === $kecualiReal) {
            continue;
        }
        @unlink($fotoItem);
    }
}

$fotoProfilUrl = getFotoAdminPath($folderUpload, $idUser);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $akunUsername = trim($_POST['username'] ?? '');
    $akunEmail = trim($_POST['email'] ?? '');
    $passwordBaru = $_POST['password_baru'] ?? '';
    $konfirmasiPassword = $_POST['konfirmasi_password'] ?? '';
    $hapusFoto = isset($_POST['hapus_foto']) && $_POST['hapus_foto'] === '1';

    $fotoDiunggah = isset($_FILES['foto_profil'])
        && (int) ($_FILES['foto_profil']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE;
    $fotoValid = true;
    $fileBaruDiunggah = '';

    if ($fotoDiunggah) {
        $errCode = (int) $_FILES['foto_profil']['error'];
        $tmpName = $_FILES['foto_profil']['tmp_name'] ?? '';
        $sizeBytes = (int) ($_FILES['foto_profil']['size'] ?? 0);

        if ($errCode !== UPLOAD_ERR_OK || !is_uploaded_file($tmpName)) {
            $pesanError = 'Gagal mengunggah foto profil.';
            $fotoValid = false;
        } elseif ($sizeBytes > 2 * 1024 * 1024) {
            $pesanError = 'Ukuran foto profil maksimal 2 MB.';
            $fotoValid = false;
        } else {
            $finfo = new finfo(FILEINFO_MIME_TYPE);
            $mimeType = $finfo->file($tmpName);
            $allowedMime = [
                'image/jpeg' => 'jpg',
                'image/png'  => 'png',
                'image/webp' => 'webp',
            ];

            if (!isset($allowedMime[$mimeType])) {
                $pesanError = 'Format foto profil harus JPG, PNG, atau WEBP.';
                $fotoValid = false;
            } else {
                if (!is_dir($folderUpload) && !@mkdir($folderUpload, 0775, true) && !is_dir($folderUpload)) {
                    $pesanError = 'Folder upload foto profil tidak dapat dibuat.';
                    $fotoValid = false;
                } else {
                    $ext = $allowedMime[$mimeType];
                    $namaFileFoto = 'admin_' . $idUser . '_' . time() . '.' . $ext;
                    $tujuanFile = $folderUpload . '/' . $namaFileFoto;

                    if (!@move_uploaded_file($tmpName, $tujuanFile)) {
                        $pesanError = 'Folder upload foto profil tidak dapat diakses.';
                        $fotoValid = false;
                    } else {
                        $fileBaruDiunggah = $tujuanFile;
                    }
                }
            }
        }
    }

    if ($fotoValid) {
        if ($akunUsername === '' || $akunEmail === '') {
            $pesanError = 'Username dan Email wajib diisi.';
        } elseif (!preg_match('/^[a-zA-Z0-9_.-]{4,30}$/', $akunUsername)) {
            $pesanError = 'Username harus 4–30 karakter dan hanya boleh berisi huruf, angka, titik (.), underscore (_), atau strip (-).';
        } elseif (!filter_var($akunEmail, FILTER_VALIDATE_EMAIL)) {
            $pesanError = 'Format email tidak valid.';
        } elseif ($passwordBaru !== '' && strlen($passwordBaru) < 6) {
            $pesanError = 'Password baru minimal 6 karakter.';
        } elseif ($passwordBaru !== '' && $passwordBaru !== $konfirmasiPassword) {
            $pesanError = 'Konfirmasi password baru tidak cocok.';
        } else {
            try {
                $cekUsername = $pdo->prepare('SELECT id_user FROM users WHERE username = :username AND id_user != :id_user LIMIT 1');
                $cekUsername->execute([
                    'username' => $akunUsername,
                    'id_user'  => $idUser,
                ]);

                $cekEmail = $pdo->prepare('SELECT id_user FROM users WHERE email = :email AND id_user != :id_user LIMIT 1');
                $cekEmail->execute([
                    'email'   => $akunEmail,
                    'id_user' => $idUser,
                ]);

                if ($cekUsername->fetch()) {
                    $pesanError = 'Username tersebut sudah digunakan oleh akun lain.';
                } elseif ($cekEmail->fetch()) {
                    $pesanError = 'Email tersebut sudah terdaftar pada akun lain.';
                } else {
                    if ($passwordBaru !== '') {
                        $passwordHash = password_hash($passwordBaru, PASSWORD_DEFAULT);
                        $stmtUpdate = $pdo->prepare('
                            UPDATE users
                            SET username = :username,
                                email = :email,
                                password_hash = :password_hash
                            WHERE id_user = :id_user
                        ');
                        $stmtUpdate->execute([
                            'username'      => $akunUsername,
                            'email'         => $akunEmail,
                            'password_hash' => $passwordHash,
                            'id_user'       => $idUser,
                        ]);
                    } else {
                        $stmtUpdate = $pdo->prepare('
                            UPDATE users
                            SET username = :username,
                                email = :email
                            WHERE id_user = :id_user
                        ');
                        $stmtUpdate->execute([
                            'username' => $akunUsername,
                            'email'    => $akunEmail,
                            'id_user'  => $idUser,
                        ]);
                    }

                    if ($fileBaruDiunggah !== '') {
                        hapusSemuaFotoAdmin($folderUpload, $idUser, $fileBaruDiunggah);
                    } elseif ($hapusFoto) {
                        hapusSemuaFotoAdmin($folderUpload, $idUser, null);
                    }

                    $_SESSION['username'] = $akunUsername;
                    $_SESSION['email'] = $akunEmail;
                    $userData['username'] = $akunUsername;
                    $userData['email'] = $akunEmail;
                    $fotoProfilUrl = getFotoAdminPath($folderUpload, $idUser);

                    if ($fileBaruDiunggah === '' && $hapusFoto) {
                        $pesanSukses = 'Profil akun admin dan foto profil berhasil dihapus.';
                    } else {
                        $pesanSukses = 'Profil akun admin berhasil diperbarui.';
                    }
                }
            } catch (PDOException $e) {
                $pesanError = 'Gagal memperbarui akun: ' . $e->getMessage();
            }
        }
    }

    if ($pesanError !== '' && $fileBaruDiunggah !== '' && is_file($fileBaruDiunggah)) {
        @unlink($fileBaruDiunggah);
    }
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Akun Admin - SIKAWAN</title>
    <link rel="stylesheet" href="../assets/css/dashboard.css?v=16">
</head>
<body class="dash-body">
    <div class="dash-wrapper">
        <?php require_once __DIR__ . '/partials/navbar.php'; ?>

        <main class="dash-container">
            <div class="dash-page-heading">
                <span class="dash-kicker">Pengaturan Kredensial</span>
                <h1 class="dash-title">Akun Admin</h1>
                <p class="dash-subtitle">
                    Kelola username, email, password, dan foto profil akun Anda
                </p>
            </div>

            <?php if ($pesanSukses !== ''): ?>
                <div class="dash-alert-success"><?= htmlspecialchars($pesanSukses) ?></div>
            <?php endif; ?>

            <?php if ($pesanError !== ''): ?>
                <div class="dash-alert-error"><?= htmlspecialchars($pesanError) ?></div>
            <?php endif; ?>

            <section class="dash-card">
                <div class="dash-card-header-row">
                    <div>
                        <h2 class="dash-section-title">Detail Akun</h2>
                        <p class="dash-card-caption">Informasi akun yang sedang digunakan saat ini</p>
                    </div>
                    <div style="display:flex; align-items:center; gap:10px;">
                        <?php if ($fotoProfilUrl !== ''): ?>
                            <img src="<?= htmlspecialchars($fotoProfilUrl) ?>" alt="Foto Profil Admin" class="dash-avatar-preview">
                        <?php endif; ?>
                        <span class="dash-card-tag"><?= htmlspecialchars(ucfirst($userData['status_aktif'] ?? 'Aktif')) ?></span>
                    </div>
                </div>

                <div class="dash-info-grid">
                    <div class="dash-info-item">
                        <span class="dash-info-label">Username Saat Ini</span>
                        <span class="dash-info-value"><?= htmlspecialchars($userData['username']) ?></span>
                    </div>
                    <div class="dash-info-item">
                        <span class="dash-info-label">Email Terdaftar</span>
                        <span class="dash-info-value"><?= htmlspecialchars($userData['email'] ?? '-') ?></span>
                    </div>
                    <div class="dash-info-item">
                        <span class="dash-info-label">Role</span>
                        <span class="dash-info-value"><?= htmlspecialchars(ucfirst($userData['role'] ?? 'admin')) ?></span>
                    </div>
                </div>
            </section>

            <section class="dash-card">
                <div class="dash-card-top">
                    <div>
                        <h2 class="dash-section-title">Ubah Username, Email, Password &amp; Foto Profil</h2>
                        <p class="dash-card-caption">Kosongkan kolom password atau foto jika tidak ingin mengubahnya</p>
                    </div>
                </div>

                <form method="POST" action="" enctype="multipart/form-data">
                    <div class="dash-form-group">
                        <label for="username">Username *</label>
                        <input
                            type="text"
                            id="username"
                            name="username"
                            maxlength="30"
                            pattern="[a-zA-Z0-9_.-]{4,30}"
                            value="<?= htmlspecialchars($akunUsername) ?>"
                            required
                        >
                        <small class="dash-help-text">4–30 karakter (huruf, angka, titik, underscore, atau strip).</small>
                    </div>

                    <div class="dash-form-group">
                        <label for="email">Email *</label>
                        <input
                            type="email"
                            id="email"
                            name="email"
                            maxlength="100"
                            value="<?= htmlspecialchars($akunEmail) ?>"
                            required
                        >
                    </div>

                    <div class="dash-form-group">
                        <label for="password_baru">Password Baru (Opsional)</label>
                        <input
                            type="password"
                            id="password_baru"
                            name="password_baru"
                            minlength="6"
                            placeholder="Minimal 6 karakter jika ingin mengubah password"
                        >
                    </div>

                    <div class="dash-form-group">
                        <label for="konfirmasi_password">Konfirmasi Password Baru</label>
                        <input
                            type="password"
                            id="konfirmasi_password"
                            name="konfirmasi_password"
                            minlength="6"
                            placeholder="Ulangi password baru"
                        >
                    </div>

                    <div class="dash-form-group">
                        <label for="foto_profil">Foto Profil (Opsional)</label>
                        <input
                            type="file"
                            id="foto_profil"
                            name="foto_profil"
                            accept=".jpg,.jpeg,.png,.webp,image/jpeg,image/png,image/webp"
                        >
                        <small class="dash-help-text">Format JPG, PNG, atau WEBP, maksimal 2 MB.</small>
                    </div>

                    <?php if ($fotoProfilUrl !== ''): ?>
                        <div class="dash-form-group" style="margin-top:-6px;">
                            <label style="display:inline-flex; align-items:center; gap:8px; font-weight:600; cursor:pointer;">
                                <input type="checkbox" name="hapus_foto" value="1">
                                <span>Hapus foto profil saat ini</span>
                            </label>
                        </div>
                    <?php endif; ?>

                    <button type="submit" class="dash-btn-primary">Simpan Perubahan</button>
                    <a href="dashboard.php" class="dash-btn-cancel">Back</a>
                </form>
            </section>
        </main>
    </div>
</body>
</html>