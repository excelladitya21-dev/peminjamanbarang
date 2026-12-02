<?php
declare(strict_types=1);

if (basename($_SERVER['SCRIPT_FILENAME'] ?? '') === basename(__FILE__)) {
    header('Location: ../index.php?page=backup_restore');
    exit;
}

if (($page ?? '') === 'backup_restore'):
    $dir = backup_directory();
    $files = glob($dir . DIRECTORY_SEPARATOR . '*.sql') ?: [];
    usort($files, static fn(string $a, string $b): int => filemtime($b) <=> filemtime($a));

    $tableNames = $pdo->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN);
    $totalRows = 0;
    foreach ($tableNames as $tbl) {
        $safeTbl = str_replace('`', '``', (string) $tbl);
        $totalRows += (int) $pdo->query("SELECT COUNT(*) FROM `{$safeTbl}`")->fetchColumn();
    }
    ?>
    <div class="page-heading">
        <div>
            <span class="eyebrow">ADMINISTRASI DATABASE</span>
            <h1>Backup &amp; Restore Database</h1>
            <p>Cadangkan seluruh data inventaris dan transaksi ke format SQL atau pulihkan database dari cadangan.</p>
        </div>
    </div>

    <div class="mini-stats">
        <div class="mini-stat-pill"><span>Database aktif:</span><strong><?= e(DB_NAME) ?></strong></div>
        <div class="mini-stat-pill"><span>Jumlah tabel:</span><strong><?= count($tableNames) ?></strong></div>
        <div class="mini-stat-pill"><span>Total baris data:</span><strong><?= $totalRows ?></strong></div>
        <div class="mini-stat-pill"><span>Snapshot tersimpan:</span><strong><?= count($files) ?></strong></div>
    </div>

    <div class="apply-layout" style="grid-template-columns:1fr 1fr;margin-bottom:22px">
        <section class="panel form-panel">
            <span class="eyebrow">CADANGKAN DATA</span>
            <h2 style="margin:6px 0 6px;font-size:18px">Backup Database</h2>
            <p class="subtle" style="margin:0 0 18px">Ekspor struktur tabel dan seluruh isi database <code><?= e(DB_NAME) ?></code> menjadi file <code>.sql</code>.</p>
            <div class="hint" style="margin-bottom:18px">
                <?= svg_icon('info', 'icon icon-sm') ?>
                <span>Disarankan membuat snapshot sebelum mengubah data massal atau melakukan restore.</span>
            </div>
            <div class="actions">
                <form method="post" action="index.php?page=backup_restore" class="inline-form">
                    <?= csrf_input() ?>
                    <input type="hidden" name="action" value="backup_download">
                    <button class="button" type="submit"><?= svg_icon('download', 'icon icon-sm') ?> Unduh Backup (.sql)</button>
                </form>
                <form method="post" action="index.php?page=backup_restore" class="inline-form">
                    <?= csrf_input() ?>
                    <input type="hidden" name="action" value="backup_save">
                    <button class="button secondary" type="submit"><?= svg_icon('database', 'icon icon-sm') ?> Simpan Snapshot</button>
                </form>
            </div>
        </section>

        <section class="panel form-panel">
            <span class="eyebrow">PULIHKAN DATA</span>
            <h2 style="margin:6px 0 6px;font-size:18px">Restore Database</h2>
            <p class="subtle" style="margin:0 0 18px">Unggah file <code>.sql</code> hasil backup untuk mengembalikan kondisi database.</p>
            <form method="post" action="index.php?page=backup_restore" enctype="multipart/form-data" class="stack-form" onsubmit="return confirm('Restore akan menimpa data yang ada di database saat ini. Lanjutkan?')">
                <?= csrf_input() ?>
                <input type="hidden" name="action" value="restore_upload">
                <label>Pilih file SQL (.sql, maks. 10 MB)
                    <input type="file" name="sql_file" accept=".sql" required>
                </label>
                <button class="button danger-button" type="submit" style="align-self:flex-start">
                    <?= svg_icon('upload', 'icon icon-sm') ?> Unggah &amp; Restore
                </button>
            </form>
        </section>
    </div>

    <section class="panel">
        <div class="panel-heading">
            <div>
                <h2>Snapshot backup tersimpan di server</h2>
                <p>Arsip file <code>.sql</code> yang disimpan di direktori aman <code>storage/backups/</code>.</p>
            </div>
        </div>
        <div class="table-wrap"><table>
            <thead><tr><th>Nama File</th><th>Ukuran</th><th>Waktu Dibuat</th><th>Aksi</th></tr></thead>
            <tbody>
            <?php if (!$files): ?>
                <tr><td colspan="4">
                    <div class="empty-state">
                        <?= svg_icon('database') ?>
                        <strong>Belum ada snapshot tersimpan</strong>
                        <span>Klik tombol "Simpan Snapshot" untuk membuat cadangan di server.</span>
                    </div>
                </td></tr>
            <?php endif; ?>
            <?php foreach ($files as $path):
                $name = basename($path);
                $sizeKb = number_format(filesize($path) / 1024, 1, ',', '.');
                $mtime = date('Y-m-d H:i:s', (int) filemtime($path));
                ?>
                <tr>
                    <td><span class="code"><?= e($name) ?></span></td>
                    <td><?= e($sizeKb) ?> KB</td>
                    <td><?= e($mtime) ?></td>
                    <td>
                        <div class="actions">
                            <form method="post" action="index.php?page=backup_restore" class="inline-form">
                                <?= csrf_input() ?>
                                <input type="hidden" name="action" value="backup_snapshot_download">
                                <input type="hidden" name="filename" value="<?= e($name) ?>">
                                <button class="button tiny secondary" type="submit"><?= svg_icon('download', 'icon-sm') ?> Unduh</button>
                            </form>
                            <form method="post" action="index.php?page=backup_restore" class="inline-form" onsubmit="return confirm('Pulihkan database menggunakan snapshot <?= e($name) ?>?')">
                                <?= csrf_input() ?>
                                <input type="hidden" name="action" value="restore_snapshot">
                                <input type="hidden" name="filename" value="<?= e($name) ?>">
                                <button class="button tiny success-button" type="submit">Pulihkan</button>
                            </form>
                            <form method="post" action="index.php?page=backup_restore" class="inline-form" onsubmit="return confirm('Hapus snapshot <?= e($name) ?>?')">
                                <?= csrf_input() ?>
                                <input type="hidden" name="action" value="delete_snapshot">
                                <input type="hidden" name="filename" value="<?= e($name) ?>">
                                <button class="button tiny danger-button" type="submit">Hapus</button>
                            </form>
                        </div>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table></div>
    </section>
<?php endif;
