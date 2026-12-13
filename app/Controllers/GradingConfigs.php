<?php

namespace App\Controllers;

use App\Libraries\Audit;
use App\Libraries\Auth;
use App\Libraries\GradeSheet;
use App\Libraries\Lookup;
use App\Libraries\Period;
use App\Models\AssessmentModel;
use App\Models\GradingConfigModel;
use App\Models\ScoreModel;
use CodeIgniter\Exceptions\PageNotFoundException;

/**
 * Bobot Nilai: satu-satunya tempat mengatur bobot Formatif/ASTS/ASAS dan KKTP, per guru, mapel,
 * semester, untuk semua kelas atau khusus satu kelas. Dipakai semua rekap & ekspor.
 */
class GradingConfigs extends BaseController
{
    /** Kolom bobot → [label, keterangan]. */
    public const PARTS = [
        'w_formatif' => ['Rata-rata Formatif', 'Rata-rata nilai per TP dari Tugas Harian dan UH'],
        'w_asts'     => ['ASTS (Sumatif Tengah Semester)', 'Asesmen jenis ATS; nilai dipakai = murni atau remedial'],
        'w_asas'     => ['ASAS (Sumatif Akhir Semester)', 'Asesmen jenis AAS; nilai dipakai = murni atau remedial'],
    ];

    public function index()
    {
        if ($r = $this->requirePeriod()) {
            return $r;
        }
        $rows = (new GradingConfigModel())
            ->select('grading_configs.*, s.name AS subject_name, cg.name AS class_name')
            ->join('subjects s', 's.id = grading_configs.subject_id')
            ->join('class_groups cg', 'cg.id = grading_configs.class_group_id', 'left')
            ->where('grading_configs.user_id', Auth::id())
            ->where('grading_configs.academic_year_id', Period::yearId())
            ->where('grading_configs.semester_id', Period::semesterId())
            ->orderBy('s.name', 'ASC')->orderBy('cg.name', 'ASC')->findAll();
        $covered = [];
        foreach ($rows as &$r) {
            $r['set']   = GradeSheet::ofConfig($r);
            $r['total'] = GradeSheet::totalWeight($r['set']);
            if ((int) $r['is_active'] && ! $r['class_group_id']) {
                $covered[(int) $r['subject_id']] = true;
            }
        }
        unset($r);

        return $this->render('grading/index', ['title' => 'Bobot Nilai', 'rows' => $rows,
            'uncovered' => array_diff_key(Lookup::teachingSubjects(), $covered)]);
    }

    public function new()
    {
        if ($r = $this->requirePeriod()) {
            return $r;
        }

        return $this->form(null);
    }

    public function edit(int $id)
    {
        return $this->form($this->find($id));
    }

    private function find(int $id): array
    {
        $row = (new GradingConfigModel())->where('user_id', Auth::id())->find($id);
        if (! $row) {
            throw PageNotFoundException::forPageNotFound();
        }

        return $row;
    }

    private function form(?array $row)
    {
        $subjects = Lookup::teachingSubjects();
        $sid      = (int) $this->request->getGet('subject_id');

        return $this->render('grading/form', [
            'title'       => $row ? 'Ubah Bobot Nilai' : 'Tambah Bobot Nilai',
            'row'         => $row,
            'set'         => $row ? GradeSheet::ofConfig($row) : GradeSheet::DEFAULTS,
            'subjects'    => $subjects,
            'subjectId'   => (int) ($row['subject_id'] ?? (isset($subjects[$sid]) ? $sid : array_key_first($subjects))),
            'classes'     => Lookup::teachingClasses(isset($row['class_group_id']) ? (int) $row['class_group_id'] : null),
            'needConfirm' => (bool) session('needConfirm'),
            'hasScores'   => $row ? $this->scoresInScope($row) > 0 : false,
        ]);
    }

    public function create()
    {
        return $this->save(null);
    }

    public function update(int $id)
    {
        return $this->save($this->find($id));
    }

