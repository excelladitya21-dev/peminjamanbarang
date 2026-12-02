<?php
declare(strict_types=1);

if (basename($_SERVER['SCRIPT_FILENAME'] ?? '') === basename(__FILE__)) {
    header('Location: ../index.php?page=alat');
    exit;
}

$search = trim((string) ($_GET['q'] ?? ''));
$catFilter = filter_var($_GET['kategori'] ?? '', FILTER_VALIDATE_INT) ?: 0;
$sql = 'SELECT a.*, k.nama_kategori FROM alat a JOIN kategori k ON k.id_kategori = a.id_kategori WHERE 1=1';
$params = [];
if ($search !== '') {
    $sql .= ' AND (a.nama_alat LIKE ? OR a.kode_alat LIKE ? OR k.nama_kategori LIKE ?)';
    $needle = '%' . $search . '%';
    array_push($params, $needle, $needle, $needle);
}
if ($catFilter > 0) {
    $sql .= ' AND a.id_kategori = ?';
    $params[] = $catFilter;
}
$sql .= ' ORDER BY a.nama_alat';
$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$tools = $stmt->fetchAll();
$categories = $pdo->query('SELECT * FROM kategori ORDER BY nama_kategori')->fetchAll();
$invSummary = $pdo->query("SELECT COUNT(*) jenis, COALESCE(SUM(stok), 0) unit, COALESCE(SUM(kondisi='baik'), 0) baik, COALESCE(SUM(kondisi!='baik'), 0) bermasalah FROM alat")->fetch();
?>
<div class="page-heading">
    <div>
        <span class="eyebrow">MASTER DATA</span>
        <h1>Data alat</h1>
        <p>Kelola inventaris, pindai barcode, dan cetak label barang.</p>
    </div>
    <div class="actions">
        <a class="button secondary" href="index.php?export=excel&amp;jenis=alat"><?= svg_icon('download', 'icon icon-sm') ?> Export Excel</a>
        <button class="button secondary" type="button" onclick="openBarcodeScanner()"><?= svg_icon('scan', 'icon icon-sm') ?> Scan kamera</button>
        <button class="button secondary" type="button" onclick="openToolForHardwareScanner()">Scanner USB</button>
        <a class="button secondary" href="index.php?page=cetak_barcode"><?= svg_icon('barcode', 'icon icon-sm') ?> Cetak barcode</a>
        <button class="button" type="button" onclick="openTool()"><?= svg_icon('plus', 'icon icon-sm') ?> Tambah alat</button>
    </div>
</div>

<div class="mini-stats">
    <div class="mini-stat-pill"><span>Total jenis:</span><strong><?= (int) ($invSummary['jenis'] ?? 0) ?></strong></div>
    <div class="mini-stat-pill"><span>Total unit:</span><strong><?= (int) ($invSummary['unit'] ?? 0) ?></strong></div>
    <div class="mini-stat-pill"><span>Kondisi baik:</span><strong style="color:var(--green)"><?= (int) ($invSummary['baik'] ?? 0) ?></strong></div>
    <div class="mini-stat-pill"><span>Perlu perbaikan:</span><strong style="color:var(--amber)"><?= (int) ($invSummary['bermasalah'] ?? 0) ?></strong></div>
</div>

<form class="filters standalone" id="tool-search-form" method="get">
    <input type="hidden" name="page" value="alat">
    <div class="search-box">
        <?= svg_icon('search', 'icon icon-sm') ?>
        <input id="tool-search" name="q" value="<?= e($search) ?>" placeholder="Cari nama, kode barcode, atau kategori...">
    </div>
    <select name="kategori">
        <option value="">Semua kategori</option>
        <?php foreach ($categories as $category): ?>
            <option value="<?= (int) $category['id_kategori'] ?>" <?= $catFilter === (int) $category['id_kategori'] ? 'selected' : '' ?>>
                <?= e($category['nama_kategori']) ?>
            </option>
        <?php endforeach; ?>
    </select>
    <button class="button secondary" type="submit">Cari alat</button>
    <?php if ($search !== '' || $catFilter > 0): ?>
        <a class="button secondary" href="index.php?page=alat">Reset</a>
    <?php endif; ?>
</form>

