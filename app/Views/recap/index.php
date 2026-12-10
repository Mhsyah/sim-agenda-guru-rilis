<?= $this->extend('layouts/app') ?>
<?= $this->section('content') ?>
<?php use App\Libraries\GradeCalculator; ?>
<div class="mb-6 flex flex-wrap items-end justify-between gap-4 no-print">
    <div>
        <h1 class="page-title"><?= esc($title) ?></h1>
        <p class="mt-2 text-muted"><?= esc(($period['year']['name'] ?? '') . ' · Semester ' . ($period['semester']['name'] ?? '')) ?></p>
    </div>
    <?php if ($recap && $recap['rows']): ?>
        <div class="flex gap-2 no-print">
            <a class="btn btn-ghost" href="<?= current_url() . '?' . http_build_query(['class_group_id' => $classId, 'subject_id' => $subjectId, 'format' => 'csv']) ?>"><?= icon('download', 'size-4') ?> Ekspor CSV</a>
            <button type="button" class="btn btn-ghost" data-print><?= icon('printer', 'size-4') ?> Cetak</button>
        </div>
    <?php endif ?>
</div>

<form method="get" class="filters card mb-5 flex flex-wrap items-end gap-3 p-4 sm:p-4" aria-label="Pilih kelas dan mapel">
    <?php if (($view ?? '') === 'kktp'): ?><input type="hidden" name="view" value="kktp"><?php endif ?>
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

<?php $tabQ = static fn (string $v) => site_url('recap') . '?' . http_build_query(['class_group_id' => $classId, 'subject_id' => $subjectId] + ($v !== 'nilai' ? ['view' => $v] : [])); ?>
<nav class="u-tabs ev-tabs mb-4 no-print" aria-label="Jenis rekap">
    <a href="<?= esc($tabQ('jenjang'), 'attr') ?>" <?= ($view ?? '') === 'jenjang' ? 'aria-current="page"' : '' ?>>Rekap &amp; Grafik</a>
    <a href="<?= esc($tabQ('paralel'), 'attr') ?>" <?= ($view ?? '') === 'paralel' ? 'aria-current="page"' : '' ?>>Nilai per jenjang</a>
    <a href="<?= esc($tabQ('kelas'), 'attr') ?>" <?= ($view ?? '') === 'kelas' ? 'aria-current="page"' : '' ?>>Per kelas</a>
    <a href="<?= esc($tabQ('nilai'), 'attr') ?>" <?= ($view ?? 'nilai') === 'nilai' ? 'aria-current="page"' : '' ?>>Nilai akhir</a>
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
            <details class="card gs-settings text-sm" <?= session('error') ? 'open' : '' ?>>
                <summary class="cursor-pointer font-semibold"><?= icon('settings', 'size-4 inline') ?> Pengaturan bobot &amp; KKTP · Formatif <?= fmt_num($gsSet['w_formatif'], 0) ?>% · ASTS <?= fmt_num($gsSet['w_asts'], 0) ?>% · ASAS <?= fmt_num($gsSet['w_asas'], 0) ?>% · KKTP <?= fmt_num($gsSet['kktp'], 0) ?></summary>
                <form method="post" action="<?= site_url('recap/settings') ?>" class="mt-3 flex flex-wrap items-end gap-3">
                    <?= csrf_field() ?>
                    <input type="hidden" name="class_group_id" value="<?= (int) $classId ?>"><input type="hidden" name="subject_id" value="<?= (int) $subjectId ?>"><input type="hidden" name="view" value="<?= esc($view, 'attr') ?>">
                    <?php foreach (['w_formatif' => 'Bobot Formatif (%)', 'w_asts' => 'Bobot ASTS (%)', 'w_asas' => 'Bobot ASAS (%)', 'kktp' => 'KKTP batas tuntas'] as $k => $l): ?>
                        <div class="field w-36"><label class="label" for="gs-<?= $k ?>"><?= $l ?></label><input class="input" type="number" min="0" max="100" step="0.01" id="gs-<?= $k ?>" name="<?= $k ?>" value="<?= esc((string) (float) $gsSet[$k], 'attr') ?>"></div>
                    <?php endforeach ?>
                    <button class="btn btn-primary btn-sm"><?= icon('check', 'size-4') ?> Simpan</button>
                    <p class="w-full text-xs text-muted">Berlaku untuk mapel ini pada tahun pelajaran aktif. Nilai akhir dihitung dari komponen yang sudah ada (bobot dinormalisasi), seperti rumus di file Excel.</p>
                </form>
            </details>
            <a class="btn btn-ghost btn-sm" href="<?= site_url('recap') . '?' . http_build_query(['class_group_id' => $classId, 'subject_id' => $subjectId, 'view' => $view, 'format' => 'xlsx']) ?>"><?= icon('download', 'size-4') ?> Ekspor Excel (semua sheet)</a>
        </div>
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
<?php else: ?>
<?php if (! $recap): ?>
    <div class="card"><p class="text-muted">Pilih kelas dan mata pelajaran. Pastikan kelas, mapel, dan semester aktif sudah dibuat.</p></div>
