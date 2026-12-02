<?php
declare(strict_types=1);

if (basename($_SERVER['SCRIPT_FILENAME'] ?? '') === basename(__FILE__)) {
    header('Location: ../index.php?page=peminjaman');
    exit;
}

if (!function_exists('render_loans')) {
    function render_loans(PDO $pdo, bool $mine): void
    {
        $status = (string) ($_GET['status'] ?? '');
        $search = trim((string) ($_GET['q'] ?? ''));
        $loans = loan_rows($pdo, $mine, $status, $search);
        $counts = loan_status_counts($pdo, $mine);
        $canPrintReceipt = current_user()['role'] === 'petugas';
        $basePage = $mine ? 'riwayat' : 'peminjaman';
        $tabLabels = [
            '' => ['label' => 'Semua', 'count' => $counts['all']],
            'menunggu' => ['label' => 'Menunggu', 'count' => $counts['menunggu']],
            'disetujui' => ['label' => 'Dipinjam', 'count' => $counts['disetujui']],
            'dikembalikan' => ['label' => 'Dikembalikan', 'count' => $counts['dikembalikan']],
            'ditolak' => ['label' => 'Ditolak', 'count' => $counts['ditolak']],
        ];
        ?>
        <div class="filter-tabs">
            <?php foreach ($tabLabels as $key => $meta):
                $url = 'index.php?page=' . $basePage
                    . ($key !== '' ? '&status=' . urlencode($key) : '')
                    . ($search !== '' ? '&q=' . urlencode($search) : '');
                ?>
                <a class="tab-pill <?= $status === $key ? 'active' : '' ?>" href="<?= e($url) ?>">
                    <?= e($meta['label']) ?>
                    <span class="tab-count"><?= $meta['count'] ?></span>
                </a>
            <?php endforeach; ?>
        </div>
        <form class="filters" method="get">
            <input type="hidden" name="page" value="<?= e($basePage) ?>">
            <?php if ($status !== ''): ?><input type="hidden" name="status" value="<?= e($status) ?>"><?php endif; ?>
            <div class="search-box">
                <?= svg_icon('search', 'icon icon-sm') ?>
                <input name="q" value="<?= e($search) ?>" placeholder="Cari nama peminjam, alat, atau kode...">
            </div>
            <button class="button secondary" type="submit">Terapkan</button>
            <?php if ($search !== '' || $status !== ''): ?>
                <a class="button secondary" href="index.php?page=<?= e($basePage) ?>">Reset</a>
            <?php endif; ?>
        </form>
        <div class="table-wrap"><table>
            <thead><tr>
                <?php if (!$mine): ?><th>Peminjam</th><?php endif; ?>
                <th>Alat</th>
                <th>Jumlah</th>
                <th>Tanggal Pinjam</th>
                <th>Rencana Kembali</th>
                <th>Pengembalian &amp; Denda</th>
                <th>Status</th>
                <?php if (!$mine): ?><th>Aksi</th><?php endif; ?>
            </tr></thead>
            <tbody>
            <?php if (!$loans): ?>
                <tr><td colspan="<?= $mine ? 6 : 8 ?>">
                    <div class="empty-state">
                        <?= svg_icon('clipboard') ?>
                        <strong>Belum ada transaksi</strong>
                        <span>Coba ubah filter status atau kata kunci pencarian Anda.</span>
                    </div>
                </td></tr>
            <?php endif; ?>
            <?php foreach ($loans as $loan):
                $isOverdue = $loan['status'] === 'disetujui' && $loan['tgl_kembali_rencana'] < date('Y-m-d');
                ?>
                <tr>
                    <?php if (!$mine): ?>
                        <td>
                            <strong><?= e($loan['peminjam']) ?></strong>
                            <?php if (!empty($loan['petugas'])): ?><small>Diproses: <?= e($loan['petugas']) ?></small><?php endif; ?>
                        </td>
                    <?php endif; ?>
                    <td>
                        <strong><?= e($loan['nama_alat']) ?></strong>
                        <small><span class="code"><?= e($loan['kode_alat']) ?></span><?= $loan['catatan'] ? ' · ' . e($loan['catatan']) : '' ?></small>
                    </td>
                    <td><strong><?= (int) $loan['jumlah'] ?> unit</strong></td>
                    <td><?= format_date_id($loan['tgl_pinjam']) ?></td>
                    <td>
                        <?= format_date_id($loan['tgl_kembali_rencana']) ?>
                        <?php if ($isOverdue): ?><small style="color:var(--red)">Melewati batas kembali</small><?php endif; ?>
                    </td>
                    <td>
                        <?php if ($loan['status'] === 'dikembalikan' && !empty($loan['tgl_kembali'])): ?>
                            <strong><?= format_date_id($loan['tgl_kembali']) ?></strong>
                            <small>Kondisi: <?= e(ucfirst((string) $loan['kondisi_kembali'])) ?></small>
                            <?php if ((float) $loan['denda'] > 0): ?>
                                <span class="fine-pill" style="margin-top:4px">Denda <?= format_rupiah($loan['denda']) ?> (<?= (int) $loan['hari_terlambat'] ?> hr)</span>
                                <?php if ($mine && $loan['status_pembayaran'] === 'lunas'): ?>
                                    <small>Sudah lunas. Struk dicetak petugas.</small>
                                <?php elseif ($mine): ?>
                                    <small>Menunggu pembayaran denda.</small>
                                <?php endif; ?>
                            <?php endif; ?>
                        <?php elseif ($loan['status'] === 'disetujui'): ?>
                            <?php if ($loan['status_laporan_kembali'] === 'menunggu'): ?>
                                <span class="badge warning">Laporan menunggu persetujuan</span>
                                <?php if (!empty($loan['tgl_laporan'])): ?><small>Dilaporkan: <?= format_date_id($loan['tgl_laporan']) ?></small><?php endif; ?>
                            <?php elseif ($mine): ?>
                                <?php if ($loan['status_laporan_kembali'] === 'ditolak'): ?>
                                    <span class="badge danger">Laporan ditolak</span>
                                    <small>Silakan kirim laporan kembali.</small>
                                <?php endif; ?>
                                <button class="button tiny secondary" type="button" style="margin-top:6px" onclick='openBorrowerReturn(<?= json_encode([
                                    "id" => (int) $loan["id_peminjaman"],
                                    "alat" => $loan["nama_alat"],
                                    "tgl_pinjam" => $loan["tgl_pinjam"],
                                    "tgl_rencana" => $loan["tgl_kembali_rencana"],
                                ], JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_TAG | JSON_HEX_AMP) ?>)'>Laporkan pengembalian</button>
                            <?php else: ?>
                                <span class="subtle">Menunggu laporan dari peminjam</span>
                            <?php endif; ?>
                        <?php else: ?>
                            <span class="subtle">—</span>
                        <?php endif; ?>
                    </td>                    <td>
                        <?= status_badge($loan['status']) ?>
                        <?php if ($canPrintReceipt && $loan['status'] !== 'ditolak'): ?>
                            <a class="button tiny secondary" style="margin-top:6px" href="index.php?page=struk_transaksi&amp;jenis=peminjaman&amp;id=<?= (int) $loan['id_peminjaman'] ?>"><?= svg_icon('printer', 'icon-sm') ?> <?= $loan['status'] === 'menunggu' ? 'Bukti pengajuan' : 'Bukti peminjaman' ?></a>
                        <?php endif; ?>
                        <?php if ($canPrintReceipt && $loan['status'] === 'dikembalikan' && !empty($loan['tgl_kembali'])): ?>
                            <a class="button tiny secondary" style="margin-top:6px" href="index.php?page=struk_transaksi&amp;jenis=pengembalian&amp;id=<?= (int) $loan['id_peminjaman'] ?>"><?= svg_icon('printer', 'icon-sm') ?> Bukti pengembalian</a>
                        <?php endif; ?>
                    </td>
                    <?php if (!$mine): ?>
                        <td>
                            <div class="actions">
                            <?php if ($loan['status'] === 'menunggu'): ?>
                                <form method="post" action="index.php?page=peminjaman" class="inline-form" onsubmit="return confirm('Setujui pengajuan peminjaman ini?')">
                                    <?= csrf_input() ?>
                                    <input type="hidden" name="action" value="decision">
                                    <input type="hidden" name="id_peminjaman" value="<?= (int) $loan['id_peminjaman'] ?>">
                                    <input type="hidden" name="keputusan" value="disetujui">
                                    <button class="button tiny success-button" type="submit"><?= svg_icon('check', 'icon-sm') ?> Setujui</button>
                                </form>
                                <form method="post" action="index.php?page=peminjaman" class="inline-form" onsubmit="return confirm('Tolak pengajuan peminjaman ini?')">
                                    <?= csrf_input() ?>
                                    <input type="hidden" name="action" value="decision">
                                    <input type="hidden" name="id_peminjaman" value="<?= (int) $loan['id_peminjaman'] ?>">
                                    <input type="hidden" name="keputusan" value="ditolak">
                                    <button class="button tiny danger-button" type="submit"><?= svg_icon('x', 'icon-sm') ?> Tolak</button>
                                </form>
                            <?php elseif ($loan['status'] === 'disetujui'): ?>
                                <?php if ($loan['status_laporan_kembali'] === 'menunggu'): ?>
                                    <a class="button tiny" href="index.php?page=pengembalian">Tinjau laporan</a>
                                <?php else: ?>
                                    <span class="subtle">Menunggu laporan peminjam</span>
                                <?php endif; ?>
                            <?php else: ?>
                                <span class="subtle">Selesai</span>
                            <?php endif; ?>
                            </div>
                        </td>
                    <?php endif; ?>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table></div>
        <?php if ($mine): ?>
        <dialog id="borrower-return-dialog">
            <form method="post" action="index.php?page=riwayat" class="modal-form">
                <div class="modal-head">
                    <h2>Laporkan pengembalian</h2>
                    <button type="button" class="icon-button" onclick="document.getElementById('borrower-return-dialog').close()" aria-label="Tutup">×</button>
                </div>
                <?= csrf_input() ?>
                <input type="hidden" name="action" value="report_return">
                <input type="hidden" name="id_peminjaman" id="report-loan-id">
                <div class="mini-item">
                    <div><strong id="report-tool-name">—</strong><small>Petugas akan memeriksa dan menyetujui laporan Anda.</small></div>
                    <span class="badge info" id="report-due-badge">—</span>
                </div>
                <label>Tanggal barang dikembalikan
                    <input type="date" name="tgl_laporan" id="report-return-date" value="<?= date('Y-m-d') ?>" max="<?= date('Y-m-d') ?>" required>
                </label>
                <label>Kondisi barang
                    <select name="kondisi_laporan" required>
                        <option value="baik">Baik</option>
                        <option value="rusak ringan">Rusak ringan</option>
                        <option value="rusak berat">Rusak berat</option>
                    </select>
                </label>
                <label>Catatan untuk petugas
                    <textarea name="catatan" rows="3" placeholder="Keterangan kondisi atau kelengkapan barang (opsional)"></textarea>
                </label>
                <button class="button" type="submit">Kirim laporan pengembalian</button>
            </form>
        </dialog>
        <?php endif;
    }
}

if (($page ?? '') === 'peminjaman'): ?>
    <div class="page-heading">
        <div>
            <span class="eyebrow">OPERASIONAL</span>
            <h1>Transaksi peminjaman</h1>
            <p>Verifikasi pengajuan peminjam dan pantau status seluruh peminjaman alat.</p>
        </div>
        <div class="actions">
            <a class="button secondary" href="index.php?export=excel&amp;jenis=peminjaman"><?= svg_icon('download', 'icon icon-sm') ?> Export Excel</a>
            <a class="button secondary" href="index.php?page=pengembalian"><?= svg_icon('return', 'icon icon-sm') ?> Laporan pengembalian</a>
        </div>
    </div>
    <section class="panel"><?php render_loans($pdo, false); ?></section>
<?php endif;
