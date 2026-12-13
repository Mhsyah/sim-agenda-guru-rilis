<?php

namespace App\Controllers;

use App\Libraries\Attendance;
use App\Libraries\Audit;
use App\Libraries\Auth;
use App\Libraries\Lookup;
use App\Libraries\Period;
use App\Libraries\RecapService;
use App\Models\AgendaModel;
use App\Models\AssessmentModel;
use App\Models\CalendarEventModel;
use App\Models\ScoreModel;
use CodeIgniter\Exceptions\PageNotFoundException;

/** Laporan siap cetak & ekspor CSV. Semua laporan hanya untuk pengguna terautentikasi. */
class Reports extends BaseController
{
    private const TYPES = [
        'charts'     => ['Grafik & Statistik', 'Grafik ketercapaian siswa & nilai per kelas, ketercapaian per capaian pembelajaran (CP), jumlah siswa & jenis kelamin per kelas, dan PDBK per jenjang. Siap cetak.', 'chart'],
        'attention'  => ['Siswa Perlu Perhatian', 'Siswa yang belum tercapai, sering alpa, atau PDBK beserta rencana tindak lanjut (remedial, pengayaan, konseling). Siap cetak & ekspor Excel.', 'alert'],
        'journal'    => ['Buku Jurnal Agenda Guru', 'Format buku agenda sekolah ber-kop: sampul & kesan kepala sekolah, jadwal mengajar, tabel agenda (a/s/i), tanda tangan.', 'book'],
        'agenda'     => ['Agenda/Jurnal', 'Jurnal mengajar per tanggal, kelas, mapel, dan semester.', 'pen'],
        'activities' => ['Kegiatan di Luar KBM', 'Rapat, upacara, piket, pendampingan, pelatihan, kepanitiaan, dan kegiatan lain per semester.', 'sparkle'],
        'attendance' => ['Rekap Kehadiran', 'Jumlah hadir, sakit, izin, dan alpa per siswa dari daftar hadir agenda.', 'check'],
        'students'   => ['Daftar Siswa', 'Daftar siswa per kelas pada tahun ajaran aktif.', 'users'],
        'scores'     => ['Nilai per Asesmen', 'Daftar nilai satu asesmen, termasuk yang belum diinput.', 'chart'],
        'recap'      => ['Rekap Nilai', 'Rekap Tugas, UH, ATS, AAS dan nilai akhir sesuai bobot.', 'layers'],
        'incomplete' => ['Nilai Belum Lengkap', 'Siswa yang belum memiliki nilai pada asesmen semester ini.', 'alert'],
        'calendar'   => ['Kalender Pendidikan', 'Daftar kegiatan dan hari libur tahun ajaran aktif.', 'calendar'],
    ];

    public function index()
    {
        return $this->render('reports/index', ['title' => 'Laporan', 'types' => self::TYPES]);
    }

    public function show(string $type)
    {
        if (! isset(self::TYPES[$type])) {
            throw PageNotFoundException::forPageNotFound();
        }
        if ($r = $this->requirePeriod()) {
            return $r;
        }
        if ($type === 'recap') {
            return redirect()->to(site_url('recap'));
        }
        if ($type === 'charts') {
            return $this->charts((array) $this->request->getGet());
        }
        if ($type === 'attention') {
            return $this->attention((array) $this->request->getGet());
        }

        $f    = $this->request->getGet();
        // Isi cache pilihan lebih dulu: query lain di tengah query ber-alias merusak awalan tabel CI.
        Lookup::teachingSubjectIds();
        Lookup::subjects(false);
        Lookup::teachingSubjects();
        $data = $this->{'report' . ucfirst($type)}($f);
        $data += ['type' => $type, 'meta' => self::TYPES[$type], 'title' => 'Laporan ' . self::TYPES[$type][0], 'f' => $f,
            'classes' => Lookup::teachingClasses(), 'subjects' => Lookup::teachingSubjects(), 'semesters' => Lookup::semesters()];

        if (($f['format'] ?? '') === 'csv') {
            Audit::log('export', 'report', null, null, ['type' => $type, 'rows' => count($data['csv'][1])]);

            return csv_response($type . '-' . date('Ymd') . '.csv', $data['csv'][0], $data['csv'][1]);
        }

        return $this->render('reports/show', $data);
    }

