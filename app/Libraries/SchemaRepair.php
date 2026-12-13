<?php

namespace App\Libraries;

use RuntimeException;

/**
 * Pemeriksa & perbaikan struktur database: mendeteksi tabel aplikasi yang hilang
 * (mis. migrasi tercatat selesai di hosting padahal tabelnya tidak terbuat) dan membuatnya kembali.
 */
final class SchemaRepair
{
    /** Definisi tabel yang dapat dibuat ulang otomatis (tanpa foreign key agar diterima semua server). */
    public const TEACHER_ACTIVITIES = [
        'id'               => ['type' => 'INT', 'constraint' => 11, 'auto_increment' => true],
        'user_id'          => ['type' => 'INT', 'constraint' => 11],
        'academic_year_id' => ['type' => 'INT', 'constraint' => 11],
        'semester_id'      => ['type' => 'INT', 'constraint' => 11, 'null' => true],
        'activity_date'    => ['type' => 'DATE'],
        'activity_type'    => ['type' => 'VARCHAR', 'constraint' => 20],
        'title'            => ['type' => 'VARCHAR', 'constraint' => 150],
        'start_time'       => ['type' => 'TIME', 'null' => true],
        'end_time'         => ['type' => 'TIME', 'null' => true],
        'location'         => ['type' => 'VARCHAR', 'constraint' => 150, 'null' => true],
        'description'      => ['type' => 'TEXT', 'null' => true],
        'material_file'    => ['type' => 'VARCHAR', 'constraint' => 120, 'null' => true],
        'material_name'    => ['type' => 'VARCHAR', 'constraint' => 180, 'null' => true],
        'material_size'    => ['type' => 'INT', 'constraint' => 11, 'null' => true],
        'created_at'       => ['type' => 'DATETIME', 'null' => true],
        'updated_at'       => ['type' => 'DATETIME', 'null' => true],
    ];

    public const STUDENT_FOLLOWUPS = [
        'id'               => ['type' => 'INT', 'constraint' => 11, 'auto_increment' => true],
        'user_id'          => ['type' => 'INT', 'constraint' => 11],
        'student_id'       => ['type' => 'INT', 'constraint' => 11],
        'academic_year_id' => ['type' => 'INT', 'constraint' => 11],
        'semester_id'      => ['type' => 'INT', 'constraint' => 11, 'null' => true],
        'subject_id'       => ['type' => 'INT', 'constraint' => 11, 'null' => true],
        'kind'             => ['type' => 'VARCHAR', 'constraint' => 20],
        'followup_date'    => ['type' => 'DATE', 'null' => true],
        'note'             => ['type' => 'TEXT', 'null' => true],
        'status'           => ['type' => 'VARCHAR', 'constraint' => 10, 'default' => 'rencana'],
        'created_at'       => ['type' => 'DATETIME', 'null' => true],
        'updated_at'       => ['type' => 'DATETIME', 'null' => true],
    ];

    /** Pengaturan daftar nilai (bobot Formatif/ASTS/ASAS & KKTP batas tuntas) per guru, mapel, tahun. */
    public const GRADE_SHEET_SETTINGS = [
        'id'               => ['type' => 'INT', 'constraint' => 11, 'auto_increment' => true],
        'user_id'          => ['type' => 'INT', 'constraint' => 11],
        'subject_id'       => ['type' => 'INT', 'constraint' => 11],
        'academic_year_id' => ['type' => 'INT', 'constraint' => 11],
        'w_formatif'       => ['type' => 'DECIMAL', 'constraint' => '5,2', 'default' => 50],
        'w_asts'           => ['type' => 'DECIMAL', 'constraint' => '5,2', 'default' => 25],
        'w_asas'           => ['type' => 'DECIMAL', 'constraint' => '5,2', 'default' => 25],
        'kktp'             => ['type' => 'DECIMAL', 'constraint' => '5,2', 'default' => 78],
        'updated_at'       => ['type' => 'DATETIME', 'null' => true],
    ];

    /** Tabel yang bisa diperbaiki otomatis → [definisi kolom, indeks]. */
    private const REPAIRABLE = ['teacher_activities', 'student_followups', 'grade_sheet_settings'];

    /** Kolom tambahan yang wajib ada: tabel → [kolom => definisi]. */
    private const COLUMNS = [
        'assessment_scores' => [
            'remedial' => ['type' => 'DECIMAL', 'constraint' => '6,2', 'null' => true],
        ],
        'grading_configs' => [
            'w_formatif' => ['type' => 'DECIMAL', 'constraint' => '5,2', 'null' => true],
            'w_asts'     => ['type' => 'DECIMAL', 'constraint' => '5,2', 'null' => true],
            'w_asas'     => ['type' => 'DECIMAL', 'constraint' => '5,2', 'null' => true],
            'kktp'       => ['type' => 'DECIMAL', 'constraint' => '5,2', 'null' => true],
            'grade_level' => ['type' => 'SMALLINT', 'null' => true], // bobot khusus satu jenjang
        ],
    ];

    public static function hasColumn(string $table, string $column, $db = null): bool
    {
        $db ??= db_connect();
        $db->resetDataCache();

        return in_array($column, $db->getFieldNames($table), true);
    }

