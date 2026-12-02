<?php
declare(strict_types=1);

if (basename($_SERVER['SCRIPT_FILENAME'] ?? '') === basename(__FILE__)) {
    $qs = $_SERVER['QUERY_STRING'] ?? '';
    header('Location: ../index.php?page=cetak_barcode' . ($qs !== '' ? '&' . $qs : ''));
    exit;
}

$allTools = $pdo->query('SELECT a.*, k.nama_kategori FROM alat a JOIN kategori k ON k.id_kategori = a.id_kategori ORDER BY a.nama_alat')->fetchAll();
$selectedId = filter_var($_GET['id_alat'] ?? '', FILTER_VALIDATE_INT) ?: 0;
$labelCount = max(1, min(60, (int) ($_GET['jumlah'] ?? 6)));
$printAll = ($_GET['semua'] ?? '') === '1';

$selectedTool = null;
foreach ($allTools as $item) {
    if ((int) $item['id_alat'] === $selectedId) {
        $selectedTool = $item;
        break;
    }
}
if (!$selectedTool && !$printAll && $allTools) {
    $selectedTool = $allTools[0];
    $selectedId = (int) $selectedTool['id_alat'];
}

$labelsToRender = [];
if ($printAll) {
    foreach ($allTools as $item) {
        $labelsToRender[] = $item;
    }
} elseif ($selectedTool) {
    for ($i = 0; $i < $labelCount; $i++) {
        $labelsToRender[] = $selectedTool;
    }
}
?>
<div class="page-heading no-print">
    <div>
        <span class="eyebrow">INVENTARIS &amp; LABEL</span>
        <h1>Cetak barcode alat</h1>
        <p>Buat dan cetak stiker barcode Code 128 untuk ditempel pada setiap unit barang.</p>
    </div>
    <div class="actions">
        <a class="button secondary" href="index.php?page=cetak_barcode&semua=1"><?= svg_icon('box', 'icon icon-sm') ?> Semua jenis alat</a>
        <button class="button" type="button" onclick="window.print()" <?= !$labelsToRender ? 'disabled' : '' ?>>
            <?= svg_icon('printer', 'icon icon-sm') ?> Cetak sekarang
        </button>
    </div>
</div>

<section class="panel form-panel no-print" style="max-width:100%;margin-bottom:22px">
    <form class="filters" style="padding:0" method="get">
        <input type="hidden" name="page" value="cetak_barcode">
        <select name="id_alat" style="flex:1;min-width:240px">
            <?php foreach ($allTools as $tool): ?>
                <option value="<?= (int) $tool['id_alat'] ?>" <?= $selectedId === (int) $tool['id_alat'] && !$printAll ? 'selected' : '' ?>>
                    <?= e($tool['nama_alat']) ?> (<?= e($tool['kode_alat']) ?>) — <?= e($tool['nama_kategori']) ?>
                </option>
            <?php endforeach; ?>
        </select>
        <input type="number" name="jumlah" min="1" max="60" value="<?= $labelCount ?>" style="max-width:120px" title="Jumlah label">
        <button class="button secondary" type="submit">Pratinjau label</button>
    </form>
</section>

<section class="panel">
    <div class="panel-heading no-print">
        <div>
            <h2>Pratinjau lembar stiker (<?= count($labelsToRender) ?> label)</h2>
            <p>Format Code 128 siap cetak untuk kertas stiker maupun A4.</p>
        </div>
        <span class="badge info">CODE 128</span>
    </div>
    <div class="panel-body">
        <?php if (!$labelsToRender): ?>
            <div class="empty-state">
                <?= svg_icon('barcode') ?>
                <strong>Belum ada data alat</strong>
                <span>Tambahkan data alat terlebih dahulu untuk mencetak label barcode.</span>
            </div>
        <?php else: ?>
            <div class="barcode-sheet" id="barcode-sheet">
                <?php foreach ($labelsToRender as $idx => $item): ?>
                    <article class="barcode-sticker">
                        <div class="sticker-cat"><?= e($item['nama_kategori']) ?></div>
                        <h3><?= e($item['nama_alat']) ?></h3>
                        <svg class="barcode-svg" data-code="<?= e($item['kode_alat']) ?>" id="bc-<?= $idx ?>"></svg>
                        <div class="sticker-code"><?= e($item['kode_alat']) ?></div>
                    </article>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </div>
</section>
