<?php
/**
 * Legenda warna jenis PDBK (seperti warna kode mapel). Tidak ikut tercetak.
 *
 * @var string|null $note
 */
?>
<details class="pdbk-legend no-print">
    <summary><span class="pdbk-badge" style="--pdbk: #7c3aed">PDBK</span> Peserta Didik Berkebutuhan Khusus — kode & warna sesuai Dapodik</summary>
    <?php if (! empty($note)): ?><p class="mt-2 text-xs text-muted"><?= esc($note) ?></p><?php endif ?>
    <ul>
        <?php foreach (pdbk_types() as [$label, $code, $color]): ?>
            <li><span class="pdbk-badge" style="--pdbk: <?= $color ?>">PDBK<b><?= esc($code) ?></b></span> <?= esc($label) ?></li>
        <?php endforeach ?>
    </ul>
</details>
