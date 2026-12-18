<?php
require_once __DIR__ . '/../auth_check.php';
require_role(['admin'], '../login.php', '../warga/dashboard.php');
require_once __DIR__ . '/../config/database.php';

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

$pesanSukses = '';
$pesanError = '';

$editId = 0;
$namaKategori = '';
$tipe = '';
$cakupan = '';
$nominalDefault = '';

$allowedTipe = ['pemasukan', 'pengeluaran'];
$allowedCakupan = ['rt', 'rw'];

if (isset($_GET['edit']) && ctype_digit($_GET['edit'])) {
    $idCalonEdit = (int) $_GET['edit'];
    $stmtEdit = $pdo->prepare('SELECT * FROM kategori_kas WHERE id_kategori = :id_kategori LIMIT 1');
    $stmtEdit->execute(['id_kategori' => $idCalonEdit]);
    $dataEdit = $stmtEdit->fetch();

    if ($dataEdit) {
        $editId = (int) $dataEdit['id_kategori'];
        $namaKategori = $dataEdit['nama_kategori'];
        $tipe = $dataEdit['tipe'];
        $cakupan = $dataEdit['cakupan'];
        $nominalDefault = (string) (float) $dataEdit['nominal_default'];
    } else {
        $pesanError = 'Data kategori kas yang ingin diedit tidak ditemukan.';
    }
}

if (isset($_GET['status']) && $_GET['status'] === 'deleted') {
    $pesanSukses = 'Data kategori kas berhasil dihapus.';
}

