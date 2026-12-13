<?php

namespace App\Database\Migrations;

use App\Libraries\SchemaRepair;
use CodeIgniter\Database\Migration;

/** v0.12.0: Bobot Nilai per jenjang (grading_configs.grade_level; kosong = semua kelas atau khusus satu kelas). */
class WeightsPerGradeLevel extends Migration
{
    public function up()
    {
        SchemaRepair::ensureColumns($this->forge, $this->db);
    }

    public function down()
    {
        $this->forge->dropColumn('grading_configs', 'grade_level');
    }
}
