<?= $this->extend('layouts/app') ?>
<?= $this->section('content') ?>
<div class="mb-6 flex flex-wrap items-end justify-between gap-4 no-print">
    <div>
        <h1 class="page-title"><?= esc($title) ?></h1>
        <p class="mt-2 text-muted"><?= esc(($period['year']['name'] ?? '') . ' · Semester ' . ($period['semester']['name'] ?? '')) ?></p>
    </div>
    <?php if ($classId && $subjectId): ?>
        <div class="flex gap-2 no-print">
            <a class="btn btn-ghost" href="<?= current_url() . '?' . http_build_query(['class_group_id' => $classId, 'subject_id' => $subjectId, 'format' => 'csv']) ?>"><?= icon('download', 'size-4') ?> Ekspor CSV</a>
            <button type="button" class="btn btn-ghost" data-print><?= icon('printer', 'size-4') ?> Cetak</button>
        </div>
    <?php endif ?>
</div>

<form method="get" class="filters card mb-5 flex flex-wrap items-end gap-3 p-4 sm:p-4" aria-label="Pilih kelas dan mapel">
    <input type="hidden" name="view" value="<?= esc($view, 'attr') ?>">
    <div class="field min-w-44">
        <label class="label" for="r-class">Kelas</label>
        <select class="input" id="r-class" name="class_group_id"><?php foreach ($classes as $id => $n): ?><option value="<?= $id ?>" <?= $id === $classId ? 'selected' : '' ?>><?= esc($n) ?></option><?php endforeach ?></select>
    </div>
    <div class="field min-w-56">
        <label class="label" for="r-subject">Mata pelajaran</label>
        <select class="input" id="r-subject" name="subject_id"><?php foreach ($subjects as $id => $n): ?><option value="<?= $id ?>" <?= $id === $subjectId ? 'selected' : '' ?>><?= esc($n) ?></option><?php endforeach ?></select>
    </div>
    <button class="btn btn-primary">Tampilkan</button>
</form>

<?php $tabQ = static fn (string $v) => site_url('recap') . '?' . http_build_query(['class_group_id' => $classId, 'subject_id' => $subjectId, 'view' => $v]); ?>
<nav class="u-tabs ev-tabs mb-4 no-print" aria-label="Jenis rekap">
    <a href="<?= esc($tabQ('jenjang'), 'attr') ?>" <?= ($view ?? 'jenjang') === 'jenjang' ? 'aria-current="page"' : '' ?>>Rekap &amp; Grafik</a>
    <a href="<?= esc($tabQ('paralel'), 'attr') ?>" <?= ($view ?? '') === 'paralel' ? 'aria-current="page"' : '' ?>>Nilai per jenjang</a>
    <a href="<?= esc($tabQ('kelas'), 'attr') ?>" <?= ($view ?? '') === 'kelas' ? 'aria-current="page"' : '' ?>>Per kelas</a>
    <a href="<?= esc($tabQ('kktp'), 'attr') ?>" <?= ($view ?? '') === 'kktp' ? 'aria-current="page"' : '' ?>>Ketercapaian KKTP · Semester <?= esc($period['semester']['name'] ?? '') ?></a>
    <a href="<?= esc($tabQ('grafik'), 'attr') ?>" <?= ($view ?? '') === 'grafik' ? 'aria-current="page"' : '' ?>>Grafik ketercapaian</a>
    <a href="<?= esc($tabQ('rapor'), 'attr') ?>" <?= ($view ?? '') === 'rapor' ? 'aria-current="page"' : '' ?>>Deskripsi rapor</a>
</nav>
<?php $printHead = static function (string $title, bool $meta = true) use ($classes, $classId, $subjects, $subjectId, $period) { ?>
    <div class="print-title">
        <h2><?= esc($title) ?></h2>
        <?php if (! $meta): ?></div><?php return; endif ?>
        <div class="pt-meta">
            <span>Kelas</span><span>: <?= esc($classes[$classId] ?? '') ?></span>
            <span>Semester</span><span>: <?= esc($period['semester']['name'] ?? '') ?></span>
            <span>Mata pelajaran</span><span>: <?= esc($subjects[$subjectId] ?? '') ?></span>
            <span>Tahun pelajaran</span><span>: <?= esc($period['year']['name'] ?? '') ?></span>
        </div>
    </div>
<?php }; ?>
<?php if (($view ?? '') === 'kktp' && $kk !== null): ?>
    <?php $printHead('Rekap Ketercapaian KKTP') ?>
    <?= view('recap/kktp', ['kk' => $kk]) ?>
    <?= view('partials/print_sign', ['profile' => $profile, 'authUser' => $authUser]) ?>
