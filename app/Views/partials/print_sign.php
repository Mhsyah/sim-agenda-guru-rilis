<?php
/**
 * Tanda tangan cetak: Mengetahui Kepala Sekolah (kiri) & Guru Mata Pelajaran (kanan). Hanya tampil saat dicetak.
 *
 * @var array      $profile
 * @var array|null $authUser
 * @var string     $role     label penanda tangan kanan (bawaan "Guru Mata Pelajaran")
 */
$kopSet = \App\Libraries\KopSettings::get($profile);
$city   = $profile['school_city'] ?? '';
$date   = fmt_date(\App\Libraries\KopSettings::signDate($kopSet), true);
?>
<div class="print-only print-sign">
    <div>
        <p>Mengetahui,</p>
        <p>Kepala Sekolah</p>
        <div class="space"></div>
        <p class="font-bold underline"><?= esc($profile['principal_name'] ?? '……………………………') ?></p>
        <p>NIP. <?= esc($profile['principal_nip'] ?? '……………………') ?></p>
    </div>
    <div>
        <p><?= esc($city ?: '……………') ?>, <?= esc($date) ?></p>
        <p><?= esc($role ?? 'Guru Mata Pelajaran') ?></p>
        <div class="space"></div>
        <p class="font-bold underline"><?= esc($authUser['name'] ?? '……………………………') ?></p>
        <p>NIP. <?= esc($authUser['nip'] ?? '……………………') ?></p>
    </div>
</div>
