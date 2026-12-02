<?php
declare(strict_types=1);

if (basename($_SERVER['SCRIPT_FILENAME'] ?? '') === basename(__FILE__)) {
    header('Location: ../index.php?page=pengembalian');
    exit;
}

$pendingReports = $pdo->query(
    "SELECT lr.*, p.jumlah, p.tgl_pinjam, p.tgl_kembali_rencana,
            u.nama_lengkap AS peminjam, a.nama_alat, a.kode_alat
     FROM laporan_pengembalian lr
     JOIN peminjaman p ON p.id_peminjaman = lr.id_peminjaman
     JOIN users u ON u.id_user = lr.id_user
     JOIN alat a ON a.id_alat = p.id_alat
     WHERE lr.status = 'menunggu'
     ORDER BY lr.dibuat_pada ASC, lr.id_laporan ASC"
)->fetchAll();

$returnedRows = $pdo->query(
    "SELECT pg.*, p.id_peminjaman, p.jumlah, p.tgl_pinjam, p.tgl_kembali_rencana,
            u.nama_lengkap AS peminjam, a.nama_alat, a.kode_alat,
            pet.nama_lengkap AS petugas, penerima.nama_lengkap AS penerima
     FROM pengembalian pg
     JOIN peminjaman p ON p.id_peminjaman = pg.id_peminjaman
     JOIN users u ON u.id_user = p.id_user
     JOIN alat a ON a.id_alat = p.id_alat
     JOIN users pet ON pet.id_user = pg.id_petugas
     LEFT JOIN users penerima ON penerima.id_user = pg.id_penerima
     ORDER BY pg.tgl_kembali DESC, pg.id_pengembalian DESC"
)->fetchAll();
$totalFine = array_sum(array_map(static fn(array $row): float => (float) $row['denda'], $returnedRows));
?>
<div class="page-heading">
    <div>
        <span class="eyebrow">LAPORAN PEMINJAM</span>
        <h1>Verifikasi pengembalian</h1>
        <p>Peminjam melaporkan barang yang dikembalikan. Periksa laporan, lalu setujui atau tolak.</p>
    </div>
    <div class="actions">
        <a class="button secondary" href="index.php?export=excel&amp;jenis=laporan_pengembalian"><?= svg_icon('download', 'icon icon-sm') ?> Export laporan</a>
        <a class="button secondary" href="index.php?export=excel&amp;jenis=pengembalian"><?= svg_icon('download', 'icon icon-sm') ?> Export riwayat</a>
        <a class="button secondary" href="index.php?page=peminjaman"><?= svg_icon('clipboard', 'icon icon-sm') ?> Peminjaman</a>
    </div>
</div>

<div class="mini-stats">
    <div class="mini-stat-pill"><span>Laporan menunggu:</span><strong><?= count($pendingReports) ?></strong></div>
    <div class="mini-stat-pill"><span>Sudah dikembalikan:</span><strong style="color:var(--green)"><?= count($returnedRows) ?></strong></div>
    <div class="mini-stat-pill"><span>Total denda tercatat:</span><strong><?= format_rupiah($totalFine) ?></strong></div>
</div>

<section class="panel" style="margin-bottom:22px">
    <div class="panel-heading">
        <div>
            <h2>Laporan pengembalian baru</h2>
            <p>Pengembalian baru dicatat setelah petugas menyetujui laporan peminjam.</p>
        </div>
    </div>
    <div class="table-wrap"><table>
        <thead><tr><th>Peminjam</th><th>Alat</th><th>Jumlah</th><th>Tanggal dilaporkan</th><th>Kondisi dilaporkan</th><th>Catatan</th><th>Aksi</th></tr></thead>
        <tbody>
        <?php if (!$pendingReports): ?>
            <tr><td colspan="7"><div class="empty-state">
                <?= svg_icon('check') ?>
                <strong>Tidak ada laporan menunggu</strong>
                <span>Laporan peminjam yang perlu diperiksa akan tampil di sini.</span>
            </div></td></tr>
        <?php endif; ?>
        <?php foreach ($pendingReports as $report): ?>
            <tr>
                <td><strong><?= e($report['peminjam']) ?></strong></td>
                <td><strong><?= e($report['nama_alat']) ?></strong><small><span class="code"><?= e($report['kode_alat']) ?></span></small></td>
                <td><?= (int) $report['jumlah'] ?> unit</td>
                <td><strong><?= format_date_id($report['tgl_laporan']) ?></strong><small>Batas: <?= format_date_id($report['tgl_kembali_rencana']) ?></small></td>
                <td><?= status_badge($report['kondisi_laporan']) ?></td>
                <td><?= $report['catatan'] ? e($report['catatan']) : '<span class="subtle">—</span>' ?></td>
                <td>
                    <?php if ($user['role'] === 'petugas'): ?>
                        <div class="actions">
                            <form method="post" action="index.php?page=pengembalian" class="inline-form" onsubmit="return confirm('Setujui laporan ini dan catat barang sudah dikembalikan?')">
                                <?= csrf_input() ?>
                                <input type="hidden" name="action" value="verify_return_report">
                                <input type="hidden" name="id_laporan" value="<?= (int) $report['id_laporan'] ?>">
                                <input type="hidden" name="keputusan" value="disetujui">
                                <button class="button tiny success-button" type="submit"><?= svg_icon('check', 'icon-sm') ?> Setujui</button>
                            </form>
                            <form method="post" action="index.php?page=pengembalian" class="inline-form" onsubmit="return confirm('Tolak laporan ini? Peminjam dapat mengirim ulang laporan.')">
                                <?= csrf_input() ?>
                                <input type="hidden" name="action" value="verify_return_report">
                                <input type="hidden" name="id_laporan" value="<?= (int) $report['id_laporan'] ?>">
                                <input type="hidden" name="keputusan" value="ditolak">
                                <button class="button tiny danger-button" type="submit"><?= svg_icon('x', 'icon-sm') ?> Tolak</button>
                            </form>
                        </div>
                    <?php else: ?>
                        <span class="subtle">Verifikasi hanya oleh petugas</span>
                    <?php endif; ?>
                </td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table></div>
