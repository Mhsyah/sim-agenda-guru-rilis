<?php

namespace App\Libraries;

use App\Models\EnrollmentModel;
use App\Models\GradingConfigModel;

/** Data dasar rekap: pengaturan bobot yang berlaku & daftar siswa kelas. Perhitungannya di GradeSheet. */
final class RecapService
{
    /** Konfigurasi aktif: spesifik kelas lebih dulu, lalu konfigurasi "semua kelas". */
    public static function resolveConfig(int $yearId, int $semesterId, int $classId, int $subjectId, ?int $userId = null): ?array
    {
        $userId ??= Auth::id();
        $base = static fn () => (new GradingConfigModel())->where('user_id', $userId)->where('academic_year_id', $yearId)
            ->where('semester_id', $semesterId)->where('subject_id', $subjectId)->where('is_active', 1);

        return $base()->where('class_group_id', $classId)->first()
            ?? $base()->where('class_group_id', null)->first();
    }

    public static function enrolledStudents(int $classId): array
    {
        return (new EnrollmentModel())
            ->select('s.id, s.nis, s.nisn, s.full_name, s.gender, s.is_pdbk, s.pdbk_type, s.pdbk_note')
            ->join('students s', 's.id = student_enrollments.student_id')
            ->where('student_enrollments.class_group_id', $classId)
            ->where('student_enrollments.status', 'aktif')
            ->where('s.deleted_at', null)
            ->orderBy('s.full_name', 'ASC')
            ->findAll();
    }
}
