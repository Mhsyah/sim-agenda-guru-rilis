<?php

namespace App\Controllers;

use App\Libraries\Auth;
use App\Libraries\GradeSheet;
use App\Libraries\Lookup;
use App\Libraries\Period;
use App\Libraries\RecapService;

class Recap extends BaseController
{
    public function index()
    {
        if ($r = $this->requirePeriod()) {
            return $r;
        }
        $classes  = Lookup::teachingClasses(); // hanya kelas yang diajar
        $subjects = Lookup::teachingSubjects();
        $classId  = (int) ($this->request->getGet('class_group_id') ?: array_key_first($classes));
        $subjectId = (int) ($this->request->getGet('subject_id') ?: array_key_first($subjects));

        // Bawaan = Rekap & Grafik (alamat lama ?view=nilai diarahkan ke sini)
        $view = in_array($this->request->getGet('view'), ['kktp', 'grafik', 'rapor', 'kelas', 'paralel', 'jenjang'], true) ? (string) $this->request->getGet('view') : 'jenjang';

        // Daftar nilai berformat sekolah: Per kelas, Nilai per jenjang (peringkat paralel), Rekap & Grafik
        $sheet = $gradeData = null;
        $gradeLabel = '';
        $set = $cfg = null;
        $csv = $this->request->getGet('format') === 'csv';
        if ((in_array($view, ['kelas', 'paralel', 'jenjang'], true) || $csv) && $classId && $subjectId && Period::semesterId()) {
            $uid  = (int) Auth::id();
            $yid  = (int) Period::yearId();
            $sem  = (int) Period::semesterId();
            // Bobot & KKTP dari menu Bobot Nilai: khusus kelas → jenjang → semua kelas → bawaan
            $cfg  = RecapService::resolveConfig($yid, $sem, $classId, $subjectId, $uid);
            $set  = $cfg ? GradeSheet::ofConfig($cfg) : GradeSheet::DEFAULTS;
            if ($csv) {
                return $this->csv(GradeSheet::classSheet($yid, $sem, $classId, $subjectId, $uid, $set), $classes[$classId] ?? '', $subjects[$subjectId] ?? '');
            }
            $lv   = array_column(db_connect()->table('class_groups')->select('id, grade_level')->whereIn('id', array_keys($classes) ?: [0])->get()->getResultArray(), 'grade_level', 'id');
            $g    = $lv[$classId] ?? null;
            $same = array_filter($classes, static fn ($n, $id) => ($lv[$id] ?? null) === $g, ARRAY_FILTER_USE_BOTH);
            uasort($same, 'strnatcasecmp');
            $gradeLabel = $g ? int_to_roman((int) $g) : ($classes[$classId] ?? '');
            if ($view === 'kelas' && $this->request->getGet('format') !== 'xlsx') {
                $sheet = GradeSheet::classSheet($yid, $sem, $classId, $subjectId, $uid, $set);
            } else {
                $gradeData = GradeSheet::gradeSheet($yid, $sem, $same, $subjectId, $uid);
            }
            if ($this->request->getGet('format') === 'xlsx') {
                return $this->gradeWorkbook($gradeData, $gradeLabel, (string) preg_replace('/\s*\([^)]*\)$/', '', (string) ($subjects[$subjectId] ?? '')));
            }
        }
        // Tab "Ketercapaian KKTP": siswa × TP semester aktif
        $kk   = in_array($view, ['kktp', 'rapor'], true) && $classId && $subjectId && Period::semesterId()
            ? \App\Libraries\KktpRecap::build((int) Period::yearId(), (int) Period::semesterId(), $classId, $subjectId, (int) \App\Libraries\Auth::id()) : null;
        // Tab "Grafik": ketercapaian per bulan & per semester (kelas + mapel terpilih, tahun pelajaran aktif)
        $chart = null;
        if ($view === 'grafik' && $classId && $subjectId) {
            $pairs = \App\Libraries\AchievementStats::pairs(['year' => (int) Period::yearId(), 'user' => \App\Libraries\Auth::isTeacher() ? (int) \App\Libraries\Auth::id() : null,
                'classes' => [$classId], 'subjects' => [$subjectId]]);
            $chart = ['monthly' => \App\Libraries\AchievementStats::monthly($pairs), 'semester' => \App\Libraries\AchievementStats::bySemester($pairs), 'semesters' => Lookup::semesters()];
        }

        // Tab "Deskripsi rapor": deskripsi capaian per siswa dari tingkat KKTP tiap TP
        $desc = $view === 'rapor' && $kk !== null ? \App\Libraries\ReportDescription::build($kk) : null;
        if ($desc !== null && $this->request->getGet('format') === 'xlsx') {
            $rows = [['DESKRIPSI CAPAIAN RAPOR'], ['Kelas', $classes[$classId] ?? '', 'Mata pelajaran', $subjects[$subjectId] ?? ''],
                ['Semester', Period::get()['semester']['name'] ?? '', 'Tahun pelajaran', Period::get()['year']['name'] ?? ''], [],
                ['No', 'NIS', 'Nama siswa', 'Capaian tertinggi', 'Perlu peningkatan']];
            foreach ($desc as $i => $d) {
                $rows[] = [$i + 1, (string) $d['student']['nis'], $d['student']['full_name'], $d['high'], $d['low']];
            }
            \App\Libraries\Audit::log('export', 'report', null, null, ['type' => 'rapor', 'class' => $classId, 'subject' => $subjectId]);

            return $this->response->setHeader('Content-Type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet')
                ->setHeader('Content-Disposition', 'attachment; filename="deskripsi-rapor-' . url_title(($classes[$classId] ?? '') . ' ' . ($subjects[$subjectId] ?? ''), '-', true) . '.xlsx"')
                ->setBody(\App\Libraries\XlsxWriter::build($rows, 'Deskripsi rapor', [0, 4], [6, 12, 30, 70, 60]));
        }

        return $this->render('recap/index', [
            'title'     => 'Rekap Nilai',
            'classes'   => $classes,
            'subjects'  => $subjects,
            'classId'   => $classId,
            'subjectId' => $subjectId,
            'view'      => $view,
            'kk'        => $kk,
            'chart'     => $chart,
            'desc'      => $desc,
            'sheet'     => $sheet,
            'gradeData' => $gradeData,
            'gradeLabel' => $gradeLabel,
            'gsSet'     => $set,
            'gsCfg'     => $cfg,
            'gsGrade'   => (int) ($g ?? 0),
        ]);
    }

