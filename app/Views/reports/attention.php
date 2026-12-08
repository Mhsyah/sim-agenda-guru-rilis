<?= $this->extend('layouts/app') ?>
<?= $this->section('content') ?>
<?php
/**
 * Siswa perlu perhatian + rencana tindak lanjut.
 *
 * @var list<array> $rows
 */
use App\Libraries\StudentAttention;

\App\Libraries\KopSettings::useRequest();
$semName = $semesters[$semId] ?? '';
$qs      = ['semester_id' => $semId, 'class_group_id' => $classId ?: '', 'subject_id' => $subId ?: '', 'reason' => $reason];
$back    = 'reports/attention?' . http_build_query(array_filter($qs, static fn ($v) => $v !== ''));
$count   = static fn (string $k) => count(array_filter($rows, static fn ($r) => in_array($k, array_column($r['reasons'], 0), true)));
?>
<?php if (\App\Libraries\Auth::isTeacher()): ?><nav class="mb-3 text-sm no-print" aria-label="Breadcrumb"><a href="<?= site_url('reports') ?>" class="inline-flex items-center gap-1"><?= icon('chevron-left', 'size-4') ?> Laporan</a></nav><?php endif ?>
<div class="mb-6 flex flex-wrap items-end justify-between gap-4 no-print">
    <div>
        <h1 class="page-title" data-print-title="<?= esc('Siswa Perlu Perhatian · Sem. ' . $semName, 'attr') ?>"><?= esc($title) ?></h1>
        <p class="mt-2 max-w-3xl text-muted">Siswa yang belum tercapai (rata-rata di tingkat Perlu bimbingan atau belum tercapai di <?= StudentAttention::MIN_TP_FAIL ?>+ TP), alpa <?= StudentAttention::MIN_ALPA ?>+ kali, atau PDBK — beserta rencana tindak lanjutnya.</p>
    </div>
    <div class="flex gap-2">
        <a class="btn btn-ghost" href="<?= site_url('reports/attention') . '?' . http_build_query($qs + ['format' => 'xlsx']) ?>"><?= icon('download', 'size-4') ?> Ekspor Excel</a>
        <button type="button" class="btn btn-primary" data-print><?= icon('printer', 'size-4') ?> Cetak</button>
    </div>
</div>

<form method="get" class="filters card mb-5 flex flex-wrap items-end gap-3 p-4 sm:p-4" aria-label="Filter siswa perlu perhatian">
    <div class="field min-w-36"><label class="label" for="at-sem">Semester</label>
        <select class="input" id="at-sem" name="semester_id"><?php foreach ($semesters as $id => $n): ?><option value="<?= $id ?>" <?= (int) $id === (int) $semId ? 'selected' : '' ?>><?= esc($n) ?></option><?php endforeach ?></select></div>
    <div class="field min-w-36"><label class="label" for="at-class">Kelas</label>
        <select class="input" id="at-class" name="class_group_id"><option value="">Semua</option><?php foreach ($classes as $id => $n): ?><option value="<?= $id ?>" <?= (int) $id === (int) $classId ? 'selected' : '' ?>><?= esc($n) ?></option><?php endforeach ?></select></div>
    <div class="field min-w-48"><label class="label" for="at-sub">Mata pelajaran (nilai)</label>
        <select class="input" id="at-sub" name="subject_id"><option value="">Semua</option><?php foreach ($subjects as $id => $n): ?><option value="<?= $id ?>" <?= (int) $id === (int) $subId ? 'selected' : '' ?>><?= esc($n) ?></option><?php endforeach ?></select></div>
    <div class="field min-w-40"><label class="label" for="at-reason">Alasan</label>
        <select class="input" id="at-reason" name="reason"><option value="">Semua</option><?php foreach (['nilai' => 'Belum tercapai', 'hadir' => 'Kehadiran (alpa)', 'pdbk' => 'PDBK'] as $k => $l): ?><option value="<?= $k ?>" <?= $reason === $k ? 'selected' : '' ?>><?= $l ?></option><?php endforeach ?></select></div>
    <button class="btn btn-ghost"><?= icon('search', 'size-4') ?> Terapkan</button>
    <?= view('partials/print_options', ['profile' => $profile], ['saveData' => false]) ?>
</form>

<div class="mb-4 grid gap-3 sm:grid-cols-4 no-print">
    <div class="card p-4 sm:p-4"><p class="text-xs font-semibold uppercase text-muted">Perlu perhatian</p><p class="font-display text-2xl font-bold"><?= count($rows) ?></p></div>
    <div class="card p-4 sm:p-4"><p class="text-xs font-semibold uppercase text-muted">Belum tercapai</p><p class="font-display text-2xl font-bold text-bad"><?= $count('nilai') ?></p></div>
    <div class="card p-4 sm:p-4"><p class="text-xs font-semibold uppercase text-muted">Alpa <?= StudentAttention::MIN_ALPA ?>+ kali</p><p class="font-display text-2xl font-bold text-warn"><?= $count('hadir') ?></p></div>
    <div class="card p-4 sm:p-4"><p class="text-xs font-semibold uppercase text-muted">PDBK</p><p class="font-display text-2xl font-bold"><?= $count('pdbk') ?></p></div>
</div>

