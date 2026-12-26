<?php
require_once __DIR__ . '/../auth_check.php';
require_role(['admin'], '../login.php', '../warga/dashboard.php');
require_once __DIR__ . '/../config/database.php';

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

$rawAdminId = $_SESSION['user_id'] ?? ($_SESSION['id_user'] ?? '');
$adminUserId = is_scalar($rawAdminId) && ctype_digit((string) $rawAdminId)
    ? (int) $rawAdminId
    : 0;

$pesanSukses = '';
$pesanError = '';
$allowedFilter = ['menunggu', 'valid', 'ditolak', 'semua'];
$filterStatus = $_GET['status'] ?? 'menunggu';
if (!in_array($filterStatus, $allowedFilter, true)) {
    $filterStatus = 'menunggu';
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $token = $_POST['csrf_token'] ?? '';
    if (!hash_equals($_SESSION['csrf_token'], $token)) {
        $pesanError = 'Token keamanan tidak valid. Silakan muat ulang halaman.';
    } else {
        $idPembayaran = (isset($_POST['id_pembayaran']) && ctype_digit((string) $_POST['id_pembayaran']))
            ? (int) $_POST['id_pembayaran']
            : 0;
        $keputusan = $_POST['keputusan'] ?? '';

        if ($idPembayaran <= 0 || !in_array($keputusan, ['setujui', 'tolak'], true)) {
            $pesanError = 'Permintaan verifikasi tidak valid.';
        } else {
            try {
                $pdo->beginTransaction();

                $stmtBayar = $pdo->prepare("
                    SELECT
                        p.id_pembayaran,
                        p.id_tagihan,
                        p.status_verifikasi,
                        t.status_tagihan
                    FROM pembayaran_iuran p
                    INNER JOIN tagihan_iuran t ON p.id_tagihan = t.id_tagihan
                    WHERE p.id_pembayaran = :id
                    FOR UPDATE
                ");
                $stmtBayar->execute(['id' => $idPembayaran]);
                $bayar = $stmtBayar->fetch();

                if (!$bayar) {
                    throw new RuntimeException('Data pembayaran tidak ditemukan.');
                }
                if ($bayar['status_verifikasi'] !== 'menunggu') {
                    throw new RuntimeException('Pembayaran ini sudah diproses sebelumnya.');
                }

                if ($keputusan === 'tolak') {
                    $stmtTolak = $pdo->prepare("
                        UPDATE pembayaran_iuran
                        SET status_verifikasi = 'ditolak',
                            diverifikasi_oleh = :admin_id
                        WHERE id_pembayaran = :id
                    ");
                    $stmtTolak->execute([
                        'admin_id' => $adminUserId > 0 ? $adminUserId : null,
                        'id' => $idPembayaran,
                    ]);

                    $pdo->commit();
                    $pesanSukses = 'Pembayaran #' . $idPembayaran . ' ditolak. Tagihan warga tetap aktif.';
                } else {
                    if ($bayar['status_tagihan'] === 'lunas') {
                        throw new RuntimeException('Tagihan terkait sudah lunas; batalkan atau periksa riwayat pembayaran.');
                    }

                    $stmtSetujui = $pdo->prepare("
                        UPDATE pembayaran_iuran
                        SET status_verifikasi = 'valid',
                            diverifikasi_oleh = :admin_id
                        WHERE id_pembayaran = :id
                    ");
                    $stmtSetujui->execute([
                        'admin_id' => $adminUserId > 0 ? $adminUserId : null,
                        'id' => $idPembayaran,
                    ]);

                    $stmtTagihan = $pdo->prepare("
                        UPDATE tagihan_iuran
                        SET status_tagihan = 'lunas'
                        WHERE id_tagihan = :id_tagihan
                    ");
                    $stmtTagihan->execute(['id_tagihan' => (int) $bayar['id_tagihan']]);

                    $pdo->commit();
                    $pesanSukses = 'Pembayaran #' . $idPembayaran . ' disetujui (valid) dan tagihan ditandai lunas.';
                }
            } catch (Throwable $e) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                $pesanError = 'Gagal memverifikasi pembayaran: ' . $e->getMessage();
            }
        }
    }
}

$sql = "
    SELECT
        p.id_pembayaran,
        p.tanggal_bayar,
        p.jumlah_bayar,
        p.metode_bayar,
        p.bukti_bayar,
        p.status_verifikasi,
        t.periode_bulan,
        t.periode_tahun,
        t.status_tagihan,
        w.nama_lengkap,
        rt.nomor_rt,
        rw.nomor_rw,
        k.nama_kategori,
        u.username AS nama_verifier
    FROM pembayaran_iuran p
    INNER JOIN tagihan_iuran t ON p.id_tagihan = t.id_tagihan
    INNER JOIN warga w ON t.id_warga = w.id_warga
    INNER JOIN rt ON w.id_rt = rt.id_rt
    INNER JOIN rw ON rt.id_rw = rw.id_rw
    INNER JOIN kategori_kas k ON t.id_kategori = k.id_kategori
    LEFT JOIN users u ON p.diverifikasi_oleh = u.id_user
";
$params = [];
if ($filterStatus !== 'semua') {
    $sql .= " WHERE p.status_verifikasi = :status";
    $params['status'] = $filterStatus;
}
$sql .= " ORDER BY p.tanggal_bayar DESC LIMIT 200";

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$daftarPembayaran = $stmt->fetchAll();

$labelStatusMap = [
    'menunggu' => 'Menunggu',
    'valid' => 'Disetujui',
    'ditolak' => 'Ditolak',
];
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Verifikasi Pembayaran Iuran</title>
    <link rel="stylesheet" href="../assets/css/dashboard.css?v=19">
    <link rel="stylesheet" href="../assets/css/verifikasi_pembayaran.css?v=2">
</head>
<body class="dash-body">
    <div class="dash-wrapper">
        <?php require_once __DIR__ . '/partials/navbar.php'; ?>

        <main class="dash-container">
            <div class="dash-page-heading">
                <span class="dash-kicker">Keuangan RT / RW</span>
                <h1 class="dash-title">Verifikasi Pembayaran</h1>
                <p class="dash-subtitle">Periksa bukti transfer atau konfirmasi tunai warga sebelum tagihan dilunaskan</p>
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
                        <h2 class="dash-section-title">Daftar Pembayaran Masuk</h2>
                        <div class="dash-filter-links">
                            <span>Filter:</span>
                            <a href="verifikasi_pembayaran.php?status=menunggu" class="<?= $filterStatus === 'menunggu' ? 'is-active' : '' ?>">Menunggu</a>
                            <a href="verifikasi_pembayaran.php?status=valid" class="<?= $filterStatus === 'valid' ? 'is-active' : '' ?>">Disetujui</a>
                            <a href="verifikasi_pembayaran.php?status=ditolak" class="<?= $filterStatus === 'ditolak' ? 'is-active' : '' ?>">Ditolak</a>
                            <a href="verifikasi_pembayaran.php?status=semua" class="<?= $filterStatus === 'semua' ? 'is-active' : '' ?>">Semua</a>
                        </div>
                    </div>
                    <span class="dash-card-tag"><?= count($daftarPembayaran) ?> Data</span>
                </div>

                <div class="verif-table-wrap">
                    <table class="verif-table">
                        <thead>
                            <tr>
                                <th>No</th>
                                <th>Warga</th>
                                <th>RT/RW</th>
                                <th>Tagihan</th>
                                <th>Metode</th>
                                <th>Jumlah</th>
                                <th>Bukti</th>
                                <th>Status</th>
                                <th>Aksi</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (empty($daftarPembayaran)): ?>
                                <tr><td colspan="9" class="verif-empty">Tidak ada data pembayaran pada filter ini.</td></tr>
                            <?php else: ?>
                                <?php foreach ($daftarPembayaran as $i => $row): ?>
                                    <?php
                                    $stRaw = strtolower(trim((string) $row['status_verifikasi']));
                                    $st = in_array($stRaw, ['menunggu', 'valid', 'ditolak'], true) ? $stRaw : 'menunggu';
                                    $pillClass = $st === 'valid' ? 'verif-pill-disetujui' : 'verif-pill-' . $st;
                                    $statusTagihan = strtolower(trim((string) $row['status_tagihan']));
                                    $bolehProses = ($st === 'menunggu' && $statusTagihan !== 'lunas');
                                    ?>
                                    <tr>
                                        <td><?= $i + 1 ?></td>
                                        <td><?= htmlspecialchars($row['nama_lengkap']) ?></td>
                                        <td><?= htmlspecialchars($row['nomor_rt']) ?>/<?= htmlspecialchars($row['nomor_rw']) ?></td>
                                        <td>
                                            <?= htmlspecialchars($row['nama_kategori']) ?><br>
                                            <span class="verif-sub"><?= sprintf('%02d/%d', (int) $row['periode_bulan'], (int) $row['periode_tahun']) ?> (<?= htmlspecialchars($statusTagihan) ?>)</span>
                                        </td>
                                        <td><?= htmlspecialchars(strtoupper((string) $row['metode_bayar'])) ?></td>
                                        <td>Rp <?= number_format((float) $row['jumlah_bayar'], 0, ',', '.') ?></td>
                                        <td>
                                            <?php if (!empty($row['bukti_bayar'])): ?>
                                                <a href="../<?= htmlspecialchars($row['bukti_bayar']) ?>" target="_blank" rel="noopener noreferrer" class="verif-btn verif-btn-bukti">Lihat</a>
                                            <?php else: ?>
                                                <span class="verif-sub">Tunai / Tanpa Bukti</span>
                                            <?php endif; ?>
                                        </td>
                                        <td>
                                            <span class="verif-pill <?= $pillClass ?>"><?= htmlspecialchars($labelStatusMap[$st]) ?></span>
                                            <?php if (!empty($row['nama_verifier'])): ?>
                                                <br><span class="verif-sub">oleh <?= htmlspecialchars($row['nama_verifier']) ?></span>
                                            <?php endif; ?>
                                        </td>
                                        <td>
                                            <?php if ($bolehProses): ?>
                                                <div class="verif-aksi">
                                                    <form method="POST" action="verifikasi_pembayaran.php?status=<?= urlencode($filterStatus) ?>" onsubmit="return confirm('Setujui pembayaran ini dan tandai tagihan lunas?');">
                                                        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_token']) ?>">
                                                        <input type="hidden" name="id_pembayaran" value="<?= (int) $row['id_pembayaran'] ?>">
                                                        <input type="hidden" name="keputusan" value="setujui">
                                                        <button type="submit" class="verif-btn verif-btn-setujui">Setujui</button>
                                                    </form>
                                                    <form method="POST" action="verifikasi_pembayaran.php?status=<?= urlencode($filterStatus) ?>" onsubmit="return confirm('Tolak pembayaran ini?');">
                                                        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_token']) ?>">
                                                        <input type="hidden" name="id_pembayaran" value="<?= (int) $row['id_pembayaran'] ?>">
                                                        <input type="hidden" name="keputusan" value="tolak">
                                                        <button type="submit" class="verif-btn verif-btn-tolak">Tolak</button>
                                                    </form>
                                                </div>
                                            <?php else: ?>
                                                <span class="verif-sub"><?= $statusTagihan === 'lunas' && $st === 'menunggu' ? 'Tagihan Lunas' : 'Selesai' ?></span>
                                            <?php endif; ?>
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