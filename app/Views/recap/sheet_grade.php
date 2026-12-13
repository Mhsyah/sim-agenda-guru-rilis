<?php
/**
 * Daftar nilai per jenjang (format sheet "Nilai Informatika"): gabungan semua kelas + peringkat paralel.
 *
 * @var array  $grade  hasil GradeSheet::gradeSheet
 * @var string $gradeLabel
 * @var string $subjectName
 */
$tps = $grade['tps'];
$n0  = static fn ($v) => $v === null ? '' : fmt_num($v, 0);
$n2  = static fn ($v) => $v === null ? '' : fmt_num($v, 2);
$mark = static fn (bool $on) => $on ? '<sup title="Sudah memakai nilai remedial">R</sup>' : '';
?>
<div class="pt-meta gs-meta mb-3">
    <span>Mata Pelajaran</span><span>: <?= esc($subjectName) ?></span>
    <span>Kelas</span><span>: <?= esc($gradeLabel) ?> (<?= esc(implode(', ', array_column($grade['recap'], 'name'))) ?>)</span>
    <span>Semester</span><span>: <?= esc($period['semester']['name'] ?? '') ?></span>
    <span>Tahun Ajaran</span><span>: <?= esc($period['year']['name'] ?? '') ?></span>
    <span>Guru Mata Pelajaran</span><span>: <?= esc($authUser['name'] ?? '') ?></span>
</div>
<div class="table-wrap gs-wrap">
    <table class="table gs-table text-sm">
        <caption>Daftar nilai <?= esc($subjectName . ' kelas ' . $gradeLabel) ?> — peringkat paralel</caption>
        <thead><tr class="gs-group">
            <th colspan="5" scope="colgroup">Peserta didik</th><th colspan="<?= count($tps) + 1 ?>" scope="colgroup">Formatif</th><th colspan="2" scope="colgroup">Sumatif</th><th colspan="4" scope="colgroup">Hasil akhir</th>
        </tr><tr>
            <th scope="col" class="num">No</th><th scope="col">NIS</th><th scope="col">Nama Peserta Didik</th><th scope="col">Kelas</th><th scope="col">L/P</th>
            <?php foreach ($tps as $t): ?><th scope="col" class="num" title="<?= esc($t['desc'], 'attr') ?>">Nilai <?= esc($t['label']) ?></th><?php endforeach ?>
            <th scope="col" class="num">Rata-rata Formatif</th><th scope="col" class="num">Nilai ASTS</th><th scope="col" class="num">Nilai ASAS</th>
            <th scope="col" class="num">Nilai Akhir Rapor</th><th scope="col" class="num">Predikat</th><th scope="col" class="num">Peringkat Paralel</th><th scope="col">Status</th>
        </tr></thead>
        <tbody>
        <?php foreach ($grade['rows'] as $i => $r): $st = $r['student'];
            $low = static fn ($v) => $v !== null && $v < $r['kktp'] ? ' gs-low' : ''; // KKTP mengikuti kelas siswa ?>
            <tr>
                <td class="num"><?= $i + 1 ?></td>
                <td class="whitespace-nowrap"><?= esc((string) $st['nis']) ?></td>
                <td class="font-medium"><?= esc($st['full_name']) ?><?= pdbk_badge($st) ?></td>
                <td class="whitespace-nowrap"><?= esc($r['class']) ?></td>
                <td><?= esc((string) $st['gender']) ?></td>
                <?php foreach ($tps as $t): $v = $r['tp'][$t['key']] ?? null; ?><td class="num<?= $low($v) ?>"><?= $n0($v) . $mark(isset($r['tpRem'][$t['key']])) ?></td><?php endforeach ?>
                <td class="num<?= $low($r['formatif']) ?>"><?= $n0($r['formatif']) ?></td>
                <td class="num<?= $low($r['asts']) ?>"><?= $n2($r['asts']) . $mark($r['astsRem'] !== null && $r['asts'] !== $r['astsMurni']) ?></td>
                <td class="num<?= $low($r['asas']) ?>"><?= $n2($r['asas']) . $mark($r['asasRem'] !== null && $r['asas'] !== $r['asasMurni']) ?></td>
                <td class="num font-bold<?= $low($r['na']) ?>"><?= $n0($r['na']) ?></td>
                <td class="num"><?= esc($r['predikat']) ?></td>
                <td class="num"><?= $r['rankParalel'] ?? '' ?></td>
                <td><?= $r['status'] === 'Tuntas' ? badge('Tuntas', 'success') : ($r['status'] ? badge('Perlu Bimbingan', 'danger') : '') ?></td>
            </tr>
        <?php endforeach ?>
        </tbody>
    </table>
</div>
<p class="mt-2 text-xs text-muted">Merah = di bawah KKTP<?= $grade['mixed'] ? ' kelasnya' : ' (' . fmt_num($grade['set']['kktp']) . ')' ?>. Nilai ASTS dan ASAS adalah nilai yang dipakai; rincian murni dan remedial ada di tab Per kelas.<?= array_filter($grade['rem']) ? ' Tanda R = sudah memakai nilai remedial, paling tinggi sebesar KKTP.' : '' ?></p>
