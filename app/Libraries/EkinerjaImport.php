<?php

namespace App\Libraries;

use App\Controllers\Activities;

/**
 * Impor "Backup Data Aktivitas" e-Kinerja (Excel) ke agenda guru, dan cadangan bulanan dengan format yang sama.
 *
 * Baris data dikenali dari kolom WAKTU "Tgl: 2026-07-27 Jam: 14:30-15:50".
 * - Aktivitas mengajar ("Mengajar / melatih", "Melaksanakan Pembelajaran Kelas 7F Informatika Materi …") → Agenda mengajar:
 *   kelas & mapel dari keterangan, jam pelajaran dari jadwal guru atau dari jam kegiatan (slot jam pelajaran).
 * - Aktivitas lain → Kegiatan di luar KBM (tanggal, jam mulai–selesai, uraian).
 * Data identitas (nama, NIP) dan kolom KODE tidak disimpan. Baris yang sudah ada dilewati.
 */
final class EkinerjaImport
{
    public const TEACH_LABEL = 'Mengajar / melatih';

    /** Ubah isi file (xlsx atau csv) menjadi baris sel. @return list<list<string>>|string */
    public static function readFile(string $path, string $clientName)
    {
        $head = (string) file_get_contents($path, false, null, 0, 4);
        if (str_starts_with($head, "PK\x03\x04")) { // .xlsx (termasuk file .xls hasil ekspor e-Kinerja yang sebenarnya .xlsx)
            $rows = SimpleXlsx::rows($path, 5000);

            return is_string($rows) ? $rows : array_map(static fn ($r) => array_map('strval', array_values($r)), $rows);
        }
        if (str_starts_with($head, "\xD0\xCF\x11\xE0")) {
            return 'File .xls format lama belum didukung. Buka di Excel lalu simpan sebagai .xlsx.';
        }
        $txt = preg_replace('/^\xEF\xBB\xBF/', '', (string) file_get_contents($path));
        if (! preg_match('/Tgl\s*:/i', $txt)) {
            return 'Format file tidak dikenali. Gunakan file "Backup Data Aktivitas" dari e-Kinerja atau file Cadangan dari aplikasi ini.';
        }
        $lines = preg_split('/\r\n|\r|\n/', $txt);
        $delim = substr_count($txt, ';') >= substr_count($txt, ',') ? ';' : ',';

        return array_map(static fn ($l) => str_getcsv($l, $delim, '"', ''), array_filter($lines, static fn ($l) => trim($l) !== ''));
    }

