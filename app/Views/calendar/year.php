<?= $this->extend('layouts/app') ?>
<?= $this->section('content') ?>
<?php
/**
 * Kalender Pendidikan (admin) — tampilan tahunan seperti kalender pendidikan Disdik:
 * kisi semua bulan + jumlah agenda, panel "Agenda bulan ini", legenda warna, dan informasi kalender.
 *
 * @var array $months [Y-m => [lead, days[], count]]
 */
$monthName = static fn (string $ym, bool $short = false) => id_months($short)[(int) substr($ym, 5, 2)] . ' ' . substr($ym, 0, 4);
$dayShort  = ['SEN', 'SEL', 'RAB', 'KAM', 'JUM', 'SAB', 'MIN'];
$today     = date('Y-m-d');
$fmtRange  = static function (array $e): string {
    $s = $e['start_date'];
    $t = $e['end_date'];
    if ($s === $t) {
        return (int) substr($s, 8, 2) . ' ' . id_months()[(int) substr($s, 5, 2)] . ' ' . substr($s, 0, 4);
    }
    $sameMonth = substr($s, 0, 7) === substr($t, 0, 7);

    return (int) substr($s, 8, 2) . ($sameMonth ? '' : ' ' . id_months(true)[(int) substr($s, 5, 2)] . (substr($s, 0, 4) !== substr($t, 0, 4) ? ' ' . substr($s, 0, 4) : ''))
        . '–' . (int) substr($t, 8, 2) . ' ' . id_months(true)[(int) substr($t, 5, 2)] . ' ' . substr($t, 0, 4);
};
?>
<div class="mb-5 flex flex-wrap items-end justify-between gap-4">
    <div>
        <p class="kp-kicker">Kalender Pendidikan</p>
        <h1 class="page-title">Tahun Pelajaran <?= esc($year['name'] ?? '') ?></h1>
        <p class="mt-1 text-sm text-muted"><?= count($events) ?> agenda · klik tanggal untuk menambah agenda pada tanggal itu.</p>
    </div>
    <div class="flex flex-wrap gap-2 no-print">
        <a class="btn btn-ghost" href="<?= site_url('calendar?view=month&month=' . $sel) ?>"><?= icon('calendar', 'size-4') ?> Tampilan bulan</a>
        <a class="btn btn-ghost" href="<?= site_url('calendar?view=list') ?>"><?= icon('list', 'size-4') ?> Tampilan daftar</a>
        <a class="btn btn-ghost" href="<?= site_url('imports#calendar') ?>"><?= icon('upload', 'size-4') ?> Impor</a>
        <button type="button" class="btn btn-ghost" data-print><?= icon('printer', 'size-4') ?> Cetak</button>
        <a class="btn btn-primary" href="<?= site_url('calendar/new') ?>"><?= icon('plus', 'size-4') ?> Tambah agenda</a>
    </div>
</div>

