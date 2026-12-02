<?php
declare(strict_types=1);

if (basename($_SERVER['SCRIPT_FILENAME'] ?? '') === basename(__FILE__)) {
    header('Location: ../index.php?page=riwayat');
    exit;
}

$loanId = filter_var($_GET['id'] ?? '', FILTER_VALIDATE_INT);
$type = (string) ($_GET['jenis'] ?? 'peminjaman');
if (!$loanId || !in_array($type, ['peminjaman', 'pengembalian'], true)) {
    http_response_code(400);
    echo '<section class="panel"><h1>Bukti transaksi tidak ditemukan</h1><p>Nomor transaksi atau jenis bukti tidak valid.</p></section>';
    return;
}

if ($user['role'] !== 'petugas') {
    http_response_code(403);
    echo '<section class="panel"><h1>Akses dibatasi</h1><p>Hanya petugas yang dapat membuka dan mencetak bukti peminjaman atau pengembalian.</p></section>';
    return;
}

$stmt = $pdo->prepare(
    "SELECT p.*, u.nama_lengkap AS peminjam, u.username,
            a.nama_alat, a.kode_alat,
            pet.nama_lengkap AS petugas,
            pet_kembali.nama_lengkap AS petugas_pengembalian,
            pg.id_pengembalian, pg.tgl_kembali, pg.kondisi_kembali,
            pg.hari_terlambat, pg.denda, pg.catatan AS catatan_pengembalian
     FROM peminjaman p
     JOIN users u ON u.id_user = p.id_user
     JOIN alat a ON a.id_alat = p.id_alat
     LEFT JOIN users pet ON pet.id_user = p.id_petugas
     LEFT JOIN pengembalian pg ON pg.id_peminjaman = p.id_peminjaman
     LEFT JOIN users pet_kembali ON pet_kembali.id_user = pg.id_petugas
     WHERE p.id_peminjaman = ?"
);
$stmt->execute([$loanId]);
$receipt = $stmt->fetch();

if (!$receipt || ($user['role'] === 'peminjam' && (int) $receipt['id_user'] !== (int) $user['id_user'])) {
    http_response_code(404);
    echo '<section class="panel"><h1>Bukti transaksi tidak ditemukan</h1><p>Transaksi ini tidak tersedia untuk akun Anda.</p></section>';
    return;
}
if ($type === 'pengembalian' && empty($receipt['id_pengembalian'])) {
    http_response_code(404);
    echo '<section class="panel"><h1>Bukti pengembalian belum tersedia</h1><p>Bukti bisa dicetak setelah pengembalian dicatat.</p></section>';
    return;
}

$isReturnReceipt = $type === 'pengembalian';
$receiptTitle = $isReturnReceipt ? 'Bukti Pengembalian Barang' : 'Bukti Peminjaman Barang';
$receiptNumber = $isReturnReceipt
    ? 'KEM-' . str_pad((string) $receipt['id_pengembalian'], 6, '0', STR_PAD_LEFT)
    : 'PIN-' . str_pad((string) $receipt['id_peminjaman'], 6, '0', STR_PAD_LEFT);
?>
<div class="page-heading no-print">
    <div>
        <span class="eyebrow">BUKTI TRANSAKSI</span>
        <h1><?= e($receiptTitle) ?></h1>
        <p>Klik Simpan PDF, lalu pilih “Simpan sebagai PDF” pada dialog cetak.</p>
    </div>
    <button class="button" type="button" onclick="window.print()"><?= svg_icon('printer', 'icon icon-sm') ?> Simpan PDF</button>
</div>

<section class="panel receipt-paper receipt-compact">
    <div class="receipt-header">
        <div class="brand-mark">P</div>
        <div>
            <h2>PinjamAlat</h2>
            <p><?= e($receiptTitle) ?></p>
        </div>
        <div class="receipt-status"><?= status_badge((string) $receipt['status']) ?></div>
    </div>
    <div class="receipt-number"><span>Nomor bukti</span><strong><?= e($receiptNumber) ?></strong></div>
    <div class="receipt-section">
        <div class="receipt-row"><span>Peminjam</span><strong><?= e($receipt['peminjam']) ?></strong></div>
        <div class="receipt-row"><span>Alat</span><strong><?= e($receipt['nama_alat']) ?></strong></div>
        <div class="receipt-row"><span>Kode alat</span><strong><?= e($receipt['kode_alat']) ?></strong></div>
        <div class="receipt-row"><span>Jumlah</span><strong><?= (int) $receipt['jumlah'] ?> unit</strong></div>
        <div class="receipt-row"><span>Periode pinjam</span><strong><?= format_date_id($receipt['tgl_pinjam']) ?> – <?= format_date_id($receipt['tgl_kembali_rencana']) ?></strong></div>
    </div>
    <?php if ($isReturnReceipt): ?>
        <div class="receipt-section receipt-return-details">
            <div class="receipt-row"><span>Tanggal kembali</span><strong><?= format_date_id($receipt['tgl_kembali']) ?></strong></div>
            <div class="receipt-row"><span>Kondisi alat</span><strong><?= e(ucfirst((string) $receipt['kondisi_kembali'])) ?></strong></div>
            <div class="receipt-row"><span>Diperiksa oleh</span><strong><?= e($receipt['petugas_pengembalian'] ?: '—') ?></strong></div>
            <?php if (!empty($receipt['catatan_pengembalian'])): ?>
                <div class="receipt-row"><span>Catatan</span><strong><?= e($receipt['catatan_pengembalian']) ?></strong></div>
            <?php endif; ?>
        </div>
        <?php if ((float) $receipt['denda'] > 0): ?>
            <div class="receipt-total"><span>Denda · <?= (int) $receipt['hari_terlambat'] ?> hari terlambat</span><strong><?= format_rupiah($receipt['denda']) ?></strong></div>
        <?php endif; ?>
    <?php else: ?>
        <div class="receipt-section receipt-approval">
            <div class="receipt-row"><span>Disetujui oleh</span><strong><?= e($receipt['petugas'] ?: 'Menunggu petugas') ?></strong></div>
        </div>
    <?php endif; ?>
    <p class="receipt-footer">Dicetak melalui PinjamAlat · <?= e(date('d/m/Y H:i')) ?></p>
</section>
