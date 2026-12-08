<?php
/**
 * Dashboard admin: data siswa per jenjang & kelas, PDBK per jenjang, rekap ketercapaian (4 tingkat KKTP), siswa perlu perhatian.
 *
 * @var array $L
 */
use App\Libraries\Kktp;

$st      = $L['stats'];
$byGrade = [];
foreach ($st['classes'] as $c) {
    $g = $c['grade'] ? int_to_roman($c['grade']) : '—';
    $byGrade[$g] ??= ['L' => 0, 'P' => 0, 'total' => 0, 'pdbk' => 0, 'classes' => 0];
    foreach (['L', 'P', 'total', 'pdbk'] as $k) {
        $byGrade[$g][$k] += $c[$k];
    }
    $byGrade[$g]['classes']++;
}
$maxGrade = max(1, ...array_column($byGrade ?: [['total' => 1]], 'total'));
$maxClass = max(1, ...array_column($st['classes'] ?: [['total' => 1]], 'total'));
$colors   = ['#e11d48', '#f59e0b', '#3b82f6', '#16a34a'];
$all      = $L['all'];
$a        = $L['attn'];
?>
<section class="mb-5" aria-labelledby="dl-title">
    <div class="mb-3 flex flex-wrap items-end justify-between gap-3">
        <div>
            <h2 id="dl-title" class="font-display text-lg font-bold">Data siswa &amp; ketercapaian pembelajaran</h2>
            <p class="text-sm text-muted">Tahun pelajaran aktif · ketercapaian mengikuti interval KKTP tiap TP (Kurikulum Merdeka); Asesmen Diagnostik tidak dihitung.</p>
        </div>
        <div class="flex gap-2">
            <a class="btn btn-ghost btn-sm" href="<?= site_url('reports/charts') ?>"><?= icon('chart', 'size-4') ?> Grafik lengkap</a>
            <a class="btn btn-ghost btn-sm" href="<?= site_url('reports/attention') ?>"><?= icon('alert', 'size-4') ?> Siswa perlu perhatian</a>
        </div>
    </div>

    <div class="grid gap-5 lg:grid-cols-3">
        <section class="card chart-card" aria-labelledby="dl-g">
            <h3 id="dl-g" class="font-semibold">Siswa per jenjang</h3>
            <div class="ach mt-3">
                <?php foreach ($byGrade as $g => $r): ?>
                    <div class="ach-row dl-row">
                        <span class="ach-label">Kelas <?= esc($g) ?><small><?= $r['classes'] ?> rombel</small></span>
                        <span class="ach-track" style="width: <?= round($r['total'] / $maxGrade * 100) ?>%"><span class="dl-l" style="width: <?= $r['total'] ? round($r['L'] / $r['total'] * 100) : 0 ?>%"></span><span class="dl-p" style="width: <?= $r['total'] ? 100 - round($r['L'] / $r['total'] * 100) : 0 ?>%"></span></span>
                        <span class="ach-val"><b><?= $r['total'] ?></b> <small>L <?= $r['L'] ?> · P <?= $r['P'] ?></small></span>
                    </div>
                <?php endforeach ?>
                <?php if (! $byGrade): ?><p class="text-sm text-muted">Belum ada siswa aktif.</p><?php endif ?>
                <p class="ach-legend"><span class="ach-dot dl-l"></span> Laki-laki <span class="ach-dot dl-p"></span> Perempuan</p>
            </div>
        </section>

        <section class="card chart-card" aria-labelledby="dl-pd">
            <h3 id="dl-pd" class="font-semibold">PDBK per jenjang</h3>
            <div class="table-wrap mt-2">
                <table class="table text-sm">
                    <caption>Jumlah siswa PDBK per jenjang dan kode Dapodik</caption>
                    <thead><tr><th scope="col">Kebutuhan</th><?php foreach ($st['grades'] as $g): ?><th scope="col" class="num"><?= esc($g) ?></th><?php endforeach ?><th scope="col" class="num">Jml</th></tr></thead>
                    <tbody>
                    <?php $types = pdbk_types(); $col = []; ?>
                    <?php foreach ($st['pdbk'] as $t => $bg): $tp = $types[$t] ?? null; ?>
                        <tr>
                            <td><?= $tp ? '<span class="pdbk-badge pdbk-keep" style="--pdbk: ' . $tp[2] . '" title="' . esc($tp[0], 'attr') . '">PDBK<b>' . esc($tp[1]) . '</b></span>' : '<span class="text-muted">Belum ditentukan</span>' ?></td>
                            <?php foreach ($st['grades'] as $g): $col[$g] = ($col[$g] ?? 0) + ($bg[$g] ?? 0); ?><td class="num"><?= $bg[$g] ?? '—' ?></td><?php endforeach ?>
                            <td class="num font-semibold"><?= array_sum($bg) ?></td>
                        </tr>
                    <?php endforeach ?>
                    <?php if (! $st['pdbk']): ?><tr><td colspan="<?= count($st['grades']) + 2 ?>" class="text-muted">Belum ada siswa PDBK.</td></tr><?php endif ?>
                    </tbody>
                    <?php if ($st['pdbk']): ?><tfoot><tr class="font-bold"><td>Jumlah</td><?php foreach ($st['grades'] as $g): ?><td class="num"><?= $col[$g] ?? 0 ?></td><?php endforeach ?><td class="num"><?= array_sum($col) ?></td></tr></tfoot><?php endif ?>
                </table>
            </div>
        </section>

        <section class="card chart-card" aria-labelledby="dl-at">
            <h3 id="dl-at" class="font-semibold">Siswa perlu perhatian</h3>
            <p class="mt-1 font-display text-3xl font-bold"><?= $a['total'] ?> <small class="text-sm font-normal text-muted">siswa · semester ini</small></p>
            <ul class="mt-3 grid gap-2 text-sm">
                <li class="flex justify-between"><a href="<?= site_url('reports/attention?reason=nilai') ?>">Belum tercapai</a><?= badge((string) $a['nilai'], 'danger') ?></li>
                <li class="flex justify-between"><a href="<?= site_url('reports/attention?reason=hadir') ?>">Alpa <?= \App\Libraries\StudentAttention::MIN_ALPA ?>+ kali</a><?= badge((string) $a['hadir'], 'warning') ?></li>
                <li class="flex justify-between"><a href="<?= site_url('reports/attention?reason=pdbk') ?>">PDBK (pendampingan)</a><?= badge((string) $a['pdbk'], 'info') ?></li>
            </ul>
        </section>
    </div>

    <div class="mt-5 grid gap-5 lg:grid-cols-2">
        <section class="card chart-card" aria-labelledby="dl-lv">
            <h3 id="dl-lv" class="font-semibold">Rekap ketercapaian per jenjang (4 tingkat KKTP)</h3>
            <p class="mb-3 mt-1 text-sm text-muted"><?= $all ? 'Keseluruhan: <strong>' . round($all['ok'] / max(1, $all['total']) * 100) . '%</strong> siswa tuntas (di atas Perlu bimbingan) dari ' . $all['total'] . ' siswa yang dinilai.' : 'Belum ada nilai asesmen pada semester ini.' ?></p>
            <div class="ach">
                <?php ksort($L['levels']); foreach ($L['levels'] as $g => $r): ?>
                    <div class="ach-row">
                        <span class="ach-label">Kelas <?= esc((string) $g) ?><small><?= $r['total'] ?> siswa dinilai</small></span>
                        <span class="ach-track"><?php foreach ($r['levels'] as $i => $n): ?><span style="width: <?= $r['total'] ? round($n / $r['total'] * 100, 1) : 0 ?>%; background: <?= $colors[$i] ?>" title="<?= esc(Kktp::LEVELS[$i] . ': ' . $n . ' siswa', 'attr') ?>"></span><?php endforeach ?></span>
                        <span class="ach-val"><b><?= $r['total'] ? round($r['ok'] / $r['total'] * 100) : 0 ?>%</b> tuntas</span>
                    </div>
                <?php endforeach ?>
                <p class="ach-legend"><?php foreach (Kktp::LEVELS as $i => $lbl): ?><span class="ach-dot" style="background: <?= $colors[$i] ?>"></span> <?= esc($lbl) ?> <?php endforeach ?></p>
            </div>
        </section>

        <section class="card chart-card" aria-labelledby="dl-c">
            <h3 id="dl-c" class="font-semibold">Siswa per kelas</h3>
            <div class="dl-classes mt-3">
                <?php foreach ($st['classes'] as $c): ?>
                    <div class="dl-class" title="<?= esc($c['name'] . ': ' . $c['total'] . ' siswa (L ' . $c['L'] . ', P ' . $c['P'] . ($c['pdbk'] ? ', PDBK ' . $c['pdbk'] : '') . ')', 'attr') ?>">
                        <span class="dl-bar"><span style="height: <?= round($c['total'] / $maxClass * 100) ?>%"></span></span>
                        <b><?= $c['total'] ?></b>
                        <small><?= esc($c['name']) ?></small>
                    </div>
                <?php endforeach ?>
                <?php if (! $st['classes']): ?><p class="text-sm text-muted">Belum ada kelas berisi siswa.</p><?php endif ?>
            </div>
        </section>
    </div>
</section>