    private function save(?array $old)
    {
        $subjects = array_keys(Lookup::teachingSubjects());
        if ($old) {
            $subjects[] = (int) $old['subject_id'];
        }
        $rules = [
            'name'           => ['label' => 'Nama', 'rules' => 'required|max_length[100]'],
            'subject_id'     => ['label' => 'Mata pelajaran', 'rules' => 'required|in_list[' . implode(',', $subjects ?: [0]) . ']', 'errors' => ['in_list' => 'Pilih mapel yang Anda ajarkan.']],
            // "Semua kelas" (kosong) atau kelas yang diajar
            'class_group_id' => ['label' => 'Kelas', 'rules' => 'permit_empty|in_list[' . implode(',', array_keys(Lookup::teachingClasses(isset($old['class_group_id']) ? (int) $old['class_group_id'] : null)) ?: [0]) . ']',
                'errors' => ['in_list' => 'Pilih kelas yang Anda ajar.']],
        ];
        if (! $this->validate($rules)) {
            return $this->back('Periksa kembali isian yang ditandai.', $this->validator->getErrors());
        }

        $set = [];
        foreach (array_map(static fn ($p) => 'Bobot ' . $p[0], self::PARTS) + ['kktp' => 'KKTP'] as $k => $label) {
            $raw = str_replace(',', '.', trim((string) $this->request->getPost($k)));
            $raw = $raw === '' && $k !== 'kktp' ? '0' : $raw;
            if (! is_numeric($raw) || (float) $raw < 0 || (float) $raw > 100) {
                return $this->back($label . ' harus angka 0–100.', [$k => 'Isi angka 0–100.']);
            }
            $set[$k] = round((float) $raw, 2);
        }
        $total = GradeSheet::totalWeight($set);
        if (abs($total - 100) > 0.01) {
            return $this->back('Total bobot = ' . fmt_num($total) . '%. Total harus tepat 100%.');
        }

        $data = [
            'academic_year_id' => $old['academic_year_id'] ?? Period::yearId(),
            'semester_id'      => $old['semester_id'] ?? Period::semesterId(),
            'subject_id'       => (int) $this->request->getPost('subject_id'),
            'class_group_id'   => ((int) $this->request->getPost('class_group_id')) ?: null,
            'name'             => trim((string) $this->request->getPost('name')),
            'is_active'        => $this->request->getPost('is_active') ? 1 : 0,
            'user_id'          => $old['user_id'] ?? Auth::id(),
        ] + $set;
        if (! $data['semester_id']) {
            return $this->back('Belum ada semester aktif.');
        }

        // Satu konfigurasi aktif per cakupan.
        if ($data['is_active']) {
            $dup = (new GradingConfigModel())->where('user_id', $data['user_id'])->where('academic_year_id', $data['academic_year_id'])
                ->where('semester_id', $data['semester_id'])->where('subject_id', $data['subject_id'])
                ->where('class_group_id', $data['class_group_id'])->where('is_active', 1);
            if ($old) {
                $dup->where('id !=', $old['id']);
            }
            if ($dup->countAllResults() > 0) {
                return $this->back('Sudah ada pengaturan bobot aktif untuk cakupan mapel/kelas ini. Nonaktifkan yang lama atau ubah cakupannya.');
            }
        }

        // Perubahan bobot/KKTP setelah nilai masuk wajib dikonfirmasi.
        $changed        = ! $old || GradeSheet::ofConfig($old) != $set;
        $scopeHasScores = $this->scoresInScope($data) > 0;
        if ($changed && $scopeHasScores && ! $this->request->getPost('confirm_change')) {
            return redirect()->back()->withInput()->with('needConfirm', true)
                ->with('warning', 'Sudah ada nilai pada cakupan ini. Perubahan bobot atau KKTP akan mengubah hasil rekap. Centang konfirmasi lalu simpan lagi.');
        }

        if ($old) {
            (new GradingConfigModel())->update($old['id'], $data);
            $id = (int) $old['id'];
        } else {
            $id = (int) (new GradingConfigModel())->insert($data + ['aggregation_method' => 'mean', 'rounding_rule' => '0']);
        }
        Audit::log($old ? 'weights_update' : 'weights_create', 'grading_config', $id, $old, $data + ['confirmed_with_scores' => $scopeHasScores]);

        return redirect()->to(site_url('grading'))->with('success', 'Bobot nilai tersimpan dan langsung dipakai di Rekap Nilai.');
    }

    public function delete(int $id)
    {
        $row = $this->find($id);
        (new GradingConfigModel())->delete($id);
        Audit::log('delete', 'grading_config', $id, $row);

        return redirect()->to(site_url('grading'))->with('success', 'Pengaturan bobot dihapus.');
    }

    private function scoresInScope(array $cfg): int
    {
        $a = (new AssessmentModel())->select('id')->where('user_id', $cfg['user_id'] ?? Auth::id())
            ->where('academic_year_id', $cfg['academic_year_id'])->where('semester_id', $cfg['semester_id'])
            ->where('subject_id', $cfg['subject_id']);
        if (! empty($cfg['class_group_id'])) {
            $a->where('class_group_id', $cfg['class_group_id']);
        }
        $ids = array_column($a->findAll(), 'id');

        return $ids ? (new ScoreModel())->whereIn('assessment_id', $ids)->countAllResults() : 0;
    }
}
