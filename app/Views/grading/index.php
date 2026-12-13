<?= $this->extend('layouts/app') ?>
<?= $this->section('content') ?>
<?php use App\Controllers\GradingConfigs; use App\Libraries\GradeSheet; ?>
<div class="mb-6 flex flex-wrap items-end justify-between gap-4">
    <div>
        <h1 class="page-title"><?= esc($title) ?></h1>
        <p class="mt-2 max-w-2xl text-muted">Bobot nilai akhir dan KKTP per mapel pada <?= esc(($period['year']['name'] ?? '') . ' ' . ($period['semester']['name'] ?? '')) ?>, untuk semua kelas, per jenjang, atau khusus satu kelas. Dipakai di semua rekap dan ekspor. Total bobot harus tepat 100%.</p>
    </div>
    <a class="btn btn-primary no-print" href="<?= site_url('grading/new') ?>"><?= icon('plus', 'size-4') ?> Tambah bobot</a>
</div>

<div class="grid gap-5">
    <?php foreach ($cards as $sid => $c): ?>
        <article class="card min-w-0" aria-labelledby="gc-<?= $sid ?>">
            <h2 id="gc-<?= $sid ?>" class="font-display text-lg font-bold"><?= esc($c['name']) ?></h2>
            <div class="gw-scroll mt-4">
                <table class="gw-table gw-wide">
                    <caption class="sr-only">Bobot nilai akhir <?= esc($c['name']) ?> per jenjang</caption>
                    <thead><tr><th scope="col">Bobot nilai akhir</th>
                        <?php foreach ($c['cols'] as $x): ?><th scope="col"><?= esc($x['label']) ?><span><?= esc($x['note']) ?></span></th><?php endforeach ?></tr></thead>
                    <tbody>
                        <?php foreach (GradingConfigs::PARTS as $k => [$label]): ?>
                            <tr><th scope="row"><?= esc($label) ?></th><?php foreach ($c['cols'] as $x): ?><td class="<?= $x['own'] ? '' : 'gw-inherit' ?>"><?= fmt_num($x['set'][$k]) ?>%</td><?php endforeach ?></tr>
                        <?php endforeach ?>
                        <tr><th scope="row">Total</th><?php foreach ($c['cols'] as $x): ?><td class="<?= $x['own'] ? '' : 'gw-inherit' ?>"><?= abs($x['total'] - 100) <= 0.01 ? '100%' : badge(fmt_num($x['total']) . '%, perbaiki', 'warning') ?></td><?php endforeach ?></tr>
                        <tr class="gw-kktp"><th scope="row">KKTP (batas tuntas)</th><?php foreach ($c['cols'] as $x): ?><td class="<?= $x['own'] ? '' : 'gw-inherit' ?>"><?= fmt_num($x['set']['kktp']) ?></td><?php endforeach ?></tr>
                        <tr class="no-print"><th scope="row">Pengaturan</th>
                            <?php foreach ($c['cols'] as $x): $who = esc($c['name'] . ' ' . $x['label']); ?>
                                <td><?php if ($x['own']): ?><span class="gw-act">
                                    <a class="btn btn-ghost btn-sm" href="<?= site_url('grading/' . $x['own']['id'] . '/edit') ?>">Ubah <span class="sr-only"><?= $who ?></span></a>
                                    <form method="post" action="<?= site_url('grading/' . $x['own']['id'] . '/delete') ?>" data-confirm="Hapus bobot <?= $who ?>? Rekap kembali memakai bobot semua kelas atau bobot bawaan." data-confirm-label="Ya, hapus">
                                        <?= csrf_field() ?><button class="btn btn-ghost btn-sm" title="Hapus"><?= icon('trash', 'size-4') ?><span class="sr-only">Hapus <?= $who ?></span></button>
                                    </form></span>
                                <?php else: ?><a class="btn btn-ghost btn-sm" href="<?= esc(site_url($x['new']), 'attr') ?>">Atur <span class="sr-only"><?= $who ?></span></a><?php endif ?></td>
                            <?php endforeach ?></tr>
                    </tbody>
                </table>
            </div>
            <?php if ($c['off']): ?>
                <p class="mt-3 text-sm text-muted">Nonaktif:
                    <?php foreach ($c['off'] as $r): ?><a class="mr-3" href="<?= site_url('grading/' . $r['id'] . '/edit') ?>"><?= esc($r['name'] . ' (' . $r['scope'] . ')') ?></a><?php endforeach ?></p>
            <?php endif ?>
        </article>
    <?php endforeach ?>
</div>

<?php if ($others): ?>
    <div class="alert alert-info mt-5" role="status"><?= icon('info', 'size-5 shrink-0') ?>
        <div>Mapel lain memakai bobot bawaan (Formatif <?= fmt_num(GradeSheet::DEFAULTS['w_formatif']) ?>%, ASTS <?= fmt_num(GradeSheet::DEFAULTS['w_asts']) ?>%, ASAS <?= fmt_num(GradeSheet::DEFAULTS['w_asas']) ?>%, KKTP <?= fmt_num(GradeSheet::DEFAULTS['kktp']) ?>):
            <?php foreach ($others as $sid => $n): ?><a class="mr-2 font-semibold" href="<?= site_url('grading/new?subject_id=' . $sid) ?>">Atur <?= esc($n) ?></a> <?php endforeach ?></div></div>
<?php endif ?>

<section class="card mt-5 text-sm" aria-labelledby="gw-rule">
    <h2 id="gw-rule" class="font-semibold">Aturan perhitungan</h2>
    <ul class="mt-2 grid gap-1.5 text-muted">
        <li><strong class="text-ink">Urutan bobot:</strong> khusus kelas, lalu jenjang, lalu semua kelas. Jenjang yang belum diatur mengikuti semua kelas.</li>
        <li><strong class="text-ink">Formatif:</strong> nilai per TP dari Tugas Harian dan UH, lalu dirata-rata.</li>
        <li><strong class="text-ink">Remedial (UH, ASTS, ASAS):</strong> nilai murni tetap tersimpan. Siswa di bawah KKTP memakai nilai remedialnya, paling tinggi sebesar KKTP.</li>
        <li><strong class="text-ink">Belum semua komponen ada:</strong> nilai akhir dihitung dari komponen yang sudah ada dan ditandai sementara.</li>
        <li><strong class="text-ink">Asesmen Diagnostik:</strong> tidak masuk nilai akhir.</li>
    </ul>
</section>
<?= $this->endSection() ?>
