<?php

namespace App\Libraries;

/**
 * Deskripsi capaian rapor (Kurikulum Merdeka): per siswa, dari tingkat ketercapaian KKTP tiap TP semester ini.
 * - Capaian tertinggi: TP dengan tingkat terbaik (Sangat baik/Baik) → "Menunjukkan penguasaan yang sangat baik dalam …"
 * - Perlu peningkatan: TP dengan tingkat terendah (Perlu bimbingan/Cukup) → "Perlu bimbingan dalam …" / "Perlu peningkatan dalam …"
 */
final class ReportDescription
{
    public const MAX_TP = 2;

    /** @return list<array{student: array, high: string, low: string}> */
    public static function build(array $kk): array
    {
        $tps = array_column($kk['tps'], null, 'id');
        $out = [];
        foreach ($kk['rows'] as $r) {
            $lv = [];
            foreach ($r['cells'] as $tid => $c) {
                if ($c['level'] && isset($tps[$tid])) {
                    $lv[$tid] = [array_search($c['level']['label'], Kktp::LEVELS, true), (float) $c['value']];
                }
            }
            if (! $lv) {
                $out[] = ['student' => $r['student'], 'high' => '', 'low' => ''];

                continue;
            }
            uasort($lv, static fn ($a, $b) => $b[0] <=> $a[0] ?: $b[1] <=> $a[1]);
            $best  = reset($lv)[0];
            $high  = array_slice(array_keys(array_filter($lv, static fn ($x) => $x[0] === $best && $x[0] >= 2)), 0, self::MAX_TP);
            $asc   = $lv;
            uasort($asc, static fn ($a, $b) => $a[0] <=> $b[0] ?: $a[1] <=> $b[1]);
            $worst = reset($asc)[0];
            $low   = array_slice(array_keys(array_filter($asc, static fn ($x) => $x[0] === $worst && $x[0] <= 1)), 0, self::MAX_TP);
            $low   = array_values(array_diff($low, $high));

            $text  = static fn (array $ids) => self::join(array_map(static fn ($id) => self::phrase((string) $tps[$id]['description']), $ids));
            $out[] = [
                'student' => $r['student'],
                'high'    => $high ? 'Menunjukkan penguasaan yang ' . ($best === 3 ? 'sangat baik' : 'baik') . ' dalam ' . $text($high) . '.'
                    : (($cukup = array_slice(array_values(array_diff(array_keys(array_filter($lv, static fn ($x) => $x[0] === 1)), $low)), 0, self::MAX_TP))
                        ? 'Menunjukkan penguasaan yang cukup dalam ' . $text($cukup) . '.' : ''),
                'low'     => $low ? ($worst === 0 ? 'Perlu bimbingan dalam ' : 'Perlu peningkatan dalam ') . $text($low) . '.' : '',
            ];
        }

        return $out;
    }

    /** Rumusan TP menjadi frasa: tanpa "Peserta didik mampu/dapat", huruf awal kecil, tanpa titik akhir. */
    public static function phrase(string $tp): string
    {
        $t = trim(preg_replace('/\s+/', ' ', $tp));
        $t = preg_replace('/^(peserta didik|siswa|murid)\s+(dapat|mampu|bisa)\s+/iu', '', $t);
        $t = rtrim($t, " .;");
        $t = mb_strtolower(mb_substr($t, 0, 1)) . mb_substr($t, 1);

        return mb_strimwidth($t, 0, 140, '…');
    }

    private static function join(array $parts): string
    {
        return count($parts) > 1 ? implode(', ', array_slice($parts, 0, -1)) . ' serta ' . end($parts) : (string) ($parts[0] ?? '');
    }
}