<?php elseif (in_array($view ?? '', ['jenjang', 'paralel', 'kelas'], true)): ?>
    <?php $subjectName = preg_replace('/\s*\([^)]*\)$/', '', $subjects[$subjectId] ?? ''); ?>
    <?php if ($gsSet === null): ?>
        <div class="card"><p class="text-muted">Pilih kelas dan mata pelajaran.</p></div>
    <?php else: ?>
        <div class="mb-4 flex flex-wrap items-start justify-between gap-3 no-print">
            <p class="gs-bar text-sm"><span>Bobot<?= $gradeData && $gradeData['mixed'] ? '' : ' ' . esc(\App\Libraries\GradeSheet::scopeLabel($gsCfg)) ?></span>
                <?php if ($gradeData && $gradeData['mixed']): ?><strong>berbeda antar kelas</strong>
                <?php else: ?><strong>Formatif <?= fmt_num($gsSet['w_formatif']) ?>%</strong><strong>ASTS <?= fmt_num($gsSet['w_asts']) ?>%</strong><strong>ASAS <?= fmt_num($gsSet['w_asas']) ?>%</strong><strong>KKTP <?= fmt_num($gsSet['kktp']) ?></strong><?php endif ?>
                <a href="<?= site_url($gsCfg ? 'grading/' . $gsCfg['id'] . '/edit' : 'grading/new?subject_id=' . $subjectId) ?>"><?= $gsCfg ? 'Ubah bobot' : 'Atur bobot' ?></a>
                <?php if ($gsGrade && empty($gsCfg['grade_level']) && empty($gsCfg['class_group_id'])): ?><a href="<?= esc(site_url('grading/new?subject_id=' . $subjectId . '&scope=g' . $gsGrade), 'attr') ?>">Atur khusus jenjang <?= int_to_roman($gsGrade) ?></a><?php endif ?></p>
            <a class="btn btn-ghost btn-sm" href="<?= site_url('recap') . '?' . http_build_query(['class_group_id' => $classId, 'subject_id' => $subjectId, 'view' => $view, 'format' => 'xlsx']) ?>"><?= icon('download', 'size-4') ?> Ekspor Excel (semua sheet)</a>
        </div>
        <?php if ($pending = ($sheet ?? $gradeData)['pending']): ?>
            <div class="alert alert-info mb-4 text-sm" role="status"><?= icon('info', 'size-5 shrink-0') ?><span><?= count($pending) === 3 ? 'Belum ada nilai pada semester ini.' : 'Nilai akhir masih sementara: ' . esc(implode(' dan ', $pending)) . ' belum ada nilainya, jadi dihitung dari komponen yang sudah ada.' ?></span></div>
        <?php endif ?>
        <?php if ($view === 'kelas'): ?>
            <?php $printHead('Daftar Nilai ' . $subjectName . ' Kelas ' . ($classes[$classId] ?? ''), false) ?>
            <?= view('recap/sheet_class', ['sheet' => $sheet, 'className' => $classes[$classId] ?? '', 'subjectName' => $subjectName]) ?>
        <?php elseif ($view === 'paralel'): ?>
            <?php $printHead('Daftar Nilai ' . $subjectName . ' Kelas ' . $gradeLabel . ' (Paralel)', false) ?>
            <?= view('recap/sheet_grade', ['grade' => $gradeData, 'gradeLabel' => $gradeLabel, 'subjectName' => $subjectName]) ?>
        <?php else: ?>
            <?php $printHead('Rekapitulasi Penilaian ' . $subjectName . ' Kelas ' . $gradeLabel) ?>
            <?= view('recap/sheet_recap', ['grade' => $gradeData, 'gradeLabel' => $gradeLabel, 'subjectName' => $subjectName]) ?>
        <?php endif ?>
        <?= view('partials/print_sign', ['profile' => $profile, 'authUser' => $authUser, 'role' => 'Guru ' . $subjectName]) ?>
    <?php endif ?>
