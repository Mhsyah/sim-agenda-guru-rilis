<?php
/**
 * Daftar nilai per kelas (format sheet "Kelas VII-A").
 *
 * @var array  $sheet  hasil GradeSheet::classSheet
 * @var string $className
 * @var string $subjectName
 */
$set  = $sheet['set'];
$tps  = $sheet['tps'];
$n0   = static fn ($v) => $v === null ? '' : fmt_num($v, 0);
$n2   = static fn ($v) => $v === null ? '' : fmt_num($v, 2);
$low  = static fn ($v) => $v !== null && $v < $set['kktp'] ? ' gs-low' : '';
$cols = \App\Libraries\GradeSheet::sumatifCols($sheet['rem']); // ASTS/ASAS: Murni, Remedial, Dipakai bila ada remedial
$sum  = $sheet['summary'];
?>
<div class="gs-head">
    <div class="pt-meta gs-meta">
        <span>Mata Pelajaran</span><span>: <?= esc($subjectName) ?></span>
        <span>Kelas</span><span>: <?= esc($className) ?></span>
        <span>Semester</span><span>: <?= esc($period['semester']['name'] ?? '') ?></span>
        <span>Tahun Ajaran</span><span>: <?= esc($period['year']['name'] ?? '') ?></span>
        <span>Guru Mata Pelajaran</span><span>: <?= esc($authUser['name'] ?? '') ?></span>
    </div>
    <div class="pt-meta gs-meta">
        <span>Bobot Nilai Akhir</span><span></span>
        <span>Rata-rata Formatif</span><span>: <?= fmt_num($set['w_formatif']) ?>%</span>
        <span>ASTS</span><span>: <?= fmt_num($set['w_asts']) ?>%</span>
        <span>ASAS</span><span>: <?= fmt_num($set['w_asas']) ?>%</span>
        <span>KKTP (batas tuntas)</span><span>: <?= fmt_num($set['kktp']) ?></span>
    </div>
</div>
<div class="table-wrap gs-wrap">
    <table class="table gs-table text-sm">
        <caption>Daftar nilai <?= esc($subjectName . ' ' . $className) ?></caption>
        <thead><tr class="gs-group">
            <th colspan="4" scope="colgroup">Peserta didik</th><th colspan="<?= count($tps) + 1 ?>" scope="colgroup">Formatif</th><th colspan="<?= count($cols) ?>" scope="colgroup">Sumatif</th><th colspan="4" scope="colgroup">Hasil akhir</th>
        </tr><tr>
            <th scope="col" class="num">No</th><th scope="col">NIS / NISN</th><th scope="col">Nama Peserta Didik</th><th scope="col">L/P</th>
            <?php foreach ($tps as $t): ?><th scope="col" class="num" title="<?= esc($t['desc'], 'attr') ?>">Nilai <?= esc($t['label']) ?></th><?php endforeach ?>
            <th scope="col" class="num">Rata-rata Formatif</th><?php foreach ($cols as [, $l]): ?><th scope="col" class="num"><?= esc($l) ?></th><?php endforeach ?>
            <th scope="col" class="num">Nilai Akhir Rapor</th><th scope="col" class="num">Predikat</th><th scope="col" class="num">Peringkat</th><th scope="col">Status</th>
        </tr></thead>
        <tbody>
        <?php foreach ($sheet['rows'] as $i => $r): $st = $r['student']; ?>
            <tr>
                <td class="num"><?= $i + 1 ?></td>
                <td class="whitespace-nowrap"><?= esc((string) $st['nis']) ?><?= ! empty($st['nisn']) ? '<span class="block text-xs text-muted">' . esc((string) $st['nisn']) . '</span>' : '' ?></td>
                <td class="font-medium"><?= esc($st['full_name']) ?><?= pdbk_badge($st) ?></td>
                <td><?= esc((string) $st['gender']) ?></td>
                <?php foreach ($tps as $t): $v = $r['tp'][$t['key']] ?? null; ?><td class="num<?= $low($v) ?>"><?= $n0($v) ?><?= isset($r['tpRem'][$t['key']]) ? '<sup title="Sudah memakai nilai remedial">R</sup>' : '' ?></td><?php endforeach ?>
                <td class="num<?= $low($r['formatif']) ?>"><?= $n0($r['formatif']) ?></td>
                <?php foreach ($cols as [$k]): ?><td class="num<?= $low($r[$k]) ?>"><?= $n2($r[$k]) ?></td><?php endforeach ?>
                <td class="num font-bold<?= $low($r['na']) ?>"><?= $n0($r['na']) ?></td>
                <td class="num"><?= esc($r['predikat']) ?></td>
                <td class="num"><?= $r['rank'] ?? '' ?></td>
                <td><?= $r['status'] === 'Tuntas' ? badge('Tuntas', 'success') : ($r['status'] ? badge('Perlu Bimbingan', 'danger') : '') ?></td>
            </tr>
        <?php endforeach ?>
        </tbody>
        <tfoot>
            <?php foreach (['avg' => 'Rata-rata Kelas', 'max' => 'Nilai Tertinggi', 'min' => 'Nilai Terendah'] as $k => $lbl): ?>
                <tr class="gs-foot">
                    <td></td><td></td><th scope="row" class="text-left"><?= $lbl ?></th><td></td>
                    <?php foreach ($tps as $t): $c = $sum['cols']['tp:' . $t['key']] ?? null; ?><td class="num"><?= $c ? fmt_num($c[$k], $k === 'avg' ? 1 : 0) : '' ?></td><?php endforeach ?>
                    <?php foreach (array_merge(['formatif'], array_column($cols, 0), ['na']) as $col): $c = $sum['cols'][$col] ?? null; ?><td class="num"><?= $c ? fmt_num($c[$k], $k === 'avg' ? 1 : 0) : '' ?></td><?php endforeach ?>
                    <td colspan="3"></td>
                </tr>
            <?php endforeach ?>
            <tr class="gs-foot">
                <td></td><td></td><th scope="row" class="text-left">Jumlah siswa tuntas (≥ KKTP)</th><td colspan="<?= count($tps) + count($cols) + 2 ?>"></td>
                <td class="num font-bold" colspan="2"><?= $sum['tuntas'] ?> siswa</td>
                <td colspan="2"><?= $sum['pct'] !== null ? round($sum['pct'] * 100) . '%' : '' ?></td>
            </tr>
        </tfoot>
    </table>
</div>
<p class="mt-2 text-xs text-muted">Merah = di bawah KKTP (<?= fmt_num($set['kktp']) ?>). Nilai TP = rata-rata Tugas Harian &amp; UH yang terhubung ke TP itu; Rata-rata Formatif = rata-rata kolom TP; Nilai Akhir = Formatif <?= fmt_num($set['w_formatif']) ?>% + ASTS <?= fmt_num($set['w_asts']) ?>% + ASAS <?= fmt_num($set['w_asas']) ?>% dari komponen yang sudah ada. Predikat A ≥ 90 · B ≥ 80 · C ≥ 70 · D &lt; 70.<?php if (array_filter($sheet['rem'])): ?> Remedial: siswa di bawah KKTP memakai nilai remedial, paling tinggi sebesar KKTP<?= $sheet['rem']['tp'] ? '; tanda R pada nilai TP = sudah memakai remedial UH' : '' ?>.<?php endif ?></p>
