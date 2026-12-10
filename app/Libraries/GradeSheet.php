<?php

namespace App\Libraries;

/**
 * Daftar nilai berformat sekolah (seperti file Excel "Daftar Nilai"):
 * - Per kelas: Nilai per TP (rata-rata Tugas Harian + UH yang terhubung ke TP), Rata-rata Formatif, ASTS, ASAS,
 *   Nilai Akhir (bobot dari komponen yang tersedia), Predikat (A ≥ 90, B ≥ 80, C ≥ 70, D), Peringkat, Status (≥ KKTP → Tuntas).
 * - Per jenjang: gabungan semua kelas dengan peringkat paralel + rekap per kelas (Rekap & Grafik).
 * Asesmen Diagnostik tidak dihitung. Nilai dinormalisasi ke 0–100 terhadap nilai maksimum asesmen.
 */
final class GradeSheet
{
    public const DEFAULTS = ['w_formatif' => 50.0, 'w_asts' => 25.0, 'w_asas' => 25.0, 'kktp' => 78.0];

    /** Pengaturan bobot & KKTP guru untuk mapel ini (bawaan: 50/25/25, KKTP 78). */
    public static function settings(int $userId, int $subjectId, int $yearId): array
    {
        $row = SchemaRepair::has('grade_sheet_settings') ? db_connect()->table('grade_sheet_settings')
            ->where('user_id', $userId)->where('subject_id', $subjectId)->where('academic_year_id', $yearId)->get()->getRowArray() : null;

        return $row ? array_map('floatval', array_intersect_key($row, self::DEFAULTS)) : self::DEFAULTS;
    }

    public static function saveSettings(int $userId, int $subjectId, int $yearId, array $set): void
    {
        SchemaRepair::ensure('grade_sheet_settings');
        $db   = db_connect();
        $data = array_map(static fn ($v) => round((float) $v, 2), array_intersect_key($set, self::DEFAULTS)) + ['updated_at' => date('Y-m-d H:i:s')];
        $q    = $db->table('grade_sheet_settings')->where('user_id', $userId)->where('subject_id', $subjectId)->where('academic_year_id', $yearId);
        if ($q->countAllResults()) {
            $db->table('grade_sheet_settings')->where('user_id', $userId)->where('subject_id', $subjectId)->where('academic_year_id', $yearId)->update($data);
        } else {
            $db->table('grade_sheet_settings')->insert($data + ['user_id' => $userId, 'subject_id' => $subjectId, 'academic_year_id' => $yearId]);
        }
    }

    public static function predikat(?float $v): string
    {
        return $v === null ? '' : ($v >= 90 ? 'A' : ($v >= 80 ? 'B' : ($v >= 70 ? 'C' : 'D')));
    }

