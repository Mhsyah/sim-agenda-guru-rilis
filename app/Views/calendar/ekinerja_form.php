<?php
/**
 * Popup impor backup aktivitas e-Kinerja / file cadangan.
 *
 * @var string|null $error
 * @var string      $month
 * @var bool        $inDialog
 */
$error ??= session('error');
?>
<div class="cd-head">
    <div>
        <p class="text-xs font-semibold text-muted">Kalender &amp; Agenda</p>
        <h2 id="ajax-dialog-title" class="text-lg font-bold">Impor aktivitas e-Kinerja</h2>
    </div>
    <?php if (! empty($inDialog)): ?><button type="button" class="btn btn-ghost btn-sm btn-icon size-9" data-ajax-close aria-label="Tutup"><?= icon('x', 'size-4') ?></button><?php endif ?>
</div>
<form method="post" action="<?= site_url('calendar/import') ?>" enctype="multipart/form-data" class="space-y-4 p-5" data-ajax-form>
    <?= csrf_field() ?>
    <input type="hidden" name="month" value="<?= esc($month ?? '', 'attr') ?>">
    <?php if ($error): ?><div class="alert alert-error" role="alert"><?= icon('alert', 'size-5 shrink-0') ?> <?= esc($error) ?></div><?php endif ?>
    <ul class="ml-5 list-disc space-y-1 text-sm text-muted">
        <li>Unggah file <strong>Backup Data Aktivitas</strong> dari e-Kinerja (.xls/.xlsx) atau file <strong>Cadangan</strong> dari tombol Cadangkan.</li>
        <li>Aktivitas <strong>mengajar</strong> (mis. “Melaksanakan Pembelajaran Kelas 7F Informatika Materi …”) menjadi <strong>Agenda mengajar</strong>; jam pelajaran diambil dari jadwal atau jam kegiatan.</li>
        <li>Aktivitas lain menjadi <strong>Kegiatan di luar KBM</strong> sesuai tanggal &amp; jamnya. Data yang sudah ada dilewati; identitas (NIP) dan kode e-Kinerja tidak disimpan.</li>
    </ul>
    <div class="field">
        <label class="label" for="ek-file">File backup <span class="req" aria-hidden="true">*</span></label>
        <input class="input" type="file" id="ek-file" name="file" accept=".xls,.xlsx,.csv" required>
        <p class="help">Maksimal 2 MB. Anda akan melihat pratinjau sebelum data disimpan.</p>
    </div>
    <div class="flex flex-wrap gap-2 border-t border-line pt-4">
        <button class="btn btn-primary"><?= icon('eye', 'size-4') ?> Lihat pratinjau</button>
        <?php if (! empty($inDialog)): ?>
            <button type="button" class="btn btn-ghost" data-ajax-close>Batal</button>
        <?php else: ?>
            <a class="btn btn-ghost" href="<?= site_url('calendar') ?>">Batal</a>
        <?php endif ?>
    </div>
</form>