</section>

<section class="panel">
    <div class="panel-heading">
        <div>
            <h2>Riwayat pengembalian</h2>
            <p>Daftar barang yang laporan pengembaliannya sudah disetujui.</p>
        </div>
    </div>
    <div class="table-wrap"><table>
        <thead><tr><th>Peminjam</th><th>Alat</th><th>Jumlah</th><th>Tgl Kembali</th><th>Kondisi</th><th>Keterlambatan &amp; Denda</th><th>Pembayaran</th><th>Bukti</th><th>Aksi</th></tr></thead>
        <tbody>
        <?php if (!$returnedRows): ?>
            <tr><td colspan="9"><div class="empty-state">
                <?= svg_icon('history') ?>
                <strong>Belum ada pengembalian disetujui</strong>
                <span>Riwayat pengembalian yang disetujui akan tampil di sini.</span>
            </div></td></tr>
        <?php endif; ?>
        <?php foreach ($returnedRows as $row): ?>
            <tr>
                <td><strong><?= e($row['peminjam']) ?></strong></td>
                <td><strong><?= e($row['nama_alat']) ?></strong><small><span class="code"><?= e($row['kode_alat']) ?></span><?= $row['catatan'] ? ' · ' . e($row['catatan']) : '' ?></small></td>
                <td><?= (int) $row['jumlah'] ?> unit</td>
                <td><strong><?= format_date_id($row['tgl_kembali']) ?></strong><small>Rencana: <?= format_date_id($row['tgl_kembali_rencana']) ?></small></td>
                <td><?= status_badge($row['kondisi_kembali']) ?></td>
                <td>
                    <?php if ((int) $row['hari_terlambat'] > 0): ?>
                        <span class="fine-pill"><?= (int) $row['hari_terlambat'] ?> hari · <?= format_rupiah($row['denda']) ?></span>
                    <?php else: ?>
                        <span class="badge success">Tepat waktu</span>
                    <?php endif; ?>
                </td>
                <td>
                    <?php if ((float) $row['denda'] <= 0): ?>
                        <span class="badge success">Tidak ada denda</span>
                    <?php elseif ($row['status_pembayaran'] === 'lunas'): ?>
                        <span class="badge success">Lunas</span>
                        <small><?= e(strtoupper((string) $row['metode_pembayaran'])) ?> · <?= e($row['penerima'] ?: $row['petugas']) ?></small>
                    <?php else: ?>
                        <span class="badge warning">Belum dibayar</span>
                    <?php endif; ?>
                </td>
                <td>
                    <?php if ($user['role'] === 'petugas'): ?>
                        <a class="button tiny secondary" href="index.php?page=struk_transaksi&amp;jenis=pengembalian&amp;id=<?= (int) $row['id_peminjaman'] ?>"><?= svg_icon('printer', 'icon-sm') ?> Bukti kembali</a>
                    <?php else: ?>
                        <span class="subtle">Khusus petugas</span>
                    <?php endif; ?>
                </td>
                <td>
                    <?php if ($user['role'] === 'petugas' && (float) $row['denda'] > 0 && $row['status_pembayaran'] === 'lunas'): ?>
                        <a class="button tiny secondary" href="index.php?page=struk_denda&amp;id=<?= (int) $row['id_pengembalian'] ?>"><?= svg_icon('printer', 'icon-sm') ?> Cetak struk</a>
                    <?php elseif ((float) $row['denda'] > 0 && $row['status_pembayaran'] !== 'lunas'): ?>
                        <form method="post" action="index.php?page=pengembalian" class="inline-form">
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
                    <?php elseif ((float) $row['denda'] > 0): ?>
                        <span class="subtle">Struk dicetak petugas</span>
                    <?php else: ?>
                        <span class="subtle">—</span>
                    <?php endif; ?>
                </td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table></div>
</section>