    /**
     * Pratinjau: klasifikasi tiap baris. Tidak menyimpan apa pun.
     *
     * @return array{rows: list<array>, counts: array<string,int>, apply: list<array>}|string
     */
    public static function preview(array $cells, int $userId)
    {
        $items = self::items($cells);
        if (! $items) {
            return 'Tidak ada baris aktivitas yang dikenali (kolom WAKTU berformat "Tgl: 2026-07-27 Jam: 14:30-15:50").';
        }
        $db      = db_connect();
        $year    = Period::get()['year'] ?? null;
        $yid     = (int) Period::yearId();
        $classes = [];
        foreach ($db->table('class_groups')->select('id, name')->where('academic_year_id', $yid)->get()->getResultArray() as $c) {
            $classes[self::classKey($c['name'])] = $c;
        }
        $subjects = $db->table('subjects')->select('id, name, code')->get()->getResultArray();
        $taughtS  = array_map('intval', array_column($db->table('user_subjects')->select('subject_id')->where('user_id', $userId)->get()->getResultArray(), 'subject_id'));
        $sched    = $db->table('teaching_schedules')->select('class_group_id, subject_id, day_of_week, lesson_hours')
            ->where('user_id', $userId)->where('academic_year_id', $yid)->get()->getResultArray();
        $taughtC  = array_values(array_unique(array_map('intval', array_merge(array_column($sched, 'class_group_id'),
            array_column($db->table('user_teaching')->select('class_group_id')->where('user_id', $userId)->get()->getResultArray(), 'class_group_id')))));

        $rows   = [];
        $apply  = [];
        $seen   = [];
        $counts = ['agenda' => 0, 'kegiatan' => 0, 'sama' => 0, 'galat' => 0];
        foreach ($items as $it) {
            $row = $it + ['kind' => '', 'status' => '', 'msg' => '', 'target' => ''];
            if ($year && ($it['date'] < $year['start_date'] || $it['date'] > $year['end_date'])) {
                $row['status'] = 'galat';
                $row['msg']    = 'Di luar tahun pelajaran aktif';
                $counts['galat']++;
                $rows[] = $row;

                continue;
            }
            $sem = Period::semesterForDate($it['date']);

            if (self::isTeaching($it)) {
                $row['kind'] = 'agenda';
                $class = null;
                if (preg_match('/kelas\s*(VIII|VII|IX|[789])\s*[-\s]?([A-Z])(?![A-Za-z])/iu', $it['note'], $m)) {
                    $grade = ['7' => 'VII', '8' => 'VIII', '9' => 'IX'][$m[1]] ?? strtoupper($m[1]);
                    $class = $classes[self::classKey($grade . $m[2])] ?? null;
                }
                $subject = null;
                foreach ($subjects as $s) {
                    if (stripos($it['note'], $s['name']) !== false) {
                        $subject = $s;
                        break;
                    }
                }
                if (! $subject && count($taughtS) === 1) {
                    $subject = array_values(array_filter($subjects, static fn ($s) => (int) $s['id'] === $taughtS[0]))[0] ?? null;
                }
                if (! $class || ! $subject) {
                    $row['status'] = 'galat';
                    $row['msg']    = ! $class ? 'Kelas tidak ditemukan di keterangan' : 'Mata pelajaran tidak dikenali';
                    $counts['galat']++;
                    $rows[] = $row;

                    continue;
                }
                if ($taughtC && ! in_array((int) $class['id'], $taughtC, true)) {
                    $row['status'] = 'galat';
                    $row['msg']    = 'Kelas ' . $class['name'] . ' tidak ada di jadwal mengajar Anda';
                    $counts['galat']++;
                    $rows[] = $row;

                    continue;
                }
                $topic = preg_match('/materi\s*[:\-]?\s*(.+)$/iu', $it['note'], $mm) ? trim($mm[1]) : $it['note'];
                $hours = $it['hours'] ?: self::lessonHours($it, $sched, (int) $class['id'], (int) $subject['id']);
                $row['target'] = $class['name'] . ' · ' . $subject['name'] . ($hours ? ' · Jam ke ' . $hours : '');
                $key = 'a|' . $it['date'] . '|' . $class['id'] . '|' . $subject['id'];
                $dup = isset($seen[$key]) || $db->table('teaching_agendas')->where('user_id', $userId)->where('agenda_date', $it['date'])
                    ->where('class_group_id', $class['id'])->where('subject_id', $subject['id'])->where('deleted_at', null)->countAllResults() > 0;
                if ($dup) {
                    $row['status'] = 'sama';
                    $row['msg']    = 'Agenda kelas ini pada tanggal tersebut sudah ada';
                    $counts['sama']++;
                    $rows[] = $row;

                    continue;
                }
                $seen[$key]    = true;
                $row['status'] = 'agenda';
                $row['msg']    = 'Agenda mengajar baru';
                $counts['agenda']++;
                $apply[] = ['agenda', [
                    'user_id' => $userId, 'agenda_date' => $it['date'], 'semester_id' => $sem, 'class_group_id' => (int) $class['id'], 'subject_id' => (int) $subject['id'],
                    'topic' => mb_strimwidth($topic, 0, 200, '…'), 'activities' => $it['note'], 'status' => 'selesai', 'completion' => 'selesai',
                    'lesson_hours' => $hours ?: null, 'remarks' => mb_strimwidth('Impor e-Kinerja' . ($it['start'] ? ' · ' . $it['start'] . '–' . $it['end'] : ''), 0, 255),
                ]];
                $rows[] = $row;

                continue;
            }

            $row['kind'] = 'kegiatan';
            $type        = $it['type'] && isset(Activities::types()[$it['type']]) ? $it['type'] : self::activityType($it);
            $title       = mb_strimwidth($it['note'] !== '' ? $it['note'] : $it['activity'], 0, 150, '…');
            $row['target'] = Activities::types()[$type] ?? $type;
            $key = 'k|' . $it['date'] . '|' . $it['start'] . '|' . mb_strtolower($title);
            $q   = $db->table('teacher_activities')->where('user_id', $userId)->where('activity_date', $it['date'])->where('title', $title);
            $it['start'] ? $q->where('start_time', $it['start'] . ':00') : $q->where('start_time', null);
            if (isset($seen[$key]) || $q->countAllResults() > 0) {
                $row['status'] = 'sama';
                $row['msg']    = 'Kegiatan yang sama sudah ada';
                $counts['sama']++;
                $rows[] = $row;

                continue;
            }
            $seen[$key]    = true;
            $row['status'] = 'kegiatan';
            $row['msg']    = 'Kegiatan baru';
            $counts['kegiatan']++;
            $desc = trim($it['note'] . "\n" . 'e-Kinerja: ' . $it['activity'] . ($it['indicator'] !== '' ? ' · ' . $it['indicator'] : '') . ($it['volume'] !== '' ? ' · volume ' . $it['volume'] : ''));
            $apply[] = ['kegiatan', [
                'user_id' => $userId, 'academic_year_id' => $yid, 'semester_id' => $sem, 'activity_date' => $it['date'], 'activity_type' => $type,
                'title' => $title, 'start_time' => $it['start'] ? $it['start'] . ':00' : null, 'end_time' => $it['end'] ? $it['end'] . ':00' : null,
                'description' => $desc,
            ]];
            $rows[] = $row;
        }

        return ['rows' => $rows, 'counts' => $counts, 'apply' => $apply];
    }

