<?php

namespace App\Libraries;

/**
 * Nilai remedial untuk UH, ATS/ASTS, dan AAS/ASAS. Nilai murni selalu tetap tersimpan.
 *
 * Nilai yang dipakai (skala 0–100):
 * - murni sudah mencapai KKTP, atau belum ada remedial → murni;
 * - murni di bawah KKTP dan ada remedial → yang lebih baik antara murni dan remedial, paling tinggi sebesar KKTP.
 */
final class Remedial
{
    /** Kode jenis asesmen yang dapat diremedialkan. */
    public const TYPES = ['UH', 'ATS', 'AAS'];

    private static ?bool $ready = null;

    public static function used(float $murni, ?float $remedial, float $kktp): float
    {
        return $remedial === null || $murni >= $kktp ? $murni : max($murni, min($remedial, $kktp));
    }

    /** Kolom remedial sudah ada di database? (hosting yang migrasinya belum jalan tetap bisa membuka rekap) */
    public static function ready(): bool
    {
        return self::$ready ??= SchemaRepair::hasColumn('assessment_scores', 'remedial');
    }

    public static function reset(): void
    {
        self::$ready = null;
    }

    /** Potongan SELECT kolom remedial; NULL bila kolomnya belum ada. */
    public static function column(string $alias = ''): string
    {
        return self::ready() ? ($alias !== '' ? $alias . '.' : '') . 'remedial' : 'NULL AS remedial';
    }

    /**
     * Nilai satu siswa pada satu asesmen dalam skala 0–100, atau null bila tidak dihitung.
     *
     * @param array $s baris assessment_scores (score, is_missing, remedial)
     * @param array $a asesmen (max_score, missing_policy, kode jenis pada kunci "code")
     * @return array{murni: ?float, remedial: ?float, used: float}|null
     */
    public static function normalize(array $s, array $a, float $kktp): ?array
    {
        $max = max(0.01, (float) $a['max_score']);
        $rem = in_array($a['code'] ?? '', self::TYPES, true) && ($s['remedial'] ?? null) !== null ? min(100.0, (float) $s['remedial'] / $max * 100) : null;
        if ((int) ($s['is_missing'] ?? 0)) {
            // Tidak kumpul + aturan "abaikan": tidak dihitung, kecuali siswa mengikuti remedial/susulan
            if (($a['missing_policy'] ?? 'nol') === 'abaikan') {
                return $rem === null ? null : ['murni' => null, 'remedial' => $rem, 'used' => min($rem, $kktp)];
            }
            $murni = 0.0;
        } elseif (($s['score'] ?? null) === null) {
            return null;
        } else {
            $murni = min(100.0, (float) $s['score'] / $max * 100);
        }

        return ['murni' => $murni, 'remedial' => $rem, 'used' => self::used($murni, $rem, $kktp)];
    }
}
