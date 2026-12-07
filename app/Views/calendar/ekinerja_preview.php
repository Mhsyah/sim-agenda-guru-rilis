<?php
/**
 * Pratinjau impor aktivitas — belum ada yang disimpan.
 *
 * @var array  $res
 * @var string $token
 * @var string $fileName
 * @var string $month
 * @var bool   $inDialog
 */
$c     = $res['counts'];
$tones = ['agenda' => 'success', 'kegiatan' => 'info', 'sama' => 'neutral', 'galat' => 'danger'];
$names = ['agenda' => 'Agenda mengajar', 'kegiatan' => 'Kegiatan', 'sama' => 'Sudah ada', 'galat' => 'Dilewati'];
$n     = count($res['apply']);
?>
<div class="cd-head">
    <div>
        <p class="text-xs font-semibold text-muted">Pratinjau · <?= esc($fileName) ?></p>
        <h2 id="ajax-dialog-title" class="text-lg font-bold">Impor aktivitas e-Kinerja</h2>
    </div>
    <?php if (! empty($inDialog)): ?><button type="button" class="btn btn-ghost btn-sm btn-icon size-9" data-ajax-close aria-label="Tutup"><?= icon('x', 'size-4') ?></button><?php endif ?>
</div>
<div class="space-y-3 p-5">
    <p class="flex flex-wrap gap-1.5 text-sm"><?php foreach ($names as $k => $l): ?><?php if ($c[$k]): ?><?= badge($c[$k] . ' ' . $l, $tones[$k]) ?><?php endif ?><?php endforeach ?></p>
    <p class="text-sm text-muted">Belum ada data yang disimpan. <?= $n ? '<strong>' . $n . ' data</strong> akan disimpan bila Anda menekan “Simpan ke agenda”.' : 'Tidak ada data baru untuk disimpan.' ?></p>
    <div class="table-wrap max-h-[52dvh] overflow-y-auto rounded-xl border border-line">
        <table class="table text-sm" id="ekinerja-preview">
            <thead><tr><th scope="col">Tanggal</th><th scope="col">Jam</th><th scope="col">Aktivitas</th><th scope="col">Masuk sebagai</th><th scope="col">Status</th></tr></thead>
            <tbody>
            <?php foreach ($res['rows'] as $r): ?>
                <tr>
                    <td class="whitespace-nowrap"><?= fmt_date($r['date']) ?></td>
                    <td class="whitespace-nowrap text-muted"><?= $r['start'] ? esc($r['start'] . '–' . $r['end']) : '—' ?></td>
                    <td><?= excerpt($r['note'] !== '' ? $r['note'] : $r['activity'], 110) ?><span class="block text-xs text-muted"><?= esc($r['activity']) ?></span></td>
                    <td><?= $r['kind'] === 'agenda' ? badge('Agenda', 'success') : ($r['kind'] === 'kegiatan' ? badge('Kegiatan', 'info') : '') ?><span class="block text-xs text-muted"><?= esc($r['target']) ?></span></td>
                    <td><?= badge($names[$r['status']], $tones[$r['status']]) ?><span class="block text-xs text-muted"><?= esc($r['msg']) ?></span></td>
                </tr>
            <?php endforeach ?>
            </tbody>
        </table>
    </div>
</div>
<div class="flex flex-wrap gap-2 border-t border-line px-5 py-4">
    <form method="post" action="<?= site_url('calendar/import/confirm') ?>">
        <?= csrf_field() ?>
        <input type="hidden" name="token" value="<?= esc($token, 'attr') ?>">
        <input type="hidden" name="month" value="<?= esc($month, 'attr') ?>">
        <button class="btn btn-primary" <?= $n ? '' : 'disabled' ?>><?= icon('check', 'size-4') ?> Simpan ke agenda<?= $n ? ' (' . $n . ')' : '' ?></button>
    </form>
    <a class="btn btn-ghost" href="<?= site_url('calendar/import') ?>" <?= ! empty($inDialog) ? 'data-ajax-dialog="' . site_url('calendar/import?month=' . $month) . '"' : '' ?>><?= icon('upload', 'size-4') ?> Unggah file lain</a>
</div>
