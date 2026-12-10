<?php
require_once __DIR__ . '/../auth_check.php';
require_role(['admin'], '../login.php', '../warga_dashboard.php');
require_once __DIR__ . '/../config/database.php';

$pesanSukses = '';
$pesanError = '';

$editId = 0;
$idRw = '';
$nomorRt = '';
$ketuaRt = '';
$bendaharaRt = '';
$keterangan = '';

//Mengambil daftar RW untuk pilihan dropdown
$daftarRw = $pdo->query('SELECT id_rw, nomor_rw, nama_wilayah FROM rw ORDER BY nomor_rw ASC, id_rw ASC')->fetchAll();

if (isset($_GET['edit']) && ctype_digit($_GET['edit'])) {
    $idCalonEdit = (int) $_GET['edit'];
    $stmtEdit = $pdo->prepare('SELECT * FROM rt WHERE id_rt = :id_rt LIMIT 1');
    $stmtEdit->execute(['id_rt' => $idCalonEdit]);
    $dataEdit = $stmtEdit->fetch();

    if ($dataEdit) {
        $editId = (int) $dataEdit['id_rt'];
        $idRw = (string) $dataEdit['id_rw'];
        $nomorRt = $dataEdit['nomor_rt'];
        $ketuaRt = $dataEdit['ketua_rt'];
        $bendaharaRt = $dataEdit['bendahara_rt'] ?? '';
        $keterangan = $dataEdit['keterangan'] ?? '';
    } else {
        $pesanError = 'Data RT yang ingin diedit tidak ditemukan.';
    }
}

//Proses Hapus Data
if (isset($_GET['hapus']) && ctype_digit($_GET['hapus'])) {
    $hapusId = (int) $_GET['hapus'];
    try {
        $stmtHapus = $pdo->prepare('DELETE FROM rt WHERE id_rt = :id_rt');
        $stmtHapus->execute(['id_rt' => $hapusId]);

        if ($stmtHapus->rowCount() > 0) {
            header('Location: rt.php?status=deleted');
            exit;
        }
        $pesanError = 'Data RT tidak ditemukan atau sudah dihapus.';
    } catch (PDOException $e) {
        if ($e->getCode() === '23000') {
            $pesanError = 'Data RT tidak bisa dihapus karena masih digunakan oleh data warga atau data terkait lainnya.';
        } else {
            $pesanError = 'Gagal menghapus data RT: ' . $e->getMessage();
        }
    }
}

if (isset($_GET['status']) && $_GET['status'] === 'deleted') {
    $pesanSukses = 'Data RT berhasil dihapus.';
}