<div class="kp-layout">
    <!-- Kisi bulan -->
    <div class="kp-grid">
        <?php foreach ($months as $ym => $mo): ?>
            <section class="kp-month<?= $ym === $sel ? ' is-sel' : '' ?>" aria-label="<?= esc($monthName($ym), 'attr') ?>">
                <header class="kp-mhead">
                    <a href="<?= site_url('calendar?month=' . $ym) ?>" class="kp-mname"><?= id_months()[(int) substr($ym, 5, 2)] ?> <span><?= substr($ym, 0, 4) ?></span></a>
                    <?php if ($mo['count']): ?><span class="kp-count"><?= $mo['count'] ?> agenda</span><?php endif ?>
                </header>
                <div class="kp-days" role="grid">
                    <?php foreach ($dayShort as $i => $dn): ?><span class="kp-dn<?= $i === 6 ? ' is-sun' : '' ?>" aria-hidden="true"><?= $dn ?></span><?php endforeach ?>
                    <?php for ($i = 0; $i < $mo['lead']; $i++): ?><span aria-hidden="true"></span><?php endfor ?>
                    <?php foreach ($mo['days'] as $d):
                        $ev  = $d['events'];
                        $dow = (int) date('N', strtotime($d['date']));
                        $c   = $ev ? event_color($ev[0]) : null;
                        $tip = $ev ? implode(' · ', array_map(static fn ($e) => $e['title'], $ev)) : ''; ?>
                        <a class="kp-day<?= $ev ? ' has-ev' : '' ?><?= $dow === 7 ? ' is-sun' : '' ?><?= $d['date'] === $today ? ' is-today' : '' ?>"
                           <?= $c ? 'style="--ev:' . esc($c, 'attr') . '"' : '' ?>
                           href="<?= site_url('calendar/new?start_date=' . $d['date'] . '&end_date=' . $d['date']) ?>"
                           title="<?= esc(fmt_date($d['date'], true) . ($tip !== '' ? ' — ' . $tip : ''), 'attr') ?>">
                            <b><?= (int) substr($d['date'], 8, 2) ?></b>
                            <?php if ($ev): ?><i class="kp-dots" aria-hidden="true"><?php foreach (array_slice($ev, 0, 3) as $e): ?><em style="--ev:<?= esc(event_color($e), 'attr') ?>"></em><?php endforeach ?></i><?php endif ?>
                        </a>
                    <?php endforeach ?>
                </div>
            </section>
        <?php endforeach ?>
    </div>

    <!-- Panel samping -->
    <aside class="kp-side">
        <section class="card kp-panel" aria-labelledby="kp-agenda-h">
            <div class="kp-panel-nav">
                <?php if ($prevM): ?><a class="btn btn-ghost btn-sm btn-icon" href="<?= site_url('calendar?month=' . $prevM) ?>" aria-label="Bulan sebelumnya"><?= icon('chevron-left', 'size-4') ?></a><?php else: ?><span class="size-9"></span><?php endif ?>
                <div class="text-center">
                    <p class="kp-kicker">Agenda bulan ini</p>
                    <h2 id="kp-agenda-h" class="text-base font-bold"><?= esc($monthName($sel)) ?></h2>
                </div>
                <?php if ($nextM): ?><a class="btn btn-ghost btn-sm btn-icon" href="<?= site_url('calendar?month=' . $nextM) ?>" aria-label="Bulan berikutnya"><?= icon('chevron-right', 'size-4') ?></a><?php else: ?><span class="size-9"></span><?php endif ?>
            </div>
            <?php if (! $selEvents): ?>
                <p class="kp-empty">Tidak ada agenda bulan ini.</p>
            <?php else: ?>
                <ul class="kp-list">
                    <?php foreach ($selEvents as $e): $c = event_color($e); ?>
                        <li style="--ev:<?= esc($c, 'attr') ?>">
                            <span class="kp-badge"><b><?= (int) substr($e['start_date'], 8, 2) ?></b><small><?= $dayShort[(int) date('N', strtotime($e['start_date'])) - 1] ?></small></span>
                            <div class="min-w-0 flex-1">
                                <p class="kp-when"><?= esc($fmtRange($e)) ?></p>
                                <p class="kp-title"><?= esc($e['title']) ?></p>
                                <p class="kp-type"><?= esc(event_types()[$e['event_type']] ?? $e['event_type']) ?><?= ! empty($e['notes']) ? ' · ' . esc(mb_strimwidth((string) $e['notes'], 0, 60, '…')) : '' ?></p>
                            </div>
                            <a class="btn btn-ghost btn-sm btn-icon size-8 no-print" href="<?= site_url('calendar/' . $e['id'] . '/edit') ?>" title="Ubah"><?= icon('edit', 'size-4') ?><span class="sr-only">Ubah <?= esc($e['title']) ?></span></a>
                        </li>
                    <?php endforeach ?>
                </ul>
            <?php endif ?>
            <?php if ($legend): ?>
                <div class="kp-legend">
                    <p class="kp-kicker">Legenda</p>
                    <ul><?php foreach ($legend as $l): ?><li><i style="--ev:<?= esc($l['color'], 'attr') ?>"></i><?= esc($l['label']) ?></li><?php endforeach ?></ul>
                </div>
            <?php endif ?>
        </section>

        <section class="card kp-info" aria-labelledby="kp-info-h">
            <div class="kp-info-head"><p class="kp-kicker">Informasi kalender</p><h2 id="kp-info-h">Ringkasan</h2></div>
            <dl>
                <dt>Periode</dt><dd><?= $span[0] ? esc($monthName($span[0]) . ' – ' . $monthName($span[1])) : '—' ?></dd>
                <dt>Total agenda</dt><dd><?= count($events) ?> agenda</dd>
                <dt>Total bulan</dt><dd><?= count($months) ?> bulan</dd>
                <dt>Hari libur</dt><dd><?= count(array_filter($events, static fn ($e) => $e['event_type'] === 'libur')) ?> agenda</dd>
                <dt>Asesmen/ujian</dt><dd><?= count(array_filter($events, static fn ($e) => $e['event_type'] === 'ujian')) ?> agenda</dd>
            </dl>
        </section>
    </aside>
</div>
<?= $this->endSection() ?>