    /**
     * Daftar nilai satu kelas.
     *
     * @return array{tps: list<array{key: string, label: string, desc: string}>, rows: list<array>, summary: array, set: array}
     */
    public static function classSheet(int $yearId, int $semId, int $classId, int $subjectId, int $userId, array $set): array
    {
        $db = db_connect();
        $as = $db->table('assessments a')->select('a.id, a.max_score, a.missing_policy, t.code')
            ->join('assessment_types t', 't.id = a.assessment_type_id')
            ->where('a.user_id', $userId)->where('a.academic_year_id', $yearId)->where('a.semester_id', $semId)
            ->where('a.class_group_id', $classId)->where('a.subject_id', $subjectId)->where('a.deleted_at', null)
            ->whereIn('t.code', ['TGS', 'UH', 'ATS', 'AAS'])->get()->getResultArray();
        $as = array_column($as, null, 'id');

        // Kolom TP dari asesmen formatif (Tugas Harian + UH); formatif tanpa TP → kolom "Formatif lain"
        $tpOf = [];
        $tpMeta = [];
        if ($as) {
            foreach ($db->table('assessment_objectives ao')->select('ao.assessment_id, lo.id, lo.code, lo.description, lo.atp_order')
                ->join('learning_objectives lo', 'lo.id = ao.learning_objective_id')->whereIn('ao.assessment_id', array_keys($as))->get()->getResultArray() as $r) {
                if (in_array($as[(int) $r['assessment_id']]['code'], ['TGS', 'UH'], true)) {
                    $tpOf[(int) $r['assessment_id']][] = 'tp' . $r['id'];
                    $tpMeta['tp' . $r['id']] = ['key' => 'tp' . $r['id'], 'code' => (string) $r['code'], 'desc' => (string) $r['description'], 'atp' => $r['atp_order']];
                }
            }
        }
        foreach ($as as $id => $a) {
            if (in_array($a['code'], ['TGS', 'UH'], true) && empty($tpOf[$id])) {
                $tpOf[$id] = ['lain'];
                $tpMeta['lain'] = ['key' => 'lain', 'code' => 'Formatif lain', 'desc' => 'Tugas Harian/UH yang belum terhubung ke TP', 'atp' => 99999];
            }
        }
        uasort($tpMeta, static fn ($x, $y) => [(int) ($x['atp'] ?? 9999), $x['key'] === 'lain'] <=> [(int) ($y['atp'] ?? 9999), $y['key'] === 'lain'] ?: strnatcasecmp($x['code'], $y['code']));
        $tps = array_values(array_map(static fn ($m) => ['key' => $m['key'], 'label' => $m['code'] !== '' ? $m['code'] : 'TP', 'desc' => $m['desc']], $tpMeta));

        $scores = [];
        if ($as) {
            foreach ($db->table('assessment_scores')->select('assessment_id, student_id, score, is_missing')->whereIn('assessment_id', array_keys($as))->get()->getResultArray() as $s) {
                $a = $as[(int) $s['assessment_id']];
                if ((int) $s['is_missing'] && ($a['missing_policy'] ?? 'nol') === 'abaikan') {
                    continue;
                }
                $v = (int) $s['is_missing'] ? 0.0 : min(100.0, (float) $s['score'] / max(0.01, (float) $a['max_score']) * 100);
                $scores[(int) $s['student_id']][(int) $s['assessment_id']] = $v;
            }
        }
        $avg = static fn (array $v) => $v ? array_sum($v) / count($v) : null;

        $rows = [];
        foreach (RecapService::enrolledStudents($classId) as $st) {
            $sid  = (int) $st['id'];
            $mine = $scores[$sid] ?? [];
            $tp   = [];
            $ats  = $aas = [];
            $byCol = [];
            foreach ($mine as $aid => $v) {
                $code = $as[$aid]['code'];
                if ($code === 'ATS') {
                    $ats[] = $v;
                } elseif ($code === 'AAS') {
                    $aas[] = $v;
                } else {
                    foreach ($tpOf[$aid] ?? [] as $k) {
                        $byCol[$k][] = $v;
                    }
                }
            }
            foreach ($tps as $c) {
                $tp[$c['key']] = isset($byCol[$c['key']]) ? round($avg($byCol[$c['key']])) : null;
            }
            $tpVals   = array_filter($tp, static fn ($v) => $v !== null);
            $formatif = $tpVals ? round(array_sum($tpVals) / count($tpVals)) : null;
            $asts     = $ats ? round($avg($ats), 2) : null;
            $asas     = $aas ? round($avg($aas), 2) : null;
            $parts    = array_filter([[$formatif, $set['w_formatif']], [$asts, $set['w_asts']], [$asas, $set['w_asas']]], static fn ($p) => $p[0] !== null && $p[1] > 0);
            $wsum     = array_sum(array_column($parts, 1));
            $na       = $parts && $wsum > 0 ? round(array_sum(array_map(static fn ($p) => $p[0] * $p[1], $parts)) / $wsum) : null;
            $rows[]   = ['student' => $st, 'tp' => $tp, 'formatif' => $formatif, 'asts' => $asts, 'asas' => $asas, 'na' => $na,
                'predikat' => self::predikat($na), 'status' => $na === null ? '' : ($na >= $set['kktp'] ? 'Tuntas' : 'Perlu Bimbingan')];
        }
        self::rank($rows, 'rank');

        return ['tps' => $tps, 'rows' => $rows, 'summary' => self::summary($rows, $tps), 'set' => $set];
    }

    /** Peringkat berdasarkan nilai akhir (nilai sama → peringkat sama). */
    private static function rank(array &$rows, string $key): void
    {
        $vals = array_filter(array_column($rows, 'na'), static fn ($v) => $v !== null);
        rsort($vals);
        foreach ($rows as &$r) {
            $r[$key] = $r['na'] === null ? null : array_search($r['na'], $vals, false) + 1;
        }
    }

    private static function summary(array $rows, array $tps): array
    {
        $cols = array_merge(array_map(static fn ($t) => 'tp:' . $t['key'], $tps), ['formatif', 'asts', 'asas', 'na']);
        $out  = [];
        foreach ($cols as $c) {
            $v = array_values(array_filter(array_map(static fn ($r) => str_starts_with($c, 'tp:') ? ($r['tp'][substr($c, 3)] ?? null) : $r[$c], $rows), static fn ($x) => $x !== null));
            $out[$c] = $v ? ['avg' => array_sum($v) / count($v), 'max' => max($v), 'min' => min($v), 'n' => count($v)] : null;
        }
        $t = count(array_filter($rows, static fn ($r) => $r['status'] === 'Tuntas'));
        $p = count(array_filter($rows, static fn ($r) => $r['status'] === 'Perlu Bimbingan'));

        return ['cols' => $out, 'tuntas' => $t, 'perlu' => $p, 'pct' => $t + $p ? $t / ($t + $p) : null];
    }

