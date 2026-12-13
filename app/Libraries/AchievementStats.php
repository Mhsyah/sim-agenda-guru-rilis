<?php

namespace App\Libraries;

/**
 * Statistik ketercapaian untuk grafik (Rekap Nilai & Laporan Grafik).
 *
 * Nilai tiap asesmen dinormalisasi 0–100. Batas "tercapai" mengikuti interval KKTP TP yang diukur asesmen:
 * di atas tingkat "Perlu bimbingan" (bawaan > 40). Siswa dinilai per kelompok (bulan, semester, kelas, CP)
 * dari rata-rata nilainya dibanding rata-rata batas asesmen dalam kelompok itu.
 * "Tidak kumpul" mengikuti aturan asesmen (dihitung 0 atau diabaikan).
 */
final class AchievementStats
{
    /**
     * Pasangan nilai (siswa × asesmen) dalam cakupan.
     *
     * @param array{year: int, semester?: ?int, user?: ?int, classes?: ?list<int>, subjects?: ?list<int>} $scope
     * @return list<array{aid: int, sid: int, class: int, subject: int, date: string, semester: int, score: float, limit: float, gender: string, tps: list<int>}>
     */
    public static function pairs(array $scope): array
    {
        $db = db_connect();
        $q  = $db->table('assessments a')->select('a.id, a.user_id, a.class_group_id, a.subject_id, a.assessment_date, a.semester_id, a.max_score, a.missing_policy, t.code, lo.kktp_intervals')
            ->join('learning_objectives lo', 'lo.id = a.learning_objective_id', 'left')
            ->join('assessment_types t', 't.id = a.assessment_type_id')->where('t.code !=', 'DIAG') // diagnostik tidak dihitung
            ->where('a.academic_year_id', $scope['year'])->where('a.deleted_at', null);
        if (! empty($scope['semester'])) {
            $q->where('a.semester_id', (int) $scope['semester']);
        }
        if (! empty($scope['user'])) {
            $q->where('a.user_id', (int) $scope['user']);
        }
        if (isset($scope['classes'])) {
            $q->whereIn('a.class_group_id', $scope['classes'] ?: [0]);
        }
        if (isset($scope['subjects'])) {
            $q->whereIn('a.subject_id', $scope['subjects'] ?: [0]);
        }
        $as = array_column($q->get()->getResultArray(), null, 'id');
        if (! $as) {
            return [];
        }
        $tps = [];
        foreach ($db->table('assessment_objectives')->select('assessment_id, learning_objective_id')->whereIn('assessment_id', array_keys($as))->get()->getResultArray() as $r) {
            $tps[(int) $r['assessment_id']][] = (int) $r['learning_objective_id'];
        }
        $out    = [];
        $kktpOf = GradeSheet::kktpResolver((int) $scope['year']);
        foreach ($db->table('assessment_scores sc')->select('sc.assessment_id, sc.student_id, sc.score, sc.is_missing, st.gender')->select(Remedial::column('sc'), Remedial::ready())
            ->join('students st', 'st.id = sc.student_id')->where('st.deleted_at', null)
            ->whereIn('sc.assessment_id', array_keys($as))->get()->getResultArray() as $s) {
            $a = $as[$s['assessment_id']];
            $n = Remedial::normalize($s, $a, $kktpOf($a));
            if ($n === null) {
                continue;
            }
            $score = $n['used'];
            $out[] = [
                'aid' => (int) $a['id'], 'sid' => (int) $s['student_id'], 'class' => (int) $a['class_group_id'], 'subject' => (int) $a['subject_id'],
                'date' => (string) $a['assessment_date'], 'semester' => (int) $a['semester_id'], 'score' => min(100.0, $score),
                'limit' => self::limit($a['kktp_intervals']), 'gender' => (string) $s['gender'], 'tps' => $tps[(int) $a['id']] ?? [], 'intervals' => $a['kktp_intervals'],
            ];
        }

        return $out;
    }

    /** Batas atas tingkat "Perlu bimbingan" (nilai di atasnya = tercapai). */
    public static function limit(?string $intervals): float
    {
        $b = Kktp::bands($intervals);

        return (float) ($b[0]['max'] ?? 40);
    }

    /**
     * Kelompokkan pasangan nilai: siswa tercapai bila rata-rata nilainya > rata-rata batas dalam kelompok.
     *
     * @param callable(array): (string|int|list<string|int>|null) $keyFn kunci kelompok (boleh banyak)
     * @return array<string|int, array{ok: int, not: int, total: int, avg: float, notStudents: list<int>}>
     */
    public static function group(array $pairs, callable $keyFn): array
    {
        $acc = [];
        foreach ($pairs as $p) {
            foreach ((array) $keyFn($p) as $k) {
                if ($k === null || $k === '') {
                    continue;
                }
                $acc[$k][$p['sid']][] = $p;
            }
        }
        $out = [];
        foreach ($acc as $k => $students) {
            $ok = $not = 0;
            $sum = 0.0;
            $notList = [];
            foreach ($students as $sid => $ps) {
                $avg   = array_sum(array_column($ps, 'score')) / count($ps);
                $limit = array_sum(array_column($ps, 'limit')) / count($ps);
                $sum  += $avg;
                if ($avg > $limit) {
                    $ok++;
                } else {
                    $not++;
                    $notList[] = (int) $sid;
                }
            }
            $out[$k] = ['ok' => $ok, 'not' => $not, 'total' => $ok + $not, 'avg' => round($sum / max(1, $ok + $not), 1), 'notStudents' => $notList];
        }

        return $out;
    }

