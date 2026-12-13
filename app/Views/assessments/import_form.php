<?php
/**
 * Formulir impor nilai (dipakai di popup & halaman penuh).
 *
 * @var array       $a
 * @var string|null $error
 * @var bool        $inDialog
 */
$error ??= session('error');
?>
<div class="cd-head">
    <div>
        <p class="text-xs font-semibold text-muted"><?= esc($a['type_code']) ?> · <?= esc($a['class_name']) ?> · <?= esc($a['subject_name']) ?></p>
        <h2 id="ajax-dialog-title" class="text-lg font-bold">Impor nilai — <?= esc($a['title']) ?></h2>
    </div>
    <?php if (! empty($inDialog)): ?><button type="button" class="btn btn-ghost btn-sm btn-icon size-9" data-ajax-close aria-label="Tutup"><?= icon('x', 'size-4') ?></button><?php endif ?>
</div>
<form method="post" action="<?= site_url('assessments/' . $a['id'] . '/scores/import') ?>" enctype="multipart/form-data" class="space-y-4 p-5" data-ajax-form>
    <?= csrf_field() ?>
    <?php if ($error): ?><div class="alert alert-error" role="alert"><?= icon('alert', 'size-5 shrink-0') ?> <?= esc($error) ?></div><?php endif ?>
    <ol class="ml-5 list-decimal space-y-1 text-sm text-muted">
        <li><a class="font-semibold" href="<?= site_url('assessments/' . $a['id'] . '/scores/template') ?>"><?= icon('download', 'size-4 inline') ?> Unduh template</a> — berisi NIS, NISN, dan nama siswa kelas <?= esc($a['class_name']) ?> (nilai yang sudah ada ikut terisi).</li>
        <li>Isi kolom <strong>nilai</strong> (0–<?= fmt_num($a['max_score']) ?>), <?php if (in_array($a['type_code'], \App\Libraries\Remedial::TYPES, true)): ?><strong>remedial</strong> (bila ada), <?php endif ?><strong>tidak_kumpul</strong> (isi “ya” bila tidak mengumpulkan), dan <strong>catatan</strong> bila perlu. Simpan sebagai .csv atau .xlsx.</li>
        <li>Unggah file, periksa pratinjau, lalu klik <strong>Simpan nilai</strong>. Baris yang nilainya kosong dilewati.</li>
    </ol>
    <div class="field">
        <label class="label" for="score-file">File nilai <span class="req" aria-hidden="true">*</span></label>
        <input class="input" type="file" id="score-file" name="file" accept=".csv,.xlsx,.txt" required>
        <p class="help">Format .csv (pemisah ; atau ,) atau .xlsx, maksimal 2 MB. Siswa dicocokkan lewat NIS, NISN, atau nama.</p>
    </div>
    <div class="flex flex-wrap gap-2 border-t border-line pt-4">
        <button class="btn btn-primary"><?= icon('eye', 'size-4') ?> Lihat pratinjau</button>
        <?php if (! empty($inDialog)): ?>
            <button type="button" class="btn btn-ghost" data-ajax-close>Batal</button>
        <?php else: ?>
            <a class="btn btn-ghost" href="<?= site_url('assessments/' . $a['id'] . '/scores') ?>">Batal</a>
        <?php endif ?>
    </div>
</form>
