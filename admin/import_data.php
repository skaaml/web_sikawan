<?php
require_once __DIR__ . '/../auth_check.php';
require_role(['admin'], '../login.php', '../warga/dashboard.php');
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../vendor/autoload.php';

use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

$templateHeaders = [
    'id_rt',
    'nik',
    'no_kk',
    'nama_lengkap',
    'no_hp',
    'alamat_rumah',
    'desa',
    'kecamatan',
    'provinsi',
    'kode_pos',
    'status_keluarga',
    'status_hunian',
];

// Download template XLSX
if (isset($_GET['download']) && $_GET['download'] === 'template') {
    $spreadsheet = new Spreadsheet();
    $sheet = $spreadsheet->getActiveSheet();
    $sheet->setTitle('Data Warga');

    $sheet->fromArray($templateHeaders, null, 'A1');
    $sheet->fromArray([
        '1',
        '3204010101010001',
        '3204010101010002',
        'Budi Santoso',
        '081234567890',
        'Jl. Melati No. 10',
        'Katapang',
        'Katapang',
        'Jawa Barat',
        '40921',
        'kepala_keluarga',
        'tetap',
    ], null, 'A2');

    // Paksa NIK, No KK, No HP, Kode Pos sebagai teks agar 0 di depan tidak hilang
    foreach (['B2', 'C2', 'E2', 'J2'] as $coord) {
        $sheet->setCellValueExplicit(
            $coord,
            (string) $sheet->getCell($coord)->getValue(),
            \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING
        );
    }

    header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
    header('Content-Disposition: attachment; filename="template_import_data.xlsx"');
    header('Cache-Control: max-age=0');

    $writer = new Xlsx($spreadsheet);
    $writer->save('php://output');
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

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_FILES['file_xlsx'])) {
    $csrfPost = $_POST['csrf_token'] ?? '';
    $file = $_FILES['file_xlsx'];
    $ext = strtolower(pathinfo($file['name'] ?? '', PATHINFO_EXTENSION));

    if (!hash_equals($_SESSION['csrf_token'], (string) $csrfPost)) {
        $pesanError = 'Token keamanan tidak valid. Muat ulang halaman lalu coba lagi.';
    } elseif ($file['error'] !== UPLOAD_ERR_OK) {
        $pesanError = 'Gagal mengunggah file. Silakan coba lagi.';
    } elseif ($ext !== 'xlsx') {
        $pesanError = 'Format file harus .xlsx. Gunakan template Excel yang tersedia.';
    } else {
        try {
            $reader = IOFactory::createReader('Xlsx');
            $reader->setReadDataOnly(true);
            $spreadsheet = $reader->load($file['tmp_name']);
            $sheet = $spreadsheet->getActiveSheet();
            $rows = $sheet->toArray(null, true, true, false);

            if (count($rows) < 2) {
                $pesanError = 'File .xlsx kosong atau tidak memiliki baris data.';
            } else {
                $cekNik = $pdo->prepare('SELECT id_warga FROM warga WHERE nik = :nik LIMIT 1');
                $stmtInsert = $pdo->prepare('
                    INSERT INTO warga (
                        id_rt, id_user, nik, no_kk, nama_lengkap,
                        no_hp, alamat_rumah, desa, kecamatan, provinsi, kode_pos,
                        status_keluarga, status_hunian
                    ) VALUES (
                        :id_rt, NULL, :nik, :no_kk, :nama_lengkap,
                        :no_hp, :alamat_rumah, :desa, :kecamatan, :provinsi, :kode_pos,
                        :status_keluarga, :status_hunian
                    )
                ');

                foreach ($rows as $idx => $row) {
                    $barisKe = $idx + 1;
                    if ($barisKe === 1) {
                        continue; // Lewati header
                    }

                    $row = array_pad($row, 12, '');
                    $gabungan = trim(implode('', array_map(static fn($v) => (string) ($v ?? ''), $row)));
                    if ($gabungan === '') {
                        continue;
                    }

                    $idRt = trim((string) ($row[0] ?? ''));
                    $nik = preg_replace('/\D/', '', trim((string) ($row[1] ?? '')));
                    $noKk = preg_replace('/\D/', '', trim((string) ($row[2] ?? '')));
                    $namaLengkap = trim((string) ($row[3] ?? ''));
                    $noHp = trim((string) ($row[4] ?? ''));
                    $alamatRumah = trim((string) ($row[5] ?? ''));
                    $desa = trim((string) ($row[6] ?? ''));
                    $kecamatan = trim((string) ($row[7] ?? ''));
                    $provinsi = trim((string) ($row[8] ?? ''));
                    $kodePos = preg_replace('/\D/', '', trim((string) ($row[9] ?? '')));
                    $statusKeluarga = strtolower(trim((string) ($row[10] ?? '')));
                    $statusHunian = strtolower(trim((string) ($row[11] ?? '')));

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
                        $daftarGagal[] = "Baris $barisKe: Nama Lengkap dan Alamat Rumah wajib diisi.";
                        continue;
                    }
                    if ($desa === '' || $kecamatan === '' || $provinsi === '') {
                        $daftarGagal[] = "Baris $barisKe ($namaLengkap): Desa, Kecamatan, dan Provinsi wajib diisi.";
                        continue;
                    }
                    if ($kodePos !== '' && !preg_match('/^[0-9]{5}$/', $kodePos)) {
                        $daftarGagal[] = "Baris $barisKe ($namaLengkap): Kode Pos harus 5 digit.";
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
                            'desa' => $desa,
                            'kecamatan' => $kecamatan,
                            'provinsi' => $provinsi,
                            'kode_pos' => $kodePos !== '' ? $kodePos : null,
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
                    $pesanError = 'Tidak ada baris data yang ditemukan di dalam file .xlsx.';
                }
            }
        } catch (\Throwable $e) {
            $pesanError = 'File .xlsx tidak dapat dibaca: ' . $e->getMessage();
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
                <span class="dash-kicker">Data Kependudukan</span>
                <h1 class="dash-title">Import Data Warga</h1>
                <p class="dash-subtitle">
                    Unggah file Excel (.xlsx) untuk memasukkan data warga dan memetakan wilayahnya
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
                        <h2 class="dash-section-title">Upload File</h2>
                        <p class="dash-card-caption">Gunakan template agar urutan kolom dan format kode sesuai.</p>
                    </div>
                    <a href="import_data.php?download=template" class="dash-btn-cancel">Download Template</a>
                </div>

                <form method="POST" action="" enctype="multipart/form-data">
                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_token']) ?>">
                    <div class="dash-form-group">
                        <label for="file_xlsx">Pilih File (.xlsx) *</label>
                        <input type="file" id="file_xlsx" name="file_xlsx" accept=".xlsx" required>
                    </div>

                    <div class="dash-form-actions">
                        <button type="submit" class="dash-btn-primary">Import Now</button>
                        <a href="warga.php" class="dash-btn-cancel">Back</a>
                    </div>
                </form>
            </section>

            <section class="dash-card">
                <div class="dash-card-top">
                    <div>
                        <h2 class="dash-section-title">Panduan Kode Wilayah (RT/RW)</h2>
                        <p class="dash-card-caption">Isi kolom <strong>id_rt</strong> pada template menggunakan kode di bawah agar data masuk ke unit yang tepat.</p>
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