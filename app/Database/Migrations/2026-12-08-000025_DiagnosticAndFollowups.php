<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/**
 * v0.9.0
 * - Jenis asesmen "DIAG" (Asesmen Diagnostik/awal): mengenali kesiapan murid, tidak dihitung ke nilai akhir & ketercapaian.
 * - Tabel student_followups: rencana tindak lanjut untuk siswa yang perlu perhatian (remedial, pengayaan, konseling, …).
 */
class DiagnosticAndFollowups extends Migration
{
    public function up()
    {
        if (! $this->db->table('assessment_types')->where('code', 'DIAG')->countAllResults()) {
            $this->db->table('assessment_types')->insert(['code' => 'DIAG', 'name' => 'Asesmen Diagnostik (awal)', 'is_active' => 1, 'sort_order' => 9]);
        }
        // Tanpa foreign key: sebagian hosting (MariaDB) menolak FK sehingga tabel tidak terbuat
        \App\Libraries\SchemaRepair::ensure('student_followups', $this->forge, $this->db);
    }

    public function down()
    {
        $this->forge->dropTable('student_followups', true);
        $this->db->table('assessment_types')->where('code', 'DIAG')->delete();
    }
}
