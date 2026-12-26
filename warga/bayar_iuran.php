<?php
require_once __DIR__ . '/../auth_check.php';
require_role(['warga'], '../login.php', '../admin/dashboard.php');
require_once __DIR__ . '/../config/database.php';

$rekeningConfigPath = __DIR__ . '/../config/rekening_kas.php';
if (is_file($rekeningConfigPath)) {
    require_once $rekeningConfigPath;
}

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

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

if (isset($_GET['status']) && $_GET['status'] === 'terkirim') {
    $pesanSukses = 'Bukti pembayaran berhasil dikirim dan menunggu verifikasi Admin.';
}

$stmtProfil = $pdo->prepare('
    SELECT
        w.id_warga,
        w.id_rt,
        w.nama_lengkap,
        w.nik,
        rt.id_rw,
        rt.nomor_rt,
        rt.bendahara_rt,
        rw.nomor_rw,
        rw.nama_wilayah
    FROM warga w
    INNER JOIN rt ON w.id_rt = rt.id_rt
    INNER JOIN rw ON rt.id_rw = rw.id_rw
    WHERE w.id_user = :id_user
    LIMIT 1
');
$stmtProfil->execute(['id_user' => $userId]);
$profilWarga = $stmtProfil->fetch();

if (function_exists('ambil_rekening_kas')) {
    $infoTujuanBayar = $profilWarga ? ambil_rekening_kas($profilWarga) : ambil_rekening_kas([]);
} else {
    $infoTujuanBayar = [
        'bank' => 'BCA',
        'nomor' => '1234-5678-90',
        'atas_nama' => !empty($profilWarga['bendahara_rt']) ? (string) $profilWarga['bendahara_rt'] : 'Bendahara',
    ];
}

$tagihanAktif = [];
$riwayatPembayaran = [];
$selectedIdTagihan = (isset($_GET['id_tagihan']) && ctype_digit((string) $_GET['id_tagihan']))
    ? (int) $_GET['id_tagihan']
    : 0;

if ($profilWarga) {
    $idWarga = (int) $profilWarga['id_warga'];

    // Otomatis ubah tagihan lewat jatuh tempo menjadi menunggak
    $stmtAutoTunggak = $pdo->prepare("
        UPDATE tagihan_iuran
        SET status_tagihan = 'menunggak'
        WHERE id_warga = :id_w_arga
          AND status_tagihan = 'belum_bayar'
          AND tanggal_jatuh_tempo IS NOT NULL
          AND tanggal_jatuh_tempo <> '0000-00-00'
          AND tanggal_jatuh_tempo < CURDATE()
    ");
    $stmtAutoTunggak->execute(['id_w_arga' => $idWarga]);

    $stmtTagihan = $pdo->prepare("
        SELECT
            t.id_tagihan,
            t.periode_bulan,
            t.periode_tahun,
            t.nominal_tagihan,
            t.tanggal_jatuh_tempo,
            t.status_tagihan,
            k.nama_kategori
        FROM tagihan_iuran t
        INNER JOIN kategori_kas k ON t.id_kategori = k.id_kategori
        WHERE t.id_warga = :id_warga
          AND t.status_tagihan IN ('belum_bayar', 'menunggak')
        ORDER BY t.tanggal_jatuh_tempo ASC, t.periode_tahun DESC, t.periode_bulan DESC
    ");
    $stmtTagihan->execute(['id_warga' => $idWarga]);
    $tagihanAktif = $stmtTagihan->fetchAll();

    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $token = $_POST['csrf_token'] ?? '';
        if (!hash_equals($_SESSION['csrf_token'], $token)) {
            $pesanError = 'Token keamanan tidak valid. Silakan muat ulang halaman.';
        } else {
            $idTagihanPost = (isset($_POST['id_tagihan']) && ctype_digit((string) $_POST['id_tagihan']))
                ? (int) $_POST['id_tagihan']
                : 0;
            $metodeBayar = trim($_POST['metode_bayar'] ?? 'transfer');
            $jumlahBayar = (float) ($_POST['jumlah_bayar'] ?? 0);

            // Sesuai enum DB: ('tunai','transfer','e_wallet')
            $allowedMetode = ['transfer', 'e_wallet', 'tunai'];
            $tagihanDipilih = null;
            foreach ($tagihanAktif as $t) {
                if ((int) $t['id_tagihan'] === $idTagihanPost) {
                    $tagihanDipilih = $t;
                    break;
                }
            }

            if (!$tagihanDipilih) {
                $pesanError = 'Pilih tagihan aktif yang valid.';
            } elseif (!in_array($metodeBayar, $allowedMetode, true)) {
                $pesanError = 'Metode pembayaran tidak valid.';
            } elseif ($jumlahBayar <= 0) {
                $pesanError = 'Jumlah bayar harus lebih dari 0.';
            } else {
                $isTunai = ($metodeBayar === 'tunai');
                $errCode = $_FILES['bukti_bayar']['error'] ?? UPLOAD_ERR_NO_FILE;
                $adaFile = !empty($_FILES['bukti_bayar']['name']) && $errCode !== UPLOAD_ERR_NO_FILE;

                $dbPath = null;
                $targetPath = null;
                $uploadValid = true;

                if (!$adaFile) {
                    if (!$isTunai) {
                        $pesanError = 'Silakan unggah file bukti pembayaran.';
                        $uploadValid = false;
                    }
                } elseif ($errCode !== UPLOAD_ERR_OK) {
                    $pesanError = 'Gagal mengunggah file bukti pembayaran.';
                    $uploadValid = false;
                } else {
                    $file = $_FILES['bukti_bayar'];
                    $maxBytes = 2 * 1024 * 1024;
                    if ($file['size'] > $maxBytes) {
                        $pesanError = 'Ukuran bukti pembayaran maksimal 2 MB.';
                        $uploadValid = false;
                    } else {
                        $finfo = new finfo(FILEINFO_MIME_TYPE);
                        $mime = $finfo->file($file['tmp_name']);
                        $allowedMime = [
                            'image/jpeg' => 'jpg',
                            'image/png' => 'png',
                            'image/webp' => 'webp',
                        ];

                        if (!isset($allowedMime[$mime])) {
                            $pesanError = 'Format bukti harus JPG, PNG, atau WEBP.';
                            $uploadValid = false;
                        } else {
                            $uploadDir = __DIR__ . '/../uploads/bukti_bayar';
                            if (!is_dir($uploadDir)) {
                                mkdir($uploadDir, 0775, true);
                            }

                            $ext = $allowedMime[$mime];
                            $namaFile = 'bukti_warga_' . $idWarga . '_t' . $idTagihanPost . '_' . time() . '.' . $ext;
                            $targetPath = $uploadDir . '/' . $namaFile;
                            $dbPath = 'uploads/bukti_bayar/' . $namaFile;

                            if (!move_uploaded_file($file['tmp_name'], $targetPath)) {
                                $pesanError = 'Gagal menyimpan file bukti pembayaran.';
                                $uploadValid = false;
                            }
                        }
                    }
                }

                if ($uploadValid) {
                    try {
                        $stmtInsert = $pdo->prepare("
                            INSERT INTO pembayaran_iuran
                                (id_tagihan, id_tunggakan, tanggal_bayar, jumlah_bayar, metode_bayar, bukti_bayar, status_verifikasi, diverifikasi_oleh)
                            VALUES
                                (:id_tagihan, NULL, NOW(), :jumlah_bayar, :metode_bayar, :bukti_bayar, 'menunggu', NULL)
                        ");
                        $stmtInsert->execute([
                            'id_tagihan' => $idTagihanPost,
                            'jumlah_bayar' => $jumlahBayar,
                            'metode_bayar' => $metodeBayar,
                            'bukti_bayar' => $dbPath,
                        ]);

                        header('Location: bayar_iuran.php?status=terkirim');
                        exit;
                    } catch (PDOException $e) {
                        if ($targetPath && is_file($targetPath)) {
                            @unlink($targetPath);
                        }
                        $pesanError = 'Gagal mencatat pembayaran: ' . $e->getMessage();
                    }
                }
            }
        }
    }

    $stmtRiwayat = $pdo->prepare("
        SELECT
            p.id_pembayaran,
            p.tanggal_bayar,
            p.jumlah_bayar,
            p.metode_bayar,
            p.bukti_bayar,
            p.status_verifikasi,
            t.periode_bulan,
            t.periode_tahun,
            k.nama_kategori
        FROM pembayaran_iuran p
        INNER JOIN tagihan_iuran t ON p.id_tagihan = t.id_tagihan
        INNER JOIN kategori_kas k ON t.id_kategori = k.id_kategori
        WHERE t.id_warga = :id_warga
        ORDER BY p.tanggal_bayar DESC
        LIMIT 30
    ");
    $stmtRiwayat->execute(['id_warga' => $idWarga]);
    $riwayatPembayaran = $stmtRiwayat->fetchAll();
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Bayar Iuran</title>
    <link rel="stylesheet" href="../assets/css/dashboard.css?v=19">
</head>
<body class="dash-body">
    <div class="dash-wrapper">
        <?php require_once __DIR__ . '/partials/navbar.php'; ?>

        <main class="dash-container">
            <div class="dash-page-heading">
                <span class="dash-kicker">Keuangan Warga</span>
                <h1 class="dash-title">Bayar Iuran</h1>
                <p class="dash-subtitle">Pilih tagihan aktif, transfer ke rekening tujuan, dan unggah bukti pembayaran</p>
            </div>

            <?php if ($pesanSukses !== ''): ?>
                <div class="dash-alert-success"><?= htmlspecialchars($pesanSukses) ?></div>
            <?php endif; ?>
            <?php if ($pesanError !== ''): ?>
                <div class="dash-alert-error"><?= htmlspecialchars($pesanError) ?></div>
            <?php endif; ?>

            <?php if (!$profilWarga): ?>
                <section class="dash-card">
                    <div class="dash-alert-warning" style="margin-bottom:0;">
                        Data kependudukan Anda belum terdaftar. Hubungi Admin terlebih dahulu sebelum melakukan pembayaran iuran.
                    </div>
                </section>
            <?php else: ?>
                <section class="dash-card warga-bill-panel">
                    <div class="dash-card-top" style="margin-bottom:12px;">
                        <div>
                            <h2 class="dash-section-title">Rekening</h2>
                            <p class="dash-card-caption">Pastikan nominal transfer sesuai dengan tagihan yang dipilih</p>
                        </div>
                        <span class="dash-card-tag">RT <?= htmlspecialchars($profilWarga['nomor_rt']) ?> / RW <?= htmlspecialchars($profilWarga['nomor_rw']) ?></span>
                    </div>
                    <div class="dash-info-grid">
                        <div class="dash-info-item">
                            <span class="dash-info-label">Kanal Pembayaran</span>
                            <span class="dash-info-value"><?= htmlspecialchars($infoTujuanBayar['bank']) ?></span>
                        </div>
                        <div class="dash-info-item">
                            <span class="dash-info-label">Nomor Rekening / ID</span>
                            <span class="dash-info-value"><?= htmlspecialchars($infoTujuanBayar['nomor']) ?></span>
                        </div>
                        <div class="dash-info-item">
                            <span class="dash-info-label">Atas Nama</span>
                            <span class="dash-info-value"><?= htmlspecialchars($infoTujuanBayar['atas_nama']) ?></span>
                        </div>
                    </div>
                </section>

                <section class="dash-card">
                    <div class="dash-card-top">
                        <div>
                            <h2 class="dash-section-title">Form Konfirmasi Pembayaran</h2>
                            <p class="dash-card-caption">Status awal pembayaran adalah <strong>menunggu</strong> verifikasi Admin</p>
                        </div>
                        <span class="dash-card-tag"><?= count($tagihanAktif) ?> Tagihan Aktif</span>
                    </div>

                    <?php if (empty($tagihanAktif)): ?>
                        <div class="warga-bill-empty">
                            <span class="dash-muted">Tidak ada tagihan aktif yang perlu dibayar saat ini.</span>
                            <a href="dashboard.php" class="warga-ghost-btn">Kembali ke Dashboard</a>
                        </div>
                    <?php else: ?>
                        <form method="POST" action="bayar_iuran.php" enctype="multipart/form-data">
                            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_token']) ?>">

                            <div class="dash-form-group">
                                <label for="id_tagihan">Pilih Tagihan *</label>
                                <select id="id_tagihan" name="id_tagihan" required>
                                    <option value="">-- Pilih Tagihan --</option>
                                    <?php foreach ($tagihanAktif as $t): ?>
                                        <?php
                                        $idT = (int) $t['id_tagihan'];
                                        $labelTunggak = ($t['status_tagihan'] === 'menunggak') ? ' • Menunggak' : '';
                                        ?>
                                        <option value="<?= $idT ?>" data-nominal="<?= htmlspecialchars((string) $t['nominal_tagihan']) ?>" <?= $selectedIdTagihan === $idT ? 'selected' : '' ?>>
                                            <?= htmlspecialchars($t['nama_kategori']) ?> — <?= sprintf('%02d/%d', (int) $t['periode_bulan'], (int) $t['periode_tahun']) ?> (Rp <?= number_format((float) $t['nominal_tagihan'], 0, ',', '.') ?><?= $labelTunggak ?>)
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>

                            <div class="dash-form-group">
                                <label for="metode_bayar">Metode Pembayaran *</label>
                                <select id="metode_bayar" name="metode_bayar" required>
                                    <option value="transfer">Transfer Bank</option>
                                    <option value="e_wallet">E-Wallet / QRIS (DANA / ShopeePay / OVO)</option>
                                    <option value="tunai">Tunai</option>
                                </select>
                            </div>

                            <div class="dash-form-group">
                                <label for="jumlah_bayar">Jumlah Bayar (Rp) *</label>
                                <input type="number" id="jumlah_bayar" name="jumlah_bayar" min="1" step="0.01" required placeholder="Contoh: 15000">
                            </div>

                            <div class="dash-form-group">
                                <label for="bukti_bayar">Bukti Pembayaran (JPG, PNG, WEBP — maks 2 MB) <span id="bukti_wajib">*</span></label>
                                <input type="file" id="bukti_bayar" name="bukti_bayar" accept=".jpg,.jpeg,.png,.webp,image/jpeg,image/png,image/webp">
                                <small id="bukti_hint" class="dash-help-text">Wajib untuk Transfer atau E-Wallet / QRIS (maks 2 MB).</small>
                            </div>

                            <div class="dash-form-actions">
                                <button type="submit" class="dash-btn-primary">Kirim Bukti Pembayaran</button>
                                <a href="dashboard.php" class="dash-btn-cancel">Kembali</a>
                            </div>
                        </form>
                    <?php endif; ?>
                </section>

                <section class="dash-card">
                    <div class="dash-card-top">
                        <div>
                            <h2 class="dash-section-title">Riwayat Pembayaran</h2>
                            <p class="dash-card-caption">Daftar konfirmasi iuran yang sudah Anda kirim</p>
                        </div>
                        <span class="dash-card-tag"><?= count($riwayatPembayaran) ?> Data</span>
                    </div>

                    <?php if (empty($riwayatPembayaran)): ?>
                        <p class="dash-muted">Belum ada riwayat pembayaran.</p>
                    <?php else: ?>
                        <div class="warga-bill-list">
                            <?php foreach ($riwayatPembayaran as $r): ?>
                                <?php
                                $verif = strtolower(trim((string) $r['status_verifikasi']));
                                if ($verif === 'valid' || $verif === 'disetujui') {
                                    $chipClass = 'warga-chip-lunas';
                                    $labelVerif = 'Lunas';
                                } elseif ($verif === 'ditolak') {
                                    $chipClass = 'warga-chip-menunggak';
                                    $labelVerif = 'Ditolak';
                                } else {
                                    $chipClass = 'warga-chip-belum_bayar';
                                    $labelVerif = 'Menunggu';
                                }
                                ?>
                                <div class="warga-bill-row">
                                    <div class="warga-bill-main">
                                        <div class="warga-bill-title-line">
                                            <strong class="warga-bill-name"><?= htmlspecialchars($r['nama_kategori']) ?></strong>
                                            <span class="warga-chip <?= $chipClass ?>"><?= htmlspecialchars($labelVerif) ?></span>
                                        </div>
                                        <div class="warga-bill-meta">
                                            Periode <?= sprintf('%02d/%d', (int) $r['periode_bulan'], (int) $r['periode_tahun']) ?>
                                            &bull; <?= htmlspecialchars(strtoupper((string) $r['metode_bayar'])) ?>
                                            &bull; <?= htmlspecialchars($r['tanggal_bayar']) ?>
                                        </div>
                                    </div>
                                    <div class="warga-bill-side">
                                        <span class="warga-bill-amount">Rp <?= number_format((float) $r['jumlah_bayar'], 0, ',', '.') ?></span>
                                        <?php if (!empty($r['bukti_bayar'])): ?>
                                            <a href="../<?= htmlspecialchars($r['bukti_bayar']) ?>" target="_blank" rel="noopener noreferrer" class="warga-ghost-btn">Lihat Bukti</a>
                                        <?php else: ?>
                                            <span class="dash-help-text" style="margin-top:0;">Tanpa Bukti</span>
                                        <?php endif; ?>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>
                </section>
            <?php endif; ?>
        </main>
    </div>

    <script>
        (function () {
            const selectTagihan = document.getElementById('id_tagihan');
            const inputJumlah = document.getElementById('jumlah_bayar');
            if (selectTagihan && inputJumlah) {
                const syncNominal = () => {
                    const opt = selectTagihan.options[selectTagihan.selectedIndex];
                    const nominal = opt ? opt.getAttribute('data-nominal') : '';
                    if (nominal) inputJumlah.value = nominal;
                };
                selectTagihan.addEventListener('change', syncNominal);
                syncNominal();
            }

            const selectMetode = document.getElementById('metode_bayar');
            const inputBukti = document.getElementById('bukti_bayar');
            const buktiWajib = document.getElementById('bukti_wajib');
            const buktiHint = document.getElementById('bukti_hint');
            if (selectMetode && inputBukti && buktiHint) {
                const syncBuktiRule = () => {
                    const isTunai = selectMetode.value === 'tunai';
                    inputBukti.required = !isTunai;
                    if (buktiWajib) {
                        buktiWajib.style.display = isTunai ? 'none' : 'inline';
                    }
                    buktiHint.textContent = isTunai
                        ? 'Pembayaran tunai tidak wajib upload bukti (opsional jika ada foto kwitansi).'
                        : 'Wajib untuk Transfer atau E-Wallet / QRIS (maks 2 MB).';
                };
                selectMetode.addEventListener('change', syncBuktiRule);
                syncBuktiRule();
            }
        })();
    </script>
</body>
</html>