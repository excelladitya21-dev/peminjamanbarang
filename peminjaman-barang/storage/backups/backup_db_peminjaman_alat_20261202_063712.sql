-- PinjamAlat Database Backup
-- Database: db_peminjaman_alat
-- Generated at: 2026-12-02 06:37:12

SET FOREIGN_KEY_CHECKS=0;
SET SQL_MODE="NO_AUTO_VALUE_ON_ZERO";

-- Struktur tabel `users`
DROP TABLE IF EXISTS `users`;
CREATE TABLE `users` (
  `id_user` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `nama_lengkap` varchar(120) NOT NULL,
  `username` varchar(60) NOT NULL,
  `password` varchar(255) NOT NULL,
  `role` enum('admin','petugas','peminjam') NOT NULL DEFAULT 'peminjam',
  `no_telp` varchar(30) DEFAULT NULL,
  `status` enum('aktif','nonaktif') NOT NULL DEFAULT 'aktif',
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id_user`),
  UNIQUE KEY `username` (`username`)
) ENGINE=InnoDB AUTO_INCREMENT=5 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Data tabel `users` (3 baris)
INSERT INTO `users` (`id_user`, `nama_lengkap`, `username`, `password`, `role`, `no_telp`, `status`, `created_at`) VALUES ('1', 'Administrator', 'admin', '$2y$10$8eiwl1GrTrt0a/9OhvLbe.s/92xMbyKgdDif95UmYaJXlyecFKeju', 'admin', '081200000001', 'aktif', '2026-11-30 10:47:49');
INSERT INTO `users` (`id_user`, `nama_lengkap`, `username`, `password`, `role`, `no_telp`, `status`, `created_at`) VALUES ('2', 'Petugas Inventaris', 'petugas', '$2y$10$8eiwl1GrTrt0a/9OhvLbe.s/92xMbyKgdDif95UmYaJXlyecFKeju', 'petugas', '081200000002', 'aktif', '2026-11-30 10:47:49');
INSERT INTO `users` (`id_user`, `nama_lengkap`, `username`, `password`, `role`, `no_telp`, `status`, `created_at`) VALUES ('3', 'pratama', 'peminjam', '$2y$12$8MOdJTHWBv5qCMlZmz//let1Ux8Ud5J6xlh59heFDGqvMqmE53j9C', 'peminjam', '081200000003', 'aktif', '2026-11-30 10:47:49');

-- Struktur tabel `kategori`
DROP TABLE IF EXISTS `kategori`;
CREATE TABLE `kategori` (
  `id_kategori` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `nama_kategori` varchar(100) NOT NULL,
  `deskripsi` text DEFAULT NULL,
  PRIMARY KEY (`id_kategori`),
  UNIQUE KEY `nama_kategori` (`nama_kategori`)
) ENGINE=InnoDB AUTO_INCREMENT=5 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Data tabel `kategori` (3 baris)
INSERT INTO `kategori` (`id_kategori`, `nama_kategori`, `deskripsi`) VALUES ('1', 'Elektronik', 'Peralatan elektronik dan presentasi');
INSERT INTO `kategori` (`id_kategori`, `nama_kategori`, `deskripsi`) VALUES ('2', 'Perkakas', 'Perkakas kerja dan perbaikan');
INSERT INTO `kategori` (`id_kategori`, `nama_kategori`, `deskripsi`) VALUES ('3', 'Audio Visual', 'Peralatan audio dan visual');

-- Struktur tabel `alat`
DROP TABLE IF EXISTS `alat`;
CREATE TABLE `alat` (
  `id_alat` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `id_kategori` int(10) unsigned NOT NULL,
  `kode_alat` varchar(40) NOT NULL,
  `nama_alat` varchar(120) NOT NULL,
  `stok` int(10) unsigned NOT NULL DEFAULT 0,
  `kondisi` enum('baik','rusak ringan','rusak berat') NOT NULL DEFAULT 'baik',
  `keterangan` text DEFAULT NULL,
  PRIMARY KEY (`id_alat`),
  UNIQUE KEY `kode_alat` (`kode_alat`),
  KEY `fk_alat_kategori` (`id_kategori`),
  CONSTRAINT `fk_alat_kategori` FOREIGN KEY (`id_kategori`) REFERENCES `kategori` (`id_kategori`) ON UPDATE CASCADE
) ENGINE=InnoDB AUTO_INCREMENT=16 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Data tabel `alat` (8 baris)
INSERT INTO `alat` (`id_alat`, `id_kategori`, `kode_alat`, `nama_alat`, `stok`, `kondisi`, `keterangan`) VALUES ('1', '1', 'ELK-001', 'Proyektor Epson', '5', 'baik', 'Resolusi Full HD');
INSERT INTO `alat` (`id_alat`, `id_kategori`, `kode_alat`, `nama_alat`, `stok`, `kondisi`, `keterangan`) VALUES ('2', '1', 'ELK-002', 'Laptop Lenovo', '8', 'baik', 'Laptop untuk kegiatan');
INSERT INTO `alat` (`id_alat`, `id_kategori`, `kode_alat`, `nama_alat`, `stok`, `kondisi`, `keterangan`) VALUES ('3', '2', 'PRK-001', 'Bor Listrik', '4', 'baik', 'Bor tangan 13 mm');
INSERT INTO `alat` (`id_alat`, `id_kategori`, `kode_alat`, `nama_alat`, `stok`, `kondisi`, `keterangan`) VALUES ('4', '3', 'AV-001', 'Speaker Portable', '6', 'rusak ringan', 'Speaker dengan mikrofon');
INSERT INTO `alat` (`id_alat`, `id_kategori`, `kode_alat`, `nama_alat`, `stok`, `kondisi`, `keterangan`) VALUES ('9', '2', '8996001600269', 'botol', '4', 'baik', 'baik baik');
INSERT INTO `alat` (`id_alat`, `id_kategori`, `kode_alat`, `nama_alat`, `stok`, `kondisi`, `keterangan`) VALUES ('10', '3', '(90)MD123782000200043', 'plastik', '4', 'baik', NULL);
INSERT INTO `alat` (`id_alat`, `id_kategori`, `kode_alat`, `nama_alat`, `stok`, `kondisi`, `keterangan`) VALUES ('11', '2', '8998866632287', 'aquviva', '5', 'rusak ringan', 'segerin');
INSERT INTO `alat` (`id_alat`, `id_kategori`, `kode_alat`, `nama_alat`, `stok`, `kondisi`, `keterangan`) VALUES ('13', '1', '8997031739400', 'scandbarcode', '1', 'baik', 'baik');

-- Struktur tabel `peminjaman`
DROP TABLE IF EXISTS `peminjaman`;
CREATE TABLE `peminjaman` (
  `id_peminjaman` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `id_user` int(10) unsigned NOT NULL,
  `id_alat` int(10) unsigned NOT NULL,
  `id_petugas` int(10) unsigned DEFAULT NULL,
  `jumlah` int(10) unsigned NOT NULL,
  `tgl_pengajuan` date NOT NULL,
  `tgl_pinjam` date NOT NULL,
  `tgl_kembali_rencana` date NOT NULL,
  `status` enum('menunggu','disetujui','ditolak','dikembalikan') NOT NULL DEFAULT 'menunggu',
  `catatan` text DEFAULT NULL,
  PRIMARY KEY (`id_peminjaman`),
  KEY `fk_peminjaman_alat` (`id_alat`),
  KEY `fk_peminjaman_petugas` (`id_petugas`),
  KEY `idx_peminjaman_status` (`status`),
  KEY `idx_peminjaman_user` (`id_user`),
  CONSTRAINT `fk_peminjaman_alat` FOREIGN KEY (`id_alat`) REFERENCES `alat` (`id_alat`) ON UPDATE CASCADE,
  CONSTRAINT `fk_peminjaman_petugas` FOREIGN KEY (`id_petugas`) REFERENCES `users` (`id_user`) ON DELETE SET NULL ON UPDATE CASCADE,
  CONSTRAINT `fk_peminjaman_user` FOREIGN KEY (`id_user`) REFERENCES `users` (`id_user`) ON UPDATE CASCADE,
  CONSTRAINT `chk_jumlah_positif` CHECK (`jumlah` > 0),
  CONSTRAINT `chk_tanggal_kembali` CHECK (`tgl_kembali_rencana` >= `tgl_pinjam`)
) ENGINE=InnoDB AUTO_INCREMENT=5 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Data tabel `peminjaman` (3 baris)
INSERT INTO `peminjaman` (`id_peminjaman`, `id_user`, `id_alat`, `id_petugas`, `jumlah`, `tgl_pengajuan`, `tgl_pinjam`, `tgl_kembali_rencana`, `status`, `catatan`) VALUES ('2', '3', '3', '2', '2', '2026-11-30', '2026-11-30', '2026-12-01', 'dikembalikan', NULL);
INSERT INTO `peminjaman` (`id_peminjaman`, `id_user`, `id_alat`, `id_petugas`, `jumlah`, `tgl_pengajuan`, `tgl_pinjam`, `tgl_kembali_rencana`, `status`, `catatan`) VALUES ('3', '3', '4', '2', '3', '2026-12-02', '2026-12-02', '2026-12-03', 'dikembalikan', 'barang harus kembali dengan kaya semula');
INSERT INTO `peminjaman` (`id_peminjaman`, `id_user`, `id_alat`, `id_petugas`, `jumlah`, `tgl_pengajuan`, `tgl_pinjam`, `tgl_kembali_rencana`, `status`, `catatan`) VALUES ('4', '3', '11', '2', '1', '2026-12-02', '2026-12-02', '2026-12-03', 'dikembalikan', 'oke');

-- Struktur tabel `pengembalian`
DROP TABLE IF EXISTS `pengembalian`;
CREATE TABLE `pengembalian` (
  `id_pengembalian` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `id_peminjaman` int(10) unsigned NOT NULL,
  `id_petugas` int(10) unsigned NOT NULL,
  `tgl_kembali` date NOT NULL,
  `kondisi_kembali` enum('baik','rusak ringan','rusak berat') NOT NULL,
  `hari_terlambat` int(10) unsigned NOT NULL DEFAULT 0,
  `denda` decimal(10,2) NOT NULL DEFAULT 0.00,
  `status_pembayaran` enum('belum_bayar','lunas') NOT NULL DEFAULT 'belum_bayar',
  `metode_pembayaran` enum('tunai','transfer','qris') DEFAULT NULL,
  `dibayar_pada` datetime DEFAULT NULL,
  `id_penerima` int(10) unsigned DEFAULT NULL,
  `catatan` text DEFAULT NULL,
  PRIMARY KEY (`id_pengembalian`),
  UNIQUE KEY `id_peminjaman` (`id_peminjaman`),
  KEY `fk_pengembalian_petugas` (`id_petugas`),
  KEY `fk_pengembalian_penerima` (`id_penerima`),
  CONSTRAINT `fk_pengembalian_peminjaman` FOREIGN KEY (`id_peminjaman`) REFERENCES `peminjaman` (`id_peminjaman`) ON UPDATE CASCADE,
  CONSTRAINT `fk_pengembalian_penerima` FOREIGN KEY (`id_penerima`) REFERENCES `users` (`id_user`) ON DELETE SET NULL ON UPDATE CASCADE,
  CONSTRAINT `fk_pengembalian_petugas` FOREIGN KEY (`id_petugas`) REFERENCES `users` (`id_user`) ON UPDATE CASCADE
) ENGINE=InnoDB AUTO_INCREMENT=5 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Data tabel `pengembalian` (3 baris)
INSERT INTO `pengembalian` (`id_pengembalian`, `id_peminjaman`, `id_petugas`, `tgl_kembali`, `kondisi_kembali`, `hari_terlambat`, `denda`, `status_pembayaran`, `metode_pembayaran`, `dibayar_pada`, `id_penerima`, `catatan`) VALUES ('2', '2', '2', '2026-12-01', 'baik', '0', '0.00', 'belum_bayar', NULL, NULL, NULL, 'terimakasih');
INSERT INTO `pengembalian` (`id_pengembalian`, `id_peminjaman`, `id_petugas`, `tgl_kembali`, `kondisi_kembali`, `hari_terlambat`, `denda`, `status_pembayaran`, `metode_pembayaran`, `dibayar_pada`, `id_penerima`, `catatan`) VALUES ('3', '3', '2', '2026-12-02', 'rusak ringan', '0', '0.00', 'belum_bayar', NULL, NULL, NULL, 'terimaksi');
INSERT INTO `pengembalian` (`id_pengembalian`, `id_peminjaman`, `id_petugas`, `tgl_kembali`, `kondisi_kembali`, `hari_terlambat`, `denda`, `status_pembayaran`, `metode_pembayaran`, `dibayar_pada`, `id_penerima`, `catatan`) VALUES ('4', '4', '2', '2026-12-02', 'rusak ringan', '0', '0.00', 'belum_bayar', NULL, NULL, NULL, 'makasi');

-- Struktur tabel `log_aktivitas`
DROP TABLE IF EXISTS `log_aktivitas`;
CREATE TABLE `log_aktivitas` (
  `id_log` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `id_user` int(10) unsigned DEFAULT NULL,
  `aktivitas` varchar(120) NOT NULL,
  `keterangan` text DEFAULT NULL,
  `waktu` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id_log`),
  KEY `fk_log_user` (`id_user`),
  KEY `idx_log_waktu` (`waktu`),
  CONSTRAINT `fk_log_user` FOREIGN KEY (`id_user`) REFERENCES `users` (`id_user`) ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB AUTO_INCREMENT=101 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Data tabel `log_aktivitas` (94 baris)