    /** Tambahkan kolom yang belum ada. @return list<string> "tabel.kolom" yang dibuat */
    public static function ensureColumns($forge = null, $db = null): array
    {
        $db    ??= db_connect();
        $forge ??= \Config\Database::forge($db);
        $made = [];
        foreach (self::COLUMNS as $table => $cols) {
            foreach ($cols as $name => $def) {
                if (self::hasColumn($table, $name, $db)) {
                    continue;
                }
                $forge->addColumn($table, [$name => $def]);
                if (! self::hasColumn($table, $name, $db)) {
                    $err = $db->error();

                    throw new RuntimeException('Kolom ' . $table . '.' . $name . ' gagal dibuat' . (! empty($err['message']) ? ': ' . $err['message'] : '.'));
                }
                $made[] = $table . '.' . $name;
            }
        }
        $db->resetDataCache();
        Remedial::reset();

        return $made;
    }

    private static function definition(string $table): array
    {
        return match ($table) {
            'teacher_activities' => [self::TEACHER_ACTIVITIES, [['user_id', 'activity_date'], 'academic_year_id']],
            'student_followups'  => [self::STUDENT_FOLLOWUPS, [['student_id', 'academic_year_id'], 'user_id']],
            'grade_sheet_settings' => [self::GRADE_SHEET_SETTINGS, [['user_id', 'subject_id', 'academic_year_id']]],
        };
    }

    /** Buat tabel aplikasi (tanpa foreign key) bila belum ada; galat dari server ditampilkan apa adanya. */
    public static function ensure(string $table, $forge = null, $db = null): bool
    {
        $db    ??= db_connect();
        $forge ??= \Config\Database::forge($db);
        if (self::has($table, $db)) {
            return false;
        }
        [$fields, $keys] = self::definition($table);
        $forge->addField($fields);
        $forge->addPrimaryKey('id');
        foreach ($keys as $k) {
            $forge->addKey($k);
        }
        try {
            $ok = $forge->createTable($table, true);
        } catch (\Throwable $e) {
            throw new RuntimeException('Tabel ' . $table . ' gagal dibuat: ' . $e->getMessage(), 0, $e);
        }
        if ($ok === false || ! self::has($table, $db)) {
            $err = $db->error();

            throw new RuntimeException('Tabel ' . $table . ' gagal dibuat' . (! empty($err['message']) ? ': ' . $err['message'] : '.'));
        }

        return true;
    }

    private static function tables($db): array
    {
        $db->resetDataCache();

        return $db->listTables();
    }

    public static function has(string $table, $db = null): bool
    {
        $db ??= db_connect();

        return in_array($db->prefixTable($table), self::tables($db), true);
    }

    /**
     * Tabel yang dapat diperbaiki tetapi tidak ada (hanya dicek bila migrasinya sudah tercatat
     * atau tabel memang diharapkan ada oleh versi ini).
     *
     * @return list<string>
     */
    public static function missing($db = null): array
    {
        $db ??= db_connect();
        try {
            $all = self::tables($db);
        } catch (\Throwable $e) {
            return [];
        }

        $missing = array_values(array_filter(self::REPAIRABLE, static fn ($t) => ! in_array($db->prefixTable($t), $all, true)));
        foreach (self::COLUMNS as $table => $cols) {
            if (in_array($db->prefixTable($table), $all, true)) {
                foreach (array_diff(array_keys($cols), $db->getFieldNames($table)) as $c) {
                    $missing[] = $table . '.' . $c;
                }
            }
        }

        return $missing;
    }

    /** Buat tabel teacher_activities bila belum ada; galat dari server ditampilkan apa adanya. */
    public static function ensureTeacherActivities($forge = null, $db = null): bool
    {
        $db    ??= db_connect();
        $forge ??= \Config\Database::forge($db);
        if (self::has('teacher_activities', $db)) {
            return false;
        }
        $forge->addField(self::TEACHER_ACTIVITIES);
        $forge->addPrimaryKey('id');
        $forge->addKey(['user_id', 'activity_date']);
        $forge->addKey('academic_year_id');
        try {
            $ok = $forge->createTable('teacher_activities', true);
        } catch (\Throwable $e) {
            throw new RuntimeException('Tabel teacher_activities gagal dibuat: ' . $e->getMessage(), 0, $e);
        }
        if ($ok === false || ! self::has('teacher_activities', $db)) {
            $err = $db->error();

            throw new RuntimeException('Tabel teacher_activities gagal dibuat' . (! empty($err['message']) ? ': ' . $err['message'] : '.'));
        }

        return true;
    }

    /** Perbaiki semua tabel yang hilang. @return list<string> tabel yang dibuat */
    public static function repair(): array
    {
        $made = [];
        $missing = self::missing();
        foreach ($missing as $t) {
            if (! str_contains($t, '.') && self::ensure($t)) {
                $made[] = $t;
            }
        }
        if (array_filter($missing, static fn ($t) => str_contains($t, '.'))) {
            $made = array_merge($made, self::ensureColumns());
            GradeSheet::convertLegacy();
        }

        return $made;
    }
}
