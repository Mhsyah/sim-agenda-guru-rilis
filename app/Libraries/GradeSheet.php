<?php

namespace App\Libraries;

/**
 * Daftar nilai berformat sekolah (seperti file Excel "Daftar Nilai"). Bobot & KKTP dari menu Bobot Nilai;
 * nilai di bawah KKTP yang diremedialkan memakai aturan App\Libraries\Remedial.
 * - Per kelas: Nilai per TP (rata-rata Tugas Harian + UH yang terhubung ke TP), Rata-rata Formatif, ASTS, ASAS,
 *   Nilai Akhir (bobot dari komponen yang tersedia), Predikat (A ≥ 90, B ≥ 80, C ≥ 70, D), Peringkat, Status (≥ KKTP → Tuntas).
 * - Per jenjang: gabungan semua kelas dengan peringkat paralel + rekap per kelas (Rekap & Grafik).
 * Asesmen Diagnostik tidak dihitung. Nilai dinormalisasi ke 0–100 terhadap nilai maksimum asesmen.
 */
final class GradeSheet
{
    public const DEFAULTS = ['w_formatif' => 50.0, 'w_asts' => 25.0, 'w_asas' => 25.0, 'kktp' => 78.0];

    /**
     * Pengaturan yang berlaku untuk satu kelas: Bobot Nilai khusus kelas → jenjang → semua kelas → bawaan.
     *
     * @return array{w_formatif: float, w_asts: float, w_asas: float, kktp: float}
     */
    public static function settings(int $userId, int $subjectId, int $yearId, int $semId, int $classId): array
    {
        $cfg = RecapService::resolveConfig($yearId, $semId, $classId, $subjectId, $userId);

        return $cfg ? self::ofConfig($cfg) : self::DEFAULTS;
    }

    /** Bobot & KKTP dari satu baris grading_configs (bobot lama yang belum dikonversi dihitung dari jenis asesmennya). */
    public static function ofConfig(array $cfg): array
    {
        if (($cfg['w_formatif'] ?? null) === null) {
            return self::legacyWeights((int) $cfg['id']) + ['kktp' => (float) ($cfg['kktp'] ?? self::DEFAULTS['kktp'])];
        }

        return ['w_formatif' => (float) $cfg['w_formatif'], 'w_asts' => (float) $cfg['w_asts'], 'w_asas' => (float) $cfg['w_asas'],
            'kktp' => (float) ($cfg['kktp'] ?? self::DEFAULTS['kktp'])];
    }

    /** Cakupan pengaturan dalam kata, mis. "jenjang VII". */
    public static function scopeLabel(?array $cfg): string
    {
        return match (true) {
            $cfg === null                   => 'bawaan',
            ! empty($cfg['class_group_id']) => 'khusus kelas ini',
            ! empty($cfg['grade_level'])    => 'jenjang ' . int_to_roman((int) $cfg['grade_level']),
            default                         => 'semua kelas',
        };
    }

    public static function totalWeight(array $set): float
    {
        return round($set['w_formatif'] + $set['w_asts'] + $set['w_asas'], 2);
    }

    /** KKTP per asesmen (guru, mapel, semester, kelas) dengan cache selama satu perhitungan. */
    public static function kktpResolver(int $yearId): \Closure
    {
        $memo = [];

        return static function (array $a) use (&$memo, $yearId): float {
            $k = $a['user_id'] . '|' . $a['subject_id'] . '|' . $a['semester_id'] . '|' . $a['class_group_id'];

            return $memo[$k] ??= self::settings((int) $a['user_id'], (int) $a['subject_id'], $yearId, (int) $a['semester_id'], (int) $a['class_group_id'])['kktp'];
        };
    }

    /** Konversi bobot lama: Tugas + UH → Formatif, ATS → ASTS, AAS → ASAS. */
    private static function legacyWeights(int $configId, $db = null): array
    {
        $db ??= db_connect();
        $w = ['w_formatif' => 0.0, 'w_asts' => 0.0, 'w_asas' => 0.0];
        foreach ($db->table('grading_config_items i')->select('i.weight_percent, t.code')->join('assessment_types t', 't.id = i.assessment_type_id')
            ->where('i.grading_config_id', $configId)->where('i.is_enabled', 1)->get()->getResultArray() as $r) {
            $k = ['TGS' => 'w_formatif', 'UH' => 'w_formatif', 'ATS' => 'w_asts', 'AAS' => 'w_asas'][$r['code']] ?? null;
            if ($k) {
                $w[$k] += (float) $r['weight_percent'];
            }
        }

        return $w;
    }

