<?php
require_once __DIR__ . '/../auth_check.php';
require_role(['admin'], '../login.php', '../warga/dashboard.php');
require_once __DIR__ . '/../config/database.php';

$pesanSukses = '';
$pesanError = '';

$editId = 0;
$nomorRw = '';
$namaWilayah = '';
$ketuaRw = '';
$keterangan = '';

if (isset($_GET['edit']) && ctype_digit($_GET['edit'])) {
    $idCalonEdit = (int) $_GET['edit'];
    $stmtEdit = $pdo->prepare('SELECT * FROM rw WHERE id_rw = :id_rw LIMIT 1');
    $stmtEdit->execute(['id_rw' => $idCalonEdit]);
    $dataEdit = $stmtEdit->fetch();

    if ($dataEdit) {
        $editId = (int) $dataEdit['id_rw'];
        $nomorRw = $dataEdit['nomor_rw'];
        $namaWilayah = $dataEdit['nama_wilayah'];
        $ketuaRw = $dataEdit['ketua_rw'];
        $keterangan = $dataEdit['keterangan'] ?? '';
    } else {
        $pesanError = 'Data RW yang ingin diedit tidak ditemukan.';
    }
}

//Proses Hapus Data
if (isset($_GET['hapus']) && ctype_digit($_GET['hapus'])) {
    $hapusId = (int) $_GET['hapus'];
    try {
        $stmtHapus = $pdo->prepare('DELETE FROM rw WHERE id_rw = :id_rw');
        $stmtHapus->execute(['id_rw' => $hapusId]);

        if ($stmtHapus->rowCount() > 0) {
            header('Location: rw.php?status=deleted');
            exit;
        }
        $pesanError = 'Data RW tidak ditemukan atau sudah dihapus.';
    } catch (PDOException $e) {
        if ($e->getCode() === '23000') {
            $pesanError = 'Data RW tidak bisa dihapus karena masih digunakan oleh data RT atau data terkait lainnya.';
        } else {
            $pesanError = 'Gagal menghapus data RW: ' . $e->getMessage();
        }
    }
}

if (isset($_GET['status']) && $_GET['status'] === 'deleted') {
    $pesanSukses = 'Data RW berhasil dihapus.';
}

