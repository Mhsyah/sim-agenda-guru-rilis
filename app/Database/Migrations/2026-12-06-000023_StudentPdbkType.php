<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/** Jenis/kriteria PDBK (lamban belajar, autis, …) untuk penanda berwarna. */
class StudentPdbkType extends Migration
{
    public function up()
    {
        if (! in_array('pdbk_type', $this->db->getFieldNames('students'), true)) {
            $this->forge->addColumn('students', ['pdbk_type' => ['type' => 'VARCHAR', 'constraint' => 30, 'null' => true]]);
        }
    }

    public function down()
    {
        $this->forge->dropColumn('students', 'pdbk_type');
    }
}
