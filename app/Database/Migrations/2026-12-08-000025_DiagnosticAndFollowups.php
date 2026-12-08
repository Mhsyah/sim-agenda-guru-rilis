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
        if (! $this->db->tableExists('student_followups')) {
            $this->forge->addField([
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
            ]);
            $this->forge->addKey('id', true);
            $this->forge->addKey(['student_id', 'academic_year_id']);
            $this->forge->addKey('user_id');
            $this->forge->addForeignKey('student_id', 'students', 'id', 'CASCADE', 'CASCADE');
            $this->forge->addForeignKey('user_id', 'users', 'id', 'CASCADE', 'CASCADE');
            $this->forge->createTable('student_followups', true);
        }
    }

    public function down()
    {
        $this->forge->dropTable('student_followups', true);
        $this->db->table('assessment_types')->where('code', 'DIAG')->delete();
    }
}
