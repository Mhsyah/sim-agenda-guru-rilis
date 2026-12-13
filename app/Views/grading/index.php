<?= $this->extend('layouts/app') ?>
<?= $this->section('content') ?>
<?php use App\Controllers\GradingConfigs; use App\Libraries\GradeSheet; ?>
<div class="mb-6 flex flex-wrap items-end justify-between gap-4">
    <div>
        <h1 class="page-title"><?= esc($title) ?></h1>
        <p class="mt-2 max-w-2xl text-muted">Bobot nilai akhir dan KKTP per mapel pada <?= esc(($period['year']['name'] ?? '') . ' ' . ($period['semester']['name'] ?? '')) ?>, untuk semua kelas atau khusus satu kelas. Dipakai di semua rekap dan ekspor. Total bobot harus tepat 100%.</p>
    </div>
    <a class="btn btn-primary no-print" href="<?= site_url('grading/new') ?>"><?= icon('plus', 'size-4') ?> Tambah bobot</a>
</div>

<?php if ($uncovered): ?>
    <div class="alert alert-info mb-5" role="status"><?= icon('info', 'size-5 shrink-0') ?>
        <div>Memakai bobot bawaan (Formatif <?= fmt_num(GradeSheet::DEFAULTS['w_formatif']) ?>%, ASTS <?= fmt_num(GradeSheet::DEFAULTS['w_asts']) ?>%, ASAS <?= fmt_num(GradeSheet::DEFAULTS['w_asas']) ?>%, KKTP <?= fmt_num(GradeSheet::DEFAULTS['kktp']) ?>) karena belum diatur untuk semua kelas:
            <?php foreach ($uncovered as $sid => $n): ?><a class="font-semibold" href="<?= site_url('grading/new?subject_id=' . $sid) ?>">Atur <?= esc($n) ?></a> <?php endforeach ?></div></div>
<?php endif ?>

<div class="grid gap-4 lg:grid-cols-2">
    <?php foreach ($rows as $r): ?>
        <article class="card" aria-labelledby="gc-<?= $r['id'] ?>">
            <div class="flex flex-wrap items-start justify-between gap-2">
                <div>
                    <h2 id="gc-<?= $r['id'] ?>" class="font-display text-lg font-bold"><?= esc($r['name']) ?></h2>
                    <p class="text-sm text-muted"><?= esc($r['subject_name']) ?> · <?= $r['class_name'] ? 'Khusus ' . esc($r['class_name']) : 'Semua kelas' ?></p>
                </div>
                <div class="flex gap-1.5">
                    <?= (int) $r['is_active'] ? badge('Aktif', 'success') : badge('Nonaktif') ?>
                    <?= abs($r['total'] - 100) <= 0.01 ? '' : badge('Total ' . fmt_num($r['total']) . '%, perbaiki', 'warning') ?>
                </div>
            </div>
            <table class="gw-table mt-4">
                <caption class="sr-only">Bobot nilai akhir <?= esc($r['name']) ?></caption>
                <thead><tr><th scope="col">Bobot nilai akhir</th><th scope="col"><?= fmt_num($r['total']) ?>%</th></tr></thead>
                <tbody>
                    <?php foreach (GradingConfigs::PARTS as $k => [$label]): ?>
                        <tr><th scope="row"><?= esc($label) ?></th><td><?= fmt_num($r['set'][$k]) ?>%</td></tr>
                    <?php endforeach ?>
                    <tr class="gw-kktp"><th scope="row">KKTP (batas tuntas)</th><td><?= fmt_num($r['set']['kktp']) ?></td></tr>
                </tbody>
            </table>
            <div class="mt-4 flex gap-2 no-print">
                <a class="btn btn-ghost btn-sm" href="<?= site_url('grading/' . $r['id'] . '/edit') ?>"><?= icon('edit', 'size-4') ?> Ubah <span class="sr-only"><?= esc($r['name']) ?></span></a>
                <form method="post" action="<?= site_url('grading/' . $r['id'] . '/delete') ?>" data-confirm="Hapus pengaturan bobot ini? Rekap untuk cakupan ini kembali memakai bobot semua kelas atau bobot bawaan." data-confirm-label="Ya, hapus">
                    <?= csrf_field() ?><button class="btn btn-ghost btn-sm"><?= icon('trash', 'size-4') ?> Hapus <span class="sr-only"><?= esc($r['name']) ?></span></button>
                </form>
            </div>
        </article>
    <?php endforeach ?>
</div>

<section class="card mt-5 text-sm" aria-labelledby="gw-rule">
    <h2 id="gw-rule" class="font-semibold">Aturan perhitungan</h2>
    <ul class="mt-2 grid gap-1.5 text-muted">
        <li><strong class="text-ink">Formatif:</strong> nilai per TP dari Tugas Harian dan UH, lalu dirata-rata.</li>
        <li><strong class="text-ink">Remedial (UH, ASTS, ASAS):</strong> nilai murni tetap tersimpan. Siswa di bawah KKTP memakai nilai remedialnya, paling tinggi sebesar KKTP.</li>
        <li><strong class="text-ink">Belum semua komponen ada:</strong> nilai akhir dihitung dari komponen yang sudah ada dan ditandai sementara.</li>
        <li><strong class="text-ink">Asesmen Diagnostik:</strong> tidak masuk nilai akhir.</li>
    </ul>
</section>
<?= $this->endSection() ?>
