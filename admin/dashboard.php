<?php
require_once __DIR__ . '/../auth_check.php';
require_role(['admin'], '../login.php', '../warga/dashboard.php');
require_once __DIR__ . '/../config/database.php';

$totalRw = (int) $pdo->query('SELECT COUNT(*) FROM rw')->fetchColumn();
$totalRt = (int) $pdo->query('SELECT COUNT(*) FROM rt')->fetchColumn();
$totalWarga = (int) $pdo->query('SELECT COUNT(*) FROM warga')->fetchColumn();
$totalUsers = (int) $pdo->query('SELECT COUNT(*) FROM users')->fetchColumn();
$userNonaktif = (int) $pdo->query("SELECT COUNT(*) FROM users WHERE status_aktif = 'nonaktif'")->fetchColumn();
$menungguVerifikasi = (int) $pdo->query("SELECT COUNT(*) FROM pembayaran_iuran WHERE status_verifikasi = 'menunggu'")->fetchColumn();

$rawUserId = $_SESSION['user_id'] ?? ($_SESSION['id_user'] ?? '');
$adminId = is_scalar($rawUserId) && ctype_digit((string) $rawUserId)
    ? (int) $rawUserId
    : 0;

$fotoProfilAdminUrl = '';
if ($adminId > 0) {
    $patternFotoAdmin = glob(__DIR__ . '/../uploads/profil/admin_' . $adminId . '_*.*');
    if (!empty($patternFotoAdmin)) {
        usort($patternFotoAdmin, static fn($a, $b) => filemtime($b) <=> filemtime($a));
        $fotoProfilAdminUrl = '../uploads/profil/' . basename($patternFotoAdmin[0]);
    }
}

