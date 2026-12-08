<?= $this->extend('layouts/app') ?>
<?= $this->section('content') ?>
<?php
/**
 * Laporan Grafik & Statistik.
 *
 * @var array      $classes, $subjects, $semesters, $byClass, $byCp, $cpLabel, $names, $stats
 * @var array|null $all
 */
\App\Libraries\KopSettings::useRequest();
$classRows = [];
foreach ($byClass as $cid => $g) {
    $classRows[] = $g + ['label' => $classes[$cid] ?? ('Kelas #' . $cid), 'sub' => $g['total'] . ' siswa dinilai'];
}
usort($classRows, static fn ($a, $b) => strnatcmp($a['label'], $b['label']));
$cpRows = [];
foreach ($byCp as $k => $g) {
    $cpRows[] = $g + ['key' => $k, 'label' => $cpLabel[$k] ?? (string) $k];
}
usort($cpRows, static fn ($a, $b) => strnatcmp($a['label'], $b['label']));
$semName  = $semesters[$semId] ?? '';
$scopeTxt = ($classId ? ($classes[$classId] ?? '') : 'Semua kelas') . ' · ' . ($subId ? ($subjects[$subId] ?? '') : 'Semua mapel');
$sumL = array_sum(array_column($stats['classes'], 'L'));
$sumP = array_sum(array_column($stats['classes'], 'P'));
$sumPd = array_sum(array_column($stats['classes'], 'pdbk'));
?>
<?php if (\App\Libraries\Auth::isTeacher()): ?><nav class="mb-3 text-sm no-print" aria-label="Breadcrumb"><a href="<?= site_url('reports') ?>" class="inline-flex items-center gap-1"><?= icon('chevron-left', 'size-4') ?> Laporan</a></nav><?php endif ?>
<div class="mb-6 flex flex-wrap items-end justify-between gap-4 no-print">
    <div>
        <h1 class="page-title" data-print-title="<?= esc('Grafik & Statistik · ' . $scopeTxt . ' · Sem. ' . $semName, 'attr') ?>"><?= esc($title) ?></h1>
        <p class="mt-2 text-muted"><?= esc($scopeTxt) ?> · Semester <?= esc($semName) ?> · <?= esc($period['year']['name'] ?? '') ?></p>
    </div>
    <div class="flex gap-2 no-print">
        <a class="btn btn-ghost" href="<?= site_url('reports/charts') . '?' . http_build_query(['semester_id' => $semId, 'class_group_id' => $classId ?: '', 'subject_id' => $subId ?: '', 'format' => 'xlsx']) ?>"><?= icon('download', 'size-4') ?> Ekspor Excel</a>
        <a class="btn btn-ghost" href="<?= site_url('reports/attention') ?>"><?= icon('alert', 'size-4') ?> Siswa perlu perhatian</a>
        <button type="button" class="btn btn-primary" data-print><?= icon('printer', 'size-4') ?> Cetak</button>
    </div>
</div>

<form method="get" class="filters card mb-5 flex flex-wrap items-end gap-3 p-4 sm:p-4" aria-label="Filter grafik">
    <div class="field min-w-40"><label class="label" for="g-sem">Semester</label>
        <select class="input" id="g-sem" name="semester_id"><?php foreach ($semesters as $id => $n): ?><option value="<?= $id ?>" <?= (int) $id === (int) $semId ? 'selected' : '' ?>><?= esc($n) ?></option><?php endforeach ?></select></div>
    <div class="field min-w-40"><label class="label" for="g-class">Kelas</label>
        <select class="input" id="g-class" name="class_group_id"><option value="">Semua</option><?php foreach ($classes as $id => $n): ?><option value="<?= $id ?>" <?= (int) $id === (int) $classId ? 'selected' : '' ?>><?= esc($n) ?></option><?php endforeach ?></select></div>
    <div class="field min-w-52"><label class="label" for="g-sub">Mata pelajaran</label>
        <select class="input" id="g-sub" name="subject_id"><option value="">Semua</option><?php foreach ($subjects as $id => $n): ?><option value="<?= $id ?>" <?= (int) $id === (int) $subId ? 'selected' : '' ?>><?= esc($n) ?></option><?php endforeach ?></select></div>
    <button class="btn btn-ghost"><?= icon('search', 'size-4') ?> Terapkan</button>
    <?= view('partials/print_options', ['profile' => $profile], ['saveData' => false]) ?>