    /** Simpan hasil pratinjau. @return array{agenda: int, kegiatan: int} */
    public static function apply(array $apply): array
    {
        $db  = db_connect();
        $now = date('Y-m-d H:i:s');
        $n   = ['agenda' => 0, 'kegiatan' => 0];
        $db->transException(true)->transStart();
        foreach ($apply as [$kind, $data]) {
            $db->table($kind === 'agenda' ? 'teaching_agendas' : 'teacher_activities')->insert($data + ['created_at' => $now, 'updated_at' => $now]);
            $n[$kind]++;
        }
        $db->transComplete();

        return $n;
    }

    /** Baris data dari sel lembar kerja. @return list<array{date: string, start: ?string, end: ?string, indicator: string, activity: string, note: string, volume: string, type: string, hours: string, line: int}> */
    public static function items(array $cells): array
    {
        $out = [];
        $map = null; // indeks kolom dari baris kepala
        foreach (array_values($cells) as $i => $r) {
            $r = array_map(static fn ($v) => trim((string) $v), array_values($r));
            if ($r && preg_match('/^waktu$/i', $r[0] ?? '')) {
                $map = [];
                foreach ($r as $c => $h) {
                    $h = strtolower($h);
                    $k = str_contains($h, 'indikator') ? 'indicator' : (str_contains($h, 'aktivitas') ? 'activity' : (str_contains($h, 'keterangan') ? 'note'
                        : (str_contains($h, 'volume') ? 'volume' : (str_contains($h, 'jenis') ? 'type' : (str_contains($h, 'jam ke') ? 'hours' : null)))));
                    if ($k) {
                        $map[$k] = $c;
                    }
                }

                continue;
            }
            if (! preg_match('/Tgl\s*:\s*(\d{4}-\d{2}-\d{2})(?:\s*Jam\s*:\s*(\d{1,2})[:.](\d{2})\s*[-–]\s*(\d{1,2})[:.](\d{2}))?/i', $r[0] ?? '', $m)) {
                continue;
            }
            $g    = $map ?? ['indicator' => 1, 'activity' => 2, 'note' => 3, 'volume' => 4];
            $cell = static fn ($k) => isset($g[$k]) ? (string) ($r[$g[$k]] ?? '') : '';
            $out[] = [
                'line' => $i + 1, 'date' => $m[1],
                'start' => isset($m[2]) && $m[2] !== '' ? sprintf('%02d:%02d', $m[2], $m[3]) : null,
                'end' => isset($m[4]) && $m[4] !== '' ? sprintf('%02d:%02d', $m[4], $m[5]) : null,
                'indicator' => $cell('indicator'), 'activity' => $cell('activity'), 'note' => preg_replace('/\s+/', ' ', $cell('note')),
                'volume' => $cell('volume'), 'type' => strtolower($cell('type')), 'hours' => preg_match('/^[0-9][0-9 ,\-–]*$/', $cell('hours')) ? $cell('hours') : '',
            ];
        }

        return $out;
    }

    private static function isTeaching(array $it): bool
    {
        return (bool) preg_match('/mengajar|melatih/i', $it['activity'])
            || ($it['activity'] === '' && preg_match('/^melaksanakan pembelajaran/i', $it['note']));
    }

