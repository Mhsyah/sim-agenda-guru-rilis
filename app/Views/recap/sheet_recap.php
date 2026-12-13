<?php
/**
 * Rekap & Grafik per jenjang (format sheet "Rekap & Grafik").
 *
 * @var array  $grade  hasil GradeSheet::gradeSheet
 * @var string $gradeLabel
 * @var string $subjectName
 */
$set   = $grade['set'];
$tps   = $grade['tps'];
$rc    = array_values($grade['recap']);
$tot   = $grade['total'];
$n1    = static fn ($v) => $v === null ? '' : fmt_num($v, 1);
$pct   = static fn ($v) => $v === null ? '' : round($v * 100) . '%';
$cats  = array_column($rc, 'name');
$pal   = ['#6366f1', '#16a34a', '#f59e0b', '#0ea5e9', '#e11d48', '#8b5cf6', '#14b8a6', '#f97316'];
$tpSer = static function (string $field) use ($tps, $rc, $pal) {
    $out = [];
    foreach ($tps as $i => $t) {
        $out[] = ['name' => $t['label'], 'color' => $pal[$i % count($pal)], 'values' => array_map(static fn ($r) => $r[$field][$t['key']] ?? null, $rc)];
    }

    return $out;
};
?>
<p class="mb-3 text-sm text-muted">Ringkasan eksekutif rekapitulasi penilaian <?= esc($subjectName) ?> kelas <?= esc($gradeLabel) ?> · Semester <?= esc($period['semester']['name'] ?? '') ?> · <?= esc($period['year']['name'] ?? '') ?> · KKTP <strong><?= $grade['mixed'] ? 'mengikuti kelas' : fmt_num($set['kktp']) ?></strong></p>
<div class="table-wrap gs-wrap">
    <table class="table gs-table text-sm">
        <caption>Rekap nilai per kelas</caption>
        <thead><tr>
            <th scope="col" class="num">No</th><th scope="col">Kelas</th><th scope="col" class="num">Jml Siswa</th><th scope="col" class="num">Laki-laki</th><th scope="col" class="num">Perempuan</th>
            <th scope="col" class="num">Rata Formatif</th><th scope="col" class="num">Rata ASTS</th><th scope="col" class="num">Rata ASAS</th><th scope="col" class="num">Rata Nilai Akhir</th>
            <th scope="col" class="num">Siswa Tuntas</th><th scope="col" class="num">Perlu Bimbingan</th><th scope="col" class="num">% Ketuntasan</th>
        </tr></thead>
        <tbody>
        <?php foreach ($rc as $i => $r): ?>
            <tr>
                <td class="num"><?= $i + 1 ?></td><td class="font-semibold"><?= esc($r['name']) ?></td><td class="num"><?= $r['n'] ?></td><td class="num"><?= $r['L'] ?></td><td class="num"><?= $r['P'] ?></td>
                <td class="num"><?= $n1($r['formatif']) ?></td><td class="num"><?= $n1($r['asts']) ?></td><td class="num"><?= $n1($r['asas']) ?></td><td class="num font-bold"><?= $n1($r['na']) ?></td>
                <td class="num"><?= $r['tuntas'] ?></td><td class="num"><?= $r['perlu'] ?></td><td class="num"><?= $pct($r['pct']) ?></td>
            </tr>
        <?php endforeach ?>
        </tbody>
        <tfoot><tr class="gs-foot">
            <th scope="row" colspan="2" class="text-left">TOTAL / RATA-RATA</th><td class="num"><?= $tot['n'] ?></td><td class="num"><?= $tot['L'] ?></td><td class="num"><?= $tot['P'] ?></td>
            <td class="num"><?= $n1($tot['formatif']) ?></td><td class="num"><?= $n1($tot['asts']) ?></td><td class="num"><?= $n1($tot['asas']) ?></td><td class="num font-bold"><?= $n1($tot['na']) ?></td>
            <td class="num"><?= $tot['tuntas'] ?></td><td class="num"><?= $tot['perlu'] ?></td><td class="num"><?= $pct($tot['pct']) ?></td>
        </tr></tfoot>
    </table>
</div>

