<?= $this->extend('layouts/app') ?>
<?= $this->section('content') ?>
<?php
use App\Controllers\GradingConfigs;

$v = static fn (string $k, $default = '') => old($k, $row[$k] ?? $default, false);
$w = static fn (string $k) => (string) old($k, fmt_num($set[$k]), false);
$fieldErr = static fn (string $k) => isset($errors[$k]) ? '<p class="error-text" id="e-' . $k . '">' . esc($errors[$k]) . '</p>' : '';
$bad = static fn (string $k) => isset($errors[$k]) ? 'aria-invalid="true" aria-describedby="e-' . $k . '"' : '';
?>
<nav class="mb-3 text-sm" aria-label="Breadcrumb"><a href="<?= site_url('grading') ?>" class="inline-flex items-center gap-1"><?= icon('chevron-left', 'size-4') ?> Bobot Nilai</a></nav>
<h1 class="page-title mb-6"><?= esc($title) ?></h1>

<form method="post" action="<?= $row ? site_url('grading/' . $row['id']) : site_url('grading') ?>" class="card max-w-3xl" novalidate>
    <?= csrf_field() ?>
    <div class="grid gap-5 sm:grid-cols-2">
        <div class="field">
            <label class="label" for="f-subject_id">Mata pelajaran <span class="req" aria-hidden="true">*</span></label>
            <select class="input" id="f-subject_id" name="subject_id" required <?= $bad('subject_id') ?>>
                <?php foreach ($subjects as $id => $n): ?><option value="<?= $id ?>" <?= (string) $id === (string) $v('subject_id', $subjectId) ? 'selected' : '' ?>><?= esc($n) ?></option><?php endforeach ?>
            </select>
            <?= $fieldErr('subject_id') ?>
        </div>
        <div class="field">
            <label class="label" for="class_group_id">Berlaku untuk</label>
            <select class="input" id="class_group_id" name="class_group_id" aria-describedby="cg-help">
                <option value="">Semua kelas</option>
                <?php $cur = (string) old('class_group_id', $scope, false); ?>
                <?php if ($grades): ?><optgroup label="Per jenjang">
                    <?php foreach ($grades as $id => $n): ?><option value="<?= $id ?>" <?= $id === $cur ? 'selected' : '' ?>><?= esc($n) ?></option><?php endforeach ?>
                </optgroup><?php endif ?>
                <optgroup label="Khusus satu kelas">
                    <?php foreach ($classes as $id => $n): ?><option value="<?= $id ?>" <?= (string) $id === $cur ? 'selected' : '' ?>><?= esc($n) ?></option><?php endforeach ?>
                </optgroup>
            </select>
            <p class="help" id="cg-help">Yang dipakai: khusus kelas, lalu jenjang, lalu semua kelas.</p>
            <?= $fieldErr('class_group_id') ?>
        </div>
        <div class="field sm:col-span-2">
            <label class="label" for="name">Nama pengaturan <span class="req" aria-hidden="true">*</span></label>
            <input class="input" id="name" name="name" required maxlength="100" value="<?= esc((string) $v('name', $defName), 'attr') ?>" <?= $bad('name') ?>>
            <?= $fieldErr('name') ?>
        </div>
    </div>

    <table class="gw-table gw-form mt-7">
        <caption class="sr-only">Bobot nilai akhir, total harus 100%</caption>
        <thead><tr><th scope="col">Bobot nilai akhir (total harus 100%)</th><th scope="col"><strong id="weight-sum"><?= fmt_num(\App\Libraries\GradeSheet::totalWeight($set)) ?>%</strong></th></tr></thead>
        <tbody>
            <?php foreach (GradingConfigs::PARTS as $k => [$label, $help]): ?>
                <tr>
                    <th scope="row"><label for="w-<?= $k ?>"><?= esc($label) ?></label><span><?= esc($help) ?></span></th>
                    <td><span class="gw-in"><input class="input" id="w-<?= $k ?>" name="<?= $k ?>" inputmode="decimal" autocomplete="off" value="<?= esc($w($k), 'attr') ?>" data-weight <?= $bad($k) ?>> %</span><?= $fieldErr($k) ?></td>
                </tr>
            <?php endforeach ?>
            <tr class="gw-kktp">
                <th scope="row"><label for="w-kktp">KKTP (batas tuntas)</label><span>Nilai akhir di bawah angka ini berstatus Perlu Bimbingan; juga batas tertinggi nilai remedial</span></th>
                <td><span class="gw-in"><input class="input" id="w-kktp" name="kktp" inputmode="decimal" autocomplete="off" value="<?= esc($w('kktp'), 'attr') ?>" <?= $bad('kktp') ?>></span><?= $fieldErr('kktp') ?></td>
            </tr>
        </tbody>
    </table>
    <p class="mt-3 text-sm" aria-live="polite"><span id="weight-status" class="badge">Total harus tepat 100%.</span></p>

    <div class="mt-6">
        <input type="hidden" name="is_active" value="0">
        <label class="check" for="is_active"><input type="checkbox" id="is_active" name="is_active" value="1" <?= (string) $v('is_active', '1') === '1' ? 'checked' : '' ?>> <span class="text-sm font-medium">Aktif (satu pengaturan aktif per mapel dan cakupan)</span></label>
    </div>

    <?php if ($hasScores || $needConfirm): ?>
        <div class="alert alert-warning mt-6" role="<?= $needConfirm ? 'alert' : 'note' ?>">
            <?= icon('alert', 'size-5 shrink-0') ?>
            <div>
                <p>Sudah ada nilai pada cakupan ini. Mengubah bobot atau KKTP akan mengubah hasil rekap, dan perubahan dicatat di log audit.</p>
                <label class="check mt-1"><input type="checkbox" name="confirm_change" value="1"> <span class="font-semibold">Saya memahami dan ingin menyimpan perubahan.</span></label>
            </div>
        </div>
    <?php endif ?>

    <div class="mt-7 flex flex-wrap gap-2 border-t border-line pt-5">
        <button class="btn btn-primary"><?= icon('check', 'size-4') ?> Simpan</button>
        <a class="btn btn-ghost" href="<?= site_url('grading') ?>">Batal</a>
    </div>
</form>
<?= $this->endSection() ?>
