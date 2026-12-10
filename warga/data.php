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
        SELECT *
        FROM warga
        WHERE id_user = :id_user
        LIMIT 1
    ');
    $stmtProfil->execute(['id_user' => $userId]);
    $profilWarga = $stmtProfil->fetch();

    $daftarRt = $pdo->query('
        SELECT rt.id_rt, rt.nomor_rt, rw.nomor_rw, rw.nama_wilayah
        FROM rt
        INNER JOIN rw ON rt.id_rw = rw.id_rw
        ORDER BY rw.nomor_rw ASC, rt.nomor_rt ASC
    ')->fetchAll();
} catch (PDOException $e) {
    $profilWarga = false;
    $daftarRt = [];
    $pesanError = 'Gagal memuat data wilayah/warga: ' . $e->getMessage();
}

$allowedKeluarga = ['kepala_keluarga', 'istri', 'anak', 'lainnya'];
$allowedHunian = ['tetap', 'kontrak'];

$idRt = $profilWarga ? (string) $profilWarga['id_rt'] : '';
$nik = $profilWarga ? $profilWarga['nik'] : '';
$noKk = $profilWarga ? $profilWarga['no_kk'] : '';
$namaLengkap = $profilWarga ? $profilWarga['nama_lengkap'] : '';
$noHp = $profilWarga ? ($profilWarga['no_hp'] ?? '') : '';
$alamatRumah = $profilWarga ? $profilWarga['alamat_rumah'] : '';
$statusKeluarga = $profilWarga ? $profilWarga['status_keluarga'] : '';
$statusHunian = $profilWarga ? $profilWarga['status_hunian'] : '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $aksi = $_POST['aksi_warga'] ?? '';

    if ($aksi === 'hapus_profil') {
        if (!$profilWarga) {
            $pesanError = 'Data kependudukan belum tersedia untuk dihapus.';
        } else {
            try {
                $stmtHapus = $pdo->prepare('DELETE FROM warga WHERE id_warga = :id_warga AND id_user = :id_user');
                $stmtHapus->execute([
                    'id_warga' => (int) $profilWarga['id_warga'],
                    'id_user' => $userId,
                ]);

                header('Location: dashboard.php?status=deleted');
                exit;
            } catch (PDOException $e) {
                if ($e->getCode() === '23000') {
                    $pesanError = 'Data kependudukan tidak dapat dihapus karena sudah terhubung dengan data lain.';
                } else {
                    $pesanError = 'Gagal menghapus data kependudukan: ' . $e->getMessage();
                }
            }
        }
    } elseif ($aksi === 'simpan_profil') {
        $idRt = trim($_POST['id_rt'] ?? '');
        $nik = trim($_POST['nik'] ?? '');
        $noKk = trim($_POST['no_kk'] ?? '');
        $namaLengkap = trim($_POST['nama_lengkap'] ?? '');
        $noHp = trim($_POST['no_hp'] ?? '');
        $alamatRumah = trim($_POST['alamat_rumah'] ?? '');
        $statusKeluarga = trim($_POST['status_keluarga'] ?? '');
        $statusHunian = trim($_POST['status_hunian'] ?? '');

        if (
            $idRt === '' ||
            $nik === '' ||
            $noKk === '' ||
            $namaLengkap === '' ||
            $alamatRumah === '' ||
            $statusKeluarga === '' ||
            $statusHunian === ''
        ) {
            $pesanError = 'RT, NIK, No KK, Nama Lengkap, Alamat Rumah, Status Keluarga, dan Status Hunian wajib diisi.';
        } elseif (!ctype_digit($idRt)) {
            $pesanError = 'Data RT tidak valid.';
        } elseif (!preg_match('/^[0-9]{16}$/', $nik)) {
            $pesanError = 'NIK harus terdiri dari tepat 16 digit angka.';
        } elseif (!preg_match('/^[0-9]{16}$/', $noKk)) {
            $pesanError = 'No KK harus terdiri dari tepat 16 digit angka.';
        } elseif (mb_strlen($namaLengkap) > 120) {
            $pesanError = 'Nama Lengkap maksimal 120 karakter.';
        } elseif ($noHp !== '' && !preg_match('/^[0-9+\-\s]{6,20}$/', $noHp)) {
            $pesanError = 'Format No HP tidak valid.';
        } elseif (!in_array($statusKeluarga, $allowedKeluarga, true)) {
            $pesanError = 'Status keluarga tidak valid.';
        } elseif (!in_array($statusHunian, $allowedHunian, true)) {
            $pesanError = 'Status hunian tidak valid.';
        } else {
            try {
                $cekRt = $pdo->prepare('SELECT id_rt FROM rt WHERE id_rt = :id_rt LIMIT 1');
                $cekRt->execute(['id_rt' => (int) $idRt]);

                if (!$cekRt->fetch()) {
                    $pesanError = 'Data RT yang dipilih tidak ditemukan.';
                } elseif ($profilWarga) {
                    $idWargaMilikSendiri = (int) $profilWarga['id_warga'];

                    $cekNik = $pdo->prepare('SELECT id_warga FROM warga WHERE nik = :nik AND id_warga != :id_warga LIMIT 1');
                    $cekNik->execute([
                        'nik' => $nik,
                        'id_warga' => $idWargaMilikSendiri,
                    ]);

                    if ($cekNik->fetch()) {
                        $pesanError = 'NIK tersebut sudah terdaftar pada data kependudukan lain.';
                    } else {
                        $stmtUpdate = $pdo->prepare('
                            UPDATE warga
                            SET id_rt = :id_rt,
                                nik = :nik,
                                no_kk = :no_kk,
                                nama_lengkap = :nama_lengkap,
                                no_hp = :no_hp,
                                alamat_rumah = :alamat_rumah,
                                status_keluarga = :status_keluarga,
                                status_hunian = :status_hunian
                            WHERE id_warga = :id_warga AND id_user = :id_user
                        ');
                        $stmtUpdate->execute([
                            'id_rt' => (int) $idRt,
                            'nik' => $nik,
                            'no_kk' => $noKk,
                            'nama_lengkap' => $namaLengkap,
                            'no_hp' => $noHp !== '' ? $noHp : null,
                            'alamat_rumah' => $alamatRumah,
                            'status_keluarga' => $statusKeluarga,
                            'status_hunian' => $statusHunian,
                            'id_warga' => $idWargaMilikSendiri,
                            'id_user' => $userId,
                        ]);

                        header('Location: dashboard.php?status=updated');
                        exit;
                    }
                } else {
                    $cekNik = $pdo->prepare('SELECT id_warga FROM warga WHERE nik = :nik LIMIT 1');
                    $cekNik->execute(['nik' => $nik]);

                    if ($cekNik->fetch()) {
                        $pesanError = 'NIK tersebut sudah terdaftar.';
                    } else {
                        $stmtInsert = $pdo->prepare('
                            INSERT INTO warga (
                                id_rt, id_user, nik, no_kk, nama_lengkap,
                                no_hp, alamat_rumah, status_keluarga, status_hunian
                            ) VALUES (
                                :id_rt, :id_user, :nik, :no_kk, :nama_lengkap,
                                :no_hp, :alamat_rumah, :status_keluarga, :status_hunian
                            )
                        ');
                        $stmtInsert->execute([
                            'id_rt' => (int) $idRt,
                            'id_user' => $userId,
                            'nik' => $nik,
                            'no_kk' => $noKk,
                            'nama_lengkap' => $namaLengkap,
                            'no_hp' => $noHp !== '' ? $noHp : null,
                            'alamat_rumah' => $alamatRumah,
                            'status_keluarga' => $statusKeluarga,
                            'status_hunian' => $statusHunian,
                        ]);

                        header('Location: dashboard.php?status=saved');
                        exit;
                    }
                }
            } catch (PDOException $e) {
                if ($e->getCode() === '23000') {
                    $pesanError = 'NIK atau akun ini sudah terhubung dengan data kependudukan.';
                } else {
                    $pesanError = 'Gagal menyimpan data kependudukan: ' . $e->getMessage();
                }
            }
        }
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
                <span class="dash-kicker">Layanan Mandiri Warga</span>
                <h1 class="dash-title"><?= $profilWarga ? 'Edit Data Kependudukan' : 'Data Kependudukan' ?></h1>
                <p class="dash-subtitle">
                    Kelola data kependudukan Anda, mulai dari wilayah RT/RW, status keluarga & hunian
                </p>
            </div>

            <?php if ($pesanError !== ''): ?>
                <div class="dash-alert-error"><?= htmlspecialchars($pesanError) ?></div>
            <?php endif; ?>

            <section class="dash-card">
                <div class="dash-card-header-row">
                    <div>
                        <h2 class="dash-section-title">Form Data Kependudukan</h2>
                        <p class="dash-card-caption">Pastikan NIK, No KK, dan wilayah RT/RW sesuai data resmi</p>
                    </div>
                </div>

                <form method="POST" action="">
                    <input type="hidden" name="aksi_warga" value="simpan_profil">

                    <div class="dash-form-group">
                        <label for="id_rt">Pilih RT *</label>
                        <select id="id_rt" name="id_rt" required>
                            <option value="">-- Pilih RT --</option>
                            <?php foreach ($daftarRt as $rt): ?>
                                <option
                                    value="<?= htmlspecialchars((string) $rt['id_rt']) ?>"
                                    <?= (string) $idRt === (string) $rt['id_rt'] ? 'selected' : '' ?>
                                >
                                    RT <?= htmlspecialchars($rt['nomor_rt']) ?> / RW <?= htmlspecialchars($rt['nomor_rw']) ?> (<?= htmlspecialchars($rt['nama_wilayah']) ?>)
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="dash-form-group">
                        <label for="nik">NIK *</label>
                        <input
                            type="text"
                            id="nik"
                            name="nik"
                            maxlength="16"
                            pattern="[0-9]{16}"
                            value="<?= htmlspecialchars($nik) ?>"
                            placeholder="Contoh: 3204010101010001"
                            required
                        >
                        <small class="dash-help-text">16 digit angka.</small>
                    </div>

                    <div class="dash-form-group">
                        <label for="no_kk">No KK *</label>
                        <input
                            type="text"
                            id="no_kk"
                            name="no_kk"
                            maxlength="16"
                            pattern="[0-9]{16}"
                            value="<?= htmlspecialchars($noKk) ?>"
                            placeholder="Contoh: 3204010101010002"
                            required
                        >
                        <small class="dash-help-text">16 digit angka.</small>
                    </div>

                    <div class="dash-form-group">
                        <label for="nama_lengkap">Nama Lengkap *</label>
                        <input
                            type="text"
                            id="nama_lengkap"
                            name="nama_lengkap"
                            maxlength="120"
                            value="<?= htmlspecialchars($namaLengkap) ?>"
                            placeholder="Nama lengkap sesuai KTP"
                            required
                        >
                    </div>

                    <div class="dash-form-group">
                        <label for="no_hp">No HP</label>
                        <input
                            type="text"
                            id="no_hp"
                            name="no_hp"
                            maxlength="20"
                            value="<?= htmlspecialchars($noHp) ?>"
                            placeholder="Contoh: 081234567890"
                        >
                    </div>

                    <div class="dash-form-group">
                        <label for="alamat_rumah">Alamat Rumah *</label>
                        <textarea
                            id="alamat_rumah"
                            name="alamat_rumah"
                            rows="3"
                            placeholder="Alamat lengkap rumah"
                            required
                        ><?= htmlspecialchars($alamatRumah) ?></textarea>
                    </div>

                    <div class="dash-form-group">
                        <label for="status_keluarga">Status Keluarga *</label>
                        <select id="status_keluarga" name="status_keluarga" required>
                            <option value="">-- Pilih Status Keluarga --</option>
                            <option value="kepala_keluarga" <?= $statusKeluarga === 'kepala_keluarga' ? 'selected' : '' ?>>Kepala Keluarga</option>
                            <option value="istri" <?= $statusKeluarga === 'istri' ? 'selected' : '' ?>>Istri</option>
                            <option value="anak" <?= $statusKeluarga === 'anak' ? 'selected' : '' ?>>Anak</option>
                            <option value="lainnya" <?= $statusKeluarga === 'lainnya' ? 'selected' : '' ?>>Lainnya</option>
                        </select>
                    </div>

                    <div class="dash-form-group">
                        <label for="status_hunian">Status Hunian *</label>
                        <select id="status_hunian" name="status_hunian" required>
                            <option value="">-- Pilih Status Hunian --</option>
                            <option value="tetap" <?= $statusHunian === 'tetap' ? 'selected' : '' ?>>Tetap</option>
                            <option value="kontrak" <?= $statusHunian === 'kontrak' ? 'selected' : '' ?>>Kontrak</option>
                        </select>
                    </div>

                    <div class="dash-form-actions">
                        <button type="submit" class="dash-btn-primary">
                            <?= $profilWarga ? 'Simpan Perubahan' : 'Simpan' ?>
                        </button>
                        <a href="dashboard.php" class="dash-btn-cancel">Back</a>
                    </div>
                </form>

                <?php if ($profilWarga): ?>
                    <form method="POST" action="" onsubmit="return confirm('Yakin ingin menghapus data kependudukan Anda?');" class="dash-mt-12">
                        <input type="hidden" name="aksi_warga" value="hapus_profil">
                        <button type="submit" class="dash-btn-logout">Hapus</button>
                    </form>
                <?php endif; ?>
            </section>
        </main>
    </div>
</body>
</html>