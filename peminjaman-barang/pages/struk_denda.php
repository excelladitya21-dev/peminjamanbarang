<?php
declare(strict_types=1);

$returnId = filter_var($_GET['id'] ?? '', FILTER_VALIDATE_INT);
if (!$returnId) {
    $isBorrower = $user['role'] === 'peminjam';
    $sql = "SELECT pg.*, p.id_user, p.jumlah, u.nama_lengkap AS peminjam,
                   a.nama_alat, a.kode_alat
            FROM pengembalian pg
            JOIN peminjaman p ON p.id_peminjaman = pg.id_peminjaman
            JOIN users u ON u.id_user = p.id_user
            JOIN alat a ON a.id_alat = p.id_alat
            WHERE pg.denda > 0";
    if ($isBorrower) {
        $sql .= ' AND p.id_user = ?';
    }
    $sql .= ' ORDER BY pg.tgl_kembali DESC, pg.id_pengembalian DESC';
    $stmt = $pdo->prepare($sql);
    $stmt->execute($isBorrower ? [(int) $user['id_user']] : []);
    $fineRows = $stmt->fetchAll();
    $paidCount = count(array_filter($fineRows, static fn(array $row): bool => $row['status_pembayaran'] === 'lunas'));
    ?>
    <div class="page-heading">
        <div>
            <span class="eyebrow">PEMBAYARAN DENDA</span>
            <h1>Struk pembayaran</h1>
            <p>Lihat status pembayaran denda dan cetak bukti pembayaran yang sudah lunas.</p>
        </div>
        <?php if (!$isBorrower): ?>
            <a class="button secondary" href="index.php?page=pengembalian"><?= svg_icon('return', 'icon icon-sm') ?> Pengembalian</a>
        <?php endif; ?>
    </div>
    <div class="mini-stats">
        <div class="mini-stat-pill"><span>Total denda:</span><strong><?= count($fineRows) ?></strong></div>
        <div class="mini-stat-pill"><span>Sudah lunas:</span><strong style="color:var(--green)"><?= $paidCount ?></strong></div>
        <div class="mini-stat-pill"><span>Belum lunas:</span><strong><?= count($fineRows) - $paidCount ?></strong></div>
    </div>
    <section class="panel">
        <div class="panel-heading">
            <div>
                <h2>Daftar denda</h2>
                <p><?php if ($isBorrower): ?>Struk pembayaran Anda akan tersedia di sini setelah petugas mencatat pembayaran.<?php else: ?>Catat pembayaran yang diterima, lalu cetak struk dari daftar ini.<?php endif; ?></p>
            </div>
        </div>
        <div class="table-wrap"><table>
            <thead><tr><?php if (!$isBorrower): ?><th>Peminjam</th><?php endif; ?><th>Alat</th><th>Tgl Kembali</th><th>Hari Terlambat</th><th>Nominal</th><th>Status</th><th>Aksi</th></tr></thead>
            <tbody>
            <?php if (!$fineRows): ?>
                <tr><td colspan="<?= $isBorrower ? 6 : 7 ?>"><div class="empty-state">
                    <?= svg_icon('printer') ?>
                    <strong>Belum ada denda</strong>
                    <span>Denda dan struk pembayaran akan tampil di sini jika ada keterlambatan.</span>
                </div></td></tr>
            <?php endif; ?>
            <?php foreach ($fineRows as $row): ?>
                <tr>
                    <?php if (!$isBorrower): ?><td><strong><?= e($row['peminjam']) ?></strong></td><?php endif; ?>
                    <td><strong><?= e($row['nama_alat']) ?></strong><small><span class="code"><?= e($row['kode_alat']) ?></span></small></td>
                    <td><?= format_date_id($row['tgl_kembali']) ?></td>
                    <td><?= (int) $row['hari_terlambat'] ?> hari</td>
                    <td><strong><?= format_rupiah($row['denda']) ?></strong></td>
                    <td><?= $row['status_pembayaran'] === 'lunas' ? '<span class="badge success">Lunas</span>' : '<span class="badge warning">Belum dibayar</span>' ?></td>
                    <td>
                        <?php if ($row['status_pembayaran'] === 'lunas' && $user['role'] === 'petugas'): ?>
                            <a class="button tiny secondary" href="index.php?page=struk_denda&amp;id=<?= (int) $row['id_pengembalian'] ?>"><?= svg_icon('printer', 'icon-sm') ?> Cetak struk</a>
                        <?php elseif ($row['status_pembayaran'] === 'lunas'): ?>
                            <span class="subtle">Struk dicetak petugas</span>
                        <?php elseif (!$isBorrower): ?>
                            <form method="post" action="index.php?page=struk_denda" class="inline-form">
                                <?= csrf_input() ?>
                                <input type="hidden" name="action" value="pay_fine">
                                <input type="hidden" name="id_pengembalian" value="<?= (int) $row['id_pengembalian'] ?>">
                                <select name="metode_pembayaran" aria-label="Metode pembayaran" required>
                                    <option value="tunai">Tunai</option>
                                    <option value="transfer">Transfer</option>
                                    <option value="qris">QRIS</option>
                                </select>
                                <button class="button tiny" type="submit">Catat lunas</button>
                            </form>
                        <?php else: ?>
                            <span class="subtle">Menunggu petugas</span>
                        <?php endif; ?>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table></div>
    </section>
    <?php
    return;
}

