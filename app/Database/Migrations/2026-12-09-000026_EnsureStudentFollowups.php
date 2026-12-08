<?php

namespace App\Database\Migrations;

use App\Libraries\SchemaRepair;
use CodeIgniter\Database\Migration;

/**
 * Perbaikan v0.9.1: pastikan tabel student_followups ada.
 * Di sebagian hosting migrasi v0.9.0 tercatat selesai padahal tabelnya tidak terbuat (foreign key ditolak).
 * Tabel dibuat tanpa foreign key; bila server tetap menolak, galat aslinya ditampilkan.
 */
class EnsureStudentFollowups extends Migration
{
    public function up()
    {
        SchemaRepair::ensure('student_followups', $this->forge, $this->db);
    }

    public function down()
    {
        // Tabel dikelola migrasi DiagnosticAndFollowups; tidak dihapus di sini.
    }
}