    /** Grafik & statistik: guru = kelas & mapel yang diajar (asesmen miliknya); admin = semua. */
    private function charts(array $f)
    {
        $teacher  = Auth::isTeacher();
        $classes  = $teacher ? Lookup::teachingClasses() : Lookup::classes();
        $subjects = $teacher ? Lookup::teachingSubjects() : Lookup::subjects(false);
        $semId    = (int) ($f['semester_id'] ?? 0) ?: (int) Period::semesterId();
        $subId    = isset($subjects[(int) ($f['subject_id'] ?? 0)]) ? (int) $f['subject_id'] : 0;
        $classId  = isset($classes[(int) ($f['class_group_id'] ?? 0)]) ? (int) $f['class_group_id'] : 0;
        $classIds = $classId ? [$classId] : array_map('intval', array_keys($classes));
        $subIds   = $subId ? [$subId] : array_map('intval', array_keys($subjects));

        $pairs   = \App\Libraries\AchievementStats::pairs(['year' => (int) Period::yearId(), 'semester' => $semId ?: null, 'user' => $teacher ? (int) Auth::id() : null,
            'classes' => $classIds, 'subjects' => $subIds]);
        $all     = \App\Libraries\AchievementStats::group($pairs, static fn () => 'all')['all'] ?? null;
        $byClass = \App\Libraries\AchievementStats::byClass($pairs);
        $byCp    = \App\Libraries\AchievementStats::byOutcome($pairs);
        $cpLabel = \App\Libraries\AchievementStats::outcomeLabels(array_keys($byCp));
        // Nama siswa yang belum tercapai per CP
        $ids   = array_values(array_unique(array_merge(...array_map(static fn ($g) => $g['notStudents'], array_values($byCp) ?: [['notStudents' => []]]))));
        $names = [];
        if ($ids) {
            foreach (db_connect()->table('students s')->select('s.id, s.full_name, cg.name AS class_name')
                ->join('student_enrollments e', 'e.student_id = s.id AND e.academic_year_id = ' . (int) Period::yearId(), 'left')
                ->join('class_groups cg', 'cg.id = e.class_group_id', 'left')->whereIn('s.id', $ids)->get()->getResultArray() as $r) {
                $names[(int) $r['id']] = $r['full_name'] . ($r['class_name'] ? ' (' . $r['class_name'] . ')' : '');
            }
        }
        if (($f['format'] ?? '') === 'xlsx') {
            return $this->chartsXlsx($classes, $byClass, $byCp, $cpLabel, $names, $semId);
        }
        Audit::log('view', 'report', null, null, ['type' => 'charts']);

        return $this->render('reports/charts', [
            'title' => 'Laporan Grafik & Statistik', 'f' => $f, 'classes' => $classes, 'subjects' => $subjects, 'semesters' => Lookup::semesters(),
            'semId' => $semId, 'subId' => $subId, 'classId' => $classId, 'all' => $all, 'byClass' => $byClass, 'byCp' => $byCp, 'cpLabel' => $cpLabel, 'names' => $names,
            'stats' => \App\Libraries\AchievementStats::students((int) Period::yearId(), $teacher || $classId ? $classIds : null),
        ]);
    }

    /** Ekspor Excel: ketercapaian per kelas, per CP (dengan siswa belum tercapai), sebaran tingkat KKTP. */
    private function chartsXlsx(array $classes, array $byClass, array $byCp, array $cpLabel, array $names, int $semId)
    {
        $rows = [['REKAP KETERCAPAIAN SISWA'], ['Tahun pelajaran', Period::get()['year']['name'] ?? '', 'Semester', Lookup::semesters()[$semId] ?? ''], [],
            ['A. KETERCAPAIAN PER KELAS'], ['Kelas', 'Siswa dinilai', 'Tercapai', 'Belum tercapai', '% tercapai', 'Rata-rata nilai']];
        foreach ($byClass as $cid => $g) {
            $rows[] = [$classes[$cid] ?? ('#' . $cid), $g['total'], $g['ok'], $g['not'], $g['total'] ? round($g['ok'] / $g['total'] * 100) : 0, $g['avg']];
        }
        $rows[] = [];
        $rows[] = ['B. KETERCAPAIAN PER CAPAIAN PEMBELAJARAN'];
        $rows[] = ['CP / TP', 'Siswa dinilai', 'Tercapai', 'Belum tercapai', '% tercapai', 'Siswa belum tercapai'];
        foreach ($byCp as $k => $g) {
            $rows[] = [$cpLabel[$k] ?? (string) $k, $g['total'], $g['ok'], $g['not'], $g['total'] ? round($g['ok'] / $g['total'] * 100) : 0,
                implode(', ', array_map(static fn ($id) => $names[$id] ?? ('#' . $id), $g['notStudents']))];
        }
        Audit::log('export', 'report', null, null, ['type' => 'charts', 'format' => 'xlsx']);

        return $this->xlsx('rekap-ketercapaian-' . date('Ymd') . '.xlsx', $rows, 'Ketercapaian', [32, 14, 11, 15, 12, 60]);
    }