if ($user['role'] !== 'petugas') {
    http_response_code(403);
    echo '<section class="panel"><h1>Akses dibatasi</h1><p>Hanya petugas yang dapat membuka dan mencetak struk pembayaran.</p></section>';
    return;
}

$sql = "SELECT pg.*, p.id_user, p.jumlah, p.tgl_pinjam, p.tgl_kembali_rencana,
               u.nama_lengkap AS peminjam, u.username, a.nama_alat, a.kode_alat,
               penerima.nama_lengkap AS penerima
        FROM pengembalian pg
        JOIN peminjaman p ON p.id_peminjaman = pg.id_peminjaman
        JOIN users u ON u.id_user = p.id_user
        JOIN alat a ON a.id_alat = p.id_alat
        LEFT JOIN users penerima ON penerima.id_user = pg.id_penerima
        WHERE pg.id_pengembalian = ?";
$stmt = $pdo->prepare($sql);
$stmt->execute([$returnId]);
$receipt = $stmt->fetch();

if (!$receipt || ($user['role'] === 'peminjam' && (int) $receipt['id_user'] !== (int) $user['id_user'])) {
    http_response_code(404);
    echo '<section class="panel"><h1>Struk tidak ditemukan</h1><p>Transaksi ini tidak tersedia untuk akun Anda.</p></section>';
    return;
}
if ($receipt['status_pembayaran'] !== 'lunas' || (float) $receipt['denda'] <= 0) {
    flash('Struk belum tersedia karena pembayaran denda belum tercatat.', 'error');
    redirect('index.php?page=pengembalian');
}
?>
<div class="page-heading no-print">
    <div>
        <span class="eyebrow">BUKTI PEMBAYARAN</span>
        <h1>Struk pembayaran denda</h1>
        <p>Transaksi sudah tercatat lunas. Cetak atau simpan struk ini sebagai PDF.</p>
    </div>
    <button class="button" type="button" onclick="window.print()"><?= svg_icon('printer', 'icon icon-sm') ?> Simpan PDF</button>
</div>

<section class="panel receipt-paper">
    <div class="receipt-header">
        <div class="brand-mark">P</div>
        <div>
            <h2>PinjamAlat</h2>
            <p>Bukti pembayaran denda keterlambatan</p>
        </div>
        <span class="badge success receipt-paid">LUNAS</span>
    </div>
    <div class="receipt-number">
        <span>Nomor struk</span>
        <strong>DENDA-<?= str_pad((string) $receipt['id_pengembalian'], 6, '0', STR_PAD_LEFT) ?></strong>
    </div>
    <div class="receipt-section">
        <h3>Informasi peminjam</h3>
        <div class="receipt-row"><span>Nama</span><strong><?= e($receipt['peminjam']) ?></strong></div>
        <div class="receipt-row"><span>Username</span><strong><?= e($receipt['username']) ?></strong></div>
    </div>
    <div class="receipt-section">
        <h3>Rincian transaksi</h3>
        <div class="receipt-row"><span>Nama alat</span><strong><?= e($receipt['nama_alat']) ?></strong></div>
        <div class="receipt-row"><span>Kode alat</span><strong><?= e($receipt['kode_alat']) ?></strong></div>
        <div class="receipt-row"><span>Jumlah</span><strong><?= (int) $receipt['jumlah'] ?> unit</strong></div>
        <div class="receipt-row"><span>Tanggal pinjam</span><strong><?= format_date_id($receipt['tgl_pinjam']) ?></strong></div>
        <div class="receipt-row"><span>Batas pengembalian</span><strong><?= format_date_id($receipt['tgl_kembali_rencana']) ?></strong></div>
        <div class="receipt-row"><span>Tanggal pengembalian</span><strong><?= format_date_id($receipt['tgl_kembali']) ?></strong></div>
        <div class="receipt-row"><span>Keterlambatan</span><strong><?= (int) $receipt['hari_terlambat'] ?> hari</strong></div>
    </div>
    <div class="receipt-total">
        <span>Total dibayar</span>
        <strong><?= format_rupiah($receipt['denda']) ?></strong>
    </div>
    <div class="receipt-section receipt-payment-meta">
        <div class="receipt-row"><span>Metode pembayaran</span><strong><?= e(strtoupper((string) $receipt['metode_pembayaran'])) ?></strong></div>
        <div class="receipt-row"><span>Waktu pembayaran</span><strong><?= e(date('d/m/Y H:i', strtotime($receipt['dibayar_pada']))) ?></strong></div>
        <div class="receipt-row"><span>Diterima oleh</span><strong><?= e($receipt['penerima'] ?: 'Petugas') ?></strong></div>
    </div>
    <p class="receipt-footer">Struk ini diterbitkan oleh sistem PinjamAlat sebagai bukti pencatatan pembayaran denda.</p>
</section>