<div class="mt-5 grid gap-5 lg:grid-cols-2">
    <section class="card chart-card" aria-labelledby="gs-c1"><h3 id="gs-c1" class="font-semibold">Rata-rata Nilai Akhir per Kelas</h3>
        <?= view('partials/group_bars', ['cats' => $cats, 'series' => [['name' => 'Rata Nilai Akhir', 'color' => '#6366f1', 'values' => array_column($rc, 'na')]], 'max' => 100, 'fmt' => 'num', 'caption' => 'Rata-rata nilai akhir per kelas']) ?></section>
    <section class="card chart-card" aria-labelledby="gs-c2"><h3 id="gs-c2" class="font-semibold">Status Ketuntasan Siswa per Kelas</h3>
        <?= view('partials/group_bars', ['cats' => $cats, 'series' => [['name' => 'Siswa Tuntas', 'color' => '#16a34a', 'values' => array_column($rc, 'tuntas')], ['name' => 'Perlu Bimbingan', 'color' => '#e11d48', 'values' => array_column($rc, 'perlu')]],
            'max' => max(1, ...array_merge(array_column($rc, 'tuntas'), array_column($rc, 'perlu'), [1])), 'fmt' => 'num', 'caption' => 'Jumlah siswa tuntas dan perlu bimbingan per kelas']) ?></section>
    <section class="card chart-card" aria-labelledby="gs-c3"><h3 id="gs-c3" class="font-semibold">Persentase Ketuntasan per TP</h3>
        <?= view('partials/group_bars', ['cats' => $cats, 'series' => $tpSer('tpPct'), 'max' => 100, 'fmt' => 'pct', 'caption' => 'Persentase siswa tuntas per TP per kelas']) ?></section>
    <section class="card chart-card" aria-labelledby="gs-c4"><h3 id="gs-c4" class="font-semibold">Rata-rata Nilai per TP</h3>
        <?= view('partials/group_bars', ['cats' => $cats, 'series' => $tpSer('tpAvg'), 'max' => 100, 'fmt' => 'num', 'caption' => 'Rata-rata nilai per TP per kelas']) ?></section>
</div>

<div class="mt-5 grid gap-5 lg:grid-cols-2">
    <section class="card p-0 sm:p-0" aria-labelledby="gs-t1">
        <h3 id="gs-t1" class="px-5 pt-4 font-semibold">Ketuntasan per TP (% siswa ≥ KKTP)</h3>
        <div class="table-wrap mt-2"><table class="table gs-table text-sm">
            <caption>Ketuntasan per TP</caption>
            <thead><tr><th scope="col">Kelas</th><?php foreach ($tps as $t): ?><th scope="col" class="num" title="<?= esc($t['desc'], 'attr') ?>"><?= esc($t['label']) ?></th><?php endforeach ?><th scope="col" class="num">Nilai Akhir</th></tr></thead>
            <tbody><?php foreach ($rc as $r): ?><tr><td class="font-semibold"><?= esc($r['name']) ?></td><?php foreach ($tps as $t): ?><td class="num"><?= $pct($r['tpPct'][$t['key']] ?? null) ?></td><?php endforeach ?><td class="num"><?= $pct($r['pct']) ?></td></tr><?php endforeach ?></tbody>
            <tfoot><tr class="gs-foot"><th scope="row" class="text-left">RATA-RATA</th><?php foreach ($tps as $t): ?><td class="num"><?= $pct($tot['tpPct'][$t['key']] ?? null) ?></td><?php endforeach ?><td class="num"><?= $pct($tot['naPct']) ?></td></tr></tfoot>
        </table></div>
    </section>
    <section class="card p-0 sm:p-0" aria-labelledby="gs-t2">
        <h3 id="gs-t2" class="px-5 pt-4 font-semibold">Rata-rata Nilai per TP</h3>
        <div class="table-wrap mt-2"><table class="table gs-table text-sm">
            <caption>Rata-rata nilai per TP</caption>
            <thead><tr><th scope="col">Kelas</th><?php foreach ($tps as $t): ?><th scope="col" class="num" title="<?= esc($t['desc'], 'attr') ?>"><?= esc($t['label']) ?></th><?php endforeach ?></tr></thead>
            <tbody><?php foreach ($rc as $r): ?><tr><td class="font-semibold"><?= esc($r['name']) ?></td><?php foreach ($tps as $t): ?><td class="num"><?= $n1($r['tpAvg'][$t['key']] ?? null) ?></td><?php endforeach ?></tr><?php endforeach ?></tbody>
            <tfoot><tr class="gs-foot"><th scope="row" class="text-left">GABUNGAN</th><?php foreach ($tps as $t): ?><td class="num"><?= $n1($tot['tpAvg'][$t['key']] ?? null) ?></td><?php endforeach ?></tr></tfoot>
        </table></div>
    </section>
</div>
<table class="gw-table mt-5">
    <caption class="sr-only">Bobot nilai akhir</caption>
    <thead><tr><th scope="col">Bobot nilai akhir</th><?php foreach ($grade['mixed'] ? $grade['sets'] : [$set] as $cid => $x): ?><th scope="col"><?= $grade['mixed'] ? esc($grade['sheets'][$cid]['name']) : fmt_num(\App\Libraries\GradeSheet::totalWeight($x)) . '%' ?></th><?php endforeach ?></tr></thead>
    <tbody>
        <?php foreach (\App\Controllers\GradingConfigs::PARTS as $k => [$l]): ?><tr><th scope="row"><?= esc($l) ?></th><?php foreach ($grade['mixed'] ? $grade['sets'] : [$set] as $x): ?><td><?= fmt_num($x[$k]) ?>%</td><?php endforeach ?></tr><?php endforeach ?>
        <tr class="gw-kktp"><th scope="row">KKTP (batas tuntas)</th><?php foreach ($grade['mixed'] ? $grade['sets'] : [$set] as $x): ?><td><?= fmt_num($x['kktp']) ?></td><?php endforeach ?></tr>
    </tbody>
</table>