<div class="print-title">
    <h2>Daftar Siswa Perlu Perhatian</h2>
    <div class="pt-meta">
        <span>Kelas</span><span>: <?= esc($classId ? ($classes[$classId] ?? '') : 'Semua kelas') ?></span>
        <span>Semester</span><span>: <?= esc($semName) ?></span>
        <span>Mata pelajaran</span><span>: <?= esc($subId ? ($subjects[$subId] ?? '') : 'Semua mapel') ?></span>
        <span>Tahun pelajaran</span><span>: <?= esc($period['year']['name'] ?? '') ?></span>
    </div>
</div>

<section class="card p-0 sm:p-0">
    <?php if (! $rows): ?>
        <p class="p-6 text-muted">Tidak ada siswa yang perlu perhatian khusus pada filter ini.</p>
    <?php else: ?>
        <div class="table-wrap">
            <table class="table text-sm" id="attention-table">
                <caption>Siswa perlu perhatian</caption>
                <thead><tr><th scope="col" class="num">No</th><th scope="col">Nama siswa</th><th scope="col">Kelas</th><th scope="col">Alasan</th><th scope="col">Rencana tindak lanjut</th></tr></thead>
                <tbody>
                <?php foreach ($rows as $i => $r): $st = $r['student']; ?>
                    <tr>
                        <td class="num"><?= $i + 1 ?></td>
                        <td class="font-semibold"><?= esc($st['full_name']) ?><span class="block text-xs font-normal text-muted">NIS <?= esc((string) $st['nis']) ?></span></td>
                        <td><?= esc($r['class']) ?></td>
                        <td><div class="flex flex-wrap gap-1"><?php foreach ($r['reasons'] as [, $txt, $tone]): ?><?= badge($txt, $tone) ?><?php endforeach ?></div></td>
                        <td class="cell-long">
                            <?php foreach ($r['followups'] as $fu): $mine = \App\Libraries\Auth::isAdmin() || (int) $fu['user_id'] === (int) \App\Libraries\Auth::id(); ?>
                                <div class="fu-item <?= $fu['status'] === 'selesai' ? 'is-done' : '' ?>">
                                    <span><strong><?= esc(StudentAttention::KINDS[$fu['kind']] ?? $fu['kind']) ?></strong><?= $fu['subject_name'] ? ' · ' . esc($fu['subject_name']) : '' ?><?= $fu['followup_date'] ? ' · ' . fmt_date($fu['followup_date']) : '' ?>
                                        <?= $fu['status'] === 'selesai' ? badge('Selesai', 'success') : badge('Rencana', 'warning') ?>
                                        <?php if ($fu['note']): ?><span class="block text-xs text-muted"><?= esc($fu['note']) ?></span><?php endif ?>
                                        <span class="block text-xs text-muted"><?= esc($fu['teacher_name'] ?? '') ?></span></span>
                                    <?php if ($mine): ?>
                                        <span class="flex gap-1 no-print">
                                            <form method="post" action="<?= site_url('followups/' . $fu['id'] . '/status') ?>"><?= csrf_field() ?><input type="hidden" name="back" value="<?= esc($back, 'attr') ?>"><button class="btn btn-ghost btn-sm" title="<?= $fu['status'] === 'selesai' ? 'Buka kembali' : 'Tandai selesai' ?>"><?= icon($fu['status'] === 'selesai' ? 'refresh' : 'check', 'size-3.5') ?></button></form>
                                            <form method="post" action="<?= site_url('followups/' . $fu['id'] . '/delete') ?>" data-confirm="Hapus rencana tindak lanjut ini?" data-confirm-label="Ya, hapus"><?= csrf_field() ?><input type="hidden" name="back" value="<?= esc($back, 'attr') ?>"><button class="btn btn-ghost btn-sm hover:text-bad" title="Hapus"><?= icon('trash', 'size-3.5') ?></button></form>
                                        </span>
                                    <?php endif ?>
                                </div>
                            <?php endforeach ?>
                            <?php $u = site_url('followups/new') . '?' . http_build_query(['student_id' => $st['id'], 'subject_id' => $subId ?: '', 'back' => $back]); ?>
                            <a class="btn btn-ghost btn-sm mt-1 no-print" href="<?= esc($u, 'attr') ?>" data-ajax-dialog="<?= esc($u, 'attr') ?>"><?= icon('plus', 'size-3.5') ?> Tindak lanjut</a>
                        </td>
                    </tr>
                <?php endforeach ?>
                </tbody>
            </table>
        </div>
    <?php endif ?>
</section>
<div class="print-notes"><h3>Keterangan</h3><ol>
    <li>Belum tercapai: rata-rata nilai siswa di tingkat “Perlu bimbingan” pada interval KKTP, atau belum tercapai di <?= StudentAttention::MIN_TP_FAIL ?> TP atau lebih (Asesmen Diagnostik tidak dihitung).</li>
    <li>Kehadiran: alpa <?= StudentAttention::MIN_ALPA ?> kali atau lebih pada semester ini menurut daftar hadir agenda.</li>
    <li>PDBK dicantumkan agar mendapat pendampingan dan penyesuaian pembelajaran/asesmen.</li>
</ol></div>
<?= view('partials/print_sign', ['profile' => $profile, 'authUser' => $authUser, 'role' => \App\Libraries\Auth::isTeacher() ? 'Guru Mata Pelajaran' : 'Petugas']) ?>
<dialog id="ajax-dialog" class="class-dialog" aria-labelledby="ajax-dialog-title">
    <div data-ajax-body><p class="p-6 text-sm text-muted">Memuat…</p></div>
</dialog>
<?= $this->endSection() ?>