// Proses POST (Hapus / Tambah / Update)
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $token = $_POST['csrf_token'] ?? '';
    if (!hash_equals($_SESSION['csrf_token'], $token)) {
        $pesanError = 'Token keamanan tidak valid. Silakan muat ulang halaman.';
    } else {
        $aksi = $_POST['aksi'] ?? 'tambah';

        if ($aksi === 'hapus') {
            $hapusId = isset($_POST['id_kategori']) && ctype_digit($_POST['id_kategori'])
                ? (int) $_POST['id_kategori']
                : 0;

            if ($hapusId > 0) {
                try {
                    $stmtHapus = $pdo->prepare('DELETE FROM kategori_kas WHERE id_kategori = :id_kategori');
                    $stmtHapus->execute(['id_kategori' => $hapusId]);

                    if ($stmtHapus->rowCount() > 0) {
                        header('Location: kategori_kas.php?status=deleted');
                        exit;
                    }
                    $pesanError = 'Data kategori kas tidak ditemukan atau sudah dihapus.';
                } catch (PDOException $e) {
                    if ($e->getCode() === '23000') {
                        $pesanError = 'Kategori kas tidak bisa dihapus karena masih dipakai pada tagihan iuran atau transaksi kas.';
                    } else {
                        $pesanError = 'Gagal menghapus data kategori kas: ' . $e->getMessage();
                    }
                }
            } else {
                $pesanError = 'ID kategori kas tidak valid.';
            }
        } else {
            $postId = isset($_POST['id_kategori']) && ctype_digit($_POST['id_kategori'])
                ? (int) $_POST['id_kategori']
                : 0;

            $namaKategori = trim($_POST['nama_kategori'] ?? '');
            $tipe = trim($_POST['tipe'] ?? '');
            $cakupan = trim($_POST['cakupan'] ?? '');
            $nominalDefault = trim($_POST['nominal_default'] ?? '');

            if ($aksi === 'update' && $postId > 0) {
                $editId = $postId;
            }

            if ($namaKategori === '' || $tipe === '' || $cakupan === '' || $nominalDefault === '') {
                $pesanError = 'Nama Kategori, Tipe, Cakupan, dan Nominal Default wajib diisi.';
            } elseif (mb_strlen($namaKategori) > 100) {
                $pesanError = 'Nama Kategori maksimal 100 karakter.';
            } elseif (!in_array($tipe, $allowedTipe, true)) {
                $pesanError = 'Tipe kategori tidak valid.';
            } elseif (!in_array($cakupan, $allowedCakupan, true)) {
                $pesanError = 'Cakupan kategori tidak valid.';
            } elseif (!is_numeric($nominalDefault) || (float) $nominalDefault < 0) {
                $pesanError = 'Nominal default harus berupa angka yang valid (0 atau lebih).';
            } else {
                try {
                    if ($aksi === 'update' && $postId > 0) {
                        $cek = $pdo->prepare('
                            SELECT id_kategori FROM kategori_kas
                            WHERE nama_kategori = :nama_kategori
                              AND tipe = :tipe
                              AND cakupan = :cakupan
                              AND id_kategori != :id_kategori
                            LIMIT 1
                        ');
                        $cek->execute([
                            'nama_kategori' => $namaKategori,
                            'tipe' => $tipe,
                            'cakupan' => $cakupan,
                            'id_kategori' => $postId,
                        ]);

                        if ($cek->fetch()) {
                            $pesanError = 'Kategori kas dengan tipe dan cakupan tersebut sudah terdaftar.';
                        } else {
                            $stmt = $pdo->prepare('
                                UPDATE kategori_kas
                                SET nama_kategori = :nama_kategori,
                                    tipe = :tipe,
                                    cakupan = :cakupan,
                                    nominal_default = :nominal_default
                                WHERE id_kategori = :id_kategori
                            ');
                            $stmt->execute([
                                'nama_kategori' => $namaKategori,
                                'tipe' => $tipe,
                                'cakupan' => $cakupan,
                                'nominal_default' => (float) $nominalDefault,
                                'id_kategori' => $postId,
                            ]);

                            $pesanSukses = 'Data kategori kas berhasil diperbarui.';
                            $editId = 0;
                            $namaKategori = '';
                            $tipe = '';
                            $cakupan = '';
                            $nominalDefault = '';
                        }
                    } else {
                        $cek = $pdo->prepare('
                            SELECT id_kategori FROM kategori_kas
                            WHERE nama_kategori = :nama_kategori AND tipe = :tipe AND cakupan = :cakupan
                            LIMIT 1
                        ');
                        $cek->execute([
                            'nama_kategori' => $namaKategori,
                            'tipe' => $tipe,
                            'cakupan' => $cakupan,
                        ]);

                        if ($cek->fetch()) {
                            $pesanError = 'Kategori kas dengan tipe dan cakupan tersebut sudah terdaftar.';
                        } else {
                            $stmt = $pdo->prepare('
                                INSERT INTO kategori_kas (nama_kategori, tipe, cakupan, nominal_default)
                                VALUES (:nama_kategori, :tipe, :cakupan, :nominal_default)
                            ');
                            $stmt->execute([
                                'nama_kategori' => $namaKategori,
                                'tipe' => $tipe,
                                'cakupan' => $cakupan,
                                'nominal_default' => (float) $nominalDefault,
                            ]);

                            $pesanSukses = 'Data Kategori Kas berhasil disimpan ke database.';
                            $namaKategori = '';
                            $tipe = '';
                            $cakupan = '';
                            $nominalDefault = '';
                        }
                    }
                } catch (PDOException $e) {
                    $pesanError = 'Gagal menyimpan data: ' . $e->getMessage();
                }
            }
        }
    }
}

$daftarKategori = $pdo->query('SELECT * FROM kategori_kas ORDER BY id_kategori ASC')->fetchAll();
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Kategori Kas</title>
    <link rel="stylesheet" href="../assets/css/kategori_kas.css?v=3">
</head>
<body class="dash-body">
    <div class="dash-wrapper">
        <?php require_once __DIR__ . '/partials/navbar.php'; ?>

        <main class="dash-container">
            <div class="dash-page-heading">
                <span class="dash-kicker">Master Data Keuangan</span>
                <h1 class="dash-title"><?= $editId > 0 ? 'Edit Data Kategori Kas' : 'Kategori Kas' ?></h1>
                <p class="dash-subtitle">
                    Kelola kategori pemasukan atau pengeluaran, cakupan wilayah, dan nominal default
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
                        <h2 class="dash-section-title"><?= $editId > 0 ? 'Form Edit Kategori Kas' : 'Form Input Kategori Kas' ?></h2>
                        <p class="dash-card-caption">Lengkapi kolom bertanda bintang (*)</p>
                    </div>
                    <?php if ($editId > 0): ?>
                        <span class="dash-card-tag">Mode Edit</span>
                    <?php endif; ?>
                </div>

                <form method="POST" action="">
                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_token']) ?>">
                    <input type="hidden" name="aksi" value="<?= $editId > 0 ? 'update' : 'tambah' ?>">
                    <input type="hidden" name="id_kategori" value="<?= $editId ?>">

                    <div class="dash-form-group">
                        <label for="nama_kategori">Nama Kategori *</label>
                        <input
                            type="text"
                            id="nama_kategori"
                            name="nama_kategori"
                            maxlength="100"
                            value="<?= htmlspecialchars($namaKategori) ?>"
                            placeholder="Contoh: Iuran Kebersihan"
                            required
                        >
                    </div>

                    <div class="dash-form-group">
                        <label for="tipe">Tipe *</label>
                        <select id="tipe" name="tipe" required>
                            <option value="">-- Pilih Tipe Transaksi --</option>
                            <option value="pemasukan" <?= $tipe === 'pemasukan' ? 'selected' : '' ?>>Pemasukan</option>
                            <option value="pengeluaran" <?= $tipe === 'pengeluaran' ? 'selected' : '' ?>>Pengeluaran</option>
                        </select>
                    </div>

                    <div class="dash-form-group">
                        <label for="cakupan">Cakupan *</label>
                        <select id="cakupan" name="cakupan" required>
                            <option value="">-- Pilih Cakupan Wilayah --</option>
                            <option value="rt" <?= $cakupan === 'rt' ? 'selected' : '' ?>>RT</option>
                            <option value="rw" <?= $cakupan === 'rw' ? 'selected' : '' ?>>RW</option>
                        </select>
                    </div>

                    <div class="dash-form-group">
                        <label for="nominal_default">Nominal (Rp) *</label>
                        <input
                            type="number"
                            id="nominal_default"
                            name="nominal_default"
                            min="0"
                            step="0.01"
                            value="<?= htmlspecialchars($nominalDefault) ?>"
                            placeholder="Contoh: 25000"
                            required
                        >
                    </div>

                    <div class="dash-form-actions">
                        <button type="submit" class="dash-btn-primary">
                            <?= $editId > 0 ? 'Update' : 'Simpan' ?>
                        </button>

                        <?php if ($editId > 0): ?>
                            <a href="kategori_kas.php" class="dash-btn-cancel">Cancel</a>
                        <?php endif; ?>

                        <a href="dashboard.php" class="dash-btn-cancel">Back</a>
                    </div>
                </form>
            </section>

            <section class="dash-card">
                <div class="dash-card-top">
                    <div>
                        <h2 class="dash-section-title">Daftar Kategori Kas</h2>
                        <p class="dash-card-caption">Seluruh kategori kas yang terdaftar di sistem</p>
                    </div>
                    <span class="dash-card-tag"><?= count($daftarKategori) ?> Data</span>
                </div>

                <div class="dash-table-responsive">
                    <table class="dash-table dash-table-kas">
                        <thead>
                            <tr>
                                <th>No</th>
                                <th>Nama Kategori</th>
                                <th>Tipe</th>
                                <th>Cakupan</th>
                                <th>Nominal Default</th>
                                <th>Aksi</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (empty($daftarKategori)): ?>
                                <tr>
                                    <td colspan="6" class="dash-table-empty">Belum ada data kategori kas.</td>
                                </tr>
                            <?php else: ?>
                                <?php foreach ($daftarKategori as $index => $kas): ?>
                                    <tr>
                                        <td><?= $index + 1 ?></td>
                                        <td><?= htmlspecialchars($kas['nama_kategori']) ?></td>
                                        <td><?= htmlspecialchars(ucfirst($kas['tipe'])) ?></td>
                                        <td><?= htmlspecialchars(strtoupper($kas['cakupan'])) ?></td>
                                        <td>Rp <?= number_format((float) $kas['nominal_default'], 0, ',', '.') ?></td>
                                        <td class="dash-aksi-cell">
                                            <a href="kategori_kas.php?edit=<?= (int) $kas['id_kategori'] ?>" class="dash-btn-sm dash-btn-edit">Edit</a>
                                            <form
                                                method="POST"
                                                action=""
                                                style="display:inline;"
                                                onsubmit="return confirm('Yakin ingin menghapus data kategori kas ini?');"
                                            >
                                                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_token']) ?>">
                                                <input type="hidden" name="aksi" value="hapus">
                                                <input type="hidden" name="id_kategori" value="<?= (int) $kas['id_kategori'] ?>">
                                                <button type="submit" class="dash-btn-sm dash-btn-delete" style="border:none; cursor:pointer; font-family:inherit;">Hapus</button>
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