</form>

<div class="print-title">
    <h2>Grafik &amp; Statistik Ketercapaian Siswa</h2>
    <div class="pt-meta">
        <span>Kelas</span><span>: <?= esc($classId ? ($classes[$classId] ?? '') : 'Semua kelas') ?></span>
        <span>Semester</span><span>: <?= esc($semName) ?></span>
        <span>Mata pelajaran</span><span>: <?= esc($subId ? ($subjects[$subId] ?? '') : 'Semua mapel') ?></span>
        <span>Tahun pelajaran</span><span>: <?= esc($period['year']['name'] ?? '') ?></span>
    </div>
</div>

<div class="grid gap-5 lg:grid-cols-2">
    <section class="card chart-card" aria-labelledby="gc-1">
        <h2 id="gc-1" class="font-display text-lg font-bold">Ketercapaian siswa per kelas</h2>
        <p class="mb-4 text-sm text-muted"><?= $all ? 'Keseluruhan: <strong>' . round($all['ok'] / max(1, $all['total']) * 100) . '%</strong> tercapai (' . $all['ok'] . ' dari ' . $all['total'] . ' siswa), ' . $all['not'] . ' siswa belum tercapai.' : 'Belum ada nilai pada filter ini.' ?></p>
        <?= view('partials/achieve_bars', ['rows' => $classRows, 'mode' => 'achieve', 'caption' => 'Ketercapaian siswa per kelas']) ?>
    </section>
    <section class="card chart-card" aria-labelledby="gc-2">
        <h2 id="gc-2" class="font-display text-lg font-bold">Nilai rata-rata per kelas</h2>
        <p class="mb-4 text-sm text-muted">Rata-rata nilai siswa (skala 0–100) dari semua asesmen pada filter ini.</p>
        <?= view('partials/achieve_bars', ['rows' => $classRows, 'mode' => 'avg', 'caption' => 'Nilai rata-rata per kelas']) ?>
    </section>
</div>

<section class="card chart-card mt-5" aria-labelledby="gc-3">
    <h2 id="gc-3" class="font-display text-lg font-bold">Ketercapaian per capaian pembelajaran (CP)</h2>
    <p class="mb-4 text-sm text-muted">Dari asesmen yang mengukur TP; TP dikelompokkan ke CP terkait (TP yang belum terhubung ke CP ditampilkan sendiri).</p>
    <?= view('partials/achieve_bars', ['rows' => $cpRows, 'mode' => 'achieve', 'caption' => 'Ketercapaian per capaian pembelajaran']) ?>
    <?php $withNot = array_filter($cpRows, static fn ($r) => $r['not'] > 0); ?>
    <?php if ($withNot): ?>
        <h3 class="mt-5 font-semibold">Siswa yang belum tercapai</h3>
        <div class="table-wrap mt-2">
            <table class="table text-sm">
                <caption>Siswa yang belum tercapai per CP</caption>
                <thead><tr><th scope="col" style="width:30%">CP / TP</th><th scope="col" class="num">Jumlah</th><th scope="col">Nama siswa</th></tr></thead>
                <tbody>
                <?php foreach ($withNot as $r): $list = array_map(static fn ($id) => $names[$id] ?? ('#' . $id), $r['notStudents']); sort($list, SORT_NATURAL); ?>
                    <tr><td class="font-semibold"><?= esc($r['label']) ?></td><td class="num"><?= $r['not'] ?></td><td class="cell-long"><?= esc(implode(', ', $list)) ?></td></tr>
                <?php endforeach ?>
                </tbody>
            </table>
        </div>
    <?php endif ?>
</section>

