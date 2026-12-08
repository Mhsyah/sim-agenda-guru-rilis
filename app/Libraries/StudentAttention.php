<?php

namespace App\Libraries;

/**
 * Siswa yang perlu perhatian dalam pembelajaran (per semester):
 * - Belum tercapai: rata-rata nilai di tingkat "Perlu bimbingan", atau belum tercapai di 2 TP atau lebih;
 * - Kehadiran: alpa 3 kali atau lebih (daftar hadir agenda);
 * - PDBK: selalu dicantumkan agar mendapat pendampingan/penyesuaian.
 * Disertai rencana tindak lanjut (remedial, pengayaan, konseling, …).
 */
final class StudentAttention
{
    public const MIN_ALPA     = 3;
    public const MIN_TP_FAIL  = 2;
    public const KINDS = [
        'remedial'     => 'Remedial',
        'pengayaan'    => 'Pengayaan',
        'pendampingan' => 'Pendampingan belajar',
        'konseling'    => 'Konseling (BK)',
        'orangtua'     => 'Komunikasi orang tua',
        'penyesuaian'  => 'Penyesuaian asesmen (PDBK)',
        'lainnya'      => 'Lainnya',
    ];

    /**
     * @param array{year: int, semester: int, user?: ?int, classes: list<int>, subjects?: ?list<int>} $scope
     * @return list<array{student: array, class: string, reasons: list<array{0: string, 1: string, 2: string}>, followups: list<array>}>
     */
    public static function build(array $scope): array
    {
        $db       = db_connect();
        $classes  = $scope['classes'] ?: [0];
        $students = [];
        foreach ($db->table('student_enrollments e')->select('s.id, s.nis, s.full_name, s.gender, s.is_pdbk, s.pdbk_type, s.pdbk_note, cg.name AS class_name')
            ->join('students s', 's.id = e.student_id')->join('class_groups cg', 'cg.id = e.class_group_id')
            ->where('e.academic_year_id', $scope['year'])->where('e.status', 'aktif')->where('s.deleted_at', null)->whereIn('e.class_group_id', $classes)
            ->orderBy('cg.name')->orderBy('s.full_name')->get()->getResultArray() as $s) {
            $students[(int) $s['id']] = $s;
        }
        if (! $students) {
            return [];
        }

        // 1) Ketercapaian: rata-rata keseluruhan & per TP
        $pairs   = AchievementStats::pairs(['year' => $scope['year'], 'semester' => $scope['semester'], 'user' => $scope['user'] ?? null,
            'classes' => $classes, 'subjects' => $scope['subjects'] ?? null]);
        $overall = AchievementStats::group($pairs, static fn ($p) => 'all')['all']['notStudents'] ?? [];
        $avg     = [];
        foreach ($pairs as $p) {
            $avg[$p['sid']][] = $p['score'];
        }
        $tpFail = [];
        foreach (AchievementStats::group($pairs, static fn ($p) => $p['tps']) as $tp => $g) {
            foreach ($g['notStudents'] as $sid) {
                $tpFail[$sid][] = $tp;
            }
        }

        // 2) Kehadiran: alpa dalam semester (guru: agenda miliknya)
        $q = $db->table('attendances at')->select('at.student_id, COUNT(*) AS n')
            ->join('teaching_agendas ag', 'ag.id = at.teaching_agenda_id')
            ->where('ag.semester_id', $scope['semester'])->where('ag.deleted_at', null)->where('at.status', 'A')
            ->whereIn('ag.class_group_id', $classes)->whereIn('at.student_id', array_keys($students));
        if (! empty($scope['user'])) {
            $q->where('ag.user_id', (int) $scope['user']);
        }
        $alpa = array_column($q->groupBy('at.student_id')->get()->getResultArray(), 'n', 'student_id');

        // 3) Rencana tindak lanjut tahun ini
        $fu = [];
        $hasFu = SchemaRepair::has('student_followups', $db);
        foreach (! $hasFu ? [] : $db->table('student_followups f')->select('f.*, u.name AS teacher_name, sb.name AS subject_name')
            ->join('users u', 'u.id = f.user_id', 'left')->join('subjects sb', 'sb.id = f.subject_id', 'left')
            ->where('f.academic_year_id', $scope['year'])->whereIn('f.student_id', array_keys($students))
            ->orderBy('f.followup_date', 'DESC')->orderBy('f.id', 'DESC')->get()->getResultArray() as $f) {
            $fu[(int) $f['student_id']][] = $f;
        }

        $out = [];
        foreach ($students as $sid => $s) {
            $reasons = [];
            if (in_array($sid, $overall, true)) {
                $reasons[] = ['nilai', 'Belum tercapai · rata-rata ' . fmt_num(array_sum($avg[$sid]) / count($avg[$sid]), 1), 'danger'];
            } elseif (count($tpFail[$sid] ?? []) >= self::MIN_TP_FAIL) {
                $reasons[] = ['nilai', 'Belum tercapai di ' . count($tpFail[$sid]) . ' TP', 'danger'];
            }
            if ((int) ($alpa[$sid] ?? 0) >= self::MIN_ALPA) {
                $reasons[] = ['hadir', 'Alpa ' . (int) $alpa[$sid] . ' kali', 'warning'];
            }
            if ((int) $s['is_pdbk']) {
                $t = pdbk_types()[strtolower((string) $s['pdbk_type'])] ?? null;
                $reasons[] = ['pdbk', 'PDBK' . ($t ? ' ' . $t[1] . ' · ' . $t[0] : ''), 'info'];
            }
            if ($reasons) {
                $out[] = ['student' => $s, 'class' => $s['class_name'], 'reasons' => $reasons, 'followups' => $fu[$sid] ?? []];
            }
        }

        return $out;
    }
}