//Proses Simpan (Tambah Baru/Update)
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $aksi = $_POST['aksi'] ?? 'tambah';
    $postId = isset($_POST['id_rw']) && ctype_digit($_POST['id_rw']) ? (int) $_POST['id_rw'] : 0;

    $nomorRw = trim($_POST['nomor_rw'] ?? '');
    $namaWilayah = trim($_POST['nama_wilayah'] ?? '');
    $ketuaRw = trim($_POST['ketua_rw'] ?? '');
    $keterangan = trim($_POST['keterangan'] ?? '');

    if ($aksi === 'update' && $postId > 0) {
        $editId = $postId;
    }

    if ($nomorRw === '' || $namaWilayah === '' || $ketuaRw === '') {
        $pesanError = 'Nomor RW, Nama Wilayah, dan Ketua RW wajib diisi.';
    } elseif (mb_strlen($nomorRw) > 10) {
        $pesanError = 'Nomor RW maksimal 10 karakter.';
    } elseif (mb_strlen($namaWilayah) > 100) {
        $pesanError = 'Nama Wilayah maksimal 100 karakter.';
    } elseif (mb_strlen($ketuaRw) > 100) {
        $pesanError = 'Nama Ketua RW maksimal 100 karakter.';
    } else {
        try {
            if ($aksi === 'update' && $postId > 0) {
                $cek = $pdo->prepare('SELECT id_rw FROM rw WHERE nomor_rw = :nomor_rw AND id_rw != :id_rw LIMIT 1');
                $cek->execute([
                    'nomor_rw' => $nomorRw,
                    'id_rw' => $postId,
                ]);

                if ($cek->fetch()) {
                    $pesanError = 'Nomor RW tersebut sudah digunakan oleh data RW lain.';
                } else {
                    $stmt = $pdo->prepare('
                        UPDATE rw
                        SET nomor_rw = :nomor_rw,
                            nama_wilayah = :nama_wilayah,
                            ketua_rw = :ketua_rw,
                            keterangan = :keterangan
                        WHERE id_rw = :id_rw
                    ');
                    $stmt->execute([
                        'nomor_rw' => $nomorRw,
                        'nama_wilayah' => $namaWilayah,
                        'ketua_rw' => $ketuaRw,
                        'keterangan' => $keterangan !== '' ? $keterangan : null,
                        'id_rw' => $postId,
                    ]);

                    $pesanSukses = 'Data RW berhasil diperbarui.';
                    $editId = 0;
                    $nomorRw = '';
                    $namaWilayah = '';
                    $ketuaRw = '';
                    $keterangan = '';
                }
            } else {
                $cek = $pdo->prepare('SELECT id_rw FROM rw WHERE nomor_rw = :nomor_rw LIMIT 1');
                $cek->execute(['nomor_rw' => $nomorRw]);

                if ($cek->fetch()) {
                    $pesanError = 'Nomor RW tersebut sudah terdaftar.';
                } else {
                    $stmt = $pdo->prepare('
                        INSERT INTO rw (nomor_rw, nama_wilayah, ketua_rw, keterangan)
                        VALUES (:nomor_rw, :nama_wilayah, :ketua_rw, :keterangan)
                    ');
                    $stmt->execute([
                        'nomor_rw' => $nomorRw,
                        'nama_wilayah' => $namaWilayah,
                        'ketua_rw' => $ketuaRw,
                        'keterangan' => $keterangan !== '' ? $keterangan : null,
                    ]);

                    $pesanSukses = 'Data RW berhasil disimpan ke database.';
                    $nomorRw = '';
                    $namaWilayah = '';
                    $ketuaRw = '';
                    $keterangan = '';
                }
            }
        } catch (PDOException $e) {
            if ($e->getCode() === '23000') {
                $pesanError = 'Nomor RW tersebut sudah terdaftar.';
            } else {
                $pesanError = 'Gagal menyimpan data: ' . $e->getMessage();
            }
        }
    }
}

$daftarRw = $pdo->query('SELECT * FROM rw ORDER BY id_rw ASC')->fetchAll();
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Data RW</title>
    <link rel="stylesheet" href="../assets/css/rw.css?v=14">
</head>
<body class="dash-body">
    <div class="dash-wrapper">
        <?php require_once __DIR__ . '/partials/navbar.php'; ?>

        <main class="dash-container">
            <div class="dash-page-heading">
                <span class="dash-kicker">Master Data Wilayah</span>
                <h1 class="dash-title"><?= $editId > 0 ? 'Edit Data RW' : 'Data RW' ?></h1>
                <p class="dash-subtitle">
                    Kelola nomor RW, nama wilayah, ketua RW, dan keterangan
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
                        <h2 class="dash-section-title"><?= $editId > 0 ? 'Form Edit RW' : 'Form Input RW' ?></h2>
                        <p class="dash-card-caption">Lengkapi kolom bertanda bintang (*)</p>
                    </div>
                    <?php if ($editId > 0): ?>
                        <span class="dash-card-tag">Mode Edit</span>
                    <?php endif; ?>
                </div>

                <form method="POST" action="">
                    <input type="hidden" name="aksi" value="<?= $editId > 0 ? 'update' : 'tambah' ?>">
                    <input type="hidden" name="id_rw" value="<?= $editId ?>">

                    <div class="dash-form-group">
                        <label for="nomor_rw">Nomor RW *</label>
                        <input
                            type="text"
                            id="nomor_rw"
                            name="nomor_rw"
                            maxlength="10"
                            value="<?= htmlspecialchars($nomorRw) ?>"
                            placeholder="Contoh: 05"
                            required
                        >
                    </div>

                    <div class="dash-form-group">
                        <label for="nama_wilayah">Nama Wilayah *</label>
                        <input
                            type="text"
                            id="nama_wilayah"
                            name="nama_wilayah"
                            maxlength="100"
                            value="<?= htmlspecialchars($namaWilayah) ?>"
                            placeholder="Contoh: Sukamaju Timur"
                            required
                        >
                    </div>

                    <div class="dash-form-group">
                        <label for="ketua_rw">Ketua RW *</label>
                        <input
                            type="text"
                            id="ketua_rw"
                            name="ketua_rw"
                            maxlength="100"
                            value="<?= htmlspecialchars($ketuaRw) ?>"
                            placeholder="Nama lengkap Ketua RW"
                            required
                        >
                    </div>

                    <div class="dash-form-group">
                        <label for="keterangan">Keterangan</label>
                        <textarea
                            id="keterangan"
                            name="keterangan"
                            rows="3"
                            placeholder="Opsional"
                        ><?= htmlspecialchars($keterangan) ?></textarea>
                    </div>

                    <div class="dash-form-actions">
                        <button type="submit" class="dash-btn-primary">
                            <?= $editId > 0 ? 'Update' : 'Simpan' ?>
                        </button>

                        <?php if ($editId > 0): ?>
                            <a href="rw.php" class="dash-btn-cancel">Cancel</a>
                        <?php endif; ?>

                        <a href="dashboard.php" class="dash-btn-cancel">Back</a>
                    </div>
                </form>
            </section>

            <section class="dash-card">
                <div class="dash-card-top">
                    <div>
                        <h2 class="dash-section-title">Daftar Data RW</h2>
                        <p class="dash-card-caption">Seluruh wilayah RW yang terdaftar di sistem</p>
                    </div>
                    <span class="dash-card-tag"><?= count($daftarRw) ?> Data</span>
                </div>

                <div class="dash-table-responsive">
                    <table class="dash-table dash-table-rw">
                        <thead>
                            <tr>
                                <th>No</th>
                                <th>Nomor RW</th>
                                <th>Nama Wilayah</th>
                                <th>Ketua RW</th>
                                <th>Keterangan</th>
                                <th>Aksi</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (empty($daftarRw)): ?>
                                <tr>
                                    <td colspan="6" class="dash-table-empty">Belum ada data RW.</td>
                                </tr>
                            <?php else: ?>
                                <?php foreach ($daftarRw as $index => $rw): ?>
                                    <tr>
                                        <td><?= $index + 1 ?></td>
                                        <td><?= htmlspecialchars($rw['nomor_rw']) ?></td>
                                        <td><?= htmlspecialchars($rw['nama_wilayah']) ?></td>
                                        <td><?= htmlspecialchars($rw['ketua_rw']) ?></td>
                                        <td><?= htmlspecialchars($rw['keterangan'] ?? '-') ?></td>
                                        <td class="dash-aksi-cell">
                                            <a href="rw.php?edit=<?= (int) $rw['id_rw'] ?>" class="dash-btn-sm dash-btn-edit">Edit</a>
                                            <a
                                                href="rw.php?hapus=<?= (int) $rw['id_rw'] ?>"
                                                class="dash-btn-sm dash-btn-delete"
                                                onclick="return confirm('Yakin ingin menghapus data RW ini?');"
                                            >Hapus</a>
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