    /**
     * Daftar nilai satu jenjang (semua kelas yang diajar pada tingkat itu): gabungan + peringkat paralel + rekap per kelas.
     *
     * @param array<int, string> $classes id => nama kelas (sudah disaring ke tingkat yang sama)
     */
    public static function gradeSheet(int $yearId, int $semId, array $classes, int $subjectId, int $userId, array $set): array
    {
        $sheets = [];
        $tpMap  = [];
        foreach ($classes as $cid => $name) {
            $sheets[$cid] = self::classSheet($yearId, $semId, (int) $cid, $subjectId, $userId, $set) + ['name' => $name];
            foreach ($sheets[$cid]['tps'] as $t) {
                $tpMap[$t['key']] ??= $t;
            }
        }
        // Urutan kolom TP gabungan mengikuti urutan pertama kali muncul (sudah urut ATP per kelas); "Formatif lain" di akhir
        uasort($tpMap, static fn ($x, $y) => ($x['key'] === 'lain') <=> ($y['key'] === 'lain') ?: strnatcasecmp($x['label'], $y['label']));
        $tps = array_values($tpMap);

        $all   = [];
        $recap = [];
        foreach ($sheets as $cid => $sh) {
            foreach ($sh['rows'] as $r) {
                $all[] = $r + ['class' => $sh['name']];
            }
            $rows = $sh['rows'];
            $m    = static function (string $k) use ($rows) {
                $v = array_filter(array_column($rows, $k), static fn ($x) => $x !== null);

                return $v ? array_sum($v) / count($v) : null;
            };
            $tpPct = [];
            $tpAvg = [];
            foreach ($tps as $t) {
                $v = array_values(array_filter(array_map(static fn ($r) => $r['tp'][$t['key']] ?? null, $rows), static fn ($x) => $x !== null));
                $tpAvg[$t['key']] = $v ? array_sum($v) / count($v) : null;
                $tpPct[$t['key']] = $v ? count(array_filter($v, static fn ($x) => $x >= $set['kktp'])) / count($v) : null;
            }
            $recap[$cid] = [
                'name' => $sh['name'], 'n' => count($rows),
                'L' => count(array_filter($rows, static fn ($r) => strtoupper((string) $r['student']['gender']) === 'L')),
                'P' => count(array_filter($rows, static fn ($r) => strtoupper((string) $r['student']['gender']) === 'P')),
                'formatif' => $m('formatif'), 'asts' => $m('asts'), 'asas' => $m('asas'), 'na' => $m('na'),
                'tuntas' => $sh['summary']['tuntas'], 'perlu' => $sh['summary']['perlu'], 'pct' => $sh['summary']['pct'],
                'tpPct' => $tpPct, 'tpAvg' => $tpAvg,
            ];
        }
        self::rank($all, 'rankParalel');
        $avgOf = static function (array $vals) {
            $v = array_values(array_filter($vals, static fn ($x) => $x !== null));

            return $v ? array_sum($v) / count($v) : null;
        };
        $total = [
            'n' => array_sum(array_column($recap, 'n')), 'L' => array_sum(array_column($recap, 'L')), 'P' => array_sum(array_column($recap, 'P')),
            'formatif' => $avgOf(array_column($recap, 'formatif')), 'asts' => $avgOf(array_column($recap, 'asts')), 'asas' => $avgOf(array_column($recap, 'asas')),
            'na' => $avgOf(array_column($recap, 'na')), 'tuntas' => array_sum(array_column($recap, 'tuntas')), 'perlu' => array_sum(array_column($recap, 'perlu')),
            'naPct' => $avgOf(array_column($recap, 'pct')),
        ];
        $total['pct']   = $total['tuntas'] + $total['perlu'] ? $total['tuntas'] / ($total['tuntas'] + $total['perlu']) : null;
        $total['tpPct'] = $total['tpAvg'] = [];
        foreach ($tps as $t) {
            $total['tpPct'][$t['key']] = $avgOf(array_map(static fn ($r) => $r['tpPct'][$t['key']] ?? null, $recap));
            $total['tpAvg'][$t['key']] = $avgOf(array_map(static fn ($r) => $r['tpAvg'][$t['key']] ?? null, $recap));
        }

        return ['tps' => $tps, 'sheets' => $sheets, 'rows' => $all, 'recap' => $recap, 'total' => $total, 'set' => $set];
    }
}
