<?php

namespace App\Libraries;

/**
 * Nomor urut ATP otomatis. Kelompok urutan: tahun pelajaran + mapel + tingkat kelas + semester.
 * - TP baru tanpa nomor mendapat nomor berikutnya dalam kelompoknya.
 * - "Urutkan ulang" memberi nomor 1, 2, 3, … mengikuti urutan kode TP (TP-7.1, TP-7.2, … TP-7.10).
 */
final class AtpOrder
{
    private static function group(int $yearId, int $subjectId, $grade, $semester)
    {
        $q = db_connect()->table('learning_objectives')->where('academic_year_id', $yearId)->where('subject_id', $subjectId)->where('deleted_at', null);
        $grade === null || $grade === '' ? $q->where('grade_level', null) : $q->where('grade_level', (int) $grade);
        $semester === null || $semester === '' ? $q->where('semester_id', null) : $q->where('semester_id', (int) $semester);

        return $q;
    }

    /** Urutan alami kode TP; TP tanpa kode di akhir. */
    private static function cmp(array $a, array $b): int
    {
        $ca = (string) $a['code'];
        $cb = (string) $b['code'];

        return [($ca === '') ? 1 : 0, 0] <=> [($cb === '') ? 1 : 0, 0] ?: strnatcasecmp($ca, $cb) ?: (int) $a['id'] <=> (int) $b['id'];
    }

    /** Nomori ulang satu kelompok (mapel, tingkat, semester) 1..n mengikuti kode TP. */
    public static function renumberGroup(int $yearId, int $subjectId, $grade, $semester): int
    {
        $items = self::group($yearId, $subjectId, $grade, $semester)->select('id, code, atp_order')->get()->getResultArray();
        usort($items, [self::class, 'cmp']);
        $db      = db_connect();
        $changed = 0;
        foreach ($items as $i => $r) {
            if ((int) $r['atp_order'] !== $i + 1) {
                $db->table('learning_objectives')->where('id', $r['id'])->update(['atp_order' => $i + 1]);
                $changed++;
            }
        }

        return $changed;
    }

    /** Nomor berikutnya untuk TP dalam kelompoknya. */
    public static function next(array $tp): int
    {
        $row = self::group((int) $tp['academic_year_id'], (int) $tp['subject_id'], $tp['grade_level'] ?? null, $tp['semester_id'] ?? null)
            ->selectMax('atp_order', 'mx')->get()->getRowArray();

        return (int) ($row['mx'] ?? 0) + 1;
    }

    /** Beri nomor pada TP yang belum bernomor (tanpa mengubah yang sudah ada). @return int jumlah TP yang diberi nomor */
    public static function fillMissing(int $yearId, ?int $subjectId = null): int
    {
        $db = db_connect();
        $q  = $db->table('learning_objectives')->select('id, academic_year_id, subject_id, grade_level, semester_id, code')
            ->where('academic_year_id', $yearId)->where('deleted_at', null)->where('atp_order', null);
        if ($subjectId) {
            $q->where('subject_id', $subjectId);
        }
        $rows = $q->get()->getResultArray();
        usort($rows, static fn ($a, $b) => strnatcasecmp((string) $a['code'], (string) $b['code']) ?: $a['id'] <=> $b['id']);
        foreach ($rows as $r) {
            $db->table('learning_objectives')->where('id', $r['id'])->update(['atp_order' => self::next($r)]);
        }

        return count($rows);
    }

    /**
     * Urutkan ulang 1..n per kelompok mengikuti kode TP. Saringan tingkat/semester opsional (0 = semua).
     *
     * @return int jumlah TP yang nomornya berubah
     */
    public static function renumber(int $yearId, int $subjectId, int $grade = 0, int $semester = 0): int
    {
        $db = db_connect();
        $q  = $db->table('learning_objectives')->select('id, grade_level, semester_id, code, atp_order')
            ->where('academic_year_id', $yearId)->where('subject_id', $subjectId)->where('deleted_at', null);
        if ($grade) {
            $q->where('grade_level', $grade);
        }
        if ($semester) {
            $q->where('semester_id', $semester);
        }
        $groups = [];
        foreach ($q->get()->getResultArray() as $r) {
            $groups[($r['grade_level'] ?? '-') . '|' . ($r['semester_id'] ?? '-')][] = $r;
        }
        $changed = 0;
        foreach ($groups as $items) {
            usort($items, [self::class, 'cmp']);
            foreach ($items as $i => $r) {
                if ((int) $r['atp_order'] !== $i + 1) {
                    $db->table('learning_objectives')->where('id', $r['id'])->update(['atp_order' => $i + 1, 'updated_at' => date('Y-m-d H:i:s')]);
                    $changed++;
                }
            }
        }

        return $changed;
    }
}
