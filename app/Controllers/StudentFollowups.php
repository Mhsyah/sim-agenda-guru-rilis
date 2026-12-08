<?php

namespace App\Controllers;

use App\Libraries\Audit;
use App\Libraries\Auth;
use App\Libraries\Lookup;
use App\Libraries\Period;
use App\Libraries\StudentAttention;

/** Rencana tindak lanjut untuk siswa yang perlu perhatian (remedial, pengayaan, konseling, …). */
class StudentFollowups extends BaseController
{
    public function new()
    {
        $student = $this->student((int) $this->request->getGet('student_id'));
        $data    = ['student' => $student, 'subjects' => $this->subjects(), 'subjectId' => (int) $this->request->getGet('subject_id'), 'back' => $this->backUrl()];
        if ($this->request->isAJAX()) {
            return view('followups/form', $data + ['inDialog' => true]);
        }

        return $this->render('assessments/import_page', ['title' => 'Rencana Tindak Lanjut', 'inner' => view('followups/form', $data + ['inDialog' => false])]);
    }

    public function create()
    {
        $student = $this->student((int) $this->request->getPost('student_id'));
        $kind    = (string) $this->request->getPost('kind');
        $date    = (string) $this->request->getPost('followup_date');
        $note    = trim((string) $this->request->getPost('note'));
        $subId   = (int) $this->request->getPost('subject_id');
        $back    = $this->backUrl();
        if (! isset(StudentAttention::KINDS[$kind]) || ($date !== '' && ! preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) || mb_strlen($note) > 2000) {
            return redirect()->to($back)->with('error', 'Periksa isian rencana tindak lanjut (jenis, tanggal, catatan maks. 2000 karakter).');
        }
        $data = [
            'user_id' => (int) Auth::id(), 'student_id' => (int) $student['id'], 'academic_year_id' => (int) Period::yearId(), 'semester_id' => Period::semesterForDate($date ?: date('Y-m-d')),
            'subject_id' => isset($this->subjects()[$subId]) ? $subId : null, 'kind' => $kind, 'followup_date' => $date ?: null, 'note' => $note ?: null,
            'status' => 'rencana', 'created_at' => date('Y-m-d H:i:s'), 'updated_at' => date('Y-m-d H:i:s'),
        ];
        db_connect()->table('student_followups')->insert($data);
        Audit::log('create', 'student_followup', (int) db_connect()->insertID(), null, array_diff_key($data, ['created_at' => 1, 'updated_at' => 1]));

        return redirect()->to($back)->with('success', 'Rencana tindak lanjut untuk ' . $student['full_name'] . ' disimpan.');
    }

    public function toggle(int $id)
    {
        $f = $this->own($id);
        $st = $f['status'] === 'selesai' ? 'rencana' : 'selesai';
        db_connect()->table('student_followups')->where('id', $id)->update(['status' => $st, 'updated_at' => date('Y-m-d H:i:s')]);
        Audit::log('update', 'student_followup', $id, ['status' => $f['status']], ['status' => $st]);

        return redirect()->to($this->backUrl())->with('success', $st === 'selesai' ? 'Tindak lanjut ditandai selesai.' : 'Tindak lanjut dibuka kembali.');
    }

    public function delete(int $id)
    {
        $f = $this->own($id);
        db_connect()->table('student_followups')->where('id', $id)->delete();
        Audit::log('delete', 'student_followup', $id, $f, null);

        return redirect()->to($this->backUrl())->with('success', 'Rencana tindak lanjut dihapus.');
    }

    /** Siswa yang boleh diberi tindak lanjut: guru → siswa di kelas yang diajarnya; admin → semua siswa aktif. */
    private function student(int $id): array
    {
        // Dihitung dulu: kueri lain di tengah penyusunan kueri beralias merusak awalan tabel
        $yid     = (int) Period::yearId();
        $allowed = Auth::isTeacher() ? (array_map('intval', array_keys(Lookup::teachingClasses())) ?: [0]) : null;
        $q = db_connect()->table('students s')->select('s.id, s.full_name, s.nis, cg.name AS class_name')
            ->join('student_enrollments e', 'e.student_id = s.id AND e.academic_year_id = ' . $yid)
            ->join('class_groups cg', 'cg.id = e.class_group_id')->where('s.id', $id)->where('s.deleted_at', null);
        if ($allowed !== null) {
            $q->whereIn('e.class_group_id', $allowed);
        }
        $row = $q->get()->getRowArray();
        if (! $row) {
            throw \CodeIgniter\Exceptions\PageNotFoundException::forPageNotFound('Siswa tidak ditemukan.');
        }

        return $row;
    }

    /** Hanya pembuat (atau admin) yang dapat mengubah/menghapus. */
    private function own(int $id): array
    {
        $f = db_connect()->table('student_followups')->where('id', $id)->get()->getRowArray();
        if (! $f || (! Auth::isAdmin() && (int) $f['user_id'] !== (int) Auth::id())) {
            throw \CodeIgniter\Exceptions\PageNotFoundException::forPageNotFound();
        }

        return $f;
    }

    private function subjects(): array
    {
        return Auth::isTeacher() ? Lookup::teachingSubjects() : Lookup::subjects(false);
    }

    /** Kembali ke halaman asal di aplikasi ini saja. */
    private function backUrl(): string
    {
        $b = (string) ($this->request->getPost('back') ?? $this->request->getGet('back') ?? '');

        return preg_match('~^/?reports/attention(\?[A-Za-z0-9_=&%\-]*)?$~', ltrim($b, '/')) ? site_url(ltrim($b, '/')) : site_url('reports/attention');
    }
}