<?php else: ?>
    <?php $printHead('Rekap Nilai') ?>
    <section class="card card-organic mb-5 no-print" aria-labelledby="formula-title">
        <h2 id="formula-title" class="font-display text-lg font-bold">Formula yang digunakan</h2>
        <?php if (! $recap['config']): ?>
            <div class="alert alert-warning mt-3" role="status"><?= icon('alert', 'size-5 shrink-0') ?>
                <span>Belum ada pengaturan bobot aktif untuk kelas/mapel ini, sehingga nilai akhir belum dapat dihitung. <a class="no-print" href="<?= site_url('grading/new') ?>">Buat pengaturan bobot</a>.</span></div>
        <?php else: ?>
            <p class="mt-2 font-mono text-sm"><?= esc($recap['formula']) ?></p>
            <ul class="mt-3 grid gap-1 text-sm text-muted">
                <li>Pengaturan: <strong class="text-ink"><?= esc($recap['config']['name']) ?></strong> · <?= esc(GradeCalculator::METHODS[$recap['method']] ?? $recap['method']) ?> · <?= esc(GradeCalculator::ROUNDING[$recap['rule']] ?? '') ?></li>
                <li>Nilai tiap asesmen dinormalisasi ke skala 0–100 terhadap nilai maksimumnya. Nilai kosong tidak dihitung sebagai nol.</li>
                <li><strong class="text-ink">Final</strong>: total bobot = 100% dan semua komponen lengkap. <strong class="text-ink">Sementara</strong>: dihitung dari komponen yang tersedia dengan bobot dinormalisasi.</li>
            </ul>
            <?php if (! $recap['weightCheck']['valid']): ?>
                <div class="alert alert-warning mt-3" role="status"><?= icon('alert', 'size-5 shrink-0') ?>
                    <span>Total bobot aktif <?= fmt_num($recap['weightCheck']['sum']) ?>% (bukan 100%). Rekap final tidak dapat dihitung; semua hasil berlabel “Sementara”.</span></div>
            <?php endif ?>
        <?php endif ?>
        <p class="mt-3 text-sm">Asesmen tercakup:
            <?php foreach ($recap['codes'] as $c): ?>
                <?= badge($c . ': ' . count($recap['byType'][$c] ?? []) . ' asesmen', empty($recap['byType'][$c]) ? 'warning' : 'info') ?>
            <?php endforeach ?>
        </p>
    </section>

    <section class="card p-0 sm:p-0" aria-labelledby="rt">
        <?php if (! $recap['rows']): ?>
            <p class="p-6 text-muted" id="rt">Belum ada siswa aktif di kelas ini.</p>
        <?php else: ?>
            <div class="table-wrap">
                <table class="table">
                    <caption id="rt">Rekap nilai <?= esc($classes[$classId] ?? '') ?> <?= esc($subjects[$subjectId] ?? '') ?></caption>
                    <thead><tr>
                        <th scope="col" class="num">No</th><th scope="col">Nama siswa</th>
                        <?php foreach ($recap['codes'] as $c): ?><th scope="col" class="num"><?= esc($c) ?><?= isset($recap['weights'][$c]) ? ' (' . fmt_num($recap['weights'][$c]) . '%)' : '' ?></th><?php endforeach ?>
                        <th scope="col" class="num">Nilai akhir</th><th scope="col">Status</th>
                    </tr></thead>
                    <tbody>
                    <?php foreach ($recap['rows'] as $i => $r): $calc = $r['calc']; ?>
                        <tr>
                            <td class="num"><?= $i + 1 ?></td>
                            <th scope="row" class="!bg-transparent !px-4 !py-3 text-left text-sm font-medium normal-case tracking-normal text-ink"><?= esc($r['student']['full_name']) ?><?= pdbk_badge($r['student']) ?><span class="block text-xs font-normal text-muted"><?= esc($r['student']['nis'] ?? '') ?></span></th>
                            <?php foreach ($recap['codes'] as $c): $comp = $calc['components'][$c] ?? null; ?>
                                <td class="num">
                                    <?php if (! $comp || $comp['value'] === null): ?><span class="text-muted">Belum diinput</span>
                                    <?php else: ?><?= fmt_score($comp['value'], $recap['rule']) ?><?php if (! $comp['complete']): ?><span class="block text-xs text-warn"><?= $comp['graded'] ?>/<?= $comp['total'] ?> terisi</span><?php endif ?>
                                    <?php endif ?>
                                </td>
                            <?php endforeach ?>
                            <td class="num font-display text-base font-bold"><?= $calc['value'] === null ? '<span class="text-muted font-sans text-sm font-normal">—</span>' : fmt_score($calc['value'], $recap['rule']) ?></td>
                            <td><?= match ($calc['status']) {
                                GradeCalculator::STATUS_FINAL     => badge('Final', 'success'),
                                GradeCalculator::STATUS_PROVISION => badge('Sementara', 'warning'),
                                default                           => badge('Belum ada nilai'),
                            } ?><?php if ($calc['missing'] && $calc['status'] !== GradeCalculator::STATUS_EMPTY): ?><span class="block text-xs text-muted">Belum lengkap: <?= esc(implode(', ', $calc['missing'])) ?></span><?php endif ?></td>
                        </tr>
                    <?php endforeach ?>
                    </tbody>
                </table>
            </div>
        <?php endif ?>
    </section>
    <div class="print-notes">
        <h3>Keterangan pengaturan &amp; formula</h3>
        <ol>
            <?php if ($recap['config']): ?>
                <li>Pengaturan bobot: <?= esc($recap['config']['name']) ?> · <?= esc(GradeCalculator::METHODS[$recap['method']] ?? $recap['method']) ?> · <?= esc(GradeCalculator::ROUNDING[$recap['rule']] ?? '') ?>.</li>
                <li>Formula nilai akhir: <?= esc($recap['formula']) ?>.</li>
                <?php if (! $recap['weightCheck']['valid']): ?><li>Total bobot aktif <?= fmt_num($recap['weightCheck']['sum']) ?>% (bukan 100%): semua hasil berlabel “Sementara”.</li><?php endif ?>
            <?php else: ?>
                <li>Belum ada pengaturan bobot aktif untuk kelas/mapel ini, sehingga nilai akhir belum dapat dihitung.</li>
            <?php endif ?>
            <li>Asesmen tercakup: <?= esc(implode(', ', array_map(static fn ($c) => $c . ' ' . count($recap['byType'][$c] ?? []) . ' asesmen', $recap['codes']))) ?>.</li>
            <li>Nilai tiap asesmen dinormalisasi ke skala 0–100 terhadap nilai maksimumnya; nilai kosong tidak dihitung sebagai nol.</li>
            <li>Final: total bobot 100% dan semua komponen lengkap. Sementara: dihitung dari komponen yang tersedia dengan bobot dinormalisasi.</li>
        </ol>
    </div>
    <?= view('partials/print_sign', ['profile' => $profile, 'authUser' => $authUser]) ?>
<?php endif ?>
<?php endif ?>
<?= $this->endSection() ?>
