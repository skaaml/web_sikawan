<?php
require_once __DIR__ . '/../auth_check.php';
require_role(['admin'], '../login.php', '../warga/dashboard.php');
require_once __DIR__ . '/../config/database.php';

if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

$pesanSukses = '';
$pesanError = '';

$editId = 0;
$idRt = '';
$idUser = '';
$nik = '';
$noKk = '';
$namaLengkap = '';
$noHp = '';
$alamatRumah = '';
$desa = '';
$kecamatan = '';
$provinsi = '';
$kodePos = '';
$statusKeluarga = '';
$statusHunian = '';

$allowedKeluarga = ['kepala_keluarga', 'istri', 'anak', 'lainnya'];
$allowedHunian = ['tetap', 'kontrak'];

// Mengambil daftar RT beserta RW-nya untuk dropdown
$daftarRt = $pdo->query('
    SELECT rt.id_rt, rt.nomor_rt, rw.nomor_rw, rw.nama_wilayah
    FROM rt
    INNER JOIN rw ON rt.id_rw = rw.id_rw
    ORDER BY rw.nomor_rw ASC, rt.nomor_rt ASC
')->fetchAll();

if (isset($_GET['edit']) && ctype_digit($_GET['edit'])) {
    $idCalonEdit = (int) $_GET['edit'];
    $stmtEdit = $pdo->prepare('SELECT * FROM warga WHERE id_warga = :id_warga LIMIT 1');
    $stmtEdit->execute(['id_warga' => $idCalonEdit]);
    $dataEdit = $stmtEdit->fetch();

    if ($dataEdit) {
        $editId = (int) $dataEdit['id_warga'];
        $idRt = (string) $dataEdit['id_rt'];
        $idUser = $dataEdit['id_user'] !== null ? (string) $dataEdit['id_user'] : '';
        $nik = $dataEdit['nik'];
        $noKk = $dataEdit['no_kk'];
        $namaLengkap = $dataEdit['nama_lengkap'];
        $noHp = $dataEdit['no_hp'] ?? '';
        $alamatRumah = $dataEdit['alamat_rumah'];
        $desa = $dataEdit['desa'] ?? '';
        $kecamatan = $dataEdit['kecamatan'] ?? '';
        $provinsi = $dataEdit['provinsi'] ?? '';
        $kodePos = $dataEdit['kode_pos'] ?? '';
        $statusKeluarga = $dataEdit['status_keluarga'];
        $statusHunian = $dataEdit['status_hunian'];
    } else {
        $pesanError = 'Data warga yang ingin diedit tidak ditemukan.';
    }
}

if (isset($_GET['status']) && $_GET['status'] === 'deleted') {
    $pesanSukses = 'Data warga berhasil dihapus.';
}

// Mengambil daftar users aktif
if ($editId > 0 && $idUser !== '' && ctype_digit($idUser)) {
    $stmtUsers = $pdo->prepare("
        SELECT id_user, username, role, status_aktif
        FROM users
        WHERE status_aktif = 'aktif' OR id_user = :id_user_edit
        ORDER BY username ASC
    ");
    $stmtUsers->execute(['id_user_edit' => (int) $idUser]);
    $daftarUsers = $stmtUsers->fetchAll();
} else {
    $daftarUsers = $pdo->query("
        SELECT id_user, username, role, status_aktif
        FROM users
        WHERE status_aktif = 'aktif'
        ORDER BY username ASC
    ")->fetchAll();
}

// Proses POST (Hapus / Tambah Baru / Update)
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $csrfToken = (string) ($_POST['csrf_token'] ?? '');
    $aksi = $_POST['aksi'] ?? 'tambah';

    if (!hash_equals($_SESSION['csrf_token'], $csrfToken)) {
        $pesanError = 'Token keamanan tidak valid. Muat ulang halaman lalu coba lagi.';
    } elseif ($aksi === 'hapus') {
        $hapusId = isset($_POST['id_warga']) && ctype_digit($_POST['id_warga']) ? (int) $_POST['id_warga'] : 0;
        if ($hapusId <= 0) {
            $pesanError = 'ID data warga tidak valid.';
        } else {
            try {
                $stmtHapus = $pdo->prepare('DELETE FROM warga WHERE id_warga = :id_warga');
                $stmtHapus->execute(['id_warga' => $hapusId]);

                if ($stmtHapus->rowCount() > 0) {
                    header('Location: warga.php?status=deleted');
                    exit;
                }
                $pesanError = 'Data warga tidak ditemukan atau sudah dihapus.';
            } catch (PDOException $e) {
                if ($e->getCode() === '23000') {
                    $pesanError = 'Data warga tidak bisa dihapus karena masih digunakan oleh tagihan, tunggakan, atau data terkait lainnya.';
                } else {
                    $pesanError = 'Gagal menghapus data warga: ' . $e->getMessage();
                }
            }
        }
    } else {
        $postId = isset($_POST['id_warga']) && ctype_digit($_POST['id_warga']) ? (int) $_POST['id_warga'] : 0;

        $idRt = trim($_POST['id_rt'] ?? '');
        $idUser = trim($_POST['id_user'] ?? '');
        $nik = trim($_POST['nik'] ?? '');
        $noKk = trim($_POST['no_kk'] ?? '');
        $namaLengkap = trim($_POST['nama_lengkap'] ?? '');
        $noHp = trim($_POST['no_hp'] ?? '');
        $alamatRumah = trim($_POST['alamat_rumah'] ?? '');
        $desa = trim($_POST['desa'] ?? '');
        $kecamatan = trim($_POST['kecamatan'] ?? '');
        $provinsi = trim($_POST['provinsi'] ?? '');
        $kodePos = preg_replace('/\D/', '', trim($_POST['kode_pos'] ?? ''));
        $statusKeluarga = trim($_POST['status_keluarga'] ?? '');
        $statusHunian = trim($_POST['status_hunian'] ?? '');

        if ($aksi === 'update' && $postId > 0) {
            $editId = $postId;
        }

        if (
            $idRt === '' ||
            $nik === '' ||
            $noKk === '' ||
            $namaLengkap === '' ||
            $alamatRumah === '' ||
            $desa === '' ||
            $kecamatan === '' ||
            $provinsi === '' ||
            $statusKeluarga === '' ||
            $statusHunian === ''
        ) {
            $pesanError = 'RT, NIK, No KK, Nama Lengkap, Alamat Rumah, Desa, Kecamatan, Provinsi, Status Keluarga, dan Status Hunian wajib diisi.';
        } elseif (!ctype_digit($idRt)) {
            $pesanError = 'Data RT tidak valid.';
        } elseif ($idUser !== '' && !ctype_digit($idUser)) {
            $pesanError = 'Data akun user tidak valid.';
        } elseif (!preg_match('/^[0-9]{16}$/', $nik)) {
            $pesanError = 'NIK harus terdiri dari tepat 16 digit angka.';
        } elseif (!preg_match('/^[0-9]{16}$/', $noKk)) {
            $pesanError = 'No KK harus terdiri dari tepat 16 digit angka.';
        } elseif (mb_strlen($namaLengkap) > 120) {
            $pesanError = 'Nama Lengkap maksimal 120 karakter.';
        } elseif ($noHp !== '' && !preg_match('/^[0-9+\-\s]{6,20}$/', $noHp)) {
            $pesanError = 'Format No HP tidak valid.';
        } elseif ($kodePos !== '' && !preg_match('/^[0-9]{5}$/', $kodePos)) {
            $pesanError = 'Kode Pos harus terdiri dari tepat 5 digit angka.';
        } elseif (!in_array($statusKeluarga, $allowedKeluarga, true)) {
            $pesanError = 'Status keluarga tidak valid.';
        } elseif (!in_array($statusHunian, $allowedHunian, true)) {
            $pesanError = 'Status hunian tidak valid.';
        } else {
            try {
                $cekRt = $pdo->prepare('SELECT id_rt FROM rt WHERE id_rt = :id_rt LIMIT 1');
                $cekRt->execute(['id_rt' => (int) $idRt]);

                $userValid = true;
                $userSudahDipakai = false;

                if ($idUser !== '') {
                    if ($aksi === 'update' && $postId > 0) {
                        $cekUser = $pdo->prepare("
                            SELECT id_user FROM users
                            WHERE id_user = :id_user
                              AND (
                                  status_aktif = 'aktif'
                                  OR id_user = (SELECT id_user FROM warga WHERE id_warga = :id_warga LIMIT 1)
                              )
                            LIMIT 1
                        ");
                        $cekUser->execute([
                            'id_user' => (int) $idUser,
                            'id_warga' => $postId,
                        ]);
                        $userValid = (bool) $cekUser->fetch();

                        if ($userValid) {
                            $cekDipakai = $pdo->prepare('SELECT id_warga FROM warga WHERE id_user = :id_user AND id_warga != :id_warga LIMIT 1');
                            $cekDipakai->execute([
                                'id_user' => (int) $idUser,
                                'id_warga' => $postId,
                            ]);
                            $userSudahDipakai = (bool) $cekDipakai->fetch();
                        }
                    } else {
                        $cekUser = $pdo->prepare("
                            SELECT id_user FROM users
                            WHERE id_user = :id_user AND status_aktif = 'aktif'
                            LIMIT 1
                        ");
                        $cekUser->execute(['id_user' => (int) $idUser]);
                        $userValid = (bool) $cekUser->fetch();

                        if ($userValid) {
                            $cekDipakai = $pdo->prepare('SELECT id_warga FROM warga WHERE id_user = :id_user LIMIT 1');
                            $cekDipakai->execute(['id_user' => (int) $idUser]);
                            $userSudahDipakai = (bool) $cekDipakai->fetch();
                        }
                    }
                }

                if (!$cekRt->fetch()) {
                    $pesanError = 'Data RT yang dipilih tidak ditemukan.';
                } elseif ($idUser !== '' && !$userValid) {
                    $pesanError = 'Akun user tidak ditemukan atau statusnya tidak aktif.';
                } elseif ($userSudahDipakai) {
                    $pesanError = 'Akun user tersebut sudah dihubungkan ke data warga lain.';
                } elseif ($aksi === 'update' && $postId > 0) {
                    $cekNik = $pdo->prepare('SELECT id_warga FROM warga WHERE nik = :nik AND id_warga != :id_warga LIMIT 1');
                    $cekNik->execute([
                        'nik' => $nik,
                        'id_warga' => $postId,
                    ]);

                    if ($cekNik->fetch()) {
                        $pesanError = 'NIK tersebut sudah digunakan oleh data warga lain.';
                    } else {
                        $stmt = $pdo->prepare('
                            UPDATE warga
                            SET id_rt = :id_rt,
                                id_user = :id_user,
                                nik = :nik,
                                no_kk = :no_kk,
                                nama_lengkap = :nama_lengkap,
                                no_hp = :no_hp,
                                alamat_rumah = :alamat_rumah,
                                desa = :desa,
                                kecamatan = :kecamatan,
                                provinsi = :provinsi,
                                kode_pos = :kode_pos,
                                status_keluarga = :status_keluarga,
                                status_hunian = :status_hunian
                            WHERE id_warga = :id_warga
                        ');
                        $stmt->execute([
                            'id_rt' => (int) $idRt,
                            'id_user' => $idUser !== '' ? (int) $idUser : null,
                            'nik' => $nik,
                            'no_kk' => $noKk,
                            'nama_lengkap' => $namaLengkap,
                            'no_hp' => $noHp !== '' ? $noHp : null,
                            'alamat_rumah' => $alamatRumah,
                            'desa' => $desa,
                            'kecamatan' => $kecamatan,
                            'provinsi' => $provinsi,
                            'kode_pos' => $kodePos !== '' ? $kodePos : null,
                            'status_keluarga' => $statusKeluarga,
                            'status_hunian' => $statusHunian,
                            'id_warga' => $postId,
                        ]);

                        $pesanSukses = 'Data warga berhasil diperbarui.';
                        $editId = 0;
                        $idRt = $idUser = $nik = $noKk = $namaLengkap = $noHp = '';
                        $alamatRumah = $desa = $kecamatan = $provinsi = $kodePos = '';
                        $statusKeluarga = $statusHunian = '';
                    }
                } else {
                    $cekNik = $pdo->prepare('SELECT id_warga FROM warga WHERE nik = :nik LIMIT 1');
                    $cekNik->execute(['nik' => $nik]);

                    if ($cekNik->fetch()) {
                        $pesanError = 'NIK tersebut sudah terdaftar.';
                    } else {
                        $stmt = $pdo->prepare('
                            INSERT INTO warga (
                                id_rt, id_user, nik, no_kk, nama_lengkap,
                                no_hp, alamat_rumah, desa, kecamatan, provinsi, kode_pos,
                                status_keluarga, status_hunian
                            ) VALUES (
                                :id_rt, :id_user, :nik, :no_kk, :nama_lengkap,
                                :no_hp, :alamat_rumah, :desa, :kecamatan, :provinsi, :kode_pos,
                                :status_keluarga, :status_hunian
                            )
                        ');
                        $stmt->execute([
                            'id_rt' => (int) $idRt,
                            'id_user' => $idUser !== '' ? (int) $idUser : null,
                            'nik' => $nik,
                            'no_kk' => $noKk,
                            'nama_lengkap' => $namaLengkap,
                            'no_hp' => $noHp !== '' ? $noHp : null,
                            'alamat_rumah' => $alamatRumah,
                            'desa' => $desa,
                            'kecamatan' => $kecamatan,
                            'provinsi' => $provinsi,
                            'kode_pos' => $kodePos !== '' ? $kodePos : null,
                            'status_keluarga' => $statusKeluarga,
                            'status_hunian' => $statusHunian,
                        ]);

                        $pesanSukses = 'Data warga berhasil disimpan ke database.';
                        $idRt = $idUser = $nik = $noKk = $namaLengkap = $noHp = '';
                        $alamatRumah = $desa = $kecamatan = $provinsi = $kodePos = '';
                        $statusKeluarga = $statusHunian = '';
                    }
                }
            } catch (PDOException $e) {
                if ($e->getCode() === '23000') {
                    $pesanError = 'NIK atau akun user tersebut sudah terdaftar.';
                } else {
                    $pesanError = 'Gagal menyimpan data: ' . $e->getMessage();
                }
            }
        }
    }
}

$daftarWarga = $pdo->query('
    SELECT w.*, rt.nomor_rt, rw.nomor_rw, rw.nama_wilayah, u.username
    FROM warga w
    INNER JOIN rt ON w.id_rt = rt.id_rt
    INNER JOIN rw ON rt.id_rw = rw.id_rw
    LEFT JOIN users u ON w.id_user = u.id_user
    ORDER BY w.id_warga ASC
')->fetchAll();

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
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Data Warga</title>
    <link rel="stylesheet" href="../assets/css/warga.css?v=5">
</head>
<body class="dash-body">
    <div class="dash-wrapper">
        <?php require_once __DIR__ . '/partials/navbar.php'; ?>

        <main class="dash-container">
            <div class="dash-page-heading">
                <span class="dash-kicker">Master Data Kependudukan</span>
                <h1 class="dash-title"><?= $editId > 0 ? 'Edit Data Warga' : 'Data Warga' ?></h1>
                <p class="dash-subtitle">
                    Kelola biodata warga, wilayah RT/RW, alamat rumah, status keluarga &amp; hunian, serta akun terhubung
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
                        <h2 class="dash-section-title"><?= $editId > 0 ? 'Form Edit Warga' : 'Form Input Warga' ?></h2>
                        <p class="dash-card-caption">Lengkapi kolom bertanda bintang (*)</p>
                    </div>
                    <?php if ($editId > 0): ?>
                        <span class="dash-card-tag">Mode Edit</span>
                    <?php endif; ?>
                </div>

                <form method="POST" action="">
                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_token']) ?>">
                    <input type="hidden" name="aksi" value="<?= $editId > 0 ? 'update' : 'tambah' ?>">
                    <input type="hidden" name="id_warga" value="<?= $editId ?>">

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
                        <label for="id_user">Akun User</label>
                        <select id="id_user" name="id_user">
                            <option value="">-- Tidak dihubungkan ke akun --</option>
                            <?php foreach ($daftarUsers as $usr): ?>
                                <option
                                    value="<?= htmlspecialchars((string) $usr['id_user']) ?>"
                                    <?= (string) $idUser === (string) $usr['id_user'] ? 'selected' : '' ?>
                                >
                                    <?= htmlspecialchars($usr['username']) ?> (<?= htmlspecialchars($usr['role']) ?>)
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="dash-form-group">
                        <label for="nik">NIK *</label>
                        <input type="text" id="nik" name="nik" maxlength="16" pattern="[0-9]{16}" value="<?= htmlspecialchars($nik) ?>" placeholder="Contoh: 3204010101010001" required>
                        <small class="dash-help-text">16 digit angka.</small>
                    </div>

                    <div class="dash-form-group">
                        <label for="no_kk">No KK *</label>
                        <input type="text" id="no_kk" name="no_kk" maxlength="16" pattern="[0-9]{16}" value="<?= htmlspecialchars($noKk) ?>" placeholder="Contoh: 3204010101010002" required>
                        <small class="dash-help-text">16 digit angka.</small>
                    </div>

                    <div class="dash-form-group">
                        <label for="nama_lengkap">Nama Lengkap *</label>
                        <input type="text" id="nama_lengkap" name="nama_lengkap" maxlength="120" value="<?= htmlspecialchars($namaLengkap) ?>" placeholder="Nama lengkap sesuai KTP" required>
                    </div>

                    <div class="dash-form-group">
                        <label for="no_hp">No HP</label>
                        <input type="text" id="no_hp" name="no_hp" maxlength="20" value="<?= htmlspecialchars($noHp) ?>" placeholder="Contoh: 081234567890">
                    </div>

                    <div class="dash-form-group">
                        <label for="alamat_rumah">Alamat Rumah *</label>
                        <textarea id="alamat_rumah" name="alamat_rumah" rows="3" placeholder="Contoh: Jl. Melati No. 10, Blok B2" required><?= htmlspecialchars($alamatRumah) ?></textarea>
                        <small class="dash-help-text">Nama jalan, nomor rumah, atau blok.</small>
                    </div>

                    <div class="dash-form-group">
                        <label for="desa">Desa / Kelurahan *</label>
                        <input type="text" id="desa" name="desa" maxlength="100" value="<?= htmlspecialchars($desa) ?>" placeholder="Contoh: Pamekaran" required>
                    </div>

                    <div class="dash-form-group">
                        <label for="kecamatan">Kecamatan *</label>
                        <input type="text" id="kecamatan" name="kecamatan" maxlength="100" value="<?= htmlspecialchars($kecamatan) ?>" placeholder="Contoh: Soreang" required>
                    </div>

                    <div class="dash-form-group">
                        <label for="provinsi">Provinsi *</label>
                        <input type="text" id="provinsi" name="provinsi" maxlength="100" value="<?= htmlspecialchars($provinsi) ?>" placeholder="Contoh: Jawa Barat" required>
                    </div>

                    <div class="dash-form-group">
                        <label for="kode_pos">Kode Pos</label>
                        <input type="text" id="kode_pos" name="kode_pos" maxlength="5" pattern="[0-9]{5}" value="<?= htmlspecialchars($kodePos) ?>" placeholder="Contoh: 40912">
                    </div>

                    <div class="dash-form-group">
                        <label for="status_keluarga">Status Keluarga *</label>
                        <select id="status_keluarga" name="status_keluarga" required>
                            <option value="">-- Pilih Status --</option>
                            <option value="kepala_keluarga" <?= $statusKeluarga === 'kepala_keluarga' ? 'selected' : '' ?>>Kepala Keluarga</option>
                            <option value="istri" <?= $statusKeluarga === 'istri' ? 'selected' : '' ?>>Istri</option>
                            <option value="anak" <?= $statusKeluarga === 'anak' ? 'selected' : '' ?>>Anak</option>
                            <option value="lainnya" <?= $statusKeluarga === 'lainnya' ? 'selected' : '' ?>>Lainnya</option>
                        </select>
                    </div>

                    <div class="dash-form-group">
                        <label for="status_hunian">Status Hunian *</label>
                        <select id="status_hunian" name="status_hunian" required>
                            <option value="">-- Pilih Status --</option>
                            <option value="tetap" <?= $statusHunian === 'tetap' ? 'selected' : '' ?>>Tetap</option>
                            <option value="kontrak" <?= $statusHunian === 'kontrak' ? 'selected' : '' ?>>Kontrak</option>
                        </select>
                    </div>

                    <div class="dash-form-actions">
                        <button type="submit" class="dash-btn-primary">
                            <?= $editId > 0 ? 'Update' : 'Simpan' ?>
                        </button>

                        <?php if ($editId > 0): ?>
                            <a href="warga.php" class="dash-btn-cancel">Cancel</a>
                        <?php endif; ?>

                        <a href="dashboard.php" class="dash-btn-cancel">Back</a>
                    </div>
                </form>
            </section>

            <section class="dash-card">
                <div class="dash-card-top">
                    <div>
                        <h2 class="dash-section-title">Daftar Data Warga</h2>
                        <p class="dash-card-caption">Seluruh data kependudukan warga yang terdaftar di sistem</p>
                    </div>
                    <div style="display:flex; align-items:center; gap:8px; flex-wrap:wrap;">
                        <a href="import_data.php" class="dash-btn-cancel">Import Data</a>
                        <span class="dash-card-tag"><?= count($daftarWarga) ?> Data</span>
                    </div>
                </div>

                <div class="dash-table-responsive">
                    <table class="dash-table dash-table-warga">
                        <thead>
                            <tr>
                                <th>No</th>
                                <th>RT / RW</th>
                                <th>NIK</th>
                                <th>No KK</th>
                                <th>Nama Lengkap</th>
                                <th>Status Keluarga</th>
                                <th>Status Hunian</th>
                                <th>No HP</th>
                                <th>Akun User</th>
                                <th>Alamat Rumah</th>
                                <th>Desa</th>
                                <th>Kecamatan</th>
                                <th>Provinsi</th>
                                <th>Kode Pos</th>
                                <th>Aksi</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (empty($daftarWarga)): ?>
                                <tr>
                                    <td colspan="15" class="dash-table-empty">Belum ada data warga.</td>
                                </tr>
                            <?php else: ?>
                                <?php foreach ($daftarWarga as $index => $warga): ?>
                                    <tr>
                                        <td><?= $index + 1 ?></td>
                                        <td>RT <?= htmlspecialchars($warga['nomor_rt']) ?> / RW <?= htmlspecialchars($warga['nomor_rw']) ?></td>
                                        <td><?= htmlspecialchars($warga['nik']) ?></td>
                                        <td><?= htmlspecialchars($warga['no_kk']) ?></td>
                                        <td><?= htmlspecialchars($warga['nama_lengkap']) ?></td>
                                        <td><?= htmlspecialchars($labelKeluarga[$warga['status_keluarga']] ?? $warga['status_keluarga']) ?></td>
                                        <td><?= htmlspecialchars($labelHunian[$warga['status_hunian']] ?? $warga['status_hunian']) ?></td>
                                        <td><?= htmlspecialchars($warga['no_hp'] ?? '-') ?></td>
                                        <td><?= htmlspecialchars($warga['username'] ?? '-') ?></td>
                                        <td><?= htmlspecialchars($warga['alamat_rumah']) ?></td>
                                        <td><?= htmlspecialchars($warga['desa'] ?? '-') ?></td>
                                        <td><?= htmlspecialchars($warga['kecamatan'] ?? '-') ?></td>
                                        <td><?= htmlspecialchars($warga['provinsi'] ?? '-') ?></td>
                                        <td><?= htmlspecialchars($warga['kode_pos'] ?? '-') ?></td>
                                        <td class="dash-aksi-cell">
                                            <a href="warga.php?edit=<?= (int) $warga['id_warga'] ?>" class="dash-btn-sm dash-btn-edit">Edit</a>
                                            <form
                                                method="POST"
                                                action=""
                                                style="display:inline;"
                                                onsubmit="return confirm('Yakin ingin menghapus data warga ini?');"
                                            >
                                                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_token']) ?>">
                                                <input type="hidden" name="aksi" value="hapus">
                                                <input type="hidden" name="id_warga" value="<?= (int) $warga['id_warga'] ?>">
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