<?php

namespace App\Database\Migrations;

use App\Libraries\GradeSheet;
use App\Libraries\SchemaRepair;
use CodeIgniter\Database\Migration;

/**
 * v0.11.0 — satu pengaturan Bobot Nilai (Formatif, ASTS, ASAS, KKTP) dan nilai remedial.
 *
 * - grading_configs: w_formatif, w_asts, w_asas, kktp; assessment_scores: remedial.
 * - Bobot lama per jenis asesmen dikonversi: Tugas + UH → Formatif, ATS → ASTS, AAS → ASAS.
 * - Pengaturan yang pernah disimpan di panel Rekap Nilai (v0.10) diutamakan supaya hasil rekap tidak berubah.
 * Data lama (grading_config_items, grade_sheet_settings) tidak dihapus.
 */
class UnifiedWeightsAndRemedial extends Migration
{
    public function up()
    {
        SchemaRepair::ensureColumns($this->forge, $this->db);
        GradeSheet::convertLegacy($this->db);
    }

    public function down()
    {
        $this->forge->dropColumn('grading_configs', ['w_formatif', 'w_asts', 'w_asas', 'kktp']);
        $this->forge->dropColumn('assessment_scores', 'remedial');
    }
}
