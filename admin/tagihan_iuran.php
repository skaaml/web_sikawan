<?php
require_once __DIR__ . '/../auth_check.php';
require_role(['admin'], '../login.php', '../warga/dashboard.php');
require_once __DIR__ . '/../config/database.php';

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

$pesanSukses = '';
$pesanError = '';
$allowedStatus = ['belum_bayar', 'lunas', 'menunggak'];

$daftarKategori = $pdo->query("
    SELECT id_kategori, nama_kategori, cakupan, nominal_default
    FROM kategori_kas
    WHERE tipe = 'pemasukan'
    ORDER BY nama_kategori ASC
")->fetchAll();

$daftarRt = $pdo->query("
    SELECT rt.id_rt, rt.nomor_rt, rw.id_rw, rw.nomor_rw, rw.nama_wilayah
    FROM rt
    INNER JOIN rw ON rt.id_rw = rw.id_rw
    ORDER BY rw.nomor_rw ASC, rt.nomor_rt ASC
")->fetchAll();

$tagihanEdit = null;
if (isset($_GET['edit']) && ctype_digit($_GET['edit'])) {
    $idEdit = (int) $_GET['edit'];
    $stmtEdit = $pdo->prepare('
        SELECT t.*, w.nama_lengkap, k.nama_kategori
        FROM tagihan_iuran t
        INNER JOIN warga w ON t.id_warga = w.id_warga
        INNER JOIN kategori_kas k ON t.id_kategori = k.id_kategori
        WHERE t.id_tagihan = :id
        LIMIT 1
    ');
    $stmtEdit->execute(['id' => $idEdit]);
    $tagihanEdit = $stmtEdit->fetch() ?: null;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $token = $_POST['csrf_token'] ?? '';
    if (!hash_equals($_SESSION['csrf_token'], $token)) {
        $pesanError = 'Token keamanan tidak valid. Silakan muat ulang halaman.';
    } else {
        $aksi = $_POST['aksi'] ?? 'generate';

        if ($aksi === 'hapus') {
            $idTagihan = isset($_POST['id_tagihan']) && ctype_digit($_POST['id_tagihan'])
                ? (int) $_POST['id_tagihan'] : 0;
            if ($idTagihan > 0) {
                try {
                    $stmtHapus = $pdo->prepare('DELETE FROM tagihan_iuran WHERE id_tagihan = :id');
                    $stmtHapus->execute(['id' => $idTagihan]);
                    $pesanSukses = $stmtHapus->rowCount() > 0
                        ? 'Tagihan berhasil dihapus.'
                        : 'Tagihan tidak ditemukan.';
                } catch (PDOException $e) {
                    $pesanError = $e->getCode() === '23000'
                        ? 'Tagihan tidak bisa dihapus karena sudah memiliki pembayaran atau tunggakan.'
                        : 'Gagal menghapus tagihan: ' . $e->getMessage();
                }
            }
        } elseif ($aksi === 'update') {
            $idTagihan = isset($_POST['id_tagihan']) && ctype_digit($_POST['id_tagihan'])
                ? (int) $_POST['id_tagihan'] : 0;
            $nominal = (float) ($_POST['nominal_tagihan'] ?? 0);
            $jatuhTempo = trim($_POST['tanggal_jatuh_tempo'] ?? '');
            $statusBaru = trim($_POST['status_tagihan'] ?? 'belum_bayar');

            if ($idTagihan <= 0) {
                $pesanError = 'ID tagihan tidak valid.';
            } elseif ($nominal <= 0) {
                $pesanError = 'Nominal tagihan harus lebih dari 0.';
            } elseif (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $jatuhTempo)) {
                $pesanError = 'Tanggal jatuh tempo tidak valid.';
            } elseif (!in_array($statusBaru, $allowedStatus, true)) {
                $pesanError = 'Status tagihan tidak valid.';
            } else {
                try {
                    $stmtUpdate = $pdo->prepare('
                        UPDATE tagihan_iuran
                        SET nominal_tagihan = :nominal,
                            tanggal_jatuh_tempo = :jatuh_tempo,
                            status_tagihan = :status
                        WHERE id_tagihan = :id
                    ');
                    $stmtUpdate->execute([
                        'nominal' => $nominal,
                        'jatuh_tempo' => $jatuhTempo,
                        'status' => $statusBaru,
                        'id' => $idTagihan,
                    ]);
                    $pesanSukses = 'Tagihan berhasil diperbarui.';
                    $tagihanEdit = null;
                } catch (Throwable $e) {
                    $pesanError = 'Gagal memperbarui tagihan: ' . $e->getMessage();
                }
            }
        } else {
            $idKategori = isset($_POST['id_kategori']) && ctype_digit($_POST['id_kategori'])
                ? (int) $_POST['id_kategori'] : 0;
            $idRt = isset($_POST['id_rt']) && ctype_digit($_POST['id_rt'])
                ? (int) $_POST['id_rt'] : 0;
            $bulan = isset($_POST['periode_bulan']) && ctype_digit($_POST['periode_bulan'])
                ? (int) $_POST['periode_bulan'] : 0;
            $tahun = isset($_POST['periode_tahun']) && ctype_digit($_POST['periode_tahun'])
                ? (int) $_POST['periode_tahun'] : 0;
            $jatuhTempo = trim($_POST['tanggal_jatuh_tempo'] ?? '');
            $nominalInput = trim($_POST['nominal_tagihan'] ?? '');

            $kategoriDipilih = null;
            foreach ($daftarKategori as $kat) {
                if ((int) $kat['id_kategori'] === $idKategori) {
                    $kategoriDipilih = $kat;
                    break;
                }
            }

            if (!$kategoriDipilih) {
                $pesanError = 'Pilih kategori iuran (pemasukan) yang valid.';
            } elseif ($bulan < 1 || $bulan > 12 || $tahun < 2020 || $tahun > 2100) {
                $pesanError = 'Periode bulan/tahun tidak valid.';
            } elseif (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $jatuhTempo)) {
                $pesanError = 'Tanggal jatuh tempo tidak valid.';
            } else {
                $nominal = ($nominalInput !== '')
                    ? (float) $nominalInput
                    : (float) $kategoriDipilih['nominal_default'];

                if ($nominal <= 0) {
                    $pesanError = 'Nominal tagihan harus lebih dari 0.';
                } else {
                    try {
                        $pdo->beginTransaction();

                        if ($kategoriDipilih['cakupan'] === 'rw') {
                            $stmtRw = $pdo->prepare('SELECT id_rw FROM rt WHERE id_rt = :id_rt LIMIT 1');
                            $stmtRw->execute(['id_rt' => $idRt]);
                            $idRw = (int) $stmtRw->fetchColumn();

                            if ($idRw <= 0) {
                                throw new RuntimeException('Wilayah RW tidak ditemukan.');
                            }

                            $stmtWarga = $pdo->prepare('
                                SELECT w.id_warga
                                FROM warga w
                                INNER JOIN rt ON w.id_rt = rt.id_rt
                                WHERE rt.id_rw = :id_rw
                            ');
                            $stmtWarga->execute(['id_rw' => $idRw]);
                        } else {
                            if ($idRt <= 0) {
                                throw new RuntimeException('Pilih RT tujuan untuk tagihan cakupan RT.');
                            }
                            $stmtWarga = $pdo->prepare('SELECT id_warga FROM warga WHERE id_rt = :id_rt');
                            $stmtWarga->execute(['id_rt' => $idRt]);
                        }

                        $daftarWarga = $stmtWarga->fetchAll(PDO::FETCH_COLUMN);

                        $stmtInsert = $pdo->prepare('
                            INSERT IGNORE INTO tagihan_iuran
                                (id_warga, id_kategori, periode_bulan, periode_tahun, nominal_tagihan, tanggal_jatuh_tempo, status_tagihan)
                            VALUES
                                (:id_warga, :id_kategori, :bulan, :tahun, :nominal, :jatuh_tempo, \'belum_bayar\')
                        ');

                        $dibuat = 0;
                        foreach ($daftarWarga as $idWarga) {
                            $stmtInsert->execute([
                                'id_warga' => (int) $idWarga,
                                'id_kategori' => $idKategori,
                                'bulan' => $bulan,
                                'tahun' => $tahun,
                                'nominal' => $nominal,
                                'jatuh_tempo' => $jatuhTempo,
                            ]);
                            $dibuat += $stmtInsert->rowCount();
                        }

                        $pdo->commit();
                        $pesanSukses = "Generate selesai: {$dibuat} tagihan baru dibuat (dari " . count($daftarWarga) . " warga terdeteksi).";
                    } catch (Throwable $e) {
                        if ($pdo->inTransaction()) {
                            $pdo->rollBack();
                        }
                        $pesanError = 'Gagal generate tagihan: ' . $e->getMessage();
                    }
                }
            }
        }
    }
}

$pdo->exec("
    UPDATE tagihan_iuran
    SET status_tagihan = 'menunggak'
    WHERE status_tagihan = 'belum_bayar'
      AND tanggal_jatuh_tempo IS NOT NULL
      AND tanggal_jatuh_tempo <> '0000-00-00'
      AND tanggal_jatuh_tempo < CURDATE()
");
$filterStatus = $_GET['status'] ?? '';
$sqlList = '
    SELECT t.*, w.nama_lengkap, w.nik, rt.nomor_rt, rw.nomor_rw, k.nama_kategori
    FROM tagihan_iuran t
    INNER JOIN warga w ON t.id_warga = w.id_warga
    INNER JOIN rt ON w.id_rt = rt.id_rt
    INNER JOIN rw ON rt.id_rw = rw.id_rw
    INNER JOIN kategori_kas k ON t.id_kategori = k.id_kategori
';
$params = [];
if (in_array($filterStatus, $allowedStatus, true)) {
    $sqlList .= ' WHERE t.status_tagihan = :status';
    $params['status'] = $filterStatus;
}
$sqlList .= ' ORDER BY t.periode_tahun DESC, t.periode_bulan DESC, w.nama_lengkap ASC LIMIT 200';

$stmtList = $pdo->prepare($sqlList);
$stmtList->execute($params);
$daftarTagihan = $stmtList->fetchAll();
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Tagihan Iuran</title>
    <link rel="stylesheet" href="../assets/css/dashboard.css?v=16">
    <link rel="stylesheet" href="../assets/css/tagihan_iuran.css?v=3">
</head>
<body class="dash-body">
    <div class="dash-wrapper">
        <?php require_once __DIR__ . '/partials/navbar.php'; ?>

        <main class="dash-container">
            <div class="dash-page-heading">
                <span class="dash-kicker">Keuangan RT / RW</span>
                <h1 class="dash-title">Tagihan Iuran</h1>
                <p class="dash-subtitle">Generate tagihan iuran warga per periode dan pantau status pembayaran</p>
            </div>

            <?php if ($pesanSukses !== ''): ?>
                <div class="dash-alert-success"><?= htmlspecialchars($pesanSukses) ?></div>
            <?php endif; ?>
            <?php if ($pesanError !== ''): ?>
                <div class="dash-alert-error"><?= htmlspecialchars($pesanError) ?></div>
            <?php endif; ?>

            <?php if ($tagihanEdit): ?>
                <section class="dash-card">
                    <div class="dash-card-top">
                        <div>
                            <h2 class="dash-section-title">Edit Tagihan</h2>
                            <p class="dash-card-caption">
                                <?= htmlspecialchars($tagihanEdit['nama_lengkap']) ?> — <?= htmlspecialchars($tagihanEdit['nama_kategori']) ?>
                                (<?= (int) $tagihanEdit['periode_bulan'] ?>/<?= (int) $tagihanEdit['periode_tahun'] ?>)
                            </p>
                        </div>
                        <span class="dash-card-tag">#<?= (int) $tagihanEdit['id_tagihan'] ?></span>
                    </div>

                    <form method="POST" action="tagihan_iuran.php">
                        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_token']) ?>">
                        <input type="hidden" name="aksi" value="update">
                        <input type="hidden" name="id_tagihan" value="<?= (int) $tagihanEdit['id_tagihan'] ?>">

                        <div class="dash-form-group">
                            <label for="edit_nominal">Nominal Tagihan (Rp) *</label>
                            <input type="number" id="edit_nominal" name="nominal_tagihan" min="1" step="0.01" value="<?= htmlspecialchars((string) $tagihanEdit['nominal_tagihan']) ?>" required>
                        </div>

                        <div class="dash-form-group">
                            <label for="edit_jatuh_tempo">Tanggal Jatuh Tempo *</label>
                            <input type="date" id="edit_jatuh_tempo" name="tanggal_jatuh_tempo" value="<?= htmlspecialchars($tagihanEdit['tanggal_jatuh_tempo']) ?>" required>
                        </div>

                        <div class="dash-form-group">
                            <label for="edit_status">Status Tagihan *</label>
                            <select id="edit_status" name="status_tagihan" required>
                                <?php foreach ($allowedStatus as $st): ?>
                                    <option value="<?= $st ?>" <?= $tagihanEdit['status_tagihan'] === $st ? 'selected' : '' ?>>
                                        <?= $st ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <div class="dash-form-actions">
                            <button type="submit" class="dash-btn-primary">Simpan Perubahan</button>
                            <a href="tagihan_iuran.php" class="dash-btn-cancel">Batal</a>
                        </div>
                    </form>
                </section>
            <?php else: ?>
                <section class="dash-card">
                    <div class="dash-card-top">
                        <div>
                            <h2 class="dash-section-title">Generate Tagihan Massal</h2>
                            <p class="dash-card-caption">Kosongkan nominal jika ingin memakai nominal default kategori</p>
                        </div>
                    </div>

                    <form method="POST" action="">
                        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_token']) ?>">
                        <input type="hidden" name="aksi" value="generate">

                        <div class="dash-form-group">
                            <label for="id_kategori">Kategori Iuran *</label>
                            <select id="id_kategori" name="id_kategori" required>
                                <option value="">-- Pilih Kategori --</option>
                                <?php foreach ($daftarKategori as $kat): ?>
                                    <option value="<?= (int) $kat['id_kategori'] ?>">
                                        <?= htmlspecialchars($kat['nama_kategori']) ?> (<?= strtoupper($kat['cakupan']) ?> - Default Rp <?= number_format((float) $kat['nominal_default'], 0, ',', '.') ?>)
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <div class="dash-form-group">
                            <label for="id_rt">Wilayah Acuan (RT / RW) *</label>
                            <select id="id_rt" name="id_rt" required>
                                <option value="">-- Pilih Wilayah --</option>
                                <?php foreach ($daftarRt as $rt): ?>
                                    <option value="<?= (int) $rt['id_rt'] ?>">
                                        RT <?= htmlspecialchars($rt['nomor_rt']) ?> / RW <?= htmlspecialchars($rt['nomor_rw']) ?> — <?= htmlspecialchars($rt['nama_wilayah']) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <div class="dash-form-group">
                            <label for="periode_bulan">Bulan *</label>
                            <select id="periode_bulan" name="periode_bulan" required>
                                <?php for ($m = 1; $m <= 12; $m++): ?>
                                    <option value="<?= $m ?>" <?= $m === (int) date('n') ? 'selected' : '' ?>><?= $m ?></option>
                                <?php endfor; ?>
                            </select>
                        </div>

                        <div class="dash-form-group">
                            <label for="periode_tahun">Tahun *</label>
                            <input type="number" id="periode_tahun" name="periode_tahun" value="<?= (int) date('Y') ?>" min="2020" max="2100" required>
                        </div>

                        <div class="dash-form-group">
                            <label for="nominal_tagihan">Nominal Tagihan (Rp, opsional)</label>
                            <input type="number" id="nominal_tagihan" name="nominal_tagihan" min="0" step="0.01" placeholder="Otomatis pakai nominal default">
                        </div>

                        <div class="dash-form-group">
                            <label for="tanggal_jatuh_tempo">Tanggal Jatuh Tempo *</label>
                            <input type="date" id="tanggal_jatuh_tempo" name="tanggal_jatuh_tempo" value="<?= date('Y-m-d', strtotime('+7 days')) ?>" required>
                        </div>

                        <div class="dash-form-actions">
                            <button type="submit" class="dash-btn-primary">Generate Tagihan</button>
                            <a href="dashboard.php" class="dash-btn-cancel">Back</a>
                        </div>
                    </form>
                </section>
            <?php endif; ?>

            <section class="dash-card">
                <div class="dash-card-top">
                    <div>
                        <h2 class="dash-section-title">Daftar Tagihan</h2>
                        <div class="dash-filter-links">
                            <span>Filter:</span>
                            <a href="tagihan_iuran.php" class="<?= $filterStatus === '' ? 'is-active' : '' ?>">Semua</a>
                            <a href="tagihan_iuran.php?status=belum_bayar" class="<?= $filterStatus === 'belum_bayar' ? 'is-active' : '' ?>">Belum Bayar</a>
                            <a href="tagihan_iuran.php?status=menunggak" class="<?= $filterStatus === 'menunggak' ? 'is-active' : '' ?>">Menunggak</a>
                            <a href="tagihan_iuran.php?status=lunas" class="<?= $filterStatus === 'lunas' ? 'is-active' : '' ?>">Lunas</a>
                        </div>
                    </div>
                    <span class="dash-card-tag"><?= count($daftarTagihan) ?> Tagihan</span>
                </div>

                <div class="dash-table-responsive">
                    <table class="dash-table dash-table-tagihan">
                        <thead>
                            <tr>
                                <th>No</th>
                                <th>Warga</th>
                                <th>RT/RW</th>
                                <th>Kategori</th>
                                <th>Periode</th>
                                <th>Nominal</th>
                                <th>Jatuh Tempo</th>
                                <th>Status</th>
                                <th>Aksi</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (empty($daftarTagihan)): ?>
                                <tr><td colspan="9" class="dash-table-empty">Belum ada data tagihan.</td></tr>
                            <?php else: ?>
                                <?php foreach ($daftarTagihan as $i => $row): ?>
                                    <?php
                                    $statusRaw = (string) $row['status_tagihan'];
                                    $statusAman = in_array($statusRaw, $allowedStatus, true) ? $statusRaw : 'belum_bayar';
                                    ?>
                                    <tr>
                                        <td><?= $i + 1 ?></td>
                                        <td><?= htmlspecialchars($row['nama_lengkap']) ?></td>
                                        <td><?= htmlspecialchars($row['nomor_rt']) ?>/<?= htmlspecialchars($row['nomor_rw']) ?></td>
                                        <td><?= htmlspecialchars($row['nama_kategori']) ?></td>
                                        <td><?= (int) $row['periode_bulan'] ?>/<?= (int) $row['periode_tahun'] ?></td>
                                        <td>Rp <?= number_format((float) $row['nominal_tagihan'], 0, ',', '.') ?></td>
                                        <td><?= htmlspecialchars($row['tanggal_jatuh_tempo']) ?></td>
                                        <td>
                                            <span class="dash-status-pill dash-status-<?= htmlspecialchars($statusAman) ?>">
                                                <?= htmlspecialchars($statusAman) ?>
                                            </span>
                                        </td>
                                        <td class="dash-aksi-cell">
                                            <a href="tagihan_iuran.php?edit=<?= (int) $row['id_tagihan'] ?>" class="dash-btn-sm dash-btn-edit">Edit</a>
                                            <form method="POST" action="" onsubmit="return confirm('Hapus tagihan ini?');">
                                                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_token']) ?>">
                                                <input type="hidden" name="aksi" value="hapus">
                                                <input type="hidden" name="id_tagihan" value="<?= (int) $row['id_tagihan'] ?>">
                                                <button type="submit" class="dash-btn-sm dash-btn-delete">Hapus</button>
                                            </form>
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