    /** Jenis kegiatan dari kata kunci aktivitas/keterangan. */
    public static function activityType(array $it): string
    {
        // Keterangan lebih spesifik daripada label aktivitas e-Kinerja (mis. "Membuat Media Pembelajaran / pelatihan …")
        foreach ([mb_strtolower($it['note']), mb_strtolower($it['activity'] . ' ' . $it['note'])] as $t) {
            if ($t !== '' && ($k = self::typeByKeyword($t)) !== null) {
                return $k;
            }
        }

        return 'lainnya';
    }

    private static function typeByKeyword(string $t): ?string
    {
        foreach (['rapat' => '/rapat|mgmp|musyawarah/', 'upacara' => '/upacara|apel/', 'piket' => '/piket/', 'ekskul' => '/ekstrakurikuler|ekskul/',
            'walikelas' => '/wali kelas/', 'diklat' => '/diklat|in.?house|iht\b/', 'pelatihan' => '/pelatihan|workshop|seminar|webinar|bimtek|bimbingan teknis/',
            'lomba' => '/lomba|olimpiade.*pendamping|pendamping.*(lomba|olimpiade)/', 'pendampingan' => '/pendampingan|mendampingi|mpls/',
            'panitia' => '/panitia|pengawas|pengawasan|proktor/', 'dinas_luar' => '/dinas luar|surat tugas/',
            'administrasi' => '/modul|program tahunan|program semester|prota|promes|alur tujuan|kktp|kriteria ketercapaian|bahan ajar|daftar hadir|laporan|media pembelajaran|rpp|silabus/'] as $k => $re) {
            if (preg_match($re, $t) && isset(Activities::types()[$k])) {
                return $k;
            }
        }

        return null;
    }

    /** Jam pelajaran: dari jadwal guru (hari, kelas, mapel), atau dari slot jam pelajaran yang beririsan dengan jam kegiatan. */
    private static function lessonHours(array $it, array $sched, int $classId, int $subjectId): string
    {
        $dow = (int) date('N', strtotime($it['date']));
        foreach ($sched as $s) {
            if ((int) $s['day_of_week'] === $dow && (int) $s['class_group_id'] === $classId && (int) $s['subject_id'] === $subjectId && $s['lesson_hours']) {
                return (string) $s['lesson_hours'];
            }
        }
        if (! $it['start'] || ! $it['end']) {
            return '';
        }
        $slots = db_connect()->table('time_slots')->select('shift, start_time, end_time, lesson_no')->where('academic_year_id', (int) Period::yearId())
            ->where('day_of_week', $dow)->where('kind', 'pelajaran')->where('lesson_no IS NOT NULL', null, false)->orderBy('start_time')->get()->getResultArray();
        $min   = static fn ($t) => (int) substr($t, 0, 2) * 60 + (int) substr($t, 3, 2);
        [$a, $b] = [$min($it['start']), $min($it['end'])];
        $best  = [];
        foreach ($slots as $s) {
            [$x, $y] = [$min($s['start_time']), $min($s['end_time'])];
            if (min($b, $y) - max($a, $x) >= ($y - $x) / 2) { // beririsan minimal setengah jam pelajaran
                $best[$s['shift']][] = (int) $s['lesson_no'];
            }
        }
        if (! $best) {
            return '';
        }
        uasort($best, static fn ($p, $q) => count($q) <=> count($p));
        $nos = array_values(array_unique(reset($best)));
        sort($nos);

        return count($nos) > 1 && end($nos) - $nos[0] === count($nos) - 1 ? $nos[0] . '-' . end($nos) : implode(',', $nos);
    }

    private static function classKey(string $name): string
    {
        return strtoupper(preg_replace('/[^A-Za-z0-9]/', '', $name));
    }

    // ---------------------------------------------------------------- Cadangan bulanan (format sama → dapat diimpor kembali)