    /** Pindahkan pengaturan lama ke Bobot Nilai; aman dijalankan berulang (hanya mengisi yang masih kosong). */
    public static function convertLegacy($db = null): void
    {
        $db ??= db_connect();
        $now   = date('Y-m-d H:i:s');
        $panel = [];
        if (SchemaRepair::has('grade_sheet_settings', $db)) {
            foreach ($db->table('grade_sheet_settings')->get()->getResultArray() as $g) {
                $sum = (float) $g['w_formatif'] + (float) $g['w_asts'] + (float) $g['w_asas'];
                if ($sum <= 0) {
                    continue;
                }
                // Panel lama membolehkan total ≠ 100% dan menghitung proporsional → disetarakan menjadi 100%
                $f = round((float) $g['w_formatif'] / $sum * 100, 2);
                $t = round((float) $g['w_asts'] / $sum * 100, 2);
                $panel[$g['user_id'] . '|' . $g['subject_id'] . '|' . $g['academic_year_id']] = $g + ['new' => ['w_formatif' => $f, 'w_asts' => $t, 'w_asas' => round(100 - $f - $t, 2), 'kktp' => (float) $g['kktp']]];
            }
        }
        $covered = [];
        foreach ($db->table('grading_configs')->get()->getResultArray() as $c) {
            $k = $c['user_id'] . '|' . $c['subject_id'] . '|' . $c['academic_year_id'];
            if ($c['class_group_id'] === null && (int) $c['is_active']) {
                $covered[$k . '|' . $c['semester_id']] = true;
            }
            if ($c['w_formatif'] !== null) {
                continue;
            }
            $new = isset($panel[$k]) && $c['class_group_id'] === null ? $panel[$k]['new']
                : self::legacyWeights((int) $c['id'], $db) + ['kktp' => $panel[$k]['new']['kktp'] ?? self::DEFAULTS['kktp']];
            $db->table('grading_configs')->where('id', $c['id'])->update($new);
        }
        foreach ($panel as $k => $g) {
            $subject = $db->table('subjects')->select('name')->where('id', $g['subject_id'])->get()->getRowArray();
            foreach ($subject ? $db->table('semesters')->select('id')->where('academic_year_id', $g['academic_year_id'])->get()->getResultArray() : [] as $sem) {
                if (! isset($covered[$k . '|' . $sem['id']])) {
                    $db->table('grading_configs')->insert($g['new'] + ['user_id' => $g['user_id'], 'academic_year_id' => $g['academic_year_id'], 'semester_id' => $sem['id'], 'class_group_id' => null,
                        'subject_id' => $g['subject_id'], 'name' => mb_substr('Bobot ' . $subject['name'], 0, 100), 'is_active' => 1, 'rounding_rule' => '0', 'aggregation_method' => 'mean', 'created_at' => $now, 'updated_at' => $now]);
                }
            }
        }
    }

    /**
     * Kolom ASTS & ASAS: satu kolom, atau Murni/Remedial/Dipakai bila ada siswa remedial.
     *
     * @param array{asts: bool, asas: bool} $rem
     * @return list<array{0: string, 1: string}> [kunci baris, label]
     */
    public static function sumatifCols(array $rem): array
    {
        $out = [];
        foreach (['asts' => 'ASTS', 'asas' => 'ASAS'] as $k => $l) {
            array_push($out, ...($rem[$k] ? [[$k . 'Murni', $l . ' Murni'], [$k . 'Rem', $l . ' Remedial'], [$k, $l . ' Dipakai']] : [[$k, 'Nilai ' . $l]]));
        }

        return $out;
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
            foreach ($db->table('assessment_scores')->select('assessment_id, student_id, score, is_missing, ' . Remedial::column(), false)->whereIn('assessment_id', array_keys($as))->get()->getResultArray() as $s) {
                $v = Remedial::normalize($s, $as[(int) $s['assessment_id']], (float) $set['kktp']);
                if ($v !== null) {
                    $scores[(int) $s['student_id']][(int) $s['assessment_id']] = $v;
                }
            }
        }
        $avg = static fn (array $v) => $v ? array_sum($v) / count($v) : null;

