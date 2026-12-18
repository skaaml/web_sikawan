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

$pesanError = '';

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
    $pesanError = 'Gagal memuat data kependudukan: ' . $e->getMessage();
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

$nikTampil = '-';
$noKkTampil = '-';

if ($profilWarga) {
    $nikRaw = (string) $profilWarga['nik'];
    $noKkRaw = (string) $profilWarga['no_kk'];

    if ($tampilkanSensitif) {
        $nikTampil = $nikRaw;
        $noKkTampil = $noKkRaw;
    } else {
        $nikTampil = strlen($nikRaw) === 16
            ? substr($nikRaw, 0, 4) . '••••••••' . substr($nikRaw, -4)
            : '••••••••••••';
        $noKkTampil = strlen($noKkRaw) === 16
            ? substr($noKkRaw, 0, 4) . '••••••••' . substr($noKkRaw, -4)
            : '••••••••••••';
    }
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Data Kependudukan</title>
    <link rel="stylesheet" href="../assets/css/dashboard.css?v=16">
</head>
<body class="dash-body">
    <div class="dash-wrapper">
        <?php require_once __DIR__ . '/partials/navbar.php'; ?>

        <main class="dash-container">
            <div class="dash-page-heading">
                <span class="dash-kicker">Informasi Warga</span>
                <h1 class="dash-title">Data Kependudukan</h1>
                <p class="dash-subtitle">
                    Informasi kependudukan Anda dikelola oleh Admin
                </p>
            </div>

            <?php if ($pesanError !== ''): ?>
                <div class="dash-alert-error"><?= htmlspecialchars($pesanError) ?></div>
            <?php endif; ?>

            <section class="dash-card">
                <div class="dash-card-top">
                    <div>
                        <h2 class="dash-section-title">Detail Data Kependudukan</h2>
                        <p class="dash-card-caption">Perubahan data hanya dapat dilakukan oleh Admin</p>
                    </div>
                    <span class="dash-card-tag"><?= $profilWarga ? 'Terdaftar' : 'Belum Terdaftar' ?></span>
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
                            <span class="dash-info-label">NIK</span>
                            <span class="dash-info-value"><?= htmlspecialchars($nikTampil) ?></span>
                        </div>
                        <div class="dash-info-item">
                            <span class="dash-info-label">No KK</span>
                            <span class="dash-info-value"><?= htmlspecialchars($noKkTampil) ?></span>
                        </div>
                        <div class="dash-info-item">
                            <span class="dash-info-label">No HP</span>
                            <span class="dash-info-value"><?= htmlspecialchars($profilWarga['no_hp'] ?: '-') ?></span>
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
                            <span class="dash-info-label">Alamat Rumah</span>
                            <span class="dash-info-value"><?= htmlspecialchars($profilWarga['alamat_rumah']) ?></span>
                        </div>
                        <div class="dash-info-item">
                            <span class="dash-info-label">Desa / Kelurahan</span>
                            <span class="dash-info-value"><?= htmlspecialchars($profilWarga['desa'] ?: '-') ?></span>
                        </div>
                        <div class="dash-info-item">
                            <span class="dash-info-label">Kecamatan</span>
                            <span class="dash-info-value"><?= htmlspecialchars($profilWarga['kecamatan'] ?: '-') ?></span>
                        </div>
                        <div class="dash-info-item">
                            <span class="dash-info-label">Provinsi</span>
                            <span class="dash-info-value"><?= htmlspecialchars($profilWarga['provinsi'] ?: '-') ?></span>
                        </div>
                        <div class="dash-info-item">
                            <span class="dash-info-label">Kode Pos</span>
                            <span class="dash-info-value"><?= htmlspecialchars($profilWarga['kode_pos'] ?: '-') ?></span>
                        </div>
                    </div>

                    <div class="dash-menu-note" style="display:flex; justify-content:space-between; align-items:center; gap:10px; flex-wrap:wrap;">
                        <span class="dash-help-text" style="margin-top:0;">
                            Jika ada kesalahan data, hubungi Admin melalui fitur chat.
                        </span>
                        <?php if ($tampilkanSensitif): ?>
                            <a href="data.php" class="dash-help-text" style="margin-top:0; font-weight:700; color:#8c5e20; text-decoration:none;">
                                Sembunyikan NIK &amp; No KK
                            </a>
                        <?php else: ?>
                            <a href="data.php?lihat=penuh" class="dash-help-text" style="margin-top:0; font-weight:700; color:#8c5e20; text-decoration:none;">
                                Tampilkan NIK &amp; No KK
                            </a>
                        <?php endif; ?>
                    </div>
                <?php else: ?>
                    <div class="dash-alert-warning">
                        Data kependudukan Anda belum terdaftar. Silakan hubungi Admin melalui fitur chat untuk pendataan.
                    </div>
                <?php endif; ?>

                <div class="dash-form-actions dash-mt-12">
                    <a href="dashboard.php" class="dash-btn-cancel">Kembali ke Dashboard</a>
                </div>
            </section>
        </main>
    </div>
</body>
</html>