    /** @return list<list<string|int|null>> baris lembar kerja */
    public static function backupRows(int $userId, string $month): array
    {
        $db    = db_connect();
        $first = $month . '-01';
        $last  = date('Y-m-t', strtotime($first));
        $user  = $db->table('users')->select('name')->where('id', $userId)->get()->getRowArray();
        $ag    = $db->table('teaching_agendas a')->select('a.agenda_date, a.topic, a.lesson_hours, a.class_group_id, a.subject_id, cg.name AS class_name, s.name AS subject_name')
            ->join('class_groups cg', 'cg.id = a.class_group_id')->join('subjects s', 's.id = a.subject_id')
            ->where('a.user_id', $userId)->where('a.deleted_at', null)->where('a.agenda_date >=', $first)->where('a.agenda_date <=', $last)
            ->orderBy('a.agenda_date')->orderBy('a.lesson_hours')->get()->getResultArray();
        $act   = $db->table('teacher_activities')->where('user_id', $userId)->where('activity_date >=', $first)->where('activity_date <=', $last)
            ->orderBy('activity_date')->orderBy('start_time')->get()->getResultArray();
        $head  = ['WAKTU', 'INDIKATOR RENCANA KINERJA', 'AKTIVITAS', 'KETERANGAN', 'VOLUME', 'JAM KE', 'JENIS (kode)'];
        $rows  = [
            ['CADANGAN AGENDA & KEGIATAN — ' . strtoupper(id_months()[(int) substr($month, 5, 2)] . ' ' . substr($month, 0, 4))],
            [],
            ['NAMA', ': ' . ($user['name'] ?? '')],
            ['DIBUAT', ': ' . date('Y-m-d H:i')],
            [],
            ['A. AGENDA MENGAJAR'],
            [],
            $head,
        ];
        $sched = [];
        foreach ($db->table('teaching_schedules')->select('day_of_week, class_group_id, subject_id, start_time, end_time')->where('user_id', $userId)
            ->where('academic_year_id', (int) Period::yearId())->orderBy('start_time')->get()->getResultArray() as $sc) {
            $sched[$sc['day_of_week'] . '|' . $sc['class_group_id'] . '|' . $sc['subject_id']] ??= [substr($sc['start_time'], 0, 5), substr($sc['end_time'], 0, 5)];
        }
        foreach ($ag as $a) {
            // Jam: dari jadwal mengajar (hari, kelas, mapel); bila tidak ada, dari slot "jam ke"
            [$s, $e] = $sched[date('N', strtotime($a['agenda_date'])) . '|' . $a['class_group_id'] . '|' . $a['subject_id']]
                ?? self::hoursToTime($a['agenda_date'], (string) $a['lesson_hours']);
            $rows[] = ['Tgl: ' . $a['agenda_date'] . ($s ? ' Jam: ' . $s . '-' . $e : ''), 'Laporan pelaksanaan pembelajaran', self::TEACH_LABEL,
                'Melaksanakan Pembelajaran Kelas ' . $a['class_name'] . ' ' . $a['subject_name'] . ' Materi ' . $a['topic'], 1, (string) $a['lesson_hours'], ''];
        }
        $rows[] = [];
        $rows[] = ['B. KEGIATAN DI LUAR KBM'];
        $rows[] = [];
        $rows[] = $head;
        $types  = Activities::types();
        foreach ($act as $k) {
            $rows[] = ['Tgl: ' . $k['activity_date'] . ($k['start_time'] ? ' Jam: ' . substr($k['start_time'], 0, 5) . '-' . substr((string) ($k['end_time'] ?: $k['start_time']), 0, 5) : ''),
                '', $types[$k['activity_type']] ?? $k['activity_type'], $k['title'], 1, '', $k['activity_type']];
        }

        return $rows;
    }

    /** Jam mulai–selesai dari "jam ke" pada hari tersebut (slot jam pelajaran). @return array{0: ?string, 1: ?string} */
    private static function hoursToTime(string $date, string $hours): array
    {
        if (! preg_match_all('/\d+/', $hours, $m)) {
            return [null, null];
        }
        $nos = array_map('intval', $m[0]);
        if (str_contains($hours, '-') && count($nos) === 2) {
            $nos = range(min($nos), max($nos));
        }
        $rows = db_connect()->table('time_slots')->select('shift, start_time, end_time')->where('academic_year_id', (int) Period::yearId())
            ->where('day_of_week', (int) date('N', strtotime($date)))->where('kind', 'pelajaran')->whereIn('lesson_no', $nos)->orderBy('start_time')->get()->getResultArray();
        if (! $rows) {
            return [null, null];
        }
        $shift = $rows[0]['shift'];
        $rows  = array_values(array_filter($rows, static fn ($r) => $r['shift'] === $shift));

        return [substr($rows[0]['start_time'], 0, 5), substr(end($rows)['end_time'], 0, 5)];
    }
}
