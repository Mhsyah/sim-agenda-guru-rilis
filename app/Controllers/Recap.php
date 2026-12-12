<?php

namespace App\Controllers;

use App\Libraries\GradeCalculator;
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

        $recap = null;
        if ($classId && $subjectId && Period::semesterId()) {
            $recap = RecapService::build(Period::yearId(), Period::semesterId(), $classId, $subjectId);
        }

        // Tab "Ketercapaian KKTP": siswa × TP semester aktif
        // Tab "Nilai akhir" dihapus: bawaan = Rekap & Grafik (alamat lama ?view=nilai diarahkan ke sini)
        $view = in_array($this->request->getGet('view'), ['kktp', 'grafik', 'rapor', 'kelas', 'paralel', 'jenjang'], true) ? (string) $this->request->getGet('view') : 'jenjang';

        // Daftar nilai berformat sekolah: Per kelas, Nilai per jenjang (peringkat paralel), Rekap & Grafik
        $sheet = $gradeData = null;
        $gradeLabel = '';
        $set = null;
        if (in_array($view, ['kelas', 'paralel', 'jenjang'], true) && $classId && $subjectId && Period::semesterId()) {
            $uid  = (int) \App\Libraries\Auth::id();
            $yid  = (int) Period::yearId();
            $sem  = (int) Period::semesterId();
            $set  = \App\Libraries\GradeSheet::settings($uid, $subjectId, $yid);
            $lv   = array_column(db_connect()->table('class_groups')->select('id, grade_level')->whereIn('id', array_keys($classes) ?: [0])->get()->getResultArray(), 'grade_level', 'id');
            $g    = $lv[$classId] ?? null;
            $same = array_filter($classes, static fn ($n, $id) => ($lv[$id] ?? null) === $g, ARRAY_FILTER_USE_BOTH);
            uasort($same, 'strnatcasecmp');
            $gradeLabel = $g ? int_to_roman((int) $g) : ($classes[$classId] ?? '');
            if ($view === 'kelas' && $this->request->getGet('format') !== 'xlsx') {
                $sheet = \App\Libraries\GradeSheet::classSheet($yid, $sem, $classId, $subjectId, $uid, $set);
            } else {
                $gradeData = \App\Libraries\GradeSheet::gradeSheet($yid, $sem, $same, $subjectId, $uid, $set);
            }
            if ($this->request->getGet('format') === 'xlsx') {
                return $this->gradeWorkbook($gradeData, $gradeLabel, (string) preg_replace('/\s*\([^)]*\)$/', '', (string) ($subjects[$subjectId] ?? '')));
            }
        }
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
        if ($recap && $this->request->getGet('format') === 'csv') {
            return $this->csv($recap, $classes[$classId] ?? '', $subjects[$subjectId] ?? '');
        }

        return $this->render('recap/index', [
            'title'     => 'Rekap Nilai',
            'classes'   => $classes,
            'subjects'  => $subjects,
            'classId'   => $classId,
            'subjectId' => $subjectId,
            'recap'     => $recap,
            'view'      => $view,
            'kk'        => $kk,
            'chart'     => $chart,
            'desc'      => $desc,
            'sheet'     => $sheet,
            'gradeData' => $gradeData,
            'gradeLabel' => $gradeLabel,
            'gsSet'     => $set,
        ]);
    }

    /** Simpan bobot Formatif/ASTS/ASAS & KKTP batas tuntas untuk mapel ini (tahun pelajaran aktif). */
    public function saveSettings()
    {
        $p   = $this->request->getPost();
        $sid = (int) ($p['subject_id'] ?? 0);
        $back = site_url('recap') . '?' . http_build_query(['class_group_id' => (int) ($p['class_group_id'] ?? 0), 'subject_id' => $sid, 'view' => in_array($p['view'] ?? '', ['kelas', 'paralel', 'jenjang'], true) ? $p['view'] : 'jenjang']);
        if (! isset(Lookup::teachingSubjects()[$sid])) {
            return redirect()->to($back)->with('error', 'Pilih mapel yang Anda ajarkan.');
        }
        $set = [];
        foreach (['w_formatif', 'w_asts', 'w_asas', 'kktp'] as $k) {
            $v = str_replace(',', '.', trim((string) ($p[$k] ?? '')));
            if (! is_numeric($v) || (float) $v < 0 || (float) $v > 100) {
                return redirect()->to($back)->with('error', 'Bobot dan KKTP harus angka 0–100.');
            }
            $set[$k] = (float) $v;
        }
        if ($set['w_formatif'] + $set['w_asts'] + $set['w_asas'] <= 0) {
            return redirect()->to($back)->with('error', 'Total bobot harus lebih dari 0.');
        }
        \App\Libraries\GradeSheet::saveSettings((int) \App\Libraries\Auth::id(), $sid, (int) Period::yearId(), $set);
        \App\Libraries\Audit::log('update', 'grade_sheet_settings', $sid, null, $set);
        $total = $set['w_formatif'] + $set['w_asts'] + $set['w_asas'];

        return redirect()->to($back)->with('success', 'Pengaturan daftar nilai disimpan' . (abs($total - 100) > 0.01 ? ' (catatan: total bobot ' . fmt_num($total, 0) . '%, bukan 100%; nilai akhir tetap dihitung proporsional).' : '.'));
    }

    /** Ekspor Excel seperti file sekolah: Rekap & Grafik, Nilai <mapel> (paralel), dan satu lembar per kelas. */
    private function gradeWorkbook(array $g, string $gradeLabel, string $subject)
    {
        $set  = $g['set'];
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
        $rows[] = ['KKTP / KKM (batas tuntas)', $r0($set['kktp'])];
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
        $rows[] = ['BOBOT NILAI AKHIR'];
        $rows[] = ['Rata-rata Formatif (TP)', $r0($set['w_formatif']) . '%'];
        $rows[] = ['ASTS (Sumatif Tengah Semester)', $r0($set['w_asts']) . '%'];
        $rows[] = ['ASAS (Sumatif Akhir Semester)', $r0($set['w_asas']) . '%'];
        $book = [['name' => 'Rekap & Grafik', 'rows' => $rows, 'bold' => $bold, 'widths' => [18, 14, 10, 10, 11, 13, 11, 11, 15, 12, 15, 12]]];

        // 2) Nilai <mapel> (gabungan, peringkat paralel) dan 3) per kelas
        $cols = array_merge(['No', 'NIS / NISN', 'Nama Peserta Didik', 'Kelas', 'L/P'], array_map(static fn ($tp) => 'Nilai ' . $tp['label'], $tps),
            ['Rata-rata Formatif', 'Nilai ASTS', 'Nilai ASAS', 'NILAI AKHIR RAPOR', 'Predikat']);
        $line = static fn (array $r, int $no, string $cls, array $tpsCols, $rank) => array_merge(
            [$no, trim($r['student']['nis'] . (! empty($r['student']['nisn']) ? ' / ' . $r['student']['nisn'] : '')), $r['student']['full_name'], $cls, (string) $r['student']['gender']],
            array_map(static fn ($tp) => $r0($r['tp'][$tp['key']] ?? null), $tpsCols),
            [$r0($r['formatif']), $r1($r['asts']), $r1($r['asas']), $r0($r['na']), $r['predikat'], $rank ?? '', $r['status']]);
        $rows = $head('Daftar nilai ' . $subject . ' — semester ' . ($per['semester']['name'] ?? ''));
        $hb   = count($rows);
        $rows[] = array_merge($cols, ['Peringkat Paralel', 'Status']);
        foreach ($g['rows'] as $k => $r) {
            $rows[] = $line($r, $k + 1, $r['class'], $tps, $r['rankParalel'] ?? null);
        }
        $book[] = ['name' => 'Nilai ' . $subject, 'rows' => $rows, 'bold' => [0, $hb], 'widths' => array_merge([5, 18, 32, 8, 5], array_fill(0, count($tps), 11), [12, 10, 10, 14, 9, 11, 16])];
        foreach ($g['sheets'] as $sh) {
            $rows = $head('Daftar nilai ' . $subject . ' kelas ' . $sh['name']);
            $rows[] = ['Bobot: Formatif ' . $r0($set['w_formatif']) . '% · ASTS ' . $r0($set['w_asts']) . '% · ASAS ' . $r0($set['w_asas']) . '% · KKTP ' . $r0($set['kktp'])];
            $rows[] = [];
            $hb = count($rows);
            $rows[] = array_merge($cols, ['Peringkat', 'Status']);
            foreach ($sh['rows'] as $k => $r) {
                $rows[] = $line($r, $k + 1, $sh['name'], $sh['tps'], $r['rank'] ?? null);
            }
            $rows[] = [];
            $s = $sh['summary'];
            foreach (['avg' => 'Rata-rata Kelas', 'max' => 'Nilai Tertinggi', 'min' => 'Nilai Terendah'] as $key => $lbl) {
                $rows[] = array_merge(['', '', $lbl, '', ''], array_map(static fn ($tp) => isset($s['cols']['tp:' . $tp['key']]) ? round($s['cols']['tp:' . $tp['key']][$key], 1) : '', $sh['tps']),
                    array_map(static fn ($c) => isset($s['cols'][$c]) ? round($s['cols'][$c][$key], 1) : '', ['formatif', 'asts', 'asas', 'na']));
            }
            $rows[] = ['', '', 'Jumlah siswa tuntas (≥ KKTP)', $s['tuntas'], $s['pct'] !== null ? round($s['pct'] * 100) . '%' : ''];
            $sheetCols = array_merge([5, 18, 32, 8, 5], array_fill(0, count($sh['tps']), 11), [12, 10, 10, 14, 9, 10, 16]);
            $book[] = ['name' => 'Kelas ' . $sh['name'], 'rows' => $rows, 'bold' => [0, $hb], 'widths' => $sheetCols];
        }
        \App\Libraries\Audit::log('export', 'report', null, null, ['type' => 'grade_sheet', 'grade' => $gradeLabel, 'subject' => $subject]);

        return $this->response->setHeader('Content-Type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet')
            ->setHeader('Content-Disposition', 'attachment; filename="daftar-nilai-' . url_title($subject . ' kelas ' . $gradeLabel . ' ' . ($per['semester']['name'] ?? ''), '-', true) . '.xlsx"')
            ->setBody(\App\Libraries\XlsxWriter::buildBook($book));
    }

    private function csv(array $recap, string $class, string $subject)
    {
        $header = ['No', 'NIS', 'Nama'];
        foreach ($recap['codes'] as $c) {
            $header[] = 'Rata-rata ' . $c;
        }
        array_push($header, 'Nilai Akhir', 'Status', 'Komponen belum lengkap');
        $rows = [];
        foreach ($recap['rows'] as $i => $r) {
            $line = [$i + 1, $r['student']['nis'], $r['student']['full_name']];
            foreach ($recap['codes'] as $c) {
                $v      = $r['calc']['components'][$c]['value'] ?? null;
                $line[] = $v === null ? 'Belum diinput' : fmt_score($v, $recap['rule']);
            }
            $line[] = $r['calc']['value'] === null ? '' : fmt_score($r['calc']['value'], $recap['rule']);
            $line[] = match ($r['calc']['status']) {
                GradeCalculator::STATUS_FINAL => 'Final', GradeCalculator::STATUS_PROVISION => 'Sementara', default => 'Belum ada nilai'
            };
            $line[] = implode(', ', $r['calc']['missing']);
            $rows[] = $line;
        }

        return csv_response('rekap-' . $class . '-' . $subject . '-' . date('Ymd') . '.csv', $header, $rows);
    }
}
