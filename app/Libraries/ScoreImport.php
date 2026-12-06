<?php

namespace App\Libraries;

/**
 * Impor nilai satu asesmen dari template CSV/Excel:
 * kolom nis / nisn / nama, nilai, tidak_kumpul, catatan. Siswa dicocokkan lewat NIS → NISN → nama (dalam kelas asesmen).
 * Pratinjau tidak menyimpan apa pun; baris berisi nilai kosong dilewati (nilai lama tidak dihapus).
 */
final class ScoreImport
{
    public const COLUMNS = ['nis', 'nisn', 'name', 'nilai', 'tidak_kumpul', 'notes'];

    /** Template CSV berisi daftar siswa kelas (nilai yang sudah ada ikut terisi). */
    public static function template(array $a, array $students, array $scores): string
    {
        $q   = static fn ($v) => '"' . str_replace('"', '""', (string) $v) . '"';
        $out = "\xEF\xBB\xBF" . implode(';', ['no', 'nis', 'nisn', 'nama', 'nilai', 'tidak_kumpul', 'catatan']) . "\n";
        foreach (array_values($students) as $i => $s) {
            $cur  = $scores[$s['id']] ?? null;
            $miss = $cur && (int) ($cur['is_missing'] ?? 0);
            $out .= implode(';', array_map($q, [$i + 1, $s['nis'] ?? '', $s['nisn'] ?? '', $s['full_name'],
                $cur && ! $miss ? fmt_num($cur['score']) : '', $miss ? 'ya' : '', $cur['notes'] ?? ''])) . "\n";
        }

        return $out;
    }

    /**
     * @return array{rows: list<array>, counts: array<string,int>, apply: array<int, array{0: float|string, 1: ?string}>}|string
     */
    public static function preview(array $a, string $content, array $students, array $scores)
    {
        $parsed = MasterImporter::parse($content, self::COLUMNS, true);
        if (is_string($parsed)) {
            return $parsed;
        }
        if (! in_array('nilai', $parsed['header'], true)) {
            return 'Kolom "nilai" tidak ditemukan. Gunakan template dari tombol "Unduh template".';
        }
        if (! array_intersect(['nis', 'nisn', 'name'], $parsed['header'])) {
            return 'Kolom NIS, NISN, atau nama siswa tidak ditemukan.';
        }
        $norm   = static fn ($v) => preg_replace('/\s+/', ' ', mb_strtolower(trim((string) $v)));
        $byNis  = $byNisn = $byName = [];
        foreach ($students as $s) {
            if (($s['nis'] ?? '') !== '') {
                $byNis[ltrim(trim((string) $s['nis']), "'")] = $s;
            }
            if (($s['nisn'] ?? '') !== '') {
                $byNisn[ltrim(trim((string) $s['nisn']), "'")] = $s;
            }
            $byName[$norm($s['full_name'])][] = $s;
        }
        $max    = (float) $a['max_score'];
        $rows   = [];
        $apply  = [];
        $seen   = [];
        $counts = ['baru' => 0, 'ubah' => 0, 'sama' => 0, 'lewat' => 0, 'galat' => 0];
        foreach ($parsed['rows'] as $r) {
            $d    = $r['data'];
            $nis  = ltrim((string) ($d['nis'] ?? ''), "'");
            $nisn = ltrim((string) ($d['nisn'] ?? ''), "'");
            $name = (string) ($d['name'] ?? '');
            if ($nis === '' && $nisn === '' && $name === '' && trim((string) ($d['nilai'] ?? '')) === '') {
                continue;
            }
            $s = ($nis !== '' ? ($byNis[$nis] ?? null) : null) ?? ($nisn !== '' ? ($byNisn[$nisn] ?? null) : null);
            if (! $s && $name !== '' && count($byName[$norm($name)] ?? []) === 1) {
                $s = $byName[$norm($name)][0];
            }
            $row = ['line' => $r['line'], 'nis' => $nis ?: $nisn, 'name' => $s['full_name'] ?? $name, 'student' => $s, 'old' => null, 'new' => null, 'status' => '', 'msg' => ''];
            if (! $s) {
                $row['status'] = 'galat';
                $row['msg']    = 'Siswa tidak ditemukan di kelas ini';
                $counts['galat']++;
                $rows[] = $row;

                continue;
            }
            $sid = (int) $s['id'];
            if (isset($seen[$sid])) {
                $row['status'] = 'galat';
                $row['msg']    = 'Siswa muncul lebih dari sekali di file';
                $counts['galat']++;
                $rows[] = $row;

                continue;
            }
            $cur        = $scores[$sid] ?? null;
            $row['old'] = $cur ? ((int) ($cur['is_missing'] ?? 0) ? 'Tidak kumpul' : fmt_num($cur['score'])) : null;
            $missing    = in_array($norm($d['tidak_kumpul'] ?? ''), ['ya', 'y', '1', 'x', 'v', 'tidak kumpul', 'tk', 'true'], true);
            $raw        = str_replace(',', '.', trim((string) ($d['nilai'] ?? '')));
            $note       = trim((string) ($d['notes'] ?? '')) ?: null;
            if ($missing) {
                $val        = 'missing';
                $row['new'] = 'Tidak kumpul';
            } elseif ($raw === '') {
                $row['status'] = 'lewat';
                $row['msg']    = 'Nilai kosong — dilewati';
                $counts['lewat']++;
                $rows[] = $row;

                continue;
            } elseif (! is_numeric($raw) || (float) $raw < 0 || (float) $raw > $max) {
                $row['status'] = 'galat';
                $row['new']    = $raw;
                $row['msg']    = 'Nilai harus angka 0–' . fmt_num($max);
                $counts['galat']++;
                $rows[] = $row;

                continue;
            } else {
                $val        = round((float) $raw, 2);
                $row['new'] = fmt_num($val);
            }
            $note ??= $cur['notes'] ?? null;
            $same = $cur && ($val === 'missing' ? (int) ($cur['is_missing'] ?? 0) === 1 : ! (int) ($cur['is_missing'] ?? 0) && (float) $cur['score'] === $val)
                && ($cur['notes'] ?? null) === $note;
            $row['status'] = $same ? 'sama' : ($cur ? 'ubah' : 'baru');
            $row['msg']    = $same ? 'Sudah sesuai' : ($cur ? 'Nilai diperbarui' : 'Nilai baru');
            $counts[$row['status']]++;
            $seen[$sid] = true;
            if (! $same) {
                $apply[$sid] = [$val, $note];
            }
            $rows[] = $row;
        }

        return ['rows' => $rows, 'counts' => $counts, 'apply' => $apply, 'ignored' => array_values(array_diff($parsed['ignored'] ?? [], ['no', 'No', 'NO', 'nomor', 'Nomor']))];
    }
}