    /** Siswa perlu perhatian + rencana tindak lanjut (guru: kelas & mapel yang diajar; admin: semua). */
    private function attention(array $f)
    {
        $teacher  = Auth::isTeacher();
        $classes  = $teacher ? Lookup::teachingClasses() : Lookup::classes();
        $subjects = $teacher ? Lookup::teachingSubjects() : Lookup::subjects(false);
        $semId    = (int) ($f['semester_id'] ?? 0) ?: (int) Period::semesterId();
        $classId  = isset($classes[(int) ($f['class_group_id'] ?? 0)]) ? (int) $f['class_group_id'] : 0;
        $subId    = isset($subjects[(int) ($f['subject_id'] ?? 0)]) ? (int) $f['subject_id'] : 0;
        $rows     = \App\Libraries\StudentAttention::build(['year' => (int) Period::yearId(), 'semester' => $semId, 'user' => $teacher ? (int) Auth::id() : null,
            'classes' => $classId ? [$classId] : array_map('intval', array_keys($classes)),
            'subjects' => $subId ? [$subId] : ($teacher ? array_map('intval', array_keys($subjects)) : null)]);
        $only = (string) ($f['reason'] ?? '');
        if (in_array($only, ['nilai', 'hadir', 'pdbk'], true)) {
            $rows = array_values(array_filter($rows, static fn ($r) => in_array($only, array_column($r['reasons'], 0), true)));
        }
        if (($f['format'] ?? '') === 'xlsx') {
            $x = [['SISWA PERLU PERHATIAN'], ['Tahun pelajaran', Period::get()['year']['name'] ?? '', 'Semester', Lookup::semesters()[$semId] ?? ''], [],
                ['No', 'NIS', 'Nama siswa', 'Kelas', 'Alasan', 'Rencana tindak lanjut']];
            foreach ($rows as $i => $r) {
                $x[] = [$i + 1, (string) $r['student']['nis'], $r['student']['full_name'], $r['class'], implode('; ', array_column($r['reasons'], 1)),
                    implode('; ', array_map(static fn ($fu) => (\App\Libraries\StudentAttention::KINDS[$fu['kind']] ?? $fu['kind']) . ($fu['followup_date'] ? ' ' . fmt_date($fu['followup_date']) : '')
                        . ($fu['status'] === 'selesai' ? ' (selesai)' : '') . ($fu['note'] ? ': ' . $fu['note'] : ''), $r['followups']))];
            }
            Audit::log('export', 'report', null, null, ['type' => 'attention', 'format' => 'xlsx']);

            return $this->xlsx('siswa-perlu-perhatian-' . date('Ymd') . '.xlsx', $x, 'Perlu perhatian', [6, 12, 32, 10, 46, 60]);
        }

        return $this->render('reports/attention', ['title' => 'Siswa Perlu Perhatian', 'f' => $f, 'rows' => $rows, 'classes' => $classes, 'subjects' => $subjects,
            'semesters' => Lookup::semesters(), 'semId' => $semId, 'classId' => $classId, 'subId' => $subId, 'reason' => $only]);
    }