//Proses Simpan (Tambah Baru/Update)
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $aksi = $_POST['aksi'] ?? 'tambah';
    $postId = isset($_POST['id_rt']) && ctype_digit($_POST['id_rt']) ? (int) $_POST['id_rt'] : 0;

    $idRw = trim($_POST['id_rw'] ?? '');
    $nomorRt = trim($_POST['nomor_rt'] ?? '');
    $ketuaRt = trim($_POST['ketua_rt'] ?? '');
    $bendaharaRt = trim($_POST['bendahara_rt'] ?? '');
    $keterangan = trim($_POST['keterangan'] ?? '');

    if ($aksi === 'update' && $postId > 0) {
        $editId = $postId;
    }

    if ($idRw === '' || !ctype_digit($idRw) || $nomorRt === '' || $ketuaRt === '') {
        $pesanError = 'RW, Nomor RT, dan Ketua RT wajib diisi.';
    } elseif (mb_strlen($nomorRt) > 10) {
        $pesanError = 'Nomor RT maksimal 10 karakter.';
    } elseif (mb_strlen($ketuaRt) > 100) {
        $pesanError = 'Nama Ketua RT maksimal 100 karakter.';
    } elseif (mb_strlen($bendaharaRt) > 100) {
        $pesanError = 'Nama Bendahara RT maksimal 100 karakter.';
    } else {
        try {
            $cekRw = $pdo->prepare('SELECT id_rw FROM rw WHERE id_rw = :id_rw LIMIT 1');
            $cekRw->execute(['id_rw' => (int) $idRw]);

            if (!$cekRw->fetch()) {
                $pesanError = 'Data RW yang dipilih tidak ditemukan.';
            } elseif ($aksi === 'update' && $postId > 0) {
                $cekDuplikat = $pdo->prepare('
                    SELECT id_rt FROM rt
                    WHERE id_rw = :id_rw AND nomor_rt = :nomor_rt AND id_rt != :id_rt
                    LIMIT 1
                ');
                $cekDuplikat->execute([
                    'id_rw' => (int) $idRw,
                    'nomor_rt' => $nomorRt,
                    'id_rt' => $postId,
                ]);

                if ($cekDuplikat->fetch()) {
                    $pesanError = 'Nomor RT tersebut sudah terdaftar pada RW yang dipilih.';
                } else {
                    $stmt = $pdo->prepare('
                        UPDATE rt
                        SET id_rw = :id_rw,
                            nomor_rt = :nomor_rt,
                            ketua_rt = :ketua_rt,
                            bendahara_rt = :bendahara_rt,
                            keterangan = :keterangan
                        WHERE id_rt = :id_rt
                    ');
                    $stmt->execute([
                        'id_rw' => (int) $idRw,
                        'nomor_rt' => $nomorRt,
                        'ketua_rt' => $ketuaRt,
                        'bendahara_rt' => $bendaharaRt !== '' ? $bendaharaRt : null,
                        'keterangan' => $keterangan !== '' ? $keterangan : null,
                        'id_rt' => $postId,
                    ]);

                    $pesanSukses = 'Data RT berhasil diperbarui.';
                    $editId = 0;
                    $idRw = '';
                    $nomorRt = '';
                    $ketuaRt = '';
                    $bendaharaRt = '';
                    $keterangan = '';
                }
            } else {
                $cekDuplikat = $pdo->prepare('
                    SELECT id_rt FROM rt
                    WHERE id_rw = :id_rw AND nomor_rt = :nomor_rt
                    LIMIT 1
                ');
                $cekDuplikat->execute([
                    'id_rw' => (int) $idRw,
                    'nomor_rt' => $nomorRt,
                ]);

                if ($cekDuplikat->fetch()) {
                    $pesanError = 'Nomor RT tersebut sudah terdaftar pada RW yang dipilih.';
                } else {
                    $stmt = $pdo->prepare('
                        INSERT INTO rt (id_rw, nomor_rt, ketua_rt, bendahara_rt, keterangan)
                        VALUES (:id_rw, :nomor_rt, :ketua_rt, :bendahara_rt, :keterangan)
                    ');
                    $stmt->execute([
                        'id_rw' => (int) $idRw,
                        'nomor_rt' => $nomorRt,
                        'ketua_rt' => $ketuaRt,
                        'bendahara_rt' => $bendaharaRt !== '' ? $bendaharaRt : null,
                        'keterangan' => $keterangan !== '' ? $keterangan : null,
                    ]);

                    $pesanSukses = 'Data RT berhasil disimpan ke database.';
                    $idRw = '';
                    $nomorRt = '';
                    $ketuaRt = '';
                    $bendaharaRt = '';
                    $keterangan = '';
                }
            }
        } catch (PDOException $e) {
            if ($e->getCode() === '23000') {
                $pesanError = 'Nomor RT tersebut sudah terdaftar pada RW yang dipilih.';
            } else {
                $pesanError = 'Gagal menyimpan data: ' . $e->getMessage();
            }
        }
    }
}

//Mengambil daftar RT beserta info RW-nya
$daftarRt = $pdo->query('
    SELECT rt.*, rw.nomor_rw, rw.nama_wilayah
    FROM rt
    INNER JOIN rw ON rt.id_rw = rw.id_rw
    ORDER BY rt.id_rt ASC
')->fetchAll();
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Data RT</title>
    <link rel="stylesheet" href="../assets/css/rt.css?v=15">
</head>
<body class="dash-body">
    <div class="dash-wrapper">
        <?php require_once __DIR__ . '/partials/navbar.php'; ?>

        <main class="dash-container">
            <div class="dash-page-heading">
                <span class="dash-kicker">Master Data Wilayah</span>
                <h1 class="dash-title"><?= $editId > 0 ? 'Edit Data RT' : 'Data RT' ?></h1>
                <p class="dash-subtitle">
                    Kelola unit RT, pengurus RT, dan keterangan wilayah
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
                        <h2 class="dash-section-title"><?= $editId > 0 ? 'Form Edit RT' : 'Form Input RT' ?></h2>
                        <p class="dash-card-caption">Lengkapi kolom bertanda bintang (*)</p>
                    </div>
                    <?php if ($editId > 0): ?>
                        <span class="dash-card-tag">Mode Edit</span>
                    <?php endif; ?>
                </div>

                <form method="POST" action="">
                    <input type="hidden" name="aksi" value="<?= $editId > 0 ? 'update' : 'tambah' ?>">
                    <input type="hidden" name="id_rt" value="<?= $editId ?>">

                    <div class="dash-form-group">
                        <label for="id_rw">Pilih RW *</label>
                        <select id="id_rw" name="id_rw" required>
                            <option value="">-- Pilih RW --</option>
                            <?php foreach ($daftarRw as $rw): ?>
                                <option
                                    value="<?= htmlspecialchars((string) $rw['id_rw']) ?>"
                                    <?= (string) $idRw === (string) $rw['id_rw'] ? 'selected' : '' ?>
                                >
                                    RW <?= htmlspecialchars($rw['nomor_rw']) ?> - <?= htmlspecialchars($rw['nama_wilayah']) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="dash-form-group">
                        <label for="nomor_rt">Nomor RT *</label>
                        <input
                            type="text"
                            id="nomor_rt"
                            name="nomor_rt"
                            maxlength="10"
                            value="<?= htmlspecialchars($nomorRt) ?>"
                            placeholder="Contoh: 01"
                            required
                        >
                    </div>

                    <div class="dash-form-group">
                        <label for="ketua_rt">Ketua RT *</label>
                        <input
                            type="text"
                            id="ketua_rt"
                            name="ketua_rt"
                            maxlength="100"
                            value="<?= htmlspecialchars($ketuaRt) ?>"
                            placeholder="Nama lengkap Ketua RT"
                            required
                        >
                    </div>

                    <div class="dash-form-group">
                        <label for="bendahara_rt">Bendahara RT</label>
                        <input
                            type="text"
                            id="bendahara_rt"
                            name="bendahara_rt"
                            maxlength="100"
                            value="<?= htmlspecialchars($bendaharaRt) ?>"
                            placeholder="Opsional"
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
                            <a href="rt.php" class="dash-btn-cancel">Cancel</a>
                        <?php endif; ?>

                        <a href="dashboard.php" class="dash-btn-cancel">Back</a>
                    </div>
                </form>
            </section>

            <section class="dash-card">
                <div class="dash-card-top">
                    <div>
                        <h2 class="dash-section-title">Daftar Data RT</h2>
                        <p class="dash-card-caption">Seluruh unit RT yang terdaftar di sistem</p>
                    </div>
                    <span class="dash-card-tag"><?= count($daftarRt) ?> Data</span>
                </div>

                <div class="dash-table-responsive">
                    <table class="dash-table dash-table-rt">
                        <thead>
                            <tr>
                                <th>No</th>
                                <th>RW</th>
                                <th>Nomor RT</th>
                                <th>Ketua RT</th>
                                <th>Bendahara RT</th>
                                <th>Keterangan</th>
                                <th>Aksi</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (empty($daftarRt)): ?>
                                <tr>
                                    <td colspan="7" class="dash-table-empty">Belum ada data RT.</td>
                                </tr>
                            <?php else: ?>
                                <?php foreach ($daftarRt as $index => $rt): ?>
                                    <tr>
                                        <td><?= $index + 1 ?></td>
                                        <td>RW <?= htmlspecialchars($rt['nomor_rw']) ?> - <?= htmlspecialchars($rt['nama_wilayah']) ?></td>
                                        <td><?= htmlspecialchars($rt['nomor_rt']) ?></td>
                                        <td><?= htmlspecialchars($rt['ketua_rt']) ?></td>
                                        <td><?= htmlspecialchars($rt['bendahara_rt'] ?? '-') ?></td>
                                        <td><?= htmlspecialchars($rt['keterangan'] ?? '-') ?></td>
                                        <td class="dash-aksi-cell">
                                            <a href="rt.php?edit=<?= (int) $rt['id_rt'] ?>" class="dash-btn-sm dash-btn-edit">Edit</a>
                                            <a
                                                href="rt.php?hapus=<?= (int) $rt['id_rt'] ?>"
                                                class="dash-btn-sm dash-btn-delete"
                                                onclick="return confirm('Yakin ingin menghapus data RT ini?');"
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