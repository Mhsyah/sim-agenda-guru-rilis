<?php
/**
 * Formulir rencana tindak lanjut (popup & halaman penuh).
 *
 * @var array  $student
 * @var array  $subjects
 * @var int    $subjectId
 * @var string $back
 * @var bool   $inDialog
 */
?>
<div class="cd-head">
    <div>
        <p class="text-xs font-semibold text-muted"><?= esc($student['class_name']) ?> · NIS <?= esc((string) $student['nis']) ?></p>
        <h2 id="ajax-dialog-title" class="text-lg font-bold">Tindak lanjut — <?= esc($student['full_name']) ?></h2>
    </div>
    <?php if (! empty($inDialog)): ?><button type="button" class="btn btn-ghost btn-sm btn-icon size-9" data-ajax-close aria-label="Tutup"><?= icon('x', 'size-4') ?></button><?php endif ?>
</div>
<form method="post" action="<?= site_url('followups') ?>" class="grid gap-4 p-5 sm:grid-cols-2">
    <?= csrf_field() ?>
    <input type="hidden" name="student_id" value="<?= (int) $student['id'] ?>">
    <input type="hidden" name="back" value="<?= esc(str_replace(site_url(), '', $back), 'attr') ?>">
    <div class="field">
        <label class="label" for="fu-kind">Jenis tindak lanjut <span class="req" aria-hidden="true">*</span></label>
        <select class="input" id="fu-kind" name="kind" required><?php foreach (\App\Libraries\StudentAttention::KINDS as $k => $l): ?><option value="<?= $k ?>"><?= esc($l) ?></option><?php endforeach ?></select>
    </div>
    <div class="field">
        <label class="label" for="fu-date">Tanggal rencana</label>
        <input class="input" type="date" id="fu-date" name="followup_date" value="<?= date('Y-m-d') ?>">
    </div>
    <div class="field sm:col-span-2">
        <label class="label" for="fu-sub">Mata pelajaran</label>
        <select class="input" id="fu-sub" name="subject_id"><option value="">— Umum (semua mapel) —</option><?php foreach ($subjects as $id => $n): ?><option value="<?= $id ?>" <?= (int) $id === $subjectId ? 'selected' : '' ?>><?= esc($n) ?></option><?php endforeach ?></select>
    </div>
    <div class="field sm:col-span-2">
        <label class="label" for="fu-note">Catatan / langkah</label>
        <textarea class="input" id="fu-note" name="note" rows="3" maxlength="2000" placeholder="mis. Remedial TP-7.3 lewat tugas terbimbing; hubungi orang tua bila alpa berlanjut."></textarea>
    </div>
    <div class="flex flex-wrap gap-2 border-t border-line pt-4 sm:col-span-2">
        <button class="btn btn-primary"><?= icon('check', 'size-4') ?> Simpan rencana</button>
        <?php if (! empty($inDialog)): ?><button type="button" class="btn btn-ghost" data-ajax-close>Batal</button><?php else: ?><a class="btn btn-ghost" href="<?= esc($back, 'attr') ?>">Batal</a><?php endif ?>
    </div>
</form>