    /**
     * Sebaran 4 tingkat KKTP (0 Perlu bimbingan … 3 Sangat baik) per kelompok, dari rata-rata nilai tiap siswa.
     *
     * @return array<string|int, array{levels: array<int, int>, total: int, ok: int}>
     */
    public static function levels(array $pairs, callable $keyFn): array
    {
        $acc = [];
        foreach ($pairs as $p) {
            $k = $keyFn($p);
            if ($k !== null && $k !== '') {
                $acc[$k][$p['sid']][] = $p;
            }
        }
        $out = [];
        foreach ($acc as $k => $students) {
            $lv = [0, 0, 0, 0];
            foreach ($students as $ps) {
                $avg = array_sum(array_column($ps, 'score')) / count($ps);
                $l   = Kktp::level($avg, $ps[0]['intervals'] ?? null);
                $lv[(int) array_search($l['label'], Kktp::LEVELS, true)]++;
            }
            $out[$k] = ['levels' => $lv, 'total' => array_sum($lv), 'ok' => $lv[1] + $lv[2] + $lv[3]];
        }

        return $out;
    }

    /** Per bulan (YYYY-MM) dalam tahun pelajaran. */
    public static function monthly(array $pairs): array
    {
        $g = self::group($pairs, static fn ($p) => substr($p['date'], 0, 7));
        ksort($g);

        return $g;
    }

    /** Per semester (id semester). */
    public static function bySemester(array $pairs): array
    {
        return self::group($pairs, static fn ($p) => $p['semester']);
    }

    /** Per kelas (id kelas). */
    public static function byClass(array $pairs): array
    {
        return self::group($pairs, static fn ($p) => $p['class']);
    }

    /**
     * Per CP (melalui TP yang diukur asesmen); TP yang belum terhubung ke CP dikelompokkan sebagai "TP:<id>".
     *
     * @return array<string|int, array>
     */
    public static function byOutcome(array $pairs): array
    {
        $tpIds = array_values(array_unique(array_merge(...array_map(static fn ($p) => $p['tps'], $pairs ?: [['tps' => []]]))));
        $map   = [];
        if ($tpIds) {
            foreach (db_connect()->table('outcome_objectives')->select('learning_objective_id, learning_outcome_id')->whereIn('learning_objective_id', $tpIds)->get()->getResultArray() as $r) {
                $map[(int) $r['learning_objective_id']][] = (int) $r['learning_outcome_id'];
            }
        }

        return self::group($pairs, static function ($p) use ($map) {
            $keys = [];
            foreach ($p['tps'] as $tp) {
                foreach ($map[$tp] ?? ['TP:' . $tp] as $k) {
                    $keys[] = $k;
                }
            }

            return array_values(array_unique($keys));
        });
    }

    /** Label CP/TP untuk kunci dari byOutcome. @return array<string|int, string> */
    public static function outcomeLabels(array $keys): array
    {
        $db  = db_connect();
        $cp  = array_values(array_filter($keys, 'is_int'));
        $tp  = array_map(static fn ($k) => (int) substr((string) $k, 3), array_values(array_filter($keys, static fn ($k) => is_string($k) && str_starts_with($k, 'TP:'))));
        $out = [];
        if ($cp) {
            foreach ($db->table('learning_outcomes')->select('id, code, element_name')->whereIn('id', $cp)->get()->getResultArray() as $r) {
                $out[(int) $r['id']] = trim(($r['code'] ? $r['code'] . ' · ' : '') . $r['element_name']);
            }
        }
        if ($tp) {
            foreach ($db->table('learning_objectives')->select('id, code, description')->whereIn('id', $tp)->get()->getResultArray() as $r) {
                $out['TP:' . $r['id']] = trim(($r['code'] ? $r['code'] . ' · ' : 'TP · ') . mb_strimwidth($r['description'], 0, 60, '…'));
            }
        }

        return $out;
    }

    /**
     * Jumlah siswa aktif per kelas & jenis kelamin, dan PDBK per jenjang & jenis.
     *
     * @param list<int>|null $classIds null = semua kelas tahun aktif
     * @return array{classes: list<array>, pdbk: array<string, array<string, int>>, grades: list<string>}
     */
    public static function students(int $yearId, ?array $classIds = null): array
    {
        $q = db_connect()->table('student_enrollments e')->select('cg.id, cg.name, cg.grade_level, s.gender, s.is_pdbk, s.pdbk_type')
            ->join('students s', 's.id = e.student_id')->join('class_groups cg', 'cg.id = e.class_group_id')
            ->where('e.academic_year_id', $yearId)->where('e.status', 'aktif')->where('s.deleted_at', null);
        if ($classIds !== null) {
            $q->whereIn('cg.id', $classIds ?: [0]);
        }
        $classes = [];
        $pdbk    = [];
        $grades  = [];
        foreach ($q->get()->getResultArray() as $r) {
            $c = &$classes[(int) $r['id']];
            $c ??= ['id' => (int) $r['id'], 'name' => $r['name'], 'grade' => (int) $r['grade_level'], 'L' => 0, 'P' => 0, 'total' => 0, 'pdbk' => 0];
            $g = strtoupper((string) $r['gender']) === 'P' ? 'P' : 'L';
            $c[$g]++;
            $c['total']++;
            $gr = $r['grade_level'] ? int_to_roman((int) $r['grade_level']) : '—';
            $grades[$gr] = (int) $r['grade_level'];
            if ((int) $r['is_pdbk']) {
                $c['pdbk']++;
                $t = strtolower((string) $r['pdbk_type']) ?: '-';
                $pdbk[$t][$gr] = ($pdbk[$t][$gr] ?? 0) + 1;
            }
            unset($c);
        }
        uasort($classes, static fn ($a, $b) => [$a['grade'], $a['name']] <=> [$b['grade'], $b['name']]);
        asort($grades);

        return ['classes' => array_values($classes), 'pdbk' => $pdbk, 'grades' => array_keys($grades)];
    }
}
