<?php

namespace App\Database\Migrations;

use App\Libraries\SchemaRepair;
use CodeIgniter\Database\Migration;

/**
 * v0.10.0 — pengaturan Daftar Nilai (Rekap & Grafik, Nilai per jenjang, Per kelas):
 * bobot Formatif/ASTS/ASAS & KKTP batas tuntas per guru, mapel, tahun pelajaran. Dibuat tanpa foreign key.
 */
class GradeSheetSettings extends Migration
{
    public function up()
    {
        SchemaRepair::ensure('grade_sheet_settings', $this->forge, $this->db);
    }

    public function down()
    {
        $this->forge->dropTable('grade_sheet_settings', true);
    }
}