INSERT INTO `log_aktivitas` (`id_log`, `id_user`, `aktivitas`, `keterangan`, `waktu`) VALUES ('1', '1', 'Login', 'Pengguna masuk ke aplikasi.', '2026-11-30 10:48:37');
INSERT INTO `log_aktivitas` (`id_log`, `id_user`, `aktivitas`, `keterangan`, `waktu`) VALUES ('8', '1', 'Login', 'Pengguna masuk ke aplikasi.', '2026-11-30 10:53:16');
INSERT INTO `log_aktivitas` (`id_log`, `id_user`, `aktivitas`, `keterangan`, `waktu`) VALUES ('9', '2', 'Login', 'Pengguna masuk ke aplikasi.', '2026-11-30 10:59:08');
INSERT INTO `log_aktivitas` (`id_log`, `id_user`, `aktivitas`, `keterangan`, `waktu`) VALUES ('10', '2', 'Logout', 'Pengguna keluar dari aplikasi.', '2026-11-30 10:59:35');
INSERT INTO `log_aktivitas` (`id_log`, `id_user`, `aktivitas`, `keterangan`, `waktu`) VALUES ('11', '3', 'Login', 'Pengguna masuk ke aplikasi.', '2026-11-30 10:59:45');
INSERT INTO `log_aktivitas` (`id_log`, `id_user`, `aktivitas`, `keterangan`, `waktu`) VALUES ('12', '3', 'Pengajuan peminjaman', 'Bor Listrik x 2', '2026-11-30 11:00:23');
INSERT INTO `log_aktivitas` (`id_log`, `id_user`, `aktivitas`, `keterangan`, `waktu`) VALUES ('13', '3', 'Logout', 'Pengguna keluar dari aplikasi.', '2026-11-30 11:00:32');
INSERT INTO `log_aktivitas` (`id_log`, `id_user`, `aktivitas`, `keterangan`, `waktu`) VALUES ('14', '2', 'Login', 'Pengguna masuk ke aplikasi.', '2026-11-30 11:00:40');
INSERT INTO `log_aktivitas` (`id_log`, `id_user`, `aktivitas`, `keterangan`, `waktu`) VALUES ('15', '1', 'Login', 'Pengguna masuk ke aplikasi.', '2026-11-30 11:07:22');
INSERT INTO `log_aktivitas` (`id_log`, `id_user`, `aktivitas`, `keterangan`, `waktu`) VALUES ('16', '1', 'Mengubah data pengguna', 'peminjam', '2026-11-30 11:08:44');
INSERT INTO `log_aktivitas` (`id_log`, `id_user`, `aktivitas`, `keterangan`, `waktu`) VALUES ('17', '2', 'Logout', 'Pengguna keluar dari aplikasi.', '2026-11-30 11:08:57');
INSERT INTO `log_aktivitas` (`id_log`, `id_user`, `aktivitas`, `keterangan`, `waktu`) VALUES ('18', '1', 'Login', 'Pengguna masuk ke aplikasi.', '2026-11-30 11:12:58');
INSERT INTO `log_aktivitas` (`id_log`, `id_user`, `aktivitas`, `keterangan`, `waktu`) VALUES ('19', '1', 'Mengubah data pengguna', 'peminjam', '2026-11-30 11:13:25');
INSERT INTO `log_aktivitas` (`id_log`, `id_user`, `aktivitas`, `keterangan`, `waktu`) VALUES ('20', '1', 'Logout', 'Pengguna keluar dari aplikasi.', '2026-11-30 11:13:29');
INSERT INTO `log_aktivitas` (`id_log`, `id_user`, `aktivitas`, `keterangan`, `waktu`) VALUES ('21', '3', 'Login', 'Pengguna masuk ke aplikasi.', '2026-11-30 11:13:43');
INSERT INTO `log_aktivitas` (`id_log`, `id_user`, `aktivitas`, `keterangan`, `waktu`) VALUES ('22', '3', 'Logout', 'Pengguna keluar dari aplikasi.', '2026-11-30 11:14:06');
INSERT INTO `log_aktivitas` (`id_log`, `id_user`, `aktivitas`, `keterangan`, `waktu`) VALUES ('23', '2', 'Login', 'Pengguna masuk ke aplikasi.', '2026-11-30 11:14:28');
INSERT INTO `log_aktivitas` (`id_log`, `id_user`, `aktivitas`, `keterangan`, `waktu`) VALUES ('24', '2', 'Menyetujui peminjaman', 'Bor Listrik (transaksi #2)', '2026-11-30 11:14:37');
INSERT INTO `log_aktivitas` (`id_log`, `id_user`, `aktivitas`, `keterangan`, `waktu`) VALUES ('25', '2', 'Memproses pengembalian', 'Bor Listrik; terlambat 0 hari; denda Rp 0', '2026-11-30 11:15:04');
INSERT INTO `log_aktivitas` (`id_log`, `id_user`, `aktivitas`, `keterangan`, `waktu`) VALUES ('26', '2', 'Logout', 'Pengguna keluar dari aplikasi.', '2026-11-30 11:15:13');
INSERT INTO `log_aktivitas` (`id_log`, `id_user`, `aktivitas`, `keterangan`, `waktu`) VALUES ('27', '1', 'Login', 'Pengguna masuk ke aplikasi.', '2026-11-30 11:15:25');
INSERT INTO `log_aktivitas` (`id_log`, `id_user`, `aktivitas`, `keterangan`, `waktu`) VALUES ('28', '1', 'Mengubah data alat', '8996001600269 - botol', '2026-11-30 11:25:23');
INSERT INTO `log_aktivitas` (`id_log`, `id_user`, `aktivitas`, `keterangan`, `waktu`) VALUES ('29', '1', 'Mengubah data alat', '(90)MD123782000200043 - plastik', '2026-11-30 11:25:49');
INSERT INTO `log_aktivitas` (`id_log`, `id_user`, `aktivitas`, `keterangan`, `waktu`) VALUES ('30', '1', 'Mengubah data alat', '8998866632287 - aquviva', '2026-11-30 11:26:52');
INSERT INTO `log_aktivitas` (`id_log`, `id_user`, `aktivitas`, `keterangan`, `waktu`) VALUES ('31', '1', 'Mengubah data alat', '8998866632287 - aquviva', '2026-11-30 11:29:03');
INSERT INTO `log_aktivitas` (`id_log`, `id_user`, `aktivitas`, `keterangan`, `waktu`) VALUES ('32', '1', 'Mengubah data alat', '8997031739400 - scandbarcode', '2026-11-30 11:33:03');
INSERT INTO `log_aktivitas` (`id_log`, `id_user`, `aktivitas`, `keterangan`, `waktu`) VALUES ('33', '1', 'Logout', 'Pengguna keluar dari aplikasi.', '2026-11-30 11:37:50');
INSERT INTO `log_aktivitas` (`id_log`, `id_user`, `aktivitas`, `keterangan`, `waktu`) VALUES ('34', '3', 'Login', 'Pengguna masuk ke aplikasi.', '2026-11-30 11:38:06');
INSERT INTO `log_aktivitas` (`id_log`, `id_user`, `aktivitas`, `keterangan`, `waktu`) VALUES ('35', '3', 'Logout', 'Pengguna keluar dari aplikasi.', '2026-11-30 11:53:08');
INSERT INTO `log_aktivitas` (`id_log`, `id_user`, `aktivitas`, `keterangan`, `waktu`) VALUES ('36', '1', 'Login', 'Pengguna masuk ke aplikasi.', '2026-11-30 12:52:18');
INSERT INTO `log_aktivitas` (`id_log`, `id_user`, `aktivitas`, `keterangan`, `waktu`) VALUES ('37', '1', 'Login', 'Pengguna masuk ke aplikasi.', '2026-12-02 07:07:09');
INSERT INTO `log_aktivitas` (`id_log`, `id_user`, `aktivitas`, `keterangan`, `waktu`) VALUES ('38', '2', 'Login', 'Pengguna masuk ke aplikasi.', '2026-12-02 07:07:09');
INSERT INTO `log_aktivitas` (`id_log`, `id_user`, `aktivitas`, `keterangan`, `waktu`) VALUES ('39', '1', 'Login', 'Pengguna masuk ke aplikasi.', '2026-12-02 07:09:19');
INSERT INTO `log_aktivitas` (`id_log`, `id_user`, `aktivitas`, `keterangan`, `waktu`) VALUES ('40', '2', 'Login', 'Pengguna masuk ke aplikasi.', '2026-12-02 07:09:19');
INSERT INTO `log_aktivitas` (`id_log`, `id_user`, `aktivitas`, `keterangan`, `waktu`) VALUES ('41', '1', 'Login', 'Pengguna masuk ke aplikasi.', '2026-12-02 07:15:26');
INSERT INTO `log_aktivitas` (`id_log`, `id_user`, `aktivitas`, `keterangan`, `waktu`) VALUES ('42', '2', 'Login', 'Pengguna masuk ke aplikasi.', '2026-12-02 07:15:27');
INSERT INTO `log_aktivitas` (`id_log`, `id_user`, `aktivitas`, `keterangan`, `waktu`) VALUES ('43', '3', 'Login', 'Pengguna masuk ke aplikasi.', '2026-12-02 07:15:27');
INSERT INTO `log_aktivitas` (`id_log`, `id_user`, `aktivitas`, `keterangan`, `waktu`) VALUES ('44', '1', 'Login', 'Pengguna masuk ke aplikasi.', '2026-12-02 07:16:34');
INSERT INTO `log_aktivitas` (`id_log`, `id_user`, `aktivitas`, `keterangan`, `waktu`) VALUES ('45', '1', 'Logout', 'Pengguna keluar dari aplikasi.', '2026-12-02 07:16:50');
INSERT INTO `log_aktivitas` (`id_log`, `id_user`, `aktivitas`, `keterangan`, `waktu`) VALUES ('46', '2', 'Login', 'Pengguna masuk ke aplikasi.', '2026-12-02 07:16:53');
INSERT INTO `log_aktivitas` (`id_log`, `id_user`, `aktivitas`, `keterangan`, `waktu`) VALUES ('47', '2', 'Logout', 'Pengguna keluar dari aplikasi.', '2026-12-02 07:24:07');
INSERT INTO `log_aktivitas` (`id_log`, `id_user`, `aktivitas`, `keterangan`, `waktu`) VALUES ('48', '3', 'Login', 'Pengguna masuk ke aplikasi.', '2026-12-02 07:39:05');
INSERT INTO `log_aktivitas` (`id_log`, `id_user`, `aktivitas`, `keterangan`, `waktu`) VALUES ('49', '3', 'Logout', 'Pengguna keluar dari aplikasi.', '2026-12-02 07:39:56');
INSERT INTO `log_aktivitas` (`id_log`, `id_user`, `aktivitas`, `keterangan`, `waktu`) VALUES ('50', '2', 'Login', 'Pengguna masuk ke aplikasi.', '2026-12-02 07:39:58');
INSERT INTO `log_aktivitas` (`id_log`, `id_user`, `aktivitas`, `keterangan`, `waktu`) VALUES ('51', '2', 'Logout', 'Pengguna keluar dari aplikasi.', '2026-12-02 07:40:12');
INSERT INTO `log_aktivitas` (`id_log`, `id_user`, `aktivitas`, `keterangan`, `waktu`) VALUES ('52', '1', 'Login', 'Pengguna masuk ke aplikasi.', '2026-12-02 07:40:14');
INSERT INTO `log_aktivitas` (`id_log`, `id_user`, `aktivitas`, `keterangan`, `waktu`) VALUES ('53', '1', 'Logout', 'Pengguna keluar dari aplikasi.', '2026-12-02 08:00:30');
INSERT INTO `log_aktivitas` (`id_log`, `id_user`, `aktivitas`, `keterangan`, `waktu`) VALUES ('54', '1', 'Login', 'Pengguna masuk ke aplikasi.', '2026-12-02 08:31:55');
INSERT INTO `log_aktivitas` (`id_log`, `id_user`, `aktivitas`, `keterangan`, `waktu`) VALUES ('55', '1', 'Logout', 'Pengguna keluar dari aplikasi.', '2026-12-02 08:31:57');
INSERT INTO `log_aktivitas` (`id_log`, `id_user`, `aktivitas`, `keterangan`, `waktu`) VALUES ('56', '1', 'Login', 'Pengguna masuk ke aplikasi.', '2026-12-02 09:06:03');
INSERT INTO `log_aktivitas` (`id_log`, `id_user`, `aktivitas`, `keterangan`, `waktu`) VALUES ('57', '1', 'Logout', 'Pengguna keluar dari aplikasi.', '2026-12-02 09:23:09');
INSERT INTO `log_aktivitas` (`id_log`, `id_user`, `aktivitas`, `keterangan`, `waktu`) VALUES ('58', '1', 'Login', 'Pengguna masuk ke aplikasi.', '2026-12-02 09:26:28');
INSERT INTO `log_aktivitas` (`id_log`, `id_user`, `aktivitas`, `keterangan`, `waktu`) VALUES ('59', '1', 'Logout', 'Pengguna keluar dari aplikasi.', '2026-12-02 09:28:14');
INSERT INTO `log_aktivitas` (`id_log`, `id_user`, `aktivitas`, `keterangan`, `waktu`) VALUES ('60', '2', 'Login', 'Pengguna masuk ke aplikasi.', '2026-12-02 09:29:19');
INSERT INTO `log_aktivitas` (`id_log`, `id_user`, `aktivitas`, `keterangan`, `waktu`) VALUES ('61', '2', 'Logout', 'Pengguna keluar dari aplikasi.', '2026-12-02 09:29:42');
INSERT INTO `log_aktivitas` (`id_log`, `id_user`, `aktivitas`, `keterangan`, `waktu`) VALUES ('62', '3', 'Login', 'Pengguna masuk ke aplikasi.', '2026-12-02 09:29:46');
INSERT INTO `log_aktivitas` (`id_log`, `id_user`, `aktivitas`, `keterangan`, `waktu`) VALUES ('63', '3', 'Logout', 'Pengguna keluar dari aplikasi.', '2026-12-02 09:39:44');
INSERT INTO `log_aktivitas` (`id_log`, `id_user`, `aktivitas`, `keterangan`, `waktu`) VALUES ('64', '2', 'Login', 'Pengguna masuk ke aplikasi.', '2026-12-02 09:39:46');
INSERT INTO `log_aktivitas` (`id_log`, `id_user`, `aktivitas`, `keterangan`, `waktu`) VALUES ('65', '2', 'Logout', 'Pengguna keluar dari aplikasi.', '2026-12-02 09:40:02');
INSERT INTO `log_aktivitas` (`id_log`, `id_user`, `aktivitas`, `keterangan`, `waktu`) VALUES ('66', '1', 'Login', 'Pengguna masuk ke aplikasi.', '2026-12-02 09:40:04');
INSERT INTO `log_aktivitas` (`id_log`, `id_user`, `aktivitas`, `keterangan`, `waktu`) VALUES ('67', '1', 'Logout', 'Pengguna keluar dari aplikasi.', '2026-12-02 10:36:55');
INSERT INTO `log_aktivitas` (`id_log`, `id_user`, `aktivitas`, `keterangan`, `waktu`) VALUES ('68', '2', 'Login', 'Pengguna masuk ke aplikasi.', '2026-12-02 10:36:58');
INSERT INTO `log_aktivitas` (`id_log`, `id_user`, `aktivitas`, `keterangan`, `waktu`) VALUES ('69', '2', 'Logout', 'Pengguna keluar dari aplikasi.', '2026-12-02 10:37:53');
INSERT INTO `log_aktivitas` (`id_log`, `id_user`, `aktivitas`, `keterangan`, `waktu`) VALUES ('70', '1', 'Login', 'Pengguna masuk ke aplikasi.', '2026-12-02 10:47:13');
INSERT INTO `log_aktivitas` (`id_log`, `id_user`, `aktivitas`, `keterangan`, `waktu`) VALUES ('71', '1', 'Logout', 'Pengguna keluar dari aplikasi.', '2026-12-02 11:04:01');
INSERT INTO `log_aktivitas` (`id_log`, `id_user`, `aktivitas`, `keterangan`, `waktu`) VALUES ('72', '1', 'Login', 'Pengguna masuk ke aplikasi.', '2026-12-02 11:05:04');
INSERT INTO `log_aktivitas` (`id_log`, `id_user`, `aktivitas`, `keterangan`, `waktu`) VALUES ('73', '1', 'Logout', 'Pengguna keluar dari aplikasi.', '2026-12-02 11:06:08');
INSERT INTO `log_aktivitas` (`id_log`, `id_user`, `aktivitas`, `keterangan`, `waktu`) VALUES ('74', '2', 'Login', 'Pengguna masuk ke aplikasi.', '2026-12-02 11:06:11');
INSERT INTO `log_aktivitas` (`id_log`, `id_user`, `aktivitas`, `keterangan`, `waktu`) VALUES ('75', '2', 'Logout', 'Pengguna keluar dari aplikasi.', '2026-12-02 11:06:36');
INSERT INTO `log_aktivitas` (`id_log`, `id_user`, `aktivitas`, `keterangan`, `waktu`) VALUES ('76', '3', 'Login', 'Pengguna masuk ke aplikasi.', '2026-12-02 11:06:41');
INSERT INTO `log_aktivitas` (`id_log`, `id_user`, `aktivitas`, `keterangan`, `waktu`) VALUES ('77', '3', 'Logout', 'Pengguna keluar dari aplikasi.', '2026-12-02 11:08:46');
INSERT INTO `log_aktivitas` (`id_log`, `id_user`, `aktivitas`, `keterangan`, `waktu`) VALUES ('78', '2', 'Login', 'Pengguna masuk ke aplikasi.', '2026-12-02 11:08:48');
INSERT INTO `log_aktivitas` (`id_log`, `id_user`, `aktivitas`, `keterangan`, `waktu`) VALUES ('79', '2', 'Logout', 'Pengguna keluar dari aplikasi.', '2026-12-02 11:14:47');
INSERT INTO `log_aktivitas` (`id_log`, `id_user`, `aktivitas`, `keterangan`, `waktu`) VALUES ('80', '3', 'Login', 'Pengguna masuk ke aplikasi.', '2026-12-02 11:14:49');
INSERT INTO `log_aktivitas` (`id_log`, `id_user`, `aktivitas`, `keterangan`, `waktu`) VALUES ('81', '3', 'Pengajuan peminjaman', 'Speaker Portable x 3', '2026-12-02 11:17:16');
INSERT INTO `log_aktivitas` (`id_log`, `id_user`, `aktivitas`, `keterangan`, `waktu`) VALUES ('82', '3', 'Logout', 'Pengguna keluar dari aplikasi.', '2026-12-02 11:17:19');
INSERT INTO `log_aktivitas` (`id_log`, `id_user`, `aktivitas`, `keterangan`, `waktu`) VALUES ('83', '2', 'Login', 'Pengguna masuk ke aplikasi.', '2026-12-02 11:17:21');
INSERT INTO `log_aktivitas` (`id_log`, `id_user`, `aktivitas`, `keterangan`, `waktu`) VALUES ('84', '2', 'Menyetujui peminjaman', 'Speaker Portable (transaksi #3)', '2026-12-02 11:17:33');
INSERT INTO `log_aktivitas` (`id_log`, `id_user`, `aktivitas`, `keterangan`, `waktu`) VALUES ('85', '2', 'Memproses pengembalian', 'Speaker Portable; terlambat 0 hari; denda Rp 0', '2026-12-02 11:18:25');
INSERT INTO `log_aktivitas` (`id_log`, `id_user`, `aktivitas`, `keterangan`, `waktu`) VALUES ('86', '2', 'Logout', 'Pengguna keluar dari aplikasi.', '2026-12-02 11:20:00');
INSERT INTO `log_aktivitas` (`id_log`, `id_user`, `aktivitas`, `keterangan`, `waktu`) VALUES ('87', '3', 'Login', 'Pengguna masuk ke aplikasi.', '2026-12-02 11:20:02');
INSERT INTO `log_aktivitas` (`id_log`, `id_user`, `aktivitas`, `keterangan`, `waktu`) VALUES ('88', '3', 'Pengajuan peminjaman', 'aquviva x 1', '2026-12-02 11:34:51');
INSERT INTO `log_aktivitas` (`id_log`, `id_user`, `aktivitas`, `keterangan`, `waktu`) VALUES ('89', '3', 'Logout', 'Pengguna keluar dari aplikasi.', '2026-12-02 11:34:54');
INSERT INTO `log_aktivitas` (`id_log`, `id_user`, `aktivitas`, `keterangan`, `waktu`) VALUES ('90', '2', 'Login', 'Pengguna masuk ke aplikasi.', '2026-12-02 11:34:56');
INSERT INTO `log_aktivitas` (`id_log`, `id_user`, `aktivitas`, `keterangan`, `waktu`) VALUES ('91', '2', 'Menyetujui peminjaman', 'aquviva (transaksi #4)', '2026-12-02 11:35:01');
INSERT INTO `log_aktivitas` (`id_log`, `id_user`, `aktivitas`, `keterangan`, `waktu`) VALUES ('92', '2', 'Logout', 'Pengguna keluar dari aplikasi.', '2026-12-02 11:35:05');
INSERT INTO `log_aktivitas` (`id_log`, `id_user`, `aktivitas`, `keterangan`, `waktu`) VALUES ('93', '3', 'Login', 'Pengguna masuk ke aplikasi.', '2026-12-02 11:35:07');
INSERT INTO `log_aktivitas` (`id_log`, `id_user`, `aktivitas`, `keterangan`, `waktu`) VALUES ('94', '3', 'Melaporkan pengembalian', 'Transaksi peminjaman #4', '2026-12-02 11:35:30');
INSERT INTO `log_aktivitas` (`id_log`, `id_user`, `aktivitas`, `keterangan`, `waktu`) VALUES ('95', '3', 'Logout', 'Pengguna keluar dari aplikasi.', '2026-12-02 11:35:32');
INSERT INTO `log_aktivitas` (`id_log`, `id_user`, `aktivitas`, `keterangan`, `waktu`) VALUES ('96', '2', 'Login', 'Pengguna masuk ke aplikasi.', '2026-12-02 11:35:34');
INSERT INTO `log_aktivitas` (`id_log`, `id_user`, `aktivitas`, `keterangan`, `waktu`) VALUES ('97', '2', 'Menyetujui laporan pengembalian', 'aquviva - pratama (transaksi #4)', '2026-12-02 11:35:44');
INSERT INTO `log_aktivitas` (`id_log`, `id_user`, `aktivitas`, `keterangan`, `waktu`) VALUES ('98', '2', 'Logout', 'Pengguna keluar dari aplikasi.', '2026-12-02 11:36:47');
INSERT INTO `log_aktivitas` (`id_log`, `id_user`, `aktivitas`, `keterangan`, `waktu`) VALUES ('99', '1', 'Login', 'Pengguna masuk ke aplikasi.', '2026-12-02 11:36:49');
INSERT INTO `log_aktivitas` (`id_log`, `id_user`, `aktivitas`, `keterangan`, `waktu`) VALUES ('100', '1', 'Backup database', 'Mengunduh file backup_db_peminjaman_alat_20261202_053711.sql', '2026-12-02 11:37:11');

