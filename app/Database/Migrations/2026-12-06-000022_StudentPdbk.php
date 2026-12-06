<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/** Penanda Peserta Didik Berkebutuhan Khusus (PDBK/ABK) + keterangan kebutuhan. */
class StudentPdbk extends Migration
{
    public function up()
    {
        $fields = $this->db->getFieldNames('students');
        $add    = [];
        if (! in_array('is_pdbk', $fields, true)) {
            $add['is_pdbk'] = ['type' => 'SMALLINT', 'null' => false, 'default' => 0];
        }
        if (! in_array('pdbk_note', $fields, true)) {
            $add['pdbk_note'] = ['type' => 'VARCHAR', 'constraint' => 150, 'null' => true];
        }
        if ($add) {
            $this->forge->addColumn('students', $add);
        }
    }

    public function down()
    {
        $this->forge->dropColumn('students', ['is_pdbk', 'pdbk_note']);
    }
}
