<?php
/**
 * Grafik batang horizontal ketercapaian (HTML/CSS, ikut tercetak berwarna).
 *
 * @var list<array{label: string, ok: int, not: int, total: int, avg: float, sub?: string}> $rows
 * @var string $mode    'achieve' (tercapai vs belum) | 'avg' (rata-rata nilai 0–100)
 * @var string $caption judul tabel data aksesibel
 */
$mode ??= 'achieve';
?>
<?php if (! $rows): ?>
    <p class="text-sm text-muted">Belum ada nilai untuk ditampilkan.</p>
<?php else: ?>
<div class="ach" role="img" aria-label="<?= esc($caption, 'attr') ?>">
    <?php foreach ($rows as $r): $pct = $r['total'] ? round($r['ok'] / $r['total'] * 100) : 0; ?>
        <div class="ach-row">
            <span class="ach-label" title="<?= esc($r['label'], 'attr') ?>"><?= esc($r['label']) ?><?php if (! empty($r['sub'])): ?><small><?= esc($r['sub']) ?></small><?php endif ?></span>
            <?php if ($mode === 'avg'): ?>
                <span class="ach-track"><span class="ach-avg" style="width: <?= max(0, min(100, $r['avg'])) ?>%"></span></span>
                <span class="ach-val"><b><?= fmt_num($r['avg'], 1) ?></b> rata-rata</span>
            <?php else: ?>
                <span class="ach-track"><span class="ach-ok" style="width: <?= $pct ?>%"></span><span class="ach-no" style="width: <?= 100 - $pct ?>%"></span></span>
                <span class="ach-val"><b><?= $pct ?>%</b> tercapai <small><?= $r['ok'] ?>/<?= $r['total'] ?> siswa</small></span>
            <?php endif ?>
        </div>
    <?php endforeach ?>
    <?php if ($mode !== 'avg'): ?>
        <p class="ach-legend"><span class="ach-dot ach-ok"></span> Tercapai <span class="ach-dot ach-no"></span> Belum tercapai (tingkat Perlu bimbingan)</p>
    <?php endif ?>
</div>
<div class="sr-only">
<table>
    <caption><?= esc($caption) ?></caption>
    <thead><tr><th scope="col">Kelompok</th><th scope="col">Tercapai</th><th scope="col">Belum tercapai</th><th scope="col">Rata-rata</th></tr></thead>
    <tbody><?php foreach ($rows as $r): ?><tr><th scope="row"><?= esc($r['label']) ?></th><td><?= $r['ok'] ?></td><td><?= $r['not'] ?></td><td><?= fmt_num($r['avg'], 1) ?></td></tr><?php endforeach ?></tbody>
</table>
</div>
<?php endif ?>