-- Struktur tabel `laporan_pengembalian`
DROP TABLE IF EXISTS `laporan_pengembalian`;
CREATE TABLE `laporan_pengembalian` (
  `id_laporan` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `id_peminjaman` int(10) unsigned NOT NULL,
  `id_user` int(10) unsigned NOT NULL,
  `tgl_laporan` date NOT NULL,
  `kondisi_laporan` enum('baik','rusak ringan','rusak berat') NOT NULL,
  `catatan` text DEFAULT NULL,
  `status` enum('menunggu','disetujui','ditolak') NOT NULL DEFAULT 'menunggu',
  `id_petugas` int(10) unsigned DEFAULT NULL,
  `dibuat_pada` timestamp NOT NULL DEFAULT current_timestamp(),
  `diverifikasi_pada` datetime DEFAULT NULL,
  PRIMARY KEY (`id_laporan`),
  UNIQUE KEY `id_peminjaman` (`id_peminjaman`),
  KEY `fk_laporan_kembali_user` (`id_user`),
  KEY `fk_laporan_kembali_petugas` (`id_petugas`),
  KEY `idx_laporan_kembali_status` (`status`),
  CONSTRAINT `fk_laporan_kembali_peminjaman` FOREIGN KEY (`id_peminjaman`) REFERENCES `peminjaman` (`id_peminjaman`) ON UPDATE CASCADE,
  CONSTRAINT `fk_laporan_kembali_petugas` FOREIGN KEY (`id_petugas`) REFERENCES `users` (`id_user`) ON DELETE SET NULL ON UPDATE CASCADE,
  CONSTRAINT `fk_laporan_kembali_user` FOREIGN KEY (`id_user`) REFERENCES `users` (`id_user`) ON UPDATE CASCADE
) ENGINE=InnoDB AUTO_INCREMENT=2 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Data tabel `laporan_pengembalian` (1 baris)
INSERT INTO `laporan_pengembalian` (`id_laporan`, `id_peminjaman`, `id_user`, `tgl_laporan`, `kondisi_laporan`, `catatan`, `status`, `id_petugas`, `dibuat_pada`, `diverifikasi_pada`) VALUES ('1', '4', '3', '2026-12-02', 'rusak ringan', 'makasi', 'disetujui', '2', '2026-12-02 11:35:30', '2026-12-02 11:35:44');

SET FOREIGN_KEY_CHECKS=1;