    private function xlsx(string $name, array $rows, string $sheet, array $widths)
    {
        $bold = array_keys(array_filter($rows, static fn ($r) => isset($r[0]) && is_string($r[0]) && (preg_match('/^[A-Z]\. |^[A-Z ]{6,}$/', $r[0]) || in_array($r[0], ['No', 'Kelas', 'CP / TP'], true))));

        return $this->response->setHeader('Content-Type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet')
            ->setHeader('Content-Disposition', 'attachment; filename="' . $name . '"')
            ->setBody(\App\Libraries\XlsxWriter::build($rows, $sheet, $bold, $widths));
    }

    private function reportAgenda(array $f): array
    {
        $m = (new AgendaModel())
            ->select('teaching_agendas.*, cg.name AS class_name, s.name AS subject_name, lo.code AS tp_code, sm.name AS semester_name')
            ->join('class_groups cg', 'cg.id = teaching_agendas.class_group_id')
            ->join('subjects s', 's.id = teaching_agendas.subject_id')
            ->join('semesters sm', 'sm.id = teaching_agendas.semester_id')
            ->join('learning_objectives lo', 'lo.id = teaching_agendas.learning_objective_id', 'left')
            ->where('sm.academic_year_id', Period::yearId())
            ->where('teaching_agendas.user_id', Auth::id());
        if (($taught = Lookup::teachingSubjectIds()) !== null) {
            $m->whereIn('teaching_agendas.subject_id', $taught ?: [0]); // hanya mapel yang diajarkan
        }
        foreach (['class_group_id', 'subject_id', 'semester_id'] as $k) {
            if (! empty($f[$k])) {
                $m->where('teaching_agendas.' . $k, (int) $f[$k]);
            }
        }
        if (! empty($f['from'])) {
            $m->where('agenda_date >=', $f['from']);
        }
        if (! empty($f['to'])) {
            $m->where('agenda_date <=', $f['to']);
        }
        $rows   = $m->orderBy('agenda_date', 'ASC')->orderBy('teaching_agendas.id', 'ASC')->findAll();
        $absent = Attendance::absentees(array_map('intval', array_column($rows, 'id')));
        $absTxt = static fn ($r) => implode(', ', array_map(static fn ($n) => $n[0] . ' (' . $n[1] . ')', $absent[(int) $r['id']] ?? [])) ?: '—';

        return [
            'filters' => ['class_group_id', 'subject_id', 'semester_id', 'from', 'to'],
            'head'    => ['Tanggal', 'Kelas', 'Mapel', 'TP', 'Topik', 'Kegiatan', 'Refleksi', 'Tindak lanjut', 'Tidak hadir'],
            'body'    => array_map(static fn ($r) => [fmt_date($r['agenda_date'], false, true), $r['class_name'], $r['subject_name'], $r['tp_code'] ?? '—', $r['topic'], $r['activities'], $r['reflection'], $r['follow_up'], $absTxt($r)], $rows),
            'csv'     => [['Tanggal', 'Semester', 'Kelas', 'Mapel', 'TP', 'Topik', 'Kegiatan', 'Refleksi', 'Tindak lanjut', 'Status', 'Tidak hadir'],
                array_map(static fn ($r) => [$r['agenda_date'], $r['semester_name'], $r['class_name'], $r['subject_name'], $r['tp_code'], $r['topic'], $r['activities'], $r['reflection'], $r['follow_up'], $r['status'], $absTxt($r)], $rows)],
        ];
    }

