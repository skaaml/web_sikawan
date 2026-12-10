-- phpMyAdmin SQL Dump
-- version 5.2.1
-- https://www.phpmyadmin.net/
--
-- Host: 127.0.0.1
-- Generation Time: Dec 10, 2026 at 04:17 AM
-- Server version: 10.4.32-MariaDB
-- PHP Version: 8.2.12

SET SQL_MODE = "NO_AUTO_VALUE_ON_ZERO";
START TRANSACTION;
SET time_zone = "+00:00";


/*!40101 SET @OLD_CHARACTER_SET_CLIENT=@@CHARACTER_SET_CLIENT */;
/*!40101 SET @OLD_CHARACTER_SET_RESULTS=@@CHARACTER_SET_RESULTS */;
/*!40101 SET @OLD_COLLATION_CONNECTION=@@COLLATION_CONNECTION */;
/*!40101 SET NAMES utf8mb4 */;

--
-- Database: `sikawan_db`
--

-- --------------------------------------------------------

--
-- Table structure for table `kategori_kas`
--

CREATE TABLE `kategori_kas` (
  `id_kategori` bigint(20) UNSIGNED NOT NULL,
  `nama_kategori` varchar(100) NOT NULL,
  `tipe` enum('pemasukan','pengeluaran') NOT NULL,
  `cakupan` enum('rt','rw') NOT NULL,
  `nominal_default` decimal(12,2) NOT NULL DEFAULT 0.00
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `laporan_keuangan`
--

CREATE TABLE `laporan_keuangan` (
  `id_laporan` bigint(20) UNSIGNED NOT NULL,
  `id_rt` bigint(20) UNSIGNED DEFAULT NULL,
  `id_rw` bigint(20) UNSIGNED DEFAULT NULL,
  `periode_bulan` tinyint(3) UNSIGNED NOT NULL,
  `periode_tahun` smallint(5) UNSIGNED NOT NULL,
  `saldo_awal` decimal(12,2) NOT NULL DEFAULT 0.00,
  `total_pemasukan` decimal(12,2) NOT NULL DEFAULT 0.00,
  `total_pengeluaran` decimal(12,2) NOT NULL DEFAULT 0.00,
  `saldo_akhir` decimal(12,2) NOT NULL DEFAULT 0.00,
  `status_laporan` enum('draft','final') NOT NULL DEFAULT 'draft',
  `dibuat_oleh` bigint(20) UNSIGNED NOT NULL,
  `tanggal_dibuat` datetime NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `notifikasi`
--

CREATE TABLE `notifikasi` (
  `id_notifikasi` bigint(20) UNSIGNED NOT NULL,
  `id_user` bigint(20) UNSIGNED NOT NULL,
  `judul` varchar(150) NOT NULL,
  `pesan` text NOT NULL,
  `status_baca` enum('belum_dibaca','dibaca') NOT NULL DEFAULT 'belum_dibaca',
  `tanggal_dibuat` datetime NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `pembayaran_iuran`
--

CREATE TABLE `pembayaran_iuran` (
  `id_pembayaran` bigint(20) UNSIGNED NOT NULL,
  `id_tagihan` bigint(20) UNSIGNED NOT NULL,
  `id_tunggakan` bigint(20) UNSIGNED DEFAULT NULL,
  `tanggal_bayar` datetime NOT NULL,
  `jumlah_bayar` decimal(12,2) NOT NULL,
  `metode_bayar` enum('tunai','transfer','e_wallet') NOT NULL,
  `bukti_bayar` varchar(255) DEFAULT NULL,
  `status_verifikasi` enum('menunggu','valid','ditolak') NOT NULL DEFAULT 'menunggu',
  `diverifikasi_oleh` bigint(20) UNSIGNED DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `pengumuman_kas`
--

CREATE TABLE `pengumuman_kas` (
  `id_pengumuman` bigint(20) UNSIGNED NOT NULL,
  `id_rt` bigint(20) UNSIGNED DEFAULT NULL,
  `id_rw` bigint(20) UNSIGNED DEFAULT NULL,
  `periode_bulan` tinyint(3) UNSIGNED DEFAULT NULL,
  `periode_tahun` smallint(5) UNSIGNED DEFAULT NULL,
  `judul` varchar(150) NOT NULL,
  `ringkasan` text NOT NULL,
  `dipublikasikan_oleh` bigint(20) UNSIGNED NOT NULL,
  `tanggal_publish` datetime NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `rt`
--

CREATE TABLE `rt` (
  `id_rt` bigint(20) UNSIGNED NOT NULL,
  `id_rw` bigint(20) UNSIGNED NOT NULL,
  `nomor_rt` varchar(10) NOT NULL,
  `ketua_rt` varchar(100) NOT NULL,
  `bendahara_rt` varchar(100) DEFAULT NULL,
  `keterangan` text DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `rw`
--

CREATE TABLE `rw` (
  `id_rw` bigint(20) UNSIGNED NOT NULL,
  `nomor_rw` varchar(10) NOT NULL,
  `nama_wilayah` varchar(100) NOT NULL,
  `ketua_rw` varchar(100) NOT NULL,
  `keterangan` text DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `tagihan_iuran`
--

CREATE TABLE `tagihan_iuran` (
  `id_tagihan` bigint(20) UNSIGNED NOT NULL,
  `id_warga` bigint(20) UNSIGNED NOT NULL,
  `id_kategori` bigint(20) UNSIGNED NOT NULL,
  `periode_bulan` tinyint(3) UNSIGNED NOT NULL,
  `periode_tahun` smallint(5) UNSIGNED NOT NULL,
  `nominal_tagihan` decimal(12,2) NOT NULL,
  `tanggal_jatuh_tempo` date NOT NULL,
  `status_tagihan` enum('belum_bayar','lunas','menunggak') NOT NULL DEFAULT 'belum_bayar'
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `transaksi_kas`
--

CREATE TABLE `transaksi_kas` (
  `id_transaksi` bigint(20) UNSIGNED NOT NULL,
  `id_rt` bigint(20) UNSIGNED DEFAULT NULL,
  `id_rw` bigint(20) UNSIGNED DEFAULT NULL,
  `id_kategori` bigint(20) UNSIGNED NOT NULL,
  `id_pembayaran` bigint(20) UNSIGNED DEFAULT NULL,
  `jenis` enum('masuk','keluar') NOT NULL,
  `tanggal_transaksi` date NOT NULL,
  `nominal` decimal(12,2) NOT NULL,
  `keterangan` text DEFAULT NULL,
  `dicatat_oleh` bigint(20) UNSIGNED NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `tunggakan_iuran`
--

CREATE TABLE `tunggakan_iuran` (
  `id_tunggakan` bigint(20) UNSIGNED NOT NULL,
  `id_tagihan` bigint(20) UNSIGNED NOT NULL,
  `id_warga` bigint(20) UNSIGNED NOT NULL,
  `sisa_tagihan` decimal(12,2) NOT NULL,
  `denda` decimal(12,2) NOT NULL DEFAULT 0.00,
  `jumlah_hari_terlambat` int(10) UNSIGNED NOT NULL DEFAULT 0,
  `status_tunggakan` enum('belum_lunas','dicicil','lunas') NOT NULL DEFAULT 'belum_lunas',
  `tanggal_update` datetime NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `users`
--

CREATE TABLE `users` (
  `id_user` bigint(20) UNSIGNED NOT NULL,
  `username` varchar(50) NOT NULL,
  `email` varchar(100) DEFAULT NULL,
  `password_hash` varchar(255) NOT NULL,
  `role` enum('admin','warga') NOT NULL,
  `status_aktif` enum('aktif','nonaktif') NOT NULL DEFAULT 'aktif',
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `users`
--

INSERT INTO `users` (`id_user`, `username`, `email`, `password_hash`, `role`, `status_aktif`, `created_at`) VALUES
(1, 'admin', 'admin123@gmail.com', '$2y$10$mBKo9TGuCL1E/rpMfcKUB.3gPdETYt7QZfaHMLe9vj4ezCDjhvvb.', 'admin', 'aktif', '2026-12-03 09:51:31');

-- --------------------------------------------------------

--
-- Table structure for table `warga`
--

CREATE TABLE `warga` (
  `id_warga` bigint(20) UNSIGNED NOT NULL,
  `id_rt` bigint(20) UNSIGNED NOT NULL,
  `id_user` bigint(20) UNSIGNED DEFAULT NULL,
  `nik` char(16) NOT NULL,
  `no_kk` char(16) NOT NULL,
  `nama_lengkap` varchar(120) NOT NULL,
  `no_hp` varchar(20) DEFAULT NULL,
  `alamat_rumah` text NOT NULL,
  `status_keluarga` enum('kepala_keluarga','istri','anak','lainnya') NOT NULL,
  `status_hunian` enum('tetap','kontrak') NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Indexes for dumped tables
--

--
-- Indexes for table `kategori_kas`
--
ALTER TABLE `kategori_kas`
  ADD PRIMARY KEY (`id_kategori`);

--
-- Indexes for table `laporan_keuangan`
--
ALTER TABLE `laporan_keuangan`
  ADD PRIMARY KEY (`id_laporan`),
  ADD KEY `fk_laporan_rt` (`id_rt`),
  ADD KEY `fk_laporan_rw` (`id_rw`),
  ADD KEY `fk_laporan_pembuat` (`dibuat_oleh`);

--
-- Indexes for table `notifikasi`
--
ALTER TABLE `notifikasi`
  ADD PRIMARY KEY (`id_notifikasi`),
  ADD KEY `fk_notifikasi_user` (`id_user`);

--
-- Indexes for table `pembayaran_iuran`
--
ALTER TABLE `pembayaran_iuran`
  ADD PRIMARY KEY (`id_pembayaran`),
  ADD KEY `fk_pembayaran_tagihan` (`id_tagihan`),
  ADD KEY `fk_pembayaran_tunggakan` (`id_tunggakan`),
  ADD KEY `fk_pembayaran_verifikator` (`diverifikasi_oleh`);

--
-- Indexes for table `pengumuman_kas`
--
ALTER TABLE `pengumuman_kas`
  ADD PRIMARY KEY (`id_pengumuman`),
  ADD KEY `fk_pengumuman_rt` (`id_rt`),
  ADD KEY `fk_pengumuman_rw` (`id_rw`),
  ADD KEY `fk_pengumuman_publisher` (`dipublikasikan_oleh`);

--
-- Indexes for table `rt`
--
ALTER TABLE `rt`
  ADD PRIMARY KEY (`id_rt`),
  ADD UNIQUE KEY `uq_rt_rw_nomor` (`id_rw`,`nomor_rt`);

--
-- Indexes for table `rw`
--
ALTER TABLE `rw`
  ADD PRIMARY KEY (`id_rw`),
  ADD UNIQUE KEY `uq_rw_nomor` (`nomor_rw`);

--
-- Indexes for table `tagihan_iuran`
--
ALTER TABLE `tagihan_iuran`
  ADD PRIMARY KEY (`id_tagihan`),
  ADD UNIQUE KEY `uq_tagihan_warga_kat_periode` (`id_warga`,`id_kategori`,`periode_bulan`,`periode_tahun`),
  ADD KEY `fk_tagihan_kategori` (`id_kategori`);

--
-- Indexes for table `transaksi_kas`
--
ALTER TABLE `transaksi_kas`
  ADD PRIMARY KEY (`id_transaksi`),
  ADD KEY `fk_transaksi_rt` (`id_rt`),
  ADD KEY `fk_transaksi_rw` (`id_rw`),
  ADD KEY `fk_transaksi_kategori` (`id_kategori`),
  ADD KEY `fk_transaksi_pembayaran` (`id_pembayaran`),
  ADD KEY `fk_transaksi_pencatat` (`dicatat_oleh`);

--
-- Indexes for table `tunggakan_iuran`
--
ALTER TABLE `tunggakan_iuran`
  ADD PRIMARY KEY (`id_tunggakan`),
  ADD UNIQUE KEY `uq_tunggakan_tagihan` (`id_tagihan`),
  ADD KEY `fk_tunggakan_warga` (`id_warga`);

--
-- Indexes for table `users`
--
ALTER TABLE `users`
  ADD PRIMARY KEY (`id_user`),
  ADD UNIQUE KEY `uq_users_username` (`username`),
  ADD UNIQUE KEY `uq_users_email` (`email`);

--
-- Indexes for table `warga`
--
ALTER TABLE `warga`
  ADD PRIMARY KEY (`id_warga`),
  ADD UNIQUE KEY `uq_warga_nik` (`nik`),
  ADD UNIQUE KEY `uq_warga_id_user` (`id_user`),
  ADD KEY `fk_warga_rt` (`id_rt`);

--
-- AUTO_INCREMENT for dumped tables
--

--
-- AUTO_INCREMENT for table `kategori_kas`
--
ALTER TABLE `kategori_kas`
  MODIFY `id_kategori` bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `laporan_keuangan`
--
ALTER TABLE `laporan_keuangan`
  MODIFY `id_laporan` bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `notifikasi`
--
ALTER TABLE `notifikasi`
  MODIFY `id_notifikasi` bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `pembayaran_iuran`
--
ALTER TABLE `pembayaran_iuran`
  MODIFY `id_pembayaran` bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `pengumuman_kas`
--
ALTER TABLE `pengumuman_kas`
  MODIFY `id_pengumuman` bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `rt`
--
ALTER TABLE `rt`
  MODIFY `id_rt` bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `rw`
--
ALTER TABLE `rw`
  MODIFY `id_rw` bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `tagihan_iuran`
--
ALTER TABLE `tagihan_iuran`
  MODIFY `id_tagihan` bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `transaksi_kas`
--
ALTER TABLE `transaksi_kas`
  MODIFY `id_transaksi` bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `tunggakan_iuran`
--
ALTER TABLE `tunggakan_iuran`
  MODIFY `id_tunggakan` bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `users`
--
ALTER TABLE `users`
  MODIFY `id_user` bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=7;

--
-- AUTO_INCREMENT for table `warga`
--
ALTER TABLE `warga`
  MODIFY `id_warga` bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT;

--
-- Constraints for dumped tables
--

--
-- Constraints for table `laporan_keuangan`
--
ALTER TABLE `laporan_keuangan`
  ADD CONSTRAINT `fk_laporan_pembuat` FOREIGN KEY (`dibuat_oleh`) REFERENCES `users` (`id_user`) ON UPDATE CASCADE,
  ADD CONSTRAINT `fk_laporan_rt` FOREIGN KEY (`id_rt`) REFERENCES `rt` (`id_rt`) ON DELETE SET NULL ON UPDATE CASCADE,
  ADD CONSTRAINT `fk_laporan_rw` FOREIGN KEY (`id_rw`) REFERENCES `rw` (`id_rw`) ON DELETE SET NULL ON UPDATE CASCADE;

--
-- Constraints for table `notifikasi`
--
ALTER TABLE `notifikasi`
  ADD CONSTRAINT `fk_notifikasi_user` FOREIGN KEY (`id_user`) REFERENCES `users` (`id_user`) ON DELETE CASCADE ON UPDATE CASCADE;

--
-- Constraints for table `pembayaran_iuran`
--
ALTER TABLE `pembayaran_iuran`
  ADD CONSTRAINT `fk_pembayaran_tagihan` FOREIGN KEY (`id_tagihan`) REFERENCES `tagihan_iuran` (`id_tagihan`) ON UPDATE CASCADE,
  ADD CONSTRAINT `fk_pembayaran_tunggakan` FOREIGN KEY (`id_tunggakan`) REFERENCES `tunggakan_iuran` (`id_tunggakan`) ON DELETE SET NULL ON UPDATE CASCADE,
  ADD CONSTRAINT `fk_pembayaran_verifikator` FOREIGN KEY (`diverifikasi_oleh`) REFERENCES `users` (`id_user`) ON DELETE SET NULL ON UPDATE CASCADE;

--
-- Constraints for table `pengumuman_kas`
--
ALTER TABLE `pengumuman_kas`
  ADD CONSTRAINT `fk_pengumuman_publisher` FOREIGN KEY (`dipublikasikan_oleh`) REFERENCES `users` (`id_user`) ON UPDATE CASCADE,
  ADD CONSTRAINT `fk_pengumuman_rt` FOREIGN KEY (`id_rt`) REFERENCES `rt` (`id_rt`) ON DELETE SET NULL ON UPDATE CASCADE,
  ADD CONSTRAINT `fk_pengumuman_rw` FOREIGN KEY (`id_rw`) REFERENCES `rw` (`id_rw`) ON DELETE SET NULL ON UPDATE CASCADE;

--
-- Constraints for table `rt`
--
ALTER TABLE `rt`
  ADD CONSTRAINT `fk_rt_rw` FOREIGN KEY (`id_rw`) REFERENCES `rw` (`id_rw`) ON UPDATE CASCADE;

--
-- Constraints for table `tagihan_iuran`
--
ALTER TABLE `tagihan_iuran`
  ADD CONSTRAINT `fk_tagihan_kategori` FOREIGN KEY (`id_kategori`) REFERENCES `kategori_kas` (`id_kategori`) ON UPDATE CASCADE,
  ADD CONSTRAINT `fk_tagihan_warga` FOREIGN KEY (`id_warga`) REFERENCES `warga` (`id_warga`) ON UPDATE CASCADE;

--
-- Constraints for table `transaksi_kas`
--
ALTER TABLE `transaksi_kas`
  ADD CONSTRAINT `fk_transaksi_kategori` FOREIGN KEY (`id_kategori`) REFERENCES `kategori_kas` (`id_kategori`) ON UPDATE CASCADE,
  ADD CONSTRAINT `fk_transaksi_pembayaran` FOREIGN KEY (`id_pembayaran`) REFERENCES `pembayaran_iuran` (`id_pembayaran`) ON DELETE SET NULL ON UPDATE CASCADE,
  ADD CONSTRAINT `fk_transaksi_pencatat` FOREIGN KEY (`dicatat_oleh`) REFERENCES `users` (`id_user`) ON UPDATE CASCADE,
  ADD CONSTRAINT `fk_transaksi_rt` FOREIGN KEY (`id_rt`) REFERENCES `rt` (`id_rt`) ON DELETE SET NULL ON UPDATE CASCADE,
  ADD CONSTRAINT `fk_transaksi_rw` FOREIGN KEY (`id_rw`) REFERENCES `rw` (`id_rw`) ON DELETE SET NULL ON UPDATE CASCADE;

--
-- Constraints for table `tunggakan_iuran`
--
ALTER TABLE `tunggakan_iuran`
  ADD CONSTRAINT `fk_tunggakan_tagihan` FOREIGN KEY (`id_tagihan`) REFERENCES `tagihan_iuran` (`id_tagihan`) ON UPDATE CASCADE,
  ADD CONSTRAINT `fk_tunggakan_warga` FOREIGN KEY (`id_warga`) REFERENCES `warga` (`id_warga`) ON UPDATE CASCADE;

--
-- Constraints for table `warga`
--
ALTER TABLE `warga`
  ADD CONSTRAINT `fk_warga_rt` FOREIGN KEY (`id_rt`) REFERENCES `rt` (`id_rt`) ON UPDATE CASCADE,
  ADD CONSTRAINT `fk_warga_user` FOREIGN KEY (`id_user`) REFERENCES `users` (`id_user`);
COMMIT;

/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;
