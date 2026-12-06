<?php

namespace App\Database\Migrations;

use App\Libraries\AtpOrder;
use CodeIgniter\Database\Migration;

/**
 * v0.6.0
 * - Satu asesmen dapat mengukur lebih dari satu TP (tabel penghubung assessment_objectives).
 *   TP lama (assessments.learning_objective_id) disalin; kolom lama tetap diisi TP pertama.
 * - Urutan ATP mengikuti kode TP: semua kelompok dinomori ulang secara alami (TP-7.1, 7.2, … 7.10).
 */
class AssessmentObjectives extends Migration
{
    public function up()
    {
        if (! $this->db->tableExists('assessment_objectives')) {
            $this->forge->addField([
                'id'                    => ['type' => 'INT', 'constraint' => 11, 'auto_increment' => true],
                'assessment_id'         => ['type' => 'INT', 'constraint' => 11],
                'learning_objective_id' => ['type' => 'INT', 'constraint' => 11],
            ]);
            $this->forge->addKey('id', true);
            $this->forge->addUniqueKey(['assessment_id', 'learning_objective_id']);
            $this->forge->addKey('learning_objective_id');
            $this->forge->addForeignKey('assessment_id', 'assessments', 'id', 'CASCADE', 'CASCADE');
            $this->forge->addForeignKey('learning_objective_id', 'learning_objectives', 'id', 'CASCADE', 'CASCADE');
            $this->forge->createTable('assessment_objectives', true);
        }

        $ao = $this->db->prefixTable('assessment_objectives');
        $as = $this->db->prefixTable('assessments');
        $lo = $this->db->prefixTable('learning_objectives');
        $this->db->query("INSERT IGNORE INTO {$ao} (assessment_id, learning_objective_id)
            SELECT a.id, a.learning_objective_id FROM {$as} a JOIN {$lo} l ON l.id = a.learning_objective_id WHERE a.learning_objective_id IS NOT NULL");

        // Urutan ATP mengikuti kode TP
        foreach ($this->db->table('learning_objectives')->distinct()->select('academic_year_id, subject_id')->where('deleted_at', null)->get()->getResultArray() as $g) {
            AtpOrder::renumber((int) $g['academic_year_id'], (int) $g['subject_id']);
        }
    }

    public function down()
    {
        $this->forge->dropTable('assessment_objectives', true);
    }
}