    private function reportAttendance(array $f): array
    {
        $db      = db_connect();
        $classes = Lookup::teachingClasses();
        $classId = (int) ($f['class_group_id'] ?? 0) ?: (int) array_key_first($classes);
        $at = $db->prefixTable('attendances');
        $ag = $db->prefixTable('teaching_agendas');
        $st = $db->prefixTable('students');

        $where = ['a.deleted_at IS NULL', "a.status <> 'batal'", 'a.class_group_id = ?', 'a.user_id = ?'];
        if (($taught = Lookup::teachingSubjectIds()) !== null) {
            $where[] = 'a.subject_id IN (' . implode(',', array_map('intval', $taught ?: [0])) . ')'; // angka saja, aman
        }
        $bind  = [$classId, Auth::id()];
        if (! empty($f['subject_id'])) {
            $where[] = 'a.subject_id = ?';
            $bind[]  = (int) $f['subject_id'];
        }
        $sem = $f['semester_id'] ?? (string) Period::semesterId();
        if ($sem !== '') {
            $where[] = 'a.semester_id = ?';
            $bind[]  = (int) $sem;
        }
        foreach (['from' => '>=', 'to' => '<='] as $k => $op) {
            if (! empty($f[$k]) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $f[$k])) {
                $where[] = "a.agenda_date {$op} ?";
                $bind[]  = $f[$k];
            }
        }
        // Agregasi bersyarat (CASE) portabel untuk MariaDB/MySQL dan PostgreSQL.
        $sql = "SELECT s.id, s.nis, s.full_name,
                    SUM(CASE WHEN x.status = 'H' THEN 1 ELSE 0 END) AS h,
                    SUM(CASE WHEN x.status = 'S' THEN 1 ELSE 0 END) AS s,
                    SUM(CASE WHEN x.status = 'I' THEN 1 ELSE 0 END) AS i,
                    SUM(CASE WHEN x.status = 'A' THEN 1 ELSE 0 END) AS a,
                    COUNT(*) AS total
                FROM {$at} x
                JOIN {$ag} a ON a.id = x.teaching_agenda_id
                JOIN {$st} s ON s.id = x.student_id
                WHERE " . implode(' AND ', $where) . '
                GROUP BY s.id, s.nis, s.full_name
                ORDER BY s.full_name';
        $rows = $db->query($sql, $bind)->getResultArray();

        $body = [];
        foreach ($rows as $n => $r) {
            $pct    = (int) $r['total'] > 0 ? (int) $r['h'] / (int) $r['total'] * 100 : 0;
            $body[] = [$n + 1, $r['nis'], $r['full_name'], (int) $r['h'], (int) $r['s'], (int) $r['i'], (int) $r['a'], (int) $r['total'], fmt_num($pct, 1) . '%'];
        }
        $head = ['No', 'NIS', 'Nama', 'Hadir', 'Sakit', 'Izin', 'Alpa', 'Pertemuan', '% Hadir'];

