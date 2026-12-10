<?php
require_once __DIR__ . '/../auth_check.php';
require_role(['warga'], '../login.php', '../admin/dashboard.php');
require_once __DIR__ . '/../config/database.php';

$rawUserId = $_SESSION['user_id'] ?? ($_SESSION['id_user'] ?? '');
$userId = is_scalar($rawUserId) && ctype_digit((string) $rawUserId)
    ? (int) $rawUserId
    : 0;

if ($userId <= 0) {
    header('Location: ../login.php');
    exit;
}

$pesanSukses = '';
$pesanError = '';

try {
    $stmtAkun = $pdo->prepare('
        SELECT id_user, username, email, password_hash, role, status_aktif
        FROM users
        WHERE id_user = :id_user
        LIMIT 1
    ');
    $stmtAkun->execute(['id_user' => $userId]);
    $dataAkun = $stmtAkun->fetch();
} catch (PDOException $e) {
    $dataAkun = false;
    $pesanError = 'Gagal memuat data akun: ' . $e->getMessage();
}

if (!$dataAkun) {
    header('Location: ../logout.php');
    exit;
}

$akunUsername = $dataAkun['username'] ?? ($_SESSION['username'] ?? '');
$akunEmail = $dataAkun['email'] ?? ($_SESSION['email'] ?? '');

$folderUpload = __DIR__ . '/../uploads/profil';

function getFotoWargaPath(string $folderUpload, int $userId): string
{
    $pattern = glob($folderUpload . '/user_' . $userId . '_*.*');
    if (empty($pattern)) {
        return '';
    }
    usort($pattern, static fn($a, $b) => filemtime($b) <=> filemtime($a));
    return '../uploads/profil/' . basename($pattern[0]);
}

function hapusSemuaFotoWarga(string $folderUpload, int $userId, ?string $kecualiPath = null): void
{
    $fotoList = glob($folderUpload . '/user_' . $userId . '_*.*');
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

$fotoProfilUrl = getFotoWargaPath($folderUpload, $userId);

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['aksi_akun'] ?? '') === 'update_akun') {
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
                    $namaFileFotoSimpan = 'user_' . $userId . '_' . time() . '.' . $ext;
                    $tujuanFile = $folderUpload . '/' . $namaFileFotoSimpan;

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
            $pesanError = 'Username harus 4–30 karakter tanpa spasi dan hanya boleh berisi huruf, angka, titik (.), underscore (_), atau strip (-).';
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
                    'id_user'  => $userId,
                ]);

                $cekEmail = $pdo->prepare('SELECT id_user FROM users WHERE email = :email AND id_user != :id_user LIMIT 1');
                $cekEmail->execute([
                    'email'   => $akunEmail,
                    'id_user' => $userId,
                ]);

                if ($cekUsername->fetch()) {
                    $pesanError = 'Username sudah digunakan oleh akun lain.';
                } elseif ($cekEmail->fetch()) {
                    $pesanError = 'Email sudah digunakan oleh akun lain.';
                } else {
                    if ($passwordBaru !== '') {
                        $hashBaru = password_hash($passwordBaru, PASSWORD_DEFAULT);
                        $stmtUpdateAkun = $pdo->prepare('
                            UPDATE users
                            SET username = :username, email = :email, password_hash = :password_hash
                            WHERE id_user = :id_user
                        ');
                        $stmtUpdateAkun->execute([
                            'username'      => $akunUsername,
                            'email'         => $akunEmail,
                            'password_hash' => $hashBaru,
                            'id_user'       => $userId,
                        ]);
                    } else {
                        $stmtUpdateAkun = $pdo->prepare('
                            UPDATE users
                            SET username = :username, email = :email
                            WHERE id_user = :id_user
                        ');
                        $stmtUpdateAkun->execute([
                            'username' => $akunUsername,
                            'email'    => $akunEmail,
                            'id_user'  => $userId,
                        ]);
                    }

                    if ($fileBaruDiunggah !== '') {
                        hapusSemuaFotoWarga($folderUpload, $userId, $fileBaruDiunggah);
                    } elseif ($hapusFoto) {
                        hapusSemuaFotoWarga($folderUpload, $userId, null);
                    }

                    $_SESSION['username'] = $akunUsername;
                    $_SESSION['email'] = $akunEmail;
                    $dataAkun['username'] = $akunUsername;
                    $dataAkun['email'] = $akunEmail;
                    $fotoProfilUrl = getFotoWargaPath($folderUpload, $userId);

                    if ($fileBaruDiunggah === '' && $hapusFoto) {
                        $pesanSukses = 'Informasi akun dan foto profil berhasil dihapus.';
                    } else {
                        $pesanSukses = 'Informasi akun berhasil diperbarui.';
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
    <title>Pengaturan Akun</title>
    <link rel="stylesheet" href="../assets/css/dashboard.css?v=17">
</head>
<body class="dash-body">
    <div class="dash-wrapper">
        <?php require_once __DIR__ . '/partials/navbar.php'; ?>

        <main class="dash-container">
            <div class="dash-page-heading">
                <span class="dash-kicker">Layanan Mandiri Warga</span>
                <h1 class="dash-title">Pengaturan Akun</h1>
                <p class="dash-subtitle">
                    Kelola username, email, password, dan foto profil akun Anda
                </p>
            </div>

            <?php if ($pesanError !== ''): ?>
                <div class="dash-alert-error"><?= htmlspecialchars($pesanError) ?></div>
            <?php endif; ?>

            <?php if ($pesanSukses !== ''): ?>
                <div class="dash-alert-success"><?= htmlspecialchars($pesanSukses) ?></div>
            <?php endif; ?>

            <section class="dash-card">
                <div class="dash-card-header-row">
                    <div>
                        <h2 class="dash-section-title">Kelola Akun</h2>
                        <p class="dash-card-caption">Perbarui username, email, password, atau foto profil</p>
                    </div>
                    <?php if ($fotoProfilUrl !== ''): ?>
                        <img src="<?= htmlspecialchars($fotoProfilUrl) ?>" alt="Foto Profil" class="dash-avatar-preview">
                    <?php endif; ?>
                </div>

                <form method="POST" action="" enctype="multipart/form-data">
                    <input type="hidden" name="aksi_akun" value="update_akun">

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
                        <small class="dash-help-text">
                            4–30 karakter tanpa spasi (bisa satu kata atau dua kata digabung), boleh ditambah angka, titik (.), underscore (_), atau strip (-).
                        </small>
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
                            placeholder="Kosongkan jika tidak ingin mengganti password"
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

                    <div class="dash-form-actions">
                        <button type="submit" class="dash-btn-primary">Simpan</button>
                        <a href="dashboard.php" class="dash-btn-cancel">Back</a>
                    </div>
                </form>
            </section>
        </main>
    </div>
</body>
</html>