$adminUsername = $_SESSION['username'] ?? 'Admin';
if (isset($_SESSION['id_user']) && ctype_digit((string) $_SESSION['id_user'])) {
    $stmtAdmin = $pdo->prepare('SELECT username FROM users WHERE id_user = :id_user LIMIT 1');
    $stmtAdmin->execute(['id_user' => (int) $_SESSION['id_user']]);
    $rowAdmin = $stmtAdmin->fetch();
    if ($rowAdmin && !empty($rowAdmin['username'])) {
        $adminUsername = $rowAdmin['username'];
        $_SESSION['username'] = $rowAdmin['username'];
    }
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Dashboard Admin</title>
    <link rel="stylesheet" href="../assets/css/dashboard.css?v=19">
</head>
<body class="dash-body">
    <div class="dash-wrapper">
        <?php require_once __DIR__ . '/partials/navbar.php'; ?>

        <main class="dash-container">
            <div class="dash-page-heading">
                <span class="dash-kicker">Panel Administrasi</span>
                <h1 class="dash-title">Dashboard</h1>
                <div style="display:flex; align-items:center; justify-content:center; gap:10px; margin-top:4px;">
                    <?php if ($fotoProfilAdminUrl !== ''): ?>
                        <img src="<?= htmlspecialchars($fotoProfilAdminUrl) ?>" alt="Foto Profil Admin" class="dash-avatar-preview">
                    <?php endif; ?>
                    <p class="dash-subtitle" style="margin:0;">
                        Halo, <strong><?= htmlspecialchars($adminUsername) ?></strong>
                    </p>
                </div>
                <p class="dash-subtitle dash-mt-12">
                    Kendali utama data wilayah, kependudukan, akun, dan keuangan SIKAWAN.
                </p>
            </div>

            <section class="dash-stats">
                <div class="dash-stat-card">
                    <span class="dash-stat-label">Total RW</span>
                    <strong class="dash-stat-value"><?= $totalRw ?></strong>
                    <span class="dash-stat-hint">Wilayah terdaftar</span>
                </div>
                <div class="dash-stat-card">
                    <span class="dash-stat-label">Total RT</span>
                    <strong class="dash-stat-value"><?= $totalRt ?></strong>
                    <span class="dash-stat-hint">Unit lingkungan</span>
                </div>
                <div class="dash-stat-card">
                    <span class="dash-stat-label">Total Warga</span>
                    <strong class="dash-stat-value"><?= $totalWarga ?></strong>
                    <span class="dash-stat-hint">Data kependudukan</span>
                </div>
                <div class="dash-stat-card">
                    <span class="dash-stat-label">Total Akun (Nonaktif)</span>
                    <strong class="dash-stat-value"><?= $totalUsers ?> <span class="dash-stat-sub">(<?= $userNonaktif ?>)</span></strong>
                    <span class="dash-stat-hint">Menunggu / nonaktif</span>
                </div>
            </section>

            <section class="dash-card">
                <div class="dash-card-top">
                    <div>
                        <h2 class="dash-section-title">Master Data</h2>
                        <p class="dash-card-caption">Kelola data inti &amp; referensi utama SIKAWAN</p>
                    </div>
                    <span class="dash-card-tag">5 Modul</span>
                </div>

                <div class="dash-quick-grid">
                    <a href="rw.php" class="dash-quick-card">
                        <div class="dash-quick-head">
                            <span class="dash-quick-title">Data RW</span>
                            <span class="dash-quick-arrow" aria-hidden="true">→</span>
                        </div>
                        <span class="dash-quick-desc">Kelola wilayah &amp; nomor RW</span>
                    </a>
                    <a href="rt.php" class="dash-quick-card">
                        <div class="dash-quick-head">
                            <span class="dash-quick-title">Data RT</span>
                            <span class="dash-quick-arrow" aria-hidden="true">→</span>
                        </div>
                        <span class="dash-quick-desc">Kelola unit RT tiap RW</span>
                    </a>
                    <a href="kategori_kas.php" class="dash-quick-card">
                        <div class="dash-quick-head">
                            <span class="dash-quick-title">Kategori Kas</span>
                            <span class="dash-quick-arrow" aria-hidden="true">→</span>
                        </div>
                        <span class="dash-quick-desc">Atur jenis, cakupan &amp; nominal kas</span>
                    </a>
                    <a href="users.php" class="dash-quick-card">
                        <div class="dash-quick-head">
                            <span class="dash-quick-title">Kelola Users</span>
                            <span class="dash-quick-arrow" aria-hidden="true">→</span>
                        </div>
                        <span class="dash-quick-desc">Aktivasi &amp; peran akun</span>
                    </a>
                    <a href="warga.php" class="dash-quick-card">
                        <div class="dash-quick-head">
                            <span class="dash-quick-title">Data Warga</span>
                            <span class="dash-quick-arrow" aria-hidden="true">→</span>
                        </div>
                        <span class="dash-quick-desc">Rekap data kependudukan</span>
                    </a>
                </div>
            </section>

            <section class="dash-card">
                <div class="dash-card-top">
                    <div>
                        <h2 class="dash-section-title">Keuangan RT / RW</h2>
                        <p class="dash-card-caption">Tagihan iuran, verifikasi pembayaran, kas &amp; laporan</p>
                    </div>
                    <span class="dash-card-tag">2 Modul</span>
                </div>

                <div class="dash-quick-grid">
                    <a href="tagihan_iuran.php" class="dash-quick-card">
                        <div class="dash-quick-head">
                            <span class="dash-quick-title">Tagihan Iuran</span>
                            <span class="dash-quick-arrow" aria-hidden="true">→</span>
                        </div>
                        <span class="dash-quick-desc">Generate tagihan massal &amp; pantau status iuran</span>
                    </a>
                    <a href="verifikasi_pembayaran.php" class="dash-quick-card">
                        <div class="dash-quick-head">
                            <span class="dash-quick-title">Verifikasi Pembayaran</span>
                            <span class="dash-quick-arrow" aria-hidden="true">→</span>
                        </div>
                        <span class="dash-quick-desc">
                            Cek bukti &amp; validasi bayar warga
                            <?php if ($menungguVerifikasi > 0): ?>
                                (<?= $menungguVerifikasi ?> menunggu)
                            <?php endif; ?>
                        </span>
                    </a>
                </div>
            </section>
        </main>
    </div>
</body>
</html>