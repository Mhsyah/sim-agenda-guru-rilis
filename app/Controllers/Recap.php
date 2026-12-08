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
        $view = in_array($this->request->getGet('view'), ['kktp', 'grafik', 'rapor'], true) ? (string) $this->request->getGet('view') : 'nilai';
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
        ]);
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
