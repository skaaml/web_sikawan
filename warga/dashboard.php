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

if (isset($_GET['status']) && $_GET['status'] === 'akun_updated') {
    $pesanSukses = 'Informasi akun Anda berhasil diperbarui.';
}

try {
    $stmtProfil = $pdo->prepare('
        SELECT w.*, rt.nomor_rt, rw.nomor_rw, rw.nama_wilayah
        FROM warga w
        INNER JOIN rt ON w.id_rt = rt.id_rt
        INNER JOIN rw ON rt.id_rw = rw.id_rw
        WHERE w.id_user = :id_user
        LIMIT 1
    ');
    $stmtProfil->execute(['id_user' => $userId]);
    $profilWarga = $stmtProfil->fetch();
} catch (PDOException $e) {
    $profilWarga = false;
    $pesanError = 'Gagal memuat informasi data kependudukan: ' . $e->getMessage();
}

$fotoProfilUrl = '';
$patternFoto = glob(__DIR__ . '/../uploads/profil/user_' . $userId . '_*.*');
if (!empty($patternFoto)) {
    usort($patternFoto, static fn($a, $b) => filemtime($b) <=> filemtime($a));
    if (is_file($patternFoto[0])) {
        $fotoProfilUrl = '../uploads/profil/' . basename($patternFoto[0]);
    }
}

$labelKeluarga = [
    'kepala_keluarga' => 'Kepala Keluarga',
    'istri' => 'Istri',
    'anak' => 'Anak',
    'lainnya' => 'Lainnya',
];

$labelHunian = [
    'tetap' => 'Tetap',
    'kontrak' => 'Kontrak',
];

$tampilkanSensitif = isset($_GET['lihat']) && $_GET['lihat'] === 'penuh';

$nikMask = '-';
$noKkMask = '-';

if ($profilWarga) {
    $nikRaw = (string) $profilWarga['nik'];
    $noKkRaw = (string) $profilWarga['no_kk'];

    if ($tampilkanSensitif) {
        $nikMask = $nikRaw;
        $noKkMask = $noKkRaw;
    } else {
        $nikMask = strlen($nikRaw) === 16
            ? substr($nikRaw, 0, 4) . '••••••••' . substr($nikRaw, -4)
            : '••••••••••••';
        $noKkMask = strlen($noKkRaw) === 16
            ? substr($noKkRaw, 0, 4) . '••••••••' . substr($noKkRaw, -4)
            : '••••••••••••';
    }
}

$waAdmin = '6282117700361';
$namaWargaWa = $profilWarga['nama_lengkap'] ?? ($_SESSION['username'] ?? 'Warga');
$teksWa = rawurlencode("Halo Admin SIKAWAN, saya {$namaWargaWa} ingin konfirmasi data kependudukan.");
$urlWaAdmin = "https://wa.me/{$waAdmin}?text={$teksWa}";
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Dashboard Warga</title>
    <link rel="stylesheet" href="../assets/css/dashboard.css?v=16">
</head>
<body class="dash-body">
    <div class="dash-wrapper">
        <?php require_once __DIR__ . '/partials/navbar.php'; ?>

        <main class="dash-container">
            <div class="dash-page-heading">
                <span class="dash-kicker">Informasi Warga</span>
                <h1 class="dash-title">Dashboard</h1>
                <div style="display:flex; align-items:center; justify-content:center; gap:10px; margin-top:4px;">
                    <?php if ($fotoProfilUrl !== ''): ?>
                        <img src="<?= htmlspecialchars($fotoProfilUrl) ?>" alt="Foto Profil" class="dash-avatar-preview">
                    <?php endif; ?>
                    <p class="dash-subtitle" style="margin:0;">
                        Halo, <strong><?= htmlspecialchars($_SESSION['username'] ?? 'Warga') ?></strong>
                    </p>
                </div>
                <p class="dash-subtitle dash-mt-12">
                    Pantau data kependudukan &amp; kelola keamanan akun Anda dengan mudah di SIKAWAN.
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
                        <h2 class="dash-section-title">Ringkasan Kependudukan</h2>
                        <p class="dash-card-caption">Identitas &amp; status kelengkapan data Anda</p>
                    </div>
                    <span class="dash-card-tag"><?= $profilWarga ? 'Data Terdaftar' : 'Belum Terdaftar' ?></span>
                </div>

                <?php if ($profilWarga): ?>
                    <div class="dash-info-grid">
                        <div class="dash-info-item">
                            <span class="dash-info-label">Nama Lengkap</span>
                            <span class="dash-info-value"><?= htmlspecialchars($profilWarga['nama_lengkap']) ?></span>
                        </div>
                        <div class="dash-info-item">
                            <span class="dash-info-label">Wilayah</span>
                            <span class="dash-info-value">
                                RT <?= htmlspecialchars($profilWarga['nomor_rt']) ?> / RW <?= htmlspecialchars($profilWarga['nomor_rw']) ?>
                                <?php if (!empty($profilWarga['nama_wilayah'])): ?>
                                    (<?= htmlspecialchars($profilWarga['nama_wilayah']) ?>)
                                <?php endif; ?>
                            </span>
                        </div>
                        <div class="dash-info-item">
                            <span class="dash-info-label">Status Keluarga</span>
                            <span class="dash-info-value">
                                <?= htmlspecialchars($labelKeluarga[$profilWarga['status_keluarga']] ?? $profilWarga['status_keluarga']) ?>
                            </span>
                        </div>
                        <div class="dash-info-item">
                            <span class="dash-info-label">Status Hunian</span>
                            <span class="dash-info-value">
                                <?= htmlspecialchars($labelHunian[$profilWarga['status_hunian']] ?? $profilWarga['status_hunian']) ?>
                            </span>
                        </div>
                        <div class="dash-info-item">
                            <span class="dash-info-label">NIK</span>
                            <span class="dash-info-value"><?= htmlspecialchars($nikMask) ?></span>
                        </div>
                        <div class="dash-info-item">
                            <span class="dash-info-label">No KK</span>
                            <span class="dash-info-value"><?= htmlspecialchars($noKkMask) ?></span>
                        </div>
                    </div>

                    <div class="dash-menu-note" style="display:flex; justify-content:space-between; align-items:center; gap:10px; flex-wrap:wrap;">
                        <span class="dash-help-text" style="margin-top:0;">Nomor identitas disamarkan secara bawaan demi menjaga privasi Anda.</span>
                        <?php if ($tampilkanSensitif): ?>
                            <a href="dashboard.php" class="dash-help-text" style="margin-top:0; font-weight:700; color:#8c5e20; text-decoration:none;">
                                Sembunyikan NIK &amp; No KK
                            </a>
                        <?php else: ?>
                            <a href="dashboard.php?lihat=penuh" class="dash-help-text" style="margin-top:0; font-weight:700; color:#8c5e20; text-decoration:none;">
                                Tampilkan NIK &amp; No KK
                            </a>
                        <?php endif; ?>
                    </div>
                <?php else: ?>
                    <div class="dash-alert-warning">
                        Data kependudukan Anda belum terdaftar. Silakan hubungi Admin melalui menu Kontak Admin untuk pendataan.
                    </div>
                <?php endif; ?>
            </section>

            <section class="dash-card">
                <div class="dash-card-top">
                    <div>
                        <h2 class="dash-section-title">Akses Cepat</h2>
                        <p class="dash-card-caption">Lihat data kependudukan, pengaturan akun, dan kontak admin</p>
                    </div>
                    <span class="dash-card-tag">3 Menu</span>
                </div>

                <div class="dash-quick-grid">
                    <a href="data.php" class="dash-quick-card">
                        <div class="dash-quick-head">
                            <span class="dash-quick-title">Data Kependudukan</span>
                            <span class="dash-quick-arrow" aria-hidden="true">→</span>
                        </div>
                        <span class="dash-quick-desc">
                            Lihat informasi lengkap data kependudukan Anda
                        </span>
                    </a>

                    <a href="akun.php" class="dash-quick-card">
                        <div class="dash-quick-head">
                            <span class="dash-quick-title">Pengaturan Akun</span>
                            <span class="dash-quick-arrow" aria-hidden="true">→</span>
                        </div>
                        <span class="dash-quick-desc">Perbarui username, email, password, serta foto profil</span>
                    </a>

                    <a href="<?= htmlspecialchars($urlWaAdmin) ?>" target="_blank" rel="noopener noreferrer" class="dash-quick-card">
                        <div class="dash-quick-head">
                            <span class="dash-quick-title">Kontak Admin</span>
                            <span class="dash-quick-arrow" aria-hidden="true">↗</span>
                        </div>
                        <span class="dash-quick-desc">
                            Hubungi Admin via WhatsApp untuk koreksi data atau bantuan
                        </span>
                    </a>
                </div>
            </section>

            <section class="dash-card dash-card-soft">
                <div class="dash-card-top" style="margin-bottom:8px;">
                    <div>
                        <h2 class="dash-section-title">Informasi &amp; Privasi</h2>
                        <p class="dash-card-caption">Keamanan data kependudukan SIKAWAN</p>
                    </div>
                    <span class="dash-card-tag">Info</span>
                </div>
                <p class="dash-muted">
                    Data kependudukan hanya dapat diubah oleh Admin. Jika terdapat kesalahan atau perubahan data, silakan hubungi Admin melalui menu Kontak Admin agar dapat diperbarui. NIK dan No KK disembunyikan secara otomatis di dashboard dan hanya ditampilkan saat Anda memilih opsi tampilkan.
                </p>
            </section>
        </main>
    </div>
</body>
</html>