        $rows = [];
        foreach (RecapService::enrolledStudents($classId) as $st) {
            $sid  = (int) $st['id'];
            $mine = $scores[$sid] ?? [];
            $tp   = [];
            $sum   = ['ATS' => [], 'AAS' => []];
            $byCol = [];
            $tpRem = [];
            foreach ($mine as $aid => $v) {
                $code = $as[$aid]['code'];
                if (isset($sum[$code])) {
                    $sum[$code][] = $v;
                } else {
                    foreach ($tpOf[$aid] ?? [] as $k) {
                        $byCol[$k][] = $v['used'];
                        $tpRem[$k]   = ($tpRem[$k] ?? false) || $v['used'] !== $v['murni'];
                    }
                }
            }
            foreach ($tps as $c) {
                $tp[$c['key']] = isset($byCol[$c['key']]) ? round($avg($byCol[$c['key']])) : null;
            }
            $tpVals   = array_filter($tp, static fn ($v) => $v !== null);
            $formatif = $tpVals ? round(array_sum($tpVals) / count($tpVals)) : null;
            // Sumatif: nilai murni, nilai remedial, dan nilai yang dipakai
            $part = static function (array $list, string $k) use ($avg) {
                $v = $avg(array_filter(array_column($list, $k), static fn ($x) => $x !== null));

                return $v === null ? null : round($v, 2);
            };
            $asts = $part($sum['ATS'], 'used');
            $asas = $part($sum['AAS'], 'used');
            $parts    = array_filter([[$formatif, $set['w_formatif']], [$asts, $set['w_asts']], [$asas, $set['w_asas']]], static fn ($p) => $p[0] !== null && $p[1] > 0);
            $wsum     = array_sum(array_column($parts, 1));
            $na       = $parts && $wsum > 0 ? round(array_sum(array_map(static fn ($p) => $p[0] * $p[1], $parts)) / $wsum) : null;
            $rows[]   = ['student' => $st, 'tp' => $tp, 'tpRem' => array_filter($tpRem), 'formatif' => $formatif, 'asts' => $asts, 'asas' => $asas, 'na' => $na, 'kktp' => (float) $set['kktp'],
                'astsMurni' => $part($sum['ATS'], 'murni'), 'astsRem' => $part($sum['ATS'], 'remedial'), 'asasMurni' => $part($sum['AAS'], 'murni'), 'asasRem' => $part($sum['AAS'], 'remedial'),
                'predikat' => self::predikat($na), 'status' => $na === null ? '' : ($na >= $set['kktp'] ? 'Tuntas' : 'Perlu Bimbingan')];
        }
        self::rank($rows, 'rank');
        $any = static fn (string $k) => (bool) array_filter(array_column($rows, $k), static fn ($v) => $v !== null && $v !== []);

        return ['tps' => $tps, 'rows' => $rows, 'summary' => self::summary($rows, $tps), 'set' => $set,
            'rem' => ['tp' => $any('tpRem'), 'asts' => $any('astsRem'), 'asas' => $any('asasRem')],
            // Komponen berbobot yang belum punya nilai sama sekali → nilai akhir masih sementara
            'pending' => array_keys(array_filter(['Formatif' => $set['w_formatif'] > 0 && ! $any('formatif'), 'ASTS' => $set['w_asts'] > 0 && ! $any('asts'), 'ASAS' => $set['w_asas'] > 0 && ! $any('asas')]))];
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
        $cols = array_merge(array_map(static fn ($t) => 'tp:' . $t['key'], $tps), ['formatif', 'astsMurni', 'astsRem', 'asts', 'asasMurni', 'asasRem', 'asas', 'na']);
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
     * Bobot & KKTP diambil per kelas, karena guru dapat mengatur bobot khusus kelas.
     */
    public static function gradeSheet(int $yearId, int $semId, array $classes, int $subjectId, int $userId): array
    {
        $sets = [];
        foreach ($classes as $cid => $name) {
            $sets[$cid] = self::settings($userId, $subjectId, $yearId, $semId, (int) $cid);
        }
        $set    = reset($sets) ?: self::DEFAULTS;
        $mixed  = count(array_unique(array_map('serialize', $sets))) > 1;
        $sheets = [];
        $tpMap  = [];
        foreach ($classes as $cid => $name) {
            $sheets[$cid] = self::classSheet($yearId, $semId, (int) $cid, $subjectId, $userId, $sets[$cid]) + ['name' => $name];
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
                $tpPct[$t['key']] = $v ? count(array_filter($v, static fn ($x) => $x >= $sh['set']['kktp'])) / count($v) : null;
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

        $rem = static fn (string $k) => (bool) array_filter($sheets, static fn ($sh) => $sh['rem'][$k]);
        // Belum ada di satu kelas pun → sementara untuk seluruh jenjang
        $pending = $sheets ? array_values(array_intersect(...array_values(array_map(static fn ($sh) => $sh['pending'], $sheets)), ...[['Formatif', 'ASTS', 'ASAS']])) : [];

        return ['tps' => $tps, 'sheets' => $sheets, 'rows' => $all, 'recap' => $recap, 'total' => $total, 'set' => $set, 'sets' => $sets, 'mixed' => $mixed,
            'rem' => ['tp' => $rem('tp'), 'asts' => $rem('asts'), 'asas' => $rem('asas')], 'pending' => $pending];
    }
}