        return [
            'filters'      => ['class_group_id', 'subject_id', 'semester_id', 'from', 'to'],
            'subtitle'     => 'Kelas ' . ($classes[$classId] ?? '—') . ' · dihitung dari daftar hadir agenda yang terlaksana.',
            'requireClass' => true,
            'head'         => $head,
            'body'         => $body,
            'empty'        => 'Belum ada daftar hadir untuk filter ini. Isi daftar hadir saat menulis agenda.',
            'csv'          => [$head, $body],
        ];
    }

    private function reportStudents(array $f): array
    {
        $db = db_connect();
        $b  = $db->table('student_enrollments en')
            ->select('s.nis, s.nisn, s.full_name, s.gender, s.status, s.is_pdbk, s.pdbk_type, s.pdbk_note, cg.name AS class_name')
            ->join('students s', 's.id = en.student_id')
            ->join('class_groups cg', 'cg.id = en.class_group_id')
            ->where('en.academic_year_id', Period::yearId())
            ->where('s.deleted_at', null);
        if (! empty($f['class_group_id'])) {
            $b->where('en.class_group_id', (int) $f['class_group_id']);
        }
        $rows = $b->orderBy('cg.name', 'ASC')->orderBy('s.full_name', 'ASC')->get()->getResultArray();
        $body = [];
        $csv  = [];
        foreach ($rows as $i => $r) {
            $status = student_statuses()[$r['status']] ?? $r['status'];
            // Nama + penanda PDBK berwarna (tidak ikut tercetak)
            $body[] = [$i + 1, $r['nis'], $r['nisn'], ['text' => $r['full_name'], 'html' => esc($r['full_name']) . pdbk_badge($r)], $r['gender'], $r['class_name'], $status];
            $csv[]  = [$i + 1, $r['nis'], $r['nisn'], $r['full_name'], $r['gender'], $r['class_name'], $status, (int) $r['is_pdbk'] ? 'Ya' : ''];
        }
        $l = count(array_filter($rows, static fn ($r) => strtoupper((string) $r['gender']) === 'L'));
        $p = count($rows) - $l;
        $cls = ! empty($f['class_group_id']) ? (Lookup::classes()[(int) $f['class_group_id']] ?? '') : 'Semua kelas';

        return [
            'filters'    => ['class_group_id'],
            'head'       => ['No', 'NIS', 'NISN', 'Nama', 'L/P', 'Kelas', 'Status'],
            'body'       => $body,
            'pdbkLegend' => (bool) array_filter($rows, static fn ($r) => (int) $r['is_pdbk']),
            'printMeta'  => [['Kelas', $cls], ['Tahun pelajaran', Period::get()['year']['name'] ?? ''], ['Jumlah siswa', count($rows) . ' (L ' . $l . ', P ' . $p . ')'], ['Semester', Period::get()['semester']['name'] ?? '']],
            'printNotes' => ['Daftar siswa aktif pada tahun pelajaran berjalan, diurutkan per kelas dan nama.', 'L = laki-laki, P = perempuan.'],
            'sign'       => true,
            'csv'        => [['No', 'NIS', 'NISN', 'Nama', 'L/P', 'Kelas', 'Status', 'PDBK'], $csv],
        ];
    }

    private function reportScores(array $f): array
    {
        $list = (new AssessmentModel())
            ->select('assessments.id, assessments.title, assessments.assessment_date, t.code, cg.name AS class_name, s.name AS subject_name')
            ->join('assessment_types t', 't.id = assessments.assessment_type_id')
            ->join('class_groups cg', 'cg.id = assessments.class_group_id')
            ->join('subjects s', 's.id = assessments.subject_id')
            ->where('assessments.semester_id', (int) ($f['semester_id'] ?? Period::semesterId()))
            ->where('assessments.user_id', Auth::id())
            ->whereIn('assessments.subject_id', Lookup::teachingSubjectIds() ?? array_map('intval', array_keys(Lookup::subjects(false))) ?: [0])
            ->orderBy('assessment_date', 'DESC')->findAll();
        $opts = [];
        foreach ($list as $a) {
            $opts[$a['id']] = $a['code'] . ' · ' . $a['title'] . ' · ' . $a['class_name'] . ' · ' . $a['subject_name'];
        }
        $aid  = (int) ($f['assessment_id'] ?? array_key_first($opts));
        $aid  = isset($opts[$aid]) ? $aid : (int) array_key_first($opts); // asesmen di luar mapel yang diajarkan tidak bisa dibuka
        $body = [];
        $csv  = [];
        $a    = $aid ? (new AssessmentModel())->where('user_id', Auth::id())->find($aid) : null;
        $vals = [];
        $pdbk = false;
        $rem  = false;
        if ($a) {
            $scores = array_column((new ScoreModel())->where('assessment_id', $aid)->findAll(), null, 'student_id');
            $rem    = (bool) array_filter($scores, static fn ($s) => ($s['remedial'] ?? null) !== null);
            $kktp   = $rem ? \App\Libraries\GradeSheet::settings((int) $a['user_id'], (int) $a['subject_id'], (int) $a['academic_year_id'], (int) $a['semester_id'], (int) $a['class_group_id'])['kktp'] : 0.0;
            $cap    = $kktp / 100 * (float) $a['max_score'];
            foreach (RecapService::enrolledStudents((int) $a['class_group_id']) as $i => $st) {
                $sc   = $scores[$st['id']] ?? null;
                $val  = $sc ? ((int) ($sc['is_missing'] ?? 0) ? 'Tidak kumpul' . (($a['missing_policy'] ?? 'nol') === 'nol' ? ' (0)' : '') : fmt_num($sc['score'])) : 'Belum diinput';
                if ($sc && ! (int) ($sc['is_missing'] ?? 0)) {
                    $vals[] = (float) $sc['score'];
                }
                $pdbk   = $pdbk || ! empty($st['is_pdbk']);
                // Ada siswa remedial → tampilkan nilai murni, remedial, dan nilai yang dipakai
                $extra  = ! $rem ? [] : [isset($sc['remedial']) ? fmt_num($sc['remedial']) : '',
                    $sc && (isset($sc['remedial']) || ! (int) ($sc['is_missing'] ?? 0)) ? fmt_num(\App\Libraries\Remedial::used((float) $sc['score'], isset($sc['remedial']) ? (float) $sc['remedial'] : null, $cap)) : ''];
                $body[] = array_merge([$i + 1, $st['nis'], ['text' => $st['full_name'], 'html' => esc($st['full_name']) . pdbk_badge($st)], $val], $extra, [$sc['notes'] ?? '']);
                $csv[]  = array_merge([$i + 1, $st['nis'], $st['full_name'], $val], $extra, [$sc['notes'] ?? '']);
            }
        }
        $info = $a ? db_connect()->table('assessments a')->select('t.code, t.name AS type_name, cg.name AS class_name, s.name AS subject_name')
            ->join('assessment_types t', 't.id = a.assessment_type_id')->join('class_groups cg', 'cg.id = a.class_group_id')->join('subjects s', 's.id = a.subject_id')
            ->where('a.id', $aid)->get()->getRowArray() : null;
        $tpCodes = $a ? array_filter(array_column(db_connect()->table('assessment_objectives ao')->select('lo.code')->join('learning_objectives lo', 'lo.id = ao.learning_objective_id')
            ->where('ao.assessment_id', $aid)->get()->getResultArray(), 'code')) : [];

        return [
            'filters'      => ['semester_id', 'assessment_id'],
            'assessmentOptions' => $opts,
            'empty'        => ! $opts ? 'Belum ada asesmen untuk mapel yang Anda ajarkan pada semester ini.'
                : ($a && ! $body ? 'Kelas asesmen ini belum memiliki siswa aktif. Tempatkan siswa melalui Data Siswa (admin).' : null),
            'subtitle'     => $a ? ($opts[$aid] ?? '') . ' · Maks. ' . fmt_num($a['max_score']) : 'Belum ada asesmen pada semester ini.',
            'head'         => $head = $rem ? ['No', 'NIS', 'Nama', 'Nilai Murni', 'Remedial', 'Nilai Dipakai', 'Catatan'] : ['No', 'NIS', 'Nama', 'Nilai', 'Catatan'],
            'body'         => $body,
            'pdbkLegend'   => $pdbk,
            'printTitle'   => 'Daftar Nilai Asesmen',
            'printMeta'    => $a && $info ? [['Asesmen', $info['code'] . ' · ' . $a['title']], ['Kelas', $info['class_name']], ['Tanggal', fmt_date($a['assessment_date'], true)], ['Mata pelajaran', $info['subject_name']],
                ['Nilai maksimum', fmt_num($a['max_score'])], ['TP diukur', $tpCodes ? implode(', ', $tpCodes) : '—']] : [],
            'printNotes'   => $a ? [
                'Jumlah siswa dinilai: ' . count($vals) . ' dari ' . count($body) . ($vals ? ' · rata-rata ' . fmt_num(array_sum($vals) / count($vals), 1) . ' · tertinggi ' . fmt_num(max($vals)) . ' · terendah ' . fmt_num(min($vals)) : '') . '.',
                'Siswa tidak mengumpulkan: ' . strtolower(Assessments::MISSING_POLICIES[$a['missing_policy'] ?? 'nol'] ?? '') . '. “Belum diinput” berarti nilai belum diisi (bukan nol).',
                'Nilai dalam skala 0–' . fmt_num($a['max_score']) . '; pada rekap dinormalisasi ke skala 0–100.',
                ...($rem ? ['Remedial: siswa di bawah KKTP (' . fmt_num($kktp) . ') memakai nilai remedial, paling tinggi sebesar KKTP. Statistik di atas memakai nilai murni.'] : []),
            ] : [],
            'sign'         => (bool) $a,
            'csv'          => [$head, $csv],
        ];
    }

    private function reportIncomplete(array $f): array
    {
        $m = (new AssessmentModel())
            ->select('assessments.*, t.code, cg.name AS class_name, s.name AS subject_name')
            ->join('assessment_types t', 't.id = assessments.assessment_type_id')
            ->join('class_groups cg', 'cg.id = assessments.class_group_id')
            ->join('subjects s', 's.id = assessments.subject_id')
            ->where('assessments.semester_id', (int) ($f['semester_id'] ?? Period::semesterId()))
            ->where('assessments.user_id', Auth::id());
        if (($taught = Lookup::teachingSubjectIds()) !== null) {
            $m->whereIn('assessments.subject_id', $taught ?: [0]);
        }
        foreach (['class_group_id', 'subject_id'] as $k) {
            if (! empty($f[$k])) {
                $m->where('assessments.' . $k, (int) $f[$k]);
            }
        }
        $body   = [];
        $list   = $m->orderBy('assessment_date', 'ASC')->findAll();
        $scored = [];
        if ($list) {
            foreach ((new ScoreModel())->select('assessment_id, student_id')->whereIn('assessment_id', array_column($list, 'id'))->findAll() as $s) {
                $scored[$s['assessment_id']][$s['student_id']] = true;
            }
        }
        $rosters = [];
        foreach ($list as $a) {
            $graded = $scored[$a['id']] ?? [];
            $rosters[$a['class_group_id']] ??= RecapService::enrolledStudents((int) $a['class_group_id']);
            foreach ($rosters[$a['class_group_id']] as $st) {
                if (! isset($graded[$st['id']])) {
                    $body[] = [fmt_date($a['assessment_date']), $a['code'] . ' · ' . $a['title'], $a['class_name'], $a['subject_name'], $st['nis'], $st['full_name']];
                }
            }
        }

        return [
            'filters' => ['semester_id', 'class_group_id', 'subject_id'],
            'head'    => ['Tanggal', 'Asesmen', 'Kelas', 'Mapel', 'NIS', 'Nama siswa'],
            'body'    => $body,
            'empty'   => 'Semua nilai sudah lengkap.',
            'csv'     => [['Tanggal', 'Asesmen', 'Kelas', 'Mapel', 'NIS', 'Nama siswa'], $body],
        ];
    }

    private function reportActivities(array $f): array
    {
        $m = (new \App\Models\TeacherActivityModel())->where('user_id', Auth::id())->where('academic_year_id', Period::yearId());
        $sem = (int) ($f['semester_id'] ?? 0) ?: (int) Period::semesterId();
        if ($sem) {
            $m->where('semester_id', $sem);
        }
        if (! empty($f['activity_type'])) {
            $m->where('activity_type', (string) $f['activity_type']);
        }
        if (! empty($f['from'])) {
            $m->where('activity_date >=', $f['from']);
        }
        if (! empty($f['to'])) {
            $m->where('activity_date <=', $f['to']);
        }
        $rows  = $m->orderBy('activity_date', 'ASC')->orderBy('start_time', 'ASC')->findAll();
        $types = Activities::types();

        return [
            'filters' => ['semester_id', 'activity_type', 'from', 'to'],
            'head'    => ['Tanggal', 'Waktu', 'Jenis', 'Kegiatan', 'Tempat', 'Uraian / hasil'],
            'body'    => array_map(static fn ($r) => [fmt_date($r['activity_date'], false, true), Activities::timeRange($r) ?: '—', Activities::shortType($r['activity_type']), $r['title'], $r['location'] ?: '—', $r['description'] ?: '—'], $rows),
            'csv'     => [['Tanggal', 'Mulai', 'Selesai', 'Jenis', 'Kegiatan', 'Tempat', 'Uraian', 'Lampiran'],
                array_map(static fn ($r) => [$r['activity_date'], $r['start_time'], $r['end_time'], $types[$r['activity_type']] ?? $r['activity_type'], $r['title'], $r['location'], $r['description'], $r['material_name']], $rows)],
        ];
    }

    private function reportCalendar(array $f): array
    {
        $m = (new CalendarEventModel())->where('academic_year_id', Period::yearId());
        if (! empty($f['event_type'])) {
            $m->where('event_type', $f['event_type']);
        }
        $rows = $m->orderBy('start_date', 'ASC')->findAll();
        $body = array_map(static fn ($r) => [fmt_date($r['start_date']), fmt_date($r['end_date']), $r['title'], event_types()[$r['event_type']] ?? $r['event_type'], $r['notes']], $rows);

        return [
            'filters' => ['event_type'],
            'head'    => ['Mulai', 'Selesai', 'Kegiatan', 'Jenis', 'Catatan'],
            'body'    => $body,
            'csv'     => [['Mulai', 'Selesai', 'Kegiatan', 'Jenis', 'Catatan'], array_map(static fn ($r) => [$r['start_date'], $r['end_date'], $r['title'], $r['event_type'], $r['notes']], $rows)],
        ];
    }
}
