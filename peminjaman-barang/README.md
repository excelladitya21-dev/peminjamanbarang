# PinjamAlat — Sistem Peminjaman dan Pengembalian

Aplikasi PHP native dan MySQL/MariaDB untuk mengelola inventaris alat, pengajuan, persetujuan, pengembalian, serta audit aktivitas. Antarmuka responsif dan tampilan menyesuaikan peran pengguna.

## Menjalankan di XAMPP

1. Salin folder proyek ke `C:\xampp\htdocs\peminjaman-barang`.
2. Jalankan Apache dan MySQL dari XAMPP Control Panel.
3. Buka phpMyAdmin, lalu impor `schema.sql`. Skrip membuat database `db_peminjaman_alat`, enam tabel utama, serta data contoh.
4. Sesuaikan `DB_HOST`, `DB_USER`, dan `DB_PASS` di `config/db.php` bila konfigurasi MySQL berbeda dari bawaan XAMPP.
5. Buka `http://localhost/peminjaman-barang/`.

### Akun contoh

| Peran | Username | Password |
|---|---|---|
| Admin | `admin` | `password` |
| Petugas | `petugas` | `password` |
| Peminjam | `peminjam` | `password` |

Ganti password akun contoh setelah instalasi. Password yang dibuat melalui menu admin disimpan menggunakan `password_hash()` PHP.

## Struktur modul tugas

File-file berikut disertakan sesuai daftar kebutuhan tugas:

| File | Bagian | Fungsi |
|---|---|---|
| `config/db.php` | Backend | Konfigurasi dan koneksi database MySQL, termasuk pemuatan skema awal. |
| `includes/auth.php` | Backend | Session, login, logout, pemeriksaan autentikasi dan hak akses, serta CSRF. |
| `pages/dashboard.php` | Full-Stack | Ringkasan inventaris dan transaksi sesuai peran pengguna. |
| `pages/alat.php` | Full-Stack | Daftar, pencarian, dan pengelolaan data alat. |
| `pages/cetak_barcode.php` | Full-Stack | Pemilihan alat dan tampilan label barcode untuk dicetak. |
| `pages/peminjaman.php` | Full-Stack | Daftar pengajuan/peminjaman dan riwayat peminjam. |
| `pages/pengembalian.php` | Full-Stack | Daftar pinjaman aktif dan pencatatan pengembalian. |
| `pages/backup_restore.php` | Backend | Pembuatan dan pemulihan backup database. |

Semua halaman dimuat melalui `index.php?page=...`; pemeriksaan role dan alur permintaan dijalankan oleh aplikasi utama.

## Aturan transaksi

- Hanya alat berkondisi baik yang dapat diajukan. Jumlah dan tanggal divalidasi saat pengajuan; stok/kondisi diperiksa ulang dengan penguncian transaksi saat persetujuan untuk mencegah stok negatif.
- Setiap peminjam dibatasi maksimal 3 kali peminjaman yang disetujui. Semua peminjaman yang pernah disetujui tetap dihitung, termasuk yang sudah dikembalikan; pengajuan baru ditolak setelah batas tercapai.
- Peminjam mengirim laporan saat mengembalikan alat. Petugas memeriksa lalu menyetujui atau menolak laporan; stok baru bertambah setelah laporan disetujui.
- Stok berkurang saat pengajuan disetujui dan bertambah saat pengembalian dicatat. Kondisi alat mengikuti kondisi barang terakhir yang dikembalikan; alat dengan kondisi selain baik tidak dapat disetujui sampai kondisinya diperbarui admin.
- Denda keterlambatan dihitung otomatis sebesar Rp 5.000 per hari (`DENDA_PER_HARI` pada `config/db.php`) karena tarif denda tidak ditentukan dalam spesifikasi.
- Petugas dapat mencatat pelunasan denda melalui tunai, transfer, atau QRIS. Struk hanya tersedia setelah status pembayaran tercatat lunas, dan dapat dicetak petugas atau dibuka peminjam dari riwayat transaksi.
- Formulir menggunakan token CSRF dan query database berparameter. Log aktivitas merekam login/logout, transaksi, dan perubahan data master.