<div class="mt-5 grid gap-5 lg:grid-cols-2">
    <section class="card chart-card p-0 sm:p-0" aria-labelledby="gc-4">
        <h2 id="gc-4" class="px-5 pt-5 font-display text-lg font-bold">Jumlah siswa &amp; jenis kelamin per kelas</h2>
        <div class="table-wrap mt-3">
            <table class="table text-sm">
                <caption>Jumlah siswa aktif per kelas</caption>
                <thead><tr><th scope="col">Kelas</th><th scope="col" class="num">L</th><th scope="col" class="num">P</th><th scope="col" class="num">Jumlah</th><th scope="col" class="num">PDBK</th></tr></thead>
                <tbody>
                <?php foreach ($stats['classes'] as $c): ?>
                    <tr><td><?= esc($c['name']) ?></td><td class="num"><?= $c['L'] ?></td><td class="num"><?= $c['P'] ?></td><td class="num font-semibold"><?= $c['total'] ?></td><td class="num"><?= $c['pdbk'] ?: '—' ?></td></tr>
                <?php endforeach ?>
                <?php if (! $stats['classes']): ?><tr><td colspan="5" class="text-muted">Belum ada siswa aktif.</td></tr><?php endif ?>
                </tbody>
                <tfoot><tr class="font-bold"><td>Jumlah</td><td class="num"><?= $sumL ?></td><td class="num"><?= $sumP ?></td><td class="num"><?= $sumL + $sumP ?></td><td class="num"><?= $sumPd ?></td></tr></tfoot>
            </table>
        </div>
    </section>
    <section class="card chart-card p-0 sm:p-0" aria-labelledby="gc-5">
        <h2 id="gc-5" class="px-5 pt-5 font-display text-lg font-bold">Siswa PDBK per jenjang</h2>
        <div class="table-wrap mt-3">
            <table class="table text-sm">
                <caption>Jumlah siswa PDBK per jenjang dan kebutuhan khusus (kode Dapodik)</caption>
                <thead><tr><th scope="col">Kebutuhan khusus</th><?php foreach ($stats['grades'] as $g): ?><th scope="col" class="num">Kelas <?= esc($g) ?></th><?php endforeach ?><th scope="col" class="num">Jumlah</th></tr></thead>
                <tbody>
                <?php $types = pdbk_types(); $colSum = []; ?>
                <?php foreach ($stats['pdbk'] as $t => $byG): $tp = $types[$t] ?? null; ?>
                    <tr>
                        <td><?= $tp ? '<span class="pdbk-badge pdbk-keep" style="--pdbk: ' . $tp[2] . '">PDBK<b>' . esc($tp[1]) . '</b></span> ' . esc($tp[0]) : 'Belum ditentukan' ?></td>
                        <?php foreach ($stats['grades'] as $g): $colSum[$g] = ($colSum[$g] ?? 0) + ($byG[$g] ?? 0); ?><td class="num"><?= $byG[$g] ?? '—' ?></td><?php endforeach ?>
                        <td class="num font-semibold"><?= array_sum($byG) ?></td>
                    </tr>
                <?php endforeach ?>
                <?php if (! $stats['pdbk']): ?><tr><td colspan="<?= count($stats['grades']) + 2 ?>" class="text-muted">Belum ada siswa yang ditandai PDBK.</td></tr><?php endif ?>
                </tbody>
                <?php if ($stats['pdbk']): ?><tfoot><tr class="font-bold"><td>Jumlah</td><?php foreach ($stats['grades'] as $g): ?><td class="num"><?= $colSum[$g] ?? 0 ?></td><?php endforeach ?><td class="num"><?= array_sum($colSum) ?></td></tr></tfoot><?php endif ?>
            </table>
        </div>
    </section>
</div>

<div class="print-notes">
    <h3>Keterangan</h3>
    <ol>
        <li>Nilai tiap asesmen dinormalisasi ke skala 0–100; siswa “Tidak kumpul” mengikuti aturan asesmen (dihitung 0 atau diabaikan).</li>
        <li>Tercapai = rata-rata nilai siswa di atas batas tingkat “Perlu bimbingan” pada interval KKTP TP yang diukur (bawaan 40).</li>
        <li>Jumlah siswa dihitung dari siswa aktif tahun pelajaran <?= esc($period['year']['name'] ?? '') ?>; kode PDBK mengikuti kode kebutuhan khusus Dapodik.</li>
    </ol>
</div>
<?= view('partials/print_sign', ['profile' => $profile, 'authUser' => $authUser, 'role' => \App\Libraries\Auth::isTeacher() ? 'Guru Mata Pelajaran' : 'Petugas']) ?>
<?= $this->endSection() ?>
