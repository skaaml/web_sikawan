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

$ringkasanTagihan = [
    'jumlah_aktif' => 0,
    'total_nominal_aktif' => 0,
    'jumlah_lunas' => 0,
];
$tagihanAktif = [];

if ($profilWarga) {
    $idWarga = (int) $profilWarga['id_warga'];
    try {
        $stmtRingkasan = $pdo->prepare("
            SELECT
                SUM(CASE WHEN status_tagihan IN ('belum_bayar', 'menunggak') THEN 1 ELSE 0 END) AS jumlah_aktif,
                COALESCE(SUM(CASE WHEN status_tagihan IN ('belum_bayar', 'menunggak') THEN nominal_tagihan ELSE 0 END), 0) AS total_nominal_aktif,
                SUM(CASE WHEN status_tagihan = 'lunas' THEN 1 ELSE 0 END) AS jumlah_lunas
            FROM tagihan_iuran
            WHERE id_warga = :id_warga
        ");
        $stmtRingkasan->execute(['id_warga' => $idWarga]);
        $rowRingkasan = $stmtRingkasan->fetch();
        if ($rowRingkasan) {
            $ringkasanTagihan = [
                'jumlah_aktif' => (int) ($rowRingkasan['jumlah_aktif'] ?? 0),
                'total_nominal_aktif' => (float) ($rowRingkasan['total_nominal_aktif'] ?? 0),
                'jumlah_lunas' => (int) ($rowRingkasan['jumlah_lunas'] ?? 0),
            ];
        }

        $stmtTagihan = $pdo->prepare("
            SELECT
                t.id_tagihan,
                t.periode_bulan,
                t.periode_tahun,
                t.nominal_tagihan,
                t.tanggal_jatuh_tempo,
                t.status_tagihan,
                k.nama_kategori,
                EXISTS (
                    SELECT 1
                    FROM pembayaran_iuran p
                    WHERE p.id_tagihan = t.id_tagihan
                      AND p.status_verifikasi = 'menunggu'
                ) AS ada_menunggu_verifikasi
            FROM tagihan_iuran t
            INNER JOIN kategori_kas k ON t.id_kategori = k.id_kategori
            WHERE t.id_warga = :id_warga
              AND t.status_tagihan IN ('belum_bayar', 'menunggak')
            ORDER BY t.tanggal_jatuh_tempo ASC, t.periode_tahun DESC, t.periode_bulan DESC
            LIMIT 5
        ");
        $stmtTagihan->execute(['id_warga' => $idWarga]);
        $tagihanAktif = $stmtTagihan->fetchAll();
    } catch (PDOException $e) {
        $pesanError = $pesanError !== ''
            ? $pesanError
            : 'Gagal memuat ringkasan tagihan iuran: ' . $e->getMessage();
    }
}

$jatuhTempoTerdekat = !empty($tagihanAktif)
    ? (string) $tagihanAktif[0]['tanggal_jatuh_tempo']
    : '-';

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
    <link rel="stylesheet" href="../assets/css/dashboard.css?v=19">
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
                    Pantau tagihan iuran, data kependudukan &amp; kelola keamanan akun Anda dengan mudah di SIKAWAN.
                </p>
            </div>

            <?php if ($pesanSukses !== ''): ?>
                <div class="dash-alert-success"><?= htmlspecialchars($pesanSukses) ?></div>
            <?php endif; ?>

            <?php if ($pesanError !== ''): ?>
                <div class="dash-alert-error"><?= htmlspecialchars($pesanError) ?></div>
            <?php endif; ?>

            <section class="dash-card warga-bill-panel">
                <div class="dash-card-top" style="margin-bottom:14px;">
                    <div>
                        <h2 class="dash-section-title">Tagihan Iuran</h2>
                        <p class="dash-card-caption">Daftar tagihan bulanan &amp; akses cepat pembayaran</p>
                    </div>
                    <div class="warga-bill-header-actions">
                        <span class="dash-card-tag"><?= $ringkasanTagihan['jumlah_aktif'] ?> Aktif</span>
                        <?php if ($profilWarga && $ringkasanTagihan['jumlah_aktif'] > 0): ?>
                        <?php endif; ?>
                    </div>
                </div>

                <?php if (!$profilWarga): ?>
                    <p class="dash-muted" style="margin:0;">Tagihan akan tampil setelah data kependudukan Anda terdaftar oleh Admin.</p>
                <?php elseif (empty($tagihanAktif)): ?>
                    <div class="warga-bill-empty">
                        <span class="dash-muted" style="margin:0;">
                            Tidak ada tagihan aktif saat ini. Semua kewajiban bulanan aman
                            (<strong><?= $ringkasanTagihan['jumlah_lunas'] ?> Tagihan lunas</strong>).
                        </span>
                        <a href="bayar_iuran.php" class="warga-ghost-btn">Lihat Riwayat</a>
                    </div>
                <?php else: ?>
                    <div class="warga-bill-list">
                        <?php foreach ($tagihanAktif as $t): ?>
                            <?php
                            $statusRaw = (string) $t['status_tagihan'];
                            $statusAman = in_array($statusRaw, ['belum_bayar', 'menunggak', 'lunas'], true) ? $statusRaw : 'belum_bayar';
                            $menungguVerif = !empty($t['ada_menunggu_verifikasi']);

                            if ($menungguVerif) {
                                $labelStatus = 'Menunggu Verifikasi';
                                $chipClass = 'warga-chip-belum_bayar';
                            } else {
                                $labelStatus = $statusAman === 'belum_bayar'
                                    ? 'Belum Bayar'
                                    : ($statusAman === 'menunggak' ? 'Menunggak' : 'Lunas');
                                $chipClass = 'warga-chip-' . $statusAman;
                            }
                            ?>
                            <div class="warga-bill-row">
                                <div class="warga-bill-main">
                                    <div class="warga-bill-title-line">
                                        <strong class="warga-bill-name"><?= htmlspecialchars($t['nama_kategori']) ?></strong>
                                        <span class="warga-chip <?= htmlspecialchars($chipClass) ?>"><?= htmlspecialchars($labelStatus) ?></span>
                                    </div>
                                    <div class="warga-bill-meta">
                                        Periode <?= sprintf('%02d/%d', (int) $t['periode_bulan'], (int) $t['periode_tahun']) ?>
                                        &bull; Jatuh tempo <?= htmlspecialchars($t['tanggal_jatuh_tempo']) ?>
                                    </div>
                                </div>

                                <div class="warga-bill-side">
                                    <span class="warga-bill-amount">Rp <?= number_format((float) $t['nominal_tagihan'], 0, ',', '.') ?></span>
                                    <?php if ($menungguVerif): ?>
                                        <a href="bayar_iuran.php" class="warga-ghost-btn">Cek Status</a>
                                    <?php else: ?>
                                        <a href="bayar_iuran.php?id_tagihan=<?= (int) $t['id_tagihan'] ?>" class="warga-pay-btn">Bayar</a>
                                    <?php endif; ?>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </section>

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
                        <p class="dash-card-caption">Bayar iuran, lihat data kependudukan, pengaturan akun, dan kontak admin</p>
                    </div>
                    <span class="dash-card-tag">4 Menu</span>
                </div>

                <div class="dash-quick-grid">
                    <a href="bayar_iuran.php" class="dash-quick-card">
                        <div class="dash-quick-head">
                            <span class="dash-quick-title">Bayar Iuran</span>
                            <span class="dash-quick-arrow" aria-hidden="true">→</span>
                        </div>
                        <span class="dash-quick-desc">
                            Cek tagihan aktif, kirim bukti bayar &amp; riwayat iuran
                        </span>
                    </a>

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