    /** Ekspor Excel seperti file sekolah: Rekap & Grafik, Nilai <mapel> (paralel), dan satu lembar per kelas. */
    private function gradeWorkbook(array $g, string $gradeLabel, string $subject)
    {
        $tps  = $g['tps'];
        $r1   = static fn ($v) => $v === null ? '' : round((float) $v, 1);
        $r0   = static fn ($v) => $v === null ? '' : (int) round((float) $v);
        $pc   = static fn ($v) => $v === null ? '' : round((float) $v * 100, 1);
        $per  = Period::get();
        $user = \App\Libraries\Auth::user();
        $head = static fn (string $title) => [[mb_strtoupper($title)], ['Mata Pelajaran', $subject], ['Kelas', $gradeLabel], ['Semester', $per['semester']['name'] ?? ''],
            ['Tahun Ajaran', $per['year']['name'] ?? ''], ['Guru Mata Pelajaran', $user['name'] ?? ''], []];

        // 1) Rekap & Grafik
        $rows = $head('Ringkasan eksekutif rekapitulasi penilaian ' . $subject . ' kelas ' . $gradeLabel);
        $rows[] = ['KKTP (batas tuntas)', $g['mixed'] ? 'Berbeda antar kelas' : $r0($g['set']['kktp'])];
        if ($g['pending']) {
            $rows[] = ['Keterangan', 'Nilai akhir sementara: ' . implode(', ', $g['pending']) . ' belum ada nilainya'];
        }
        $rows[] = [];
        $bold = [0];
        $bold[] = count($rows);
        $rows[] = ['No', 'Kelas', 'Jml Siswa', 'Laki-laki', 'Perempuan', 'Rata Formatif', 'Rata ASTS', 'Rata ASAS', 'Rata Nilai Akhir', 'Siswa Tuntas', 'Perlu Bimbingan', '% Ketuntasan'];
        $i = 0;
        foreach ($g['recap'] as $r) {
            $rows[] = [++$i, $r['name'], $r['n'], $r['L'], $r['P'], $r1($r['formatif']), $r1($r['asts']), $r1($r['asas']), $r1($r['na']), $r['tuntas'], $r['perlu'], $pc($r['pct'])];
        }
        $t = $g['total'];
        $bold[] = count($rows);
        $rows[] = ['TOTAL / RATA-RATA', '', $t['n'], $t['L'], $t['P'], $r1($t['formatif']), $r1($t['asts']), $r1($t['asas']), $r1($t['na']), $t['tuntas'], $t['perlu'], $pc($t['pct'])];
        $rows[] = [];
        $bold[] = count($rows);
        $rows[] = array_merge(['KETUNTASAN PER TP (% siswa ≥ KKTP)']);
        $bold[] = count($rows);
        $rows[] = array_merge(['Kelas'], array_column($tps, 'label'), ['Nilai Akhir']);
        foreach ($g['recap'] as $r) {
            $rows[] = array_merge([$r['name']], array_map(static fn ($tp) => $pc($r['tpPct'][$tp['key']] ?? null), $tps), [$pc($r['pct'])]);
        }
        $rows[] = array_merge(['RATA-RATA'], array_map(static fn ($tp) => $pc($t['tpPct'][$tp['key']] ?? null), $tps), [$pc($t['naPct'])]);
        $rows[] = [];
        $bold[] = count($rows);
        $rows[] = ['RATA-RATA NILAI PER TP'];
        $bold[] = count($rows);
        $rows[] = array_merge(['Kelas'], array_column($tps, 'label'));
        foreach ($g['recap'] as $r) {
            $rows[] = array_merge([$r['name']], array_map(static fn ($tp) => $r1($r['tpAvg'][$tp['key']] ?? null), $tps));
        }
        $rows[] = array_merge(['GABUNGAN'], array_map(static fn ($tp) => $r1($t['tpAvg'][$tp['key']] ?? null), $tps));
        $rows[] = [];
        $bold[] = count($rows);
        $rows[] = ['BOBOT NILAI AKHIR', 'Formatif', 'ASTS', 'ASAS', 'Total', 'KKTP'];
        $w      = static fn (array $st) => [fmt_num($st['w_formatif']) . '%', fmt_num($st['w_asts']) . '%', fmt_num($st['w_asas']) . '%', fmt_num(GradeSheet::totalWeight($st)) . '%', $r0($st['kktp'])];
        foreach ($g['mixed'] ? $g['sets'] : ['' => $g['set']] as $cid => $st) {
            $rows[] = array_merge([$cid === '' ? 'Semua kelas' : $g['sheets'][$cid]['name']], $w($st));
        }
        $book = [['name' => 'Rekap & Grafik', 'rows' => $rows, 'bold' => $bold, 'widths' => [18, 14, 10, 10, 11, 13, 11, 11, 15, 12, 15, 12]]];

        // 2) Nilai <mapel> (gabungan, peringkat paralel) dan 3) per kelas
        $cols = static fn (array $tpsCols, array $sum) => array_merge(['No', 'NIS / NISN', 'Nama Peserta Didik', 'Kelas', 'L/P'], array_map(static fn ($tp) => 'Nilai ' . $tp['label'], $tpsCols),
            ['Rata-rata Formatif'], array_column($sum, 1), ['NILAI AKHIR RAPOR', 'Predikat']);
        $line = static fn (array $r, int $no, string $cls, array $tpsCols, array $sum, $rank) => array_merge(
            [$no, trim($r['student']['nis'] . (! empty($r['student']['nisn']) ? ' / ' . $r['student']['nisn'] : '')), $r['student']['full_name'], $cls, (string) $r['student']['gender']],
            array_map(static fn ($tp) => $r0($r['tp'][$tp['key']] ?? null), $tpsCols),
            [$r0($r['formatif'])], array_map(static fn ($c) => $r1($r[$c[0]]), $sum), [$r0($r['na']), $r['predikat'], $rank ?? '', $r['status']]);
        $width = static fn (array $tpsCols, array $sum) => array_merge([5, 18, 32, 8, 5], array_fill(0, count($tpsCols), 11), [12], array_fill(0, count($sum), 11), [14, 9, 11, 16]);
        $sum   = GradeSheet::sumatifCols(['asts' => false, 'asas' => false]); // jenjang: cukup nilai yang dipakai
        $rows = $head('Daftar nilai ' . $subject . ' — semester ' . ($per['semester']['name'] ?? ''));
        $hb   = count($rows);
        $rows[] = array_merge($cols($tps, $sum), ['Peringkat Paralel', 'Status']);
        foreach ($g['rows'] as $k => $r) {
            $rows[] = $line($r, $k + 1, $r['class'], $tps, $sum, $r['rankParalel'] ?? null);
        }
        $book[] = ['name' => 'Nilai ' . $subject, 'rows' => $rows, 'bold' => [0, $hb], 'widths' => $width($tps, $sum)];
        foreach ($g['sheets'] as $sh) {
            $sum  = GradeSheet::sumatifCols($sh['rem']);
            $set  = $sh['set'];
            $rows = $head('Daftar nilai ' . $subject . ' kelas ' . $sh['name']);
            $rows[] = ['Bobot: Formatif ' . $r0($set['w_formatif']) . '% · ASTS ' . $r0($set['w_asts']) . '% · ASAS ' . $r0($set['w_asas']) . '% · KKTP ' . $r0($set['kktp'])];
            $rows[] = [];
            $hb = count($rows);
            $rows[] = array_merge($cols($sh['tps'], $sum), ['Peringkat', 'Status']);
            foreach ($sh['rows'] as $k => $r) {
                $rows[] = $line($r, $k + 1, $sh['name'], $sh['tps'], $sum, $r['rank'] ?? null);
            }
            $rows[] = [];
            $s = $sh['summary'];
            foreach (['avg' => 'Rata-rata Kelas', 'max' => 'Nilai Tertinggi', 'min' => 'Nilai Terendah'] as $key => $lbl) {
                $rows[] = array_merge(['', '', $lbl, '', ''], array_map(static fn ($tp) => isset($s['cols']['tp:' . $tp['key']]) ? round($s['cols']['tp:' . $tp['key']][$key], 1) : '', $sh['tps']),
                    array_map(static fn ($c) => isset($s['cols'][$c]) ? round($s['cols'][$c][$key], 1) : '', array_merge(['formatif'], array_column($sum, 0), ['na'])));
            }
            $rows[] = ['', '', 'Jumlah siswa tuntas (≥ KKTP)', $s['tuntas'], $s['pct'] !== null ? round($s['pct'] * 100) . '%' : ''];
            $book[] = ['name' => 'Kelas ' . $sh['name'], 'rows' => $rows, 'bold' => [0, $hb], 'widths' => $width($sh['tps'], $sum)];
        }
        \App\Libraries\Audit::log('export', 'report', null, null, ['type' => 'grade_sheet', 'grade' => $gradeLabel, 'subject' => $subject]);

        return $this->response->setHeader('Content-Type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet')
            ->setHeader('Content-Disposition', 'attachment; filename="daftar-nilai-' . url_title($subject . ' kelas ' . $gradeLabel . ' ' . ($per['semester']['name'] ?? ''), '-', true) . '.xlsx"')
            ->setBody(\App\Libraries\XlsxWriter::buildBook($book));
    }

