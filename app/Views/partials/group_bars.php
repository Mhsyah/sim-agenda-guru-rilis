<?php
/**
 * Grafik batang vertikal berkelompok (HTML/CSS, ikut tercetak berwarna) — mis. per kelas × per TP.
 *
 * @var list<string>                                              $cats    label kategori (kelas)
 * @var list<array{name: string, color: string, values: list<?float>}> $series
 * @var float                                                     $max     nilai puncak sumbu (mis. 100)
 * @var string                                                    $fmt     'num' | 'pct' (nilai 0–1 ditampilkan sebagai %)
 * @var string                                                    $caption
 */
$fmt ??= 'num';
$max = (float) ($max ?? 100);
$show = static fn (?float $v) => $v === null ? '—' : ($fmt === 'pct' ? round($v * 100) . '%' : fmt_num($v, 1));
$h = static fn (?float $v) => $v === null ? 0 : max(1, min(100, ($fmt === 'pct' ? $v * 100 : $v) / max(0.01, $max) * 100));
?>
<div class="gbar" role="img" aria-label="<?= esc($caption, 'attr') ?>">
    <div class="gbar-plot">
        <?php foreach ($cats as $i => $cat): ?>
            <div class="gbar-group">
                <div class="gbar-bars">
                    <?php foreach ($series as $s): $v = $s['values'][$i] ?? null; ?>
                        <span class="gbar-bar" style="height: <?= round($h($v), 1) ?>%; background: <?= esc($s['color'], 'attr') ?>" title="<?= esc($cat . ' · ' . $s['name'] . ': ' . $show($v), 'attr') ?>"><em><?= $show($v) ?></em></span>
                    <?php endforeach ?>
                </div>
                <small><?= esc($cat) ?></small>
            </div>
        <?php endforeach ?>
    </div>
    <?php if (count($series) > 1): ?>
        <p class="ach-legend"><?php foreach ($series as $s): ?><span class="ach-dot" style="background: <?= esc($s['color'], 'attr') ?>"></span> <?= esc($s['name']) ?> <?php endforeach ?></p>
    <?php endif ?>
</div>
<div class="sr-only"><table><caption><?= esc($caption) ?></caption>
    <thead><tr><th scope="col">Kelas</th><?php foreach ($series as $s): ?><th scope="col"><?= esc($s['name']) ?></th><?php endforeach ?></tr></thead>
    <tbody><?php foreach ($cats as $i => $cat): ?><tr><th scope="row"><?= esc($cat) ?></th><?php foreach ($series as $s): ?><td><?= $show($s['values'][$i] ?? null) ?></td><?php endforeach ?></tr><?php endforeach ?></tbody>
</table></div>
