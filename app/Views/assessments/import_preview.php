<?php
/**
 * Pratinjau impor nilai — belum ada yang disimpan.
 *
 * @var array  $a
 * @var array  $res
 * @var string $token
 * @var string $fileName
 * @var bool   $inDialog
 */
$c     = $res['counts'];
$tones = ['baru' => 'success', 'ubah' => 'warning', 'sama' => 'neutral', 'lewat' => 'neutral', 'galat' => 'danger'];
$names = ['baru' => 'Nilai baru', 'ubah' => 'Diperbarui', 'sama' => 'Sudah sesuai', 'lewat' => 'Dilewati', 'galat' => 'Galat'];
$n     = count($res['apply']);
?>
<div class="cd-head">
    <div>
        <p class="text-xs font-semibold text-muted">Pratinjau · <?= esc($fileName) ?></p>
        <h2 id="ajax-dialog-title" class="text-lg font-bold">Impor nilai — <?= esc($a['title']) ?></h2>
    </div>
    <?php if (! empty($inDialog)): ?><button type="button" class="btn btn-ghost btn-sm btn-icon size-9" data-ajax-close aria-label="Tutup"><?= icon('x', 'size-4') ?></button><?php endif ?>
</div>
<div class="space-y-3 p-5">
    <p class="flex flex-wrap gap-1.5 text-sm"><?php foreach ($names as $k => $l): ?><?php if ($c[$k]): ?><?= badge($c[$k] . ' ' . $l, $tones[$k]) ?><?php endif ?><?php endforeach ?></p>
    <p class="text-sm text-muted">Belum ada nilai yang disimpan. <?= $n ? '<strong>' . $n . ' nilai</strong> akan disimpan bila Anda menekan “Simpan nilai”.' : 'Tidak ada nilai baru atau perubahan untuk disimpan.' ?></p>
    <?php if (! empty($res['ignored'])): ?><p class="text-xs text-muted">Kolom diabaikan: <?= esc(implode(', ', $res['ignored'])) ?></p><?php endif ?>
    <div class="table-wrap max-h-[50dvh] overflow-y-auto rounded-xl border border-line">
        <table class="table text-sm" id="score-import-preview">
            <thead><tr><th scope="col">Baris</th><th scope="col">NIS</th><th scope="col">Nama siswa</th><th scope="col" class="num">Nilai lama</th><th scope="col" class="num">Nilai baru</th><th scope="col">Status</th></tr></thead>
            <tbody>
            <?php foreach ($res['rows'] as $r): ?>
                <tr>
                    <td class="text-muted"><?= (int) $r['line'] ?></td>
                    <td><?= esc($r['nis']) ?></td>
                    <td class="font-semibold"><?= esc($r['name']) ?><?= $r['student'] ? pdbk_badge($r['student']) : '' ?></td>
                    <td class="num text-muted"><?= $r['old'] !== null ? esc($r['old']) : '—' ?></td>
                    <td class="num font-semibold"><?= $r['new'] !== null ? esc($r['new']) : '—' ?></td>
                    <td><?= badge($names[$r['status']], $tones[$r['status']]) ?><span class="block text-xs text-muted"><?= esc($r['msg']) ?></span></td>
                </tr>
            <?php endforeach ?>
            </tbody>
        </table>
    </div>
</div>
<div class="flex flex-wrap gap-2 border-t border-line px-5 py-4">
    <form method="post" action="<?= site_url('assessments/' . $a['id'] . '/scores/import/confirm') ?>">
        <?= csrf_field() ?>
        <input type="hidden" name="token" value="<?= esc($token, 'attr') ?>">
        <button class="btn btn-primary" <?= $n ? '' : 'disabled' ?>><?= icon('check', 'size-4') ?> Simpan nilai<?= $n ? ' (' . $n . ')' : '' ?></button>
    </form>
    <a class="btn btn-ghost" href="<?= site_url('assessments/' . $a['id'] . '/scores/import') ?>" <?= ! empty($inDialog) ? 'data-ajax-dialog="' . site_url('assessments/' . $a['id'] . '/scores/import') . '"' : '' ?>><?= icon('upload', 'size-4') ?> Unggah file lain</a>
</div>
