<?php
require_once __DIR__ . '/../auth_check.php';
require_role(['admin'], '../login.php', '../warga/dashboard.php');
require_once __DIR__ . '/../config/database.php';

// Download template CSV
if (isset($_GET['download']) && $_GET['download'] === 'template') {
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="template_import_data.csv"');

    $out = fopen('php://output', 'w');
    fputcsv($out, [
        'id_rt',
        'nik',
        'no_kk',
        'nama_lengkap',
        'no_hp',
        'alamat_rumah',
        'status_keluarga',
        'status_hunian',
    ]);
    // Contoh 1 baris (boleh dihapus/diganti saat isi data asli)
    fputcsv($out, [
        '1',
        '3204010101010001',
        '3204010101010002',
        'Budi Santoso',
        '081234567890',
        'Jl. Melati No. 10',
        'kepala_keluarga',
        'tetap',
    ]);
    fclose($out);
    exit;
}

$pesanSukses = '';
$pesanError = '';
$daftarGagal = [];
$jumlahBerhasil = 0;

$allowedKeluarga = ['kepala_keluarga', 'istri', 'anak', 'lainnya'];
$allowedHunian = ['tetap', 'kontrak'];

// Ambil daftar RT agar admin bisa cek id_rt yang valid
$daftarRt = $pdo->query('
    SELECT rt.id_rt, rt.nomor_rt, rw.nomor_rw, rw.nama_wilayah
    FROM rt
    INNER JOIN rw ON rt.id_rw = rw.id_rw
    ORDER BY rw.nomor_rw ASC, rt.nomor_rt ASC
')->fetchAll();

$rtValidIds = array_map(static fn($r) => (int) $r['id_rt'], $daftarRt);

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_FILES['file_csv'])) {
    $file = $_FILES['file_csv'];
    $ext = strtolower(pathinfo($file['name'] ?? '', PATHINFO_EXTENSION));

    if ($file['error'] !== UPLOAD_ERR_OK) {
        $pesanError = 'Gagal mengunggah file. Silakan coba lagi.';
    } elseif ($ext !== 'csv') {
        $pesanError = 'Format file harus .csv (dari Excel, pilih Save As → CSV).';
    } else {
        $handle = fopen($file['tmp_name'], 'r');
        if ($handle === false) {
            $pesanError = 'File CSV tidak dapat dibaca.';
        } else {
            // Deteksi pemisah koma (,) atau titik koma (;) dari Excel Indonesia
            $firstLine = fgets($handle);
            $delimiter = (substr_count((string) $firstLine, ';') > substr_count((string) $firstLine, ',')) ? ';' : ',';
            rewind($handle);

            // Lewati baris header
            $header = fgetcsv($handle, 0, $delimiter);
            if (!$header || count($header) < 8) {
                $pesanError = 'Format kolom CSV tidak sesuai. Gunakan template yang tersedia.';
            } else {
                $cekNik = $pdo->prepare('SELECT id_warga FROM warga WHERE nik = :nik LIMIT 1');
                $stmtInsert = $pdo->prepare('
                    INSERT INTO warga (
                        id_rt, id_user, nik, no_kk, nama_lengkap,
                        no_hp, alamat_rumah, status_keluarga, status_hunian
                    ) VALUES (
                        :id_rt, NULL, :nik, :no_kk, :nama_lengkap,
                        :no_hp, :alamat_rumah, :status_keluarga, :status_hunian
                    )
                ');

                $barisKe = 1;
                while (($row = fgetcsv($handle, 0, $delimiter)) !== false) {
                    $barisKe++;
                    if (count($row) < 8 || trim(implode('', $row)) === '') {
                        continue;
                    }

                    $idRt = trim($row[0]);
                    $nik = preg_replace('/\D/', '', trim($row[1]));
                    $noKk = preg_replace('/\D/', '', trim($row[2]));
                    $namaLengkap = trim($row[3]);
                    $noHp = trim($row[4]);
                    $alamatRumah = trim($row[5]);
                    $statusKeluarga = strtolower(trim($row[6]));
                    $statusHunian = strtolower(trim($row[7]));

                    if (!ctype_digit($idRt) || !in_array((int) $idRt, $rtValidIds, true)) {
                        $daftarGagal[] = "Baris $barisKe ($namaLengkap): id_rt '$idRt' tidak ditemukan.";
                        continue;
                    }
                    if (!preg_match('/^[0-9]{16}$/', $nik)) {
                        $daftarGagal[] = "Baris $barisKe ($namaLengkap): NIK harus 16 digit.";
                        continue;
                    }
                    if (!preg_match('/^[0-9]{16}$/', $noKk)) {
                        $daftarGagal[] = "Baris $barisKe ($namaLengkap): No KK harus 16 digit.";
                        continue;
                    }
                    if ($namaLengkap === '' || $alamatRumah === '') {
                        $daftarGagal[] = "Baris $barisKe: Nama Lengkap dan Alamat wajib diisi.";
                        continue;
                    }
                    if (!in_array($statusKeluarga, $allowedKeluarga, true)) {
                        $daftarGagal[] = "Baris $barisKe ($namaLengkap): status_keluarga '$statusKeluarga' tidak valid.";
                        continue;
                    }
                    if (!in_array($statusHunian, $allowedHunian, true)) {
                        $daftarGagal[] = "Baris $barisKe ($namaLengkap): status_hunian '$statusHunian' tidak valid.";
                        continue;
                    }

                    $cekNik->execute(['nik' => $nik]);
                    if ($cekNik->fetch()) {
                        $daftarGagal[] = "Baris $barisKe ($namaLengkap): NIK $nik sudah terdaftar (dilewati).";
                        continue;
                    }

                    try {
                        $stmtInsert->execute([
                            'id_rt' => (int) $idRt,
                            'nik' => $nik,
                            'no_kk' => $noKk,
                            'nama_lengkap' => $namaLengkap,
                            'no_hp' => $noHp !== '' ? $noHp : null,
                            'alamat_rumah' => $alamatRumah,
                            'status_keluarga' => $statusKeluarga,
                            'status_hunian' => $statusHunian,
                        ]);
                        $jumlahBerhasil++;
                    } catch (PDOException $e) {
                        $daftarGagal[] = "Baris $barisKe ($namaLengkap): gagal simpan (" . $e->getMessage() . ").";
                    }
                }

                if ($jumlahBerhasil > 0) {
                    $pesanSukses = "Berhasil mengimpor $jumlahBerhasil data warga.";
                } elseif (empty($daftarGagal)) {
                    $pesanError = 'Tidak ada baris data yang ditemukan di dalam file CSV.';
                }
            }
            fclose($handle);
        }
    }
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Import Data Warga</title>
    <link rel="stylesheet" href="../assets/css/warga.css?v=1">
</head>
<body class="dash-body">
    <div class="dash-wrapper">
        <?php require_once __DIR__ . '/partials/navbar.php'; ?>

        <main class="dash-container">
            <div class="dash-page-heading">
                <span class="dash-kicker">Migrasi Data</span>
                <h1 class="dash-title">Import Data Warga</h1>
                <p class="dash-subtitle">
                    Unggah file CSV dari Excel untuk memasukkan banyak data warga sekaligus tanpa input manual
                </p>
            </div>

            <?php if ($pesanSukses !== ''): ?>
                <div class="dash-alert-success"><?= htmlspecialchars($pesanSukses) ?></div>
            <?php endif; ?>

            <?php if ($pesanError !== ''): ?>
                <div class="dash-alert-error"><?= htmlspecialchars($pesanError) ?></div>
            <?php endif; ?>

            <?php if (!empty($daftarGagal)): ?>
                <div class="dash-alert-error">
                    <strong>Beberapa baris dilewati / gagal:</strong>
                    <ul style="margin:6px 0 0 18px; padding:0;">
                        <?php foreach ($daftarGagal as $err): ?>
                            <li><?= htmlspecialchars($err) ?></li>
                        <?php endforeach; ?>
                    </ul>
                </div>
            <?php endif; ?>

            <section class="dash-card">
                <div class="dash-card-top">
                    <div>
                        <h2 class="dash-section-title">Upload File CSV</h2>
                        <p class="dash-card-caption">Unduh template terlebih dahulu agar urutan kolom sesuai</p>
                    </div>
                    <a href="import_data.php?download=template" class="dash-btn-cancel">Download Template CSV</a>
                </div>

                <form method="POST" action="" enctype="multipart/form-data">
                    <div class="dash-form-group">
                        <label for="file_csv">Pilih File CSV (.csv) *</label>
                        <input type="file" id="file_csv" name="file_csv" accept=".csv" required>
                        <small class="dash-help-text">
                            Kolom: id_rt, nik, no_kk, nama_lengkap, no_hp, alamat_rumah, status_keluarga (kepala_keluarga/istri/anak/lainnya), status_hunian (tetap/kontrak).
                        </small>
                    </div>

                    <div class="dash-form-actions">
                        <button type="submit" class="dash-btn-primary">Import Sekarang</button>
                        <a href="warga.php" class="dash-btn-cancel">Kembali ke Data Warga</a>
                    </div>
                </form>
            </section>

            <section class="dash-card">
                <div class="dash-card-top">
                    <div>
                        <h2 class="dash-section-title">Referensi ID RT</h2>
                        <p class="dash-card-caption">Gunakan angka ID RT berikut pada kolom <strong>id_rt</strong> di Excel/CSV</p>
                    </div>
                </div>
                <div class="dash-table-responsive">
                    <table class="dash-table" style="min-width:400px;">
                        <thead>
                            <tr>
                                <th>ID RT</th>
                                <th>RT / RW</th>
                                <th>Nama Wilayah</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($daftarRt as $rt): ?>
                                <tr>
                                    <td><strong><?= htmlspecialchars((string) $rt['id_rt']) ?></strong></td>
                                    <td>RT <?= htmlspecialchars($rt['nomor_rt']) ?> / RW <?= htmlspecialchars($rt['nomor_rw']) ?></td>
                                    <td><?= htmlspecialchars($rt['nama_wilayah'] ?? '-') ?></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </section>
        </main>
    </div>
</body>
</html>