<section class="panel"><div class="table-wrap"><table>
    <thead><tr><th>Kode</th><th>Nama Alat</th><th>Kategori</th><th>Stok</th><th>Kondisi</th><th>Keterangan</th><th>Aksi</th></tr></thead>
    <tbody>
    <?php if (!$tools): ?>
        <tr><td colspan="7">
            <div class="empty-state">
                <?= svg_icon('wrench') ?>
                <strong>Alat tidak ditemukan</strong>
                <span>Tambahkan alat baru atau ubah kata kunci pencarian.</span>
            </div>
        </td></tr>
    <?php endif; ?>
    <?php foreach ($tools as $tool): ?>
        <tr>
            <td><span class="code"><?= e($tool['kode_alat']) ?></span></td>
            <td><strong><?= e($tool['nama_alat']) ?></strong></td>
            <td><?= e($tool['nama_kategori']) ?></td>
            <td><span class="stock <?= (int) $tool['stok'] < 1 ? 'out' : '' ?>"><?= (int) $tool['stok'] ?> unit</span></td>
            <td><?= status_badge($tool['kondisi']) ?></td>
            <td><?= e($tool['keterangan'] ?: '—') ?></td>
            <td>
                <div class="actions">
                    <a class="button tiny secondary" href="index.php?page=cetak_barcode&id_alat=<?= (int) $tool['id_alat'] ?>">
                        <?= svg_icon('printer', 'icon-sm') ?> Barcode
                    </a>
                    <button class="button tiny secondary" type="button" onclick='editTool(<?= json_encode($tool, JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_TAG | JSON_HEX_AMP) ?>)'>Ubah</button>
                    <form method="post" action="index.php?page=alat" class="inline-form" onsubmit="return confirm('Hapus alat ini? Alat yang memiliki riwayat transaksi tidak dapat dihapus.')">
                        <?= csrf_input() ?>
                        <input type="hidden" name="action" value="delete_tool">
                        <input type="hidden" name="id_alat" value="<?= (int) $tool['id_alat'] ?>">
                        <button class="button tiny danger-button" type="submit">Hapus</button>
                    </form>
                </div>
            </td>
        </tr>
    <?php endforeach; ?>
    </tbody>
</table></div></section>

<dialog id="barcode-dialog" class="barcode-dialog" onclose="stopBarcodeScanner()">
    <div class="modal-form">
        <div class="modal-head">
            <h2>Scan barcode barang</h2>
            <button type="button" class="icon-button" onclick="document.getElementById('barcode-dialog').close()" aria-label="Tutup">×</button>
        </div>
        <p id="barcode-status" class="subtle">Arahkan kamera ke barcode atau masukkan kode barang secara manual.</p>
        <video id="barcode-video" class="barcode-video" playsinline muted></video>
        <form class="stack-form" onsubmit="searchScannedCode(event)">
            <label>Kode barcode / kode alat
                <input id="barcode-manual-code" autocomplete="off" placeholder="Contoh: ELK-001" required>
            </label>
            <button class="button" type="submit">Cari barang</button>
        </form>
    </div>
</dialog>

<dialog id="tool-dialog">
    <form method="post" action="index.php?page=alat" class="modal-form">
        <div class="modal-head">
            <h2 id="tool-title">Tambah alat</h2>
            <button type="button" class="icon-button" onclick="document.getElementById('tool-dialog').close()" aria-label="Tutup">×</button>
        </div>
        <?= csrf_input() ?>
        <input type="hidden" name="action" value="save_tool">
        <input type="hidden" name="id_alat" id="tool-id">
        <label>Kategori
            <select name="id_kategori" id="tool-category" required>
                <?php foreach ($categories as $category): ?>
                    <option value="<?= (int) $category['id_kategori'] ?>"><?= e($category['nama_kategori']) ?></option>
                <?php endforeach; ?>
            </select>
        </label>
        <label>Kode alat
            <input name="kode_alat" id="tool-code" required autocomplete="off" placeholder="Contoh: ELK-003 atau scan barcode">
        </label>
        <label>Nama alat
            <input name="nama_alat" id="tool-name" required placeholder="Nama lengkap alat">
        </label>
        <div class="form-row">
            <label>Stok
                <input type="number" min="0" name="stok" id="tool-stock" required>
            </label>
            <label>Kondisi
                <select name="kondisi" id="tool-condition">
                    <option value="baik">Baik</option>
                    <option value="rusak ringan">Rusak ringan</option>
                    <option value="rusak berat">Rusak berat</option>
                </select>
            </label>
        </div>
        <label>Keterangan
            <textarea name="keterangan" id="tool-note" rows="3" placeholder="Spesifikasi atau catatan alat"></textarea>
        </label>
        <button class="button" type="submit">Simpan alat</button>
    </form>
</dialog>