    /** CSV daftar nilai satu kelas, kolomnya sama dengan tab Per kelas. */
    private function csv(array $sheet, string $class, string $subject)
    {
        $tps  = $sheet['tps'];
        $cols = GradeSheet::sumatifCols($sheet['rem']);
        $head = array_merge(['No', 'NIS', 'Nama', 'L/P'], array_map(static fn ($t) => 'Nilai ' . $t['label'], $tps), ['Rata-rata Formatif'], array_column($cols, 1),
            ['Nilai Akhir', 'Predikat', 'Peringkat', 'Status', 'Keterangan']);
        $rows = [];
        foreach ($sheet['rows'] as $i => $r) {
            $rows[] = array_merge([$i + 1, $r['student']['nis'], $r['student']['full_name'], $r['student']['gender']], array_map(static fn ($t) => fmt_num($r['tp'][$t['key']] ?? null), $tps),
                [fmt_num($r['formatif'])], array_map(static fn ($c) => fmt_num($r[$c[0]]), $cols),
                [fmt_num($r['na']), $r['predikat'], $r['rank'], $r['status'], $r['na'] === null ? 'Belum ada nilai' : ($sheet['pending'] ? 'Sementara: ' . implode(', ', $sheet['pending']) . ' belum ada' : '')]);
        }

        return csv_response('daftar-nilai-' . $class . '-' . $subject . '-' . date('Ymd') . '.csv', $head, $rows);
    }
}
