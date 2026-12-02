CREATE DATABASE IF NOT EXISTS db_peminjaman_alat
  CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE db_peminjaman_alat;

CREATE TABLE IF NOT EXISTS users (
  id_user INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  nama_lengkap VARCHAR(120) NOT NULL,
  username VARCHAR(60) NOT NULL UNIQUE,
  password VARCHAR(255) NOT NULL,
  role ENUM('admin','petugas','peminjam') NOT NULL DEFAULT 'peminjam',
  no_telp VARCHAR(30) NULL,
  status ENUM('aktif','nonaktif') NOT NULL DEFAULT 'aktif',
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS kategori (
  id_kategori INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  nama_kategori VARCHAR(100) NOT NULL UNIQUE,
  deskripsi TEXT NULL
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS alat (
  id_alat INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  id_kategori INT UNSIGNED NOT NULL,
  kode_alat VARCHAR(40) NOT NULL UNIQUE,
  nama_alat VARCHAR(120) NOT NULL,
  stok INT UNSIGNED NOT NULL DEFAULT 0,
  kondisi ENUM('baik','rusak ringan','rusak berat') NOT NULL DEFAULT 'baik',
  keterangan TEXT NULL,
  CONSTRAINT fk_alat_kategori FOREIGN KEY (id_kategori)
    REFERENCES kategori(id_kategori) ON UPDATE CASCADE ON DELETE RESTRICT
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS peminjaman (
  id_peminjaman INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  id_user INT UNSIGNED NOT NULL,
  id_alat INT UNSIGNED NOT NULL,
  id_petugas INT UNSIGNED NULL,
  jumlah INT UNSIGNED NOT NULL,
  tgl_pengajuan DATE NOT NULL,
  tgl_pinjam DATE NOT NULL,
  tgl_kembali_rencana DATE NOT NULL,
  status ENUM('menunggu','disetujui','ditolak','dikembalikan') NOT NULL DEFAULT 'menunggu',
  catatan TEXT NULL,
  CONSTRAINT chk_jumlah_positif CHECK (jumlah > 0),
  CONSTRAINT chk_tanggal_kembali CHECK (tgl_kembali_rencana >= tgl_pinjam),
  CONSTRAINT fk_peminjaman_user FOREIGN KEY (id_user)
    REFERENCES users(id_user) ON UPDATE CASCADE ON DELETE RESTRICT,
  CONSTRAINT fk_peminjaman_alat FOREIGN KEY (id_alat)
    REFERENCES alat(id_alat) ON UPDATE CASCADE ON DELETE RESTRICT,
  CONSTRAINT fk_peminjaman_petugas FOREIGN KEY (id_petugas)
    REFERENCES users(id_user) ON UPDATE CASCADE ON DELETE SET NULL,
  INDEX idx_peminjaman_status (status),
  INDEX idx_peminjaman_user (id_user)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS laporan_pengembalian (
  id_laporan INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  id_peminjaman INT UNSIGNED NOT NULL UNIQUE,
  id_user INT UNSIGNED NOT NULL,
  tgl_laporan DATE NOT NULL,
  kondisi_laporan ENUM('baik','rusak ringan','rusak berat') NOT NULL,
  catatan TEXT NULL,
  status ENUM('menunggu','disetujui','ditolak') NOT NULL DEFAULT 'menunggu',
  id_petugas INT UNSIGNED NULL,
  dibuat_pada TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  diverifikasi_pada DATETIME NULL,
  CONSTRAINT fk_laporan_kembali_peminjaman FOREIGN KEY (id_peminjaman)
    REFERENCES peminjaman(id_peminjaman) ON UPDATE CASCADE ON DELETE RESTRICT,
  CONSTRAINT fk_laporan_kembali_user FOREIGN KEY (id_user)
    REFERENCES users(id_user) ON UPDATE CASCADE ON DELETE RESTRICT,
  CONSTRAINT fk_laporan_kembali_petugas FOREIGN KEY (id_petugas)
    REFERENCES users(id_user) ON UPDATE CASCADE ON DELETE SET NULL,
  INDEX idx_laporan_kembali_status (status)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS pengembalian (
  id_pengembalian INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  id_peminjaman INT UNSIGNED NOT NULL UNIQUE,
  id_petugas INT UNSIGNED NOT NULL,
  tgl_kembali DATE NOT NULL,
  kondisi_kembali ENUM('baik','rusak ringan','rusak berat') NOT NULL,
  hari_terlambat INT UNSIGNED NOT NULL DEFAULT 0,
  denda DECIMAL(10,2) NOT NULL DEFAULT 0,
  status_pembayaran ENUM('belum_bayar','lunas') NOT NULL DEFAULT 'belum_bayar',
  metode_pembayaran ENUM('tunai','transfer','qris') NULL,
  dibayar_pada DATETIME NULL,
  id_penerima INT UNSIGNED NULL,
  catatan TEXT NULL,
  CONSTRAINT fk_pengembalian_peminjaman FOREIGN KEY (id_peminjaman)
    REFERENCES peminjaman(id_peminjaman) ON UPDATE CASCADE ON DELETE RESTRICT,
  CONSTRAINT fk_pengembalian_petugas FOREIGN KEY (id_petugas)
    REFERENCES users(id_user) ON UPDATE CASCADE ON DELETE RESTRICT,
  CONSTRAINT fk_pengembalian_penerima FOREIGN KEY (id_penerima)
    REFERENCES users(id_user) ON UPDATE CASCADE ON DELETE SET NULL
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS log_aktivitas (
  id_log BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  id_user INT UNSIGNED NULL,
  aktivitas VARCHAR(120) NOT NULL,
  keterangan TEXT NULL,
  waktu TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_log_user FOREIGN KEY (id_user)
    REFERENCES users(id_user) ON UPDATE CASCADE ON DELETE SET NULL,
  INDEX idx_log_waktu (waktu)
) ENGINE=InnoDB;

-- Password awal semua akun contoh: password
-- Hash dibuat dengan algoritma bcrypt yang kompatibel dengan password_verify().
INSERT IGNORE INTO users (nama_lengkap, username, password, role, no_telp) VALUES
('Administrator', 'admin', '$2y$10$8eiwl1GrTrt0a/9OhvLbe.s/92xMbyKgdDif95UmYaJXlyecFKeju', 'admin', '081200000001'),
('Petugas Inventaris', 'petugas', '$2y$10$8eiwl1GrTrt0a/9OhvLbe.s/92xMbyKgdDif95UmYaJXlyecFKeju', 'petugas', '081200000002'),
('Peminjam Contoh', 'peminjam', '$2y$10$8eiwl1GrTrt0a/9OhvLbe.s/92xMbyKgdDif95UmYaJXlyecFKeju', 'peminjam', '081200000003');

INSERT IGNORE INTO kategori (nama_kategori, deskripsi) VALUES
('Elektronik', 'Peralatan elektronik dan presentasi'),
('Perkakas', 'Perkakas kerja dan perbaikan'),
('Audio Visual', 'Peralatan audio dan visual');

INSERT IGNORE INTO alat (id_kategori, kode_alat, nama_alat, stok, kondisi, keterangan) VALUES
(1, 'ELK-001', 'Proyektor Epson', 5, 'baik', 'Resolusi Full HD'),
(1, 'ELK-002', 'Laptop Lenovo', 8, 'baik', 'Laptop untuk kegiatan'),
(2, 'PRK-001', 'Bor Listrik', 4, 'baik', 'Bor tangan 13 mm'),
(3, 'AV-001', 'Speaker Portable', 6, 'baik', 'Speaker dengan mikrofon');