<?php elseif (($view ?? '') === 'rapor'): ?>
    <?php $printHead('Deskripsi Capaian Rapor') ?>
    <section class="card mb-4 no-print text-sm">
        <div class="flex flex-wrap items-start justify-between gap-3">
            <p class="max-w-3xl text-muted">Deskripsi disusun otomatis dari tingkat ketercapaian KKTP tiap TP semester ini (asesmen yang terhubung ke TP; Asesmen Diagnostik tidak dihitung): TP dengan tingkat terbaik menjadi <strong>capaian tertinggi</strong>, TP tingkat Perlu bimbingan/Cukup menjadi <strong>perlu peningkatan</strong>. Periksa & sesuaikan sebelum disalin ke e-Rapor.</p>
            <a class="btn btn-ghost btn-sm" href="<?= site_url('recap') . '?' . http_build_query(['class_group_id' => $classId, 'subject_id' => $subjectId, 'view' => 'rapor', 'format' => 'xlsx']) ?>"><?= icon('download', 'size-4') ?> Ekspor Excel</a>
        </div>
    </section>
    <section class="card p-0 sm:p-0">
        <?php if (! $desc || ! array_filter($desc, static fn ($d) => $d['high'] !== '' || $d['low'] !== '')): ?>
            <p class="p-6 text-muted">Belum ada nilai asesmen yang terhubung ke TP pada semester ini, sehingga deskripsi belum dapat disusun. Hubungkan asesmen ke TP saat membuat asesmen.</p>
        <?php else: ?>
            <div class="table-wrap">
                <table class="table text-sm" id="rapor-desc">
                    <caption>Deskripsi capaian rapor</caption>
                    <thead><tr><th scope="col" class="num">No</th><th scope="col">Nama siswa</th><th scope="col">Capaian tertinggi</th><th scope="col">Perlu peningkatan</th></tr></thead>
                    <tbody>
                    <?php foreach ($desc as $i => $d): ?>
                        <tr>
                            <td class="num"><?= $i + 1 ?></td>
                            <td class="font-semibold"><?= esc($d['student']['full_name']) ?><?= pdbk_badge($d['student']) ?></td>
                            <td class="cell-long"><?= $d['high'] !== '' ? esc($d['high']) . ' <button type="button" class="btn btn-ghost btn-sm no-print" data-copy-text="' . esc($d['high'], 'attr') . '" title="Salin">' . icon('copy', 'size-3.5') . '</button>' : '<span class="text-muted">—</span>' ?></td>
                            <td class="cell-long"><?= $d['low'] !== '' ? esc($d['low']) . ' <button type="button" class="btn btn-ghost btn-sm no-print" data-copy-text="' . esc($d['low'], 'attr') . '" title="Salin">' . icon('copy', 'size-3.5') . '</button>' : '<span class="text-muted">—</span>' ?></td>
                        </tr>
                    <?php endforeach ?>
                    </tbody>
                </table>
            </div>
        <?php endif ?>
    </section>
    <?= view('partials/print_sign', ['profile' => $profile, 'authUser' => $authUser]) ?>
<?php elseif (($view ?? '') === 'grafik'): ?>
    <?php $printHead('Grafik Ketercapaian Siswa') ?>
    <?php if (! $chart): ?>
        <div class="card"><p class="text-muted">Pilih kelas dan mata pelajaran.</p></div>
    <?php else:
        $mRows = [];
        foreach ($chart['monthly'] as $ym => $g) {
            $mRows[] = $g + ['label' => id_months()[(int) substr((string) $ym, 5, 2)] . ' ' . substr((string) $ym, 0, 4), 'sub' => 'rata-rata ' . fmt_num($g['avg'], 1)];
        }
        $sRows = [];
        foreach ($chart['semesters'] as $sid => $sn) {
            if (isset($chart['semester'][$sid])) {
                $sRows[] = $chart['semester'][$sid] + ['label' => 'Semester ' . $sn, 'sub' => 'rata-rata ' . fmt_num($chart['semester'][$sid]['avg'], 1)];
            }
        } ?>
        <div class="grid gap-5 lg:grid-cols-2">
            <section class="card chart-card" aria-labelledby="ch-m">
                <h2 id="ch-m" class="font-display text-lg font-bold">Ketercapaian per bulan</h2>
                <p class="mb-4 text-sm text-muted">Persentase siswa yang rata-rata nilainya di atas tingkat Perlu bimbingan (interval KKTP), dari asesmen pada bulan tersebut.</p>
                <?= view('partials/achieve_bars', ['rows' => $mRows, 'mode' => 'achieve', 'caption' => 'Ketercapaian siswa per bulan']) ?>
            </section>
            <section class="card chart-card" aria-labelledby="ch-s">
                <h2 id="ch-s" class="font-display text-lg font-bold">Ketercapaian per semester</h2>
                <p class="mb-4 text-sm text-muted">Dihitung dari semua asesmen pada semester itu (tahun pelajaran <?= esc($period['year']['name'] ?? '') ?>).</p>
                <?= view('partials/achieve_bars', ['rows' => $sRows, 'mode' => 'achieve', 'caption' => 'Ketercapaian siswa per semester']) ?>
            </section>
        </div>
        <div class="print-notes"><h3>Keterangan</h3><ol>
            <li>Nilai tiap asesmen dinormalisasi ke skala 0–100; siswa “Tidak kumpul” mengikuti aturan asesmen (dihitung 0 atau diabaikan).</li>
            <li>Tercapai = rata-rata nilai siswa di atas batas tingkat “Perlu bimbingan” pada interval KKTP TP yang diukur (bawaan 40).</li>
        </ol></div>
        <?= view('partials/print_sign', ['profile' => $profile, 'authUser' => $authUser]) ?>
    <?php endif ?>
<?php endif ?>
<?= $this->endSection() ?>
