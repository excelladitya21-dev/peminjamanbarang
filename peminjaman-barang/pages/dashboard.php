<?php
declare(strict_types=1);

if (basename($_SERVER['SCRIPT_FILENAME'] ?? '') === basename(__FILE__)) {
    header('Location: ../index.php?page=dashboard');
    exit;
}

$isPeminjam = $user['role'] === 'peminjam';
if ($isPeminjam) {
    $stmt = $pdo->prepare("SELECT COUNT(*) total, COALESCE(SUM(status='menunggu'), 0) pending, COALESCE(SUM(status='disetujui'), 0) approved FROM peminjaman WHERE id_user = ?");
    $stmt->execute([(int) $user['id_user']]);
} else {
    $stmt = $pdo->query("SELECT COUNT(*) total, COALESCE(SUM(status='menunggu'), 0) pending, COALESCE(SUM(status='disetujui'), 0) approved FROM peminjaman");
}
$stats = $stmt->fetch();
$toolStats = $pdo->query("SELECT COUNT(*) jenis, COALESCE(SUM(stok), 0) total_unit,
    COALESCE(SUM(kondisi = 'baik'), 0) baik,
    COALESCE(SUM(kondisi = 'rusak ringan'), 0) ringan,
    COALESCE(SUM(kondisi = 'rusak berat'), 0) berat FROM alat")->fetch();
$categoryCount = (int) $pdo->query('SELECT COUNT(*) FROM kategori')->fetchColumn();
$recent = array_slice(loan_rows($pdo, $isPeminjam, '', ''), 0, 6);
$readyTools = $pdo->query("SELECT a.id_alat, a.nama_alat, a.kode_alat, a.stok, k.nama_kategori FROM alat a JOIN kategori k ON k.id_kategori = a.id_kategori WHERE a.kondisi = 'baik' AND a.stok > 0 ORDER BY a.stok DESC LIMIT 4")->fetchAll();
$totalTools = max(1, (int) ($toolStats['jenis'] ?? 0));
?>
<section class="hero-banner">
    <div>
        <span class="eyebrow">RINGKASAN WORKSPACE</span>
        <h1>Halo, <?= e($user['nama_lengkap']) ?></h1>
        <p>
            <?php if ($isPeminjam): ?>
                Pantau pengajuan peminjaman Anda atau telusuri katalog alat yang siap digunakan.
            <?php elseif ($user['role'] === 'petugas'): ?>
                Tinjau pengajuan baru yang masuk dan catat pengembalian barang secara tepat waktu.
            <?php else: ?>
                Kelola seluruh data inventaris, cetak barcode, transaksi peminjaman, pengembalian, serta backup database.
            <?php endif; ?>
        </p>
    </div>
    <div class="hero-actions">
        <?php if ($isPeminjam): ?>
            <a class="button" href="index.php?page=ajukan"><?= svg_icon('plus', 'icon icon-sm') ?> Ajukan pinjaman</a>
            <a class="button secondary" href="index.php?page=katalog">Lihat katalog</a>
        <?php else: ?>
            <a class="button" href="index.php?page=peminjaman"><?= svg_icon('clipboard', 'icon icon-sm') ?> Kelola peminjaman</a>
            <a class="button secondary" href="index.php?page=pengembalian"><?= svg_icon('return', 'icon icon-sm') ?> Pengembalian</a>
            <?php if ($user['role'] === 'admin'): ?>
                <a class="button secondary" href="index.php?page=alat">Data alat</a>
            <?php endif; ?>
        <?php endif; ?>
    </div>
</section>

<div class="stats-grid">
    <article class="stat-card">
        <div class="stat-top"><div class="stat-icon purple"><?= svg_icon('clipboard') ?></div></div>
        <span>Total transaksi</span>
        <strong><?= (int) ($stats['total'] ?? 0) ?></strong>
        <small><?= $isPeminjam ? 'Semua pengajuan Anda' : 'Semua transaksi tercatat' ?></small>
    </article>
    <article class="stat-card">
        <div class="stat-top"><div class="stat-icon orange"><?= svg_icon('clock') ?></div></div>
        <span>Menunggu persetujuan</span>
        <strong><?= (int) ($stats['pending'] ?? 0) ?></strong>
        <small>Perlu ditindaklanjuti</small>
    </article>
    <article class="stat-card">
        <div class="stat-top"><div class="stat-icon green"><?= svg_icon('check') ?></div></div>
        <span>Sedang dipinjam</span>
        <strong><?= (int) ($stats['approved'] ?? 0) ?></strong>
        <small>Aktif belum dikembalikan</small>
    </article>
    <article class="stat-card">
        <div class="stat-top"><div class="stat-icon blue"><?= svg_icon('box') ?></div></div>
        <span>Ketersediaan alat</span>
        <strong><?= (int) ($toolStats['jenis'] ?? 0) ?> <span style="font-size:14px;font-weight:600;color:var(--muted)">jenis</span></strong>
        <small><?= (int) ($toolStats['total_unit'] ?? 0) ?> unit · <?= $categoryCount ?> kategori</small>
    </article>
</div>

<div class="dashboard-grid">
    <section class="panel">
        <div class="panel-heading">
            <div>
                <h2>Transaksi terbaru</h2>
                <p>Pembaruan status pengajuan peminjaman terkini.</p>
            </div>
            <a class="text-link" href="index.php?page=<?= $isPeminjam ? 'riwayat' : 'peminjaman' ?>">
                Lihat semua <?= svg_icon('arrow-right', 'icon-sm') ?>
            </a>
        </div>
        <div class="table-wrap"><table>
            <thead><tr>
                <?php if (!$isPeminjam): ?><th>Peminjam</th><?php endif; ?>
                <th>Alat</th>
                <th>Jumlah</th>
                <th>Tanggal</th>
                <th>Status</th>
            </tr></thead>
            <tbody>
                <?php if (!$recent): ?>
                    <tr><td colspan="<?= $isPeminjam ? 4 : 5 ?>">
                        <div class="empty-state">
                            <?= svg_icon('clipboard') ?>
                            <strong>Belum ada transaksi</strong>
                            <span>Aktivitas peminjaman terbaru akan tampil di sini.</span>
                        </div>
                    </td></tr>
                <?php endif; ?>
                <?php foreach ($recent as $row): ?>
                    <tr>
                        <?php if (!$isPeminjam): ?><td><strong><?= e($row['peminjam']) ?></strong></td><?php endif; ?>
                        <td>
                            <strong><?= e($row['nama_alat']) ?></strong>
                            <small><span class="code"><?= e($row['kode_alat']) ?></span></small>
                        </td>
                        <td><?= (int) $row['jumlah'] ?> unit</td>
                        <td><?= format_date_id($row['tgl_pengajuan']) ?></td>
                        <td><?= status_badge($row['status']) ?></td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table></div>
    </section>

    <section class="panel">
        <div class="panel-heading">
            <div>
                <h2>Kesehatan inventaris</h2>
                <p>Distribusi kondisi seluruh jenis alat.</p>
            </div>
        </div>
        <div class="panel-body">
            <div class="health-list">
                <div>
                    <div class="health-item-head"><span>Kondisi Baik</span><strong><?= (int) ($toolStats['baik'] ?? 0) ?> jenis</strong></div>
                    <div class="progress-track"><div class="progress-fill good" style="width:<?= round(((int) ($toolStats['baik'] ?? 0) / $totalTools) * 100) ?>%"></div></div>
                </div>
                <div>
                    <div class="health-item-head"><span>Rusak Ringan</span><strong><?= (int) ($toolStats['ringan'] ?? 0) ?> jenis</strong></div>
                    <div class="progress-track"><div class="progress-fill warn" style="width:<?= round(((int) ($toolStats['ringan'] ?? 0) / $totalTools) * 100) ?>%"></div></div>
                </div>
                <div>
                    <div class="health-item-head"><span>Rusak Berat</span><strong><?= (int) ($toolStats['berat'] ?? 0) ?> jenis</strong></div>
                    <div class="progress-track"><div class="progress-fill bad" style="width:<?= round(((int) ($toolStats['berat'] ?? 0) / $totalTools) * 100) ?>%"></div></div>
                </div>
            </div>

            <div class="mini-list">
                <div class="mini-list-title">Siap Dipinjam</div>
                <?php if (!$readyTools): ?>
                    <p class="subtle" style="margin:0">Belum ada alat yang tersedia.</p>
                <?php endif; ?>
                <?php foreach ($readyTools as $item): ?>
                    <div class="mini-item">
                        <div>
                            <strong><?= e($item['nama_alat']) ?></strong>
                            <small><?= e($item['nama_kategori']) ?> · <?= e($item['kode_alat']) ?></small>
                        </div>
                        <?php if ($isPeminjam): ?>
                            <a class="button tiny" href="index.php?page=ajukan&id_alat=<?= (int) $item['id_alat'] ?>">Pinjam</a>
                        <?php else: ?>
                            <span class="stock"><?= (int) $item['stok'] ?> unit</span>
                        <?php endif; ?>
                    </div>
                <?php endforeach; ?>
            </div>
        </div>
    </section>
</div>
