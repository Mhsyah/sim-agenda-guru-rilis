<?php

namespace App\Controllers;

use App\Libraries\Audit;
use App\Libraries\Auth;
use App\Libraries\GradeSheet;
use App\Libraries\Lookup;
use App\Libraries\Period;
use App\Libraries\SchemaRepair;
use App\Models\AssessmentModel;
use App\Models\GradingConfigModel;
use App\Models\ScoreModel;
use CodeIgniter\Exceptions\PageNotFoundException;

/**
 * Bobot Nilai: satu-satunya tempat mengatur bobot Formatif/ASTS/ASAS dan KKTP, per guru, mapel,
 * semester, untuk semua kelas, satu jenjang, atau khusus satu kelas. Dipakai semua rekap & ekspor.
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
        // Per mapel: bobot aktif per cakupan (all, g<jenjang>, c<kelas>) dan pengaturan nonaktif
        $active = $off = $names = [];
        foreach ($rows as $r) {
            $sid = (int) $r['subject_id'];
            $names[$sid] = $r['subject_name'];
            if ((int) $r['is_active']) {
                $active[$sid][$r['class_group_id'] ? 'c' . $r['class_group_id'] : (! empty($r['grade_level']) ? 'g' . $r['grade_level'] : 'all')] ??= $r;
            } else {
                $off[$sid][] = $r + ['scope' => $r['class_name'] ?: ucfirst(GradeSheet::scopeLabel($r))];
            }
        }
        $subjects = Lookup::teachingSubjects();
        $mine     = array_flip(Lookup::assignedSubjectIds((int) Auth::id()));
        $cards    = [];
        foreach (array_intersect_key($subjects, $mine) + $names as $sid => $name) {
            $own    = $active[$sid] ?? [];
            $all    = $own['all'] ?? null;
            $grades = Lookup::teachingGrades($sid);
            foreach (array_keys($own) as $k) {
                if ($k[0] === 'g') {
                    $grades[(int) substr($k, 1)] = int_to_roman((int) substr($k, 1));
                }
            }
            ksort($grades);
            $cols = [self::column('Semua kelas', $all, null, $sid, '')];
            foreach ($grades as $g => $roman) {
                $cols[] = self::column('Jenjang ' . $roman, $own['g' . $g] ?? null, $all, $sid, 'g' . $g);
            }
            foreach ($own as $k => $r) {
                if ($k[0] === 'c') {
                    $cols[] = self::column('Khusus ' . $r['class_name'], $r, null, $sid, '');
                }
            }
            $cards[$sid] = ['name' => $name, 'cols' => $cols, 'off' => $off[$sid] ?? []];
        }
        uasort($cards, static fn ($a, $b) => strnatcasecmp($a['name'], $b['name']));

        return $this->render('grading/index', ['title' => 'Bobot Nilai', 'cards' => $cards, 'others' => array_diff_key($subjects, $cards)]);
    }

    /** Satu kolom tabel Bobot Nilai: pengaturan sendiri, atau mengikuti semua kelas / bawaan. */
    private static function column(string $label, ?array $own, ?array $parent, int $sid, string $scope): array
    {
        $use = $own ?? $parent;
        $set = $use ? GradeSheet::ofConfig($use) : GradeSheet::DEFAULTS;

        return ['label' => $label, 'own' => $own, 'note' => $own ? 'Diatur' : ($parent ? 'Ikut semua kelas' : 'Bawaan'), 'set' => $set,
            'total' => GradeSheet::totalWeight($set), 'new' => 'grading/new?' . http_build_query(['subject_id' => $sid] + ($scope !== '' ? ['scope' => $scope] : []))];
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
        $sid      = (int) ($row['subject_id'] ?? (isset($subjects[$sid]) ? $sid : array_key_first($subjects)));
        $grades   = self::gradeOptions($row);
        $scope    = $row ? (! empty($row['grade_level']) ? 'g' . $row['grade_level'] : (string) $row['class_group_id']) : (string) $this->request->getGet('scope');
        $scope    = $row || isset($grades[$scope]) ? $scope : '';
        // Bobot jenjang baru diawali dari bobot "Semua kelas" mapel itu
        $start = $row;
        if (! $row && $scope !== '') {
            $start = (new GradingConfigModel())->where('user_id', Auth::id())->where('academic_year_id', Period::yearId())->where('semester_id', Period::semesterId())
                ->where('subject_id', $sid)->where('is_active', 1)->where('class_group_id', null)->where('grade_level', null)->first();
        }

        return $this->render('grading/form', [
            'title'       => $row ? 'Ubah Bobot Nilai' : 'Tambah Bobot Nilai',
            'row'         => $row,
            'set'         => $start ? GradeSheet::ofConfig($start) : GradeSheet::DEFAULTS,
            'subjects'    => $subjects,
            'subjectId'   => $sid,
            'scope'       => $scope,
            'grades'      => $grades,
            'defName'     => $scope !== '' && ! $row ? 'Bobot jenjang ' . int_to_roman((int) substr($scope, 1)) : 'Bobot nilai akhir',
            'classes'     => Lookup::teachingClasses(isset($row['class_group_id']) ? (int) $row['class_group_id'] : null),
            'needConfirm' => (bool) session('needConfirm'),
            'hasScores'   => $row ? $this->scoresInScope($row) > 0 : false,
        ]);
    }

    /** Pilihan jenjang pada form: ['g7' => 'Jenjang VII', …]; kosong bila kolomnya belum ada di database. */
    private static function gradeOptions(?array $row): array
    {
        if (! SchemaRepair::hasColumn('grading_configs', 'grade_level')) {
            return [];
        }
        $grades = Lookup::teachingGrades();
        if (! empty($row['grade_level'])) {
            $grades[(int) $row['grade_level']] = int_to_roman((int) $row['grade_level']);
            ksort($grades);
        }
        $out = [];
        foreach ($grades as $g => $roman) {
            $out['g' . $g] = 'Jenjang ' . $roman;
        }

        return $out;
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
        $grades  = self::gradeOptions($old);
        $classes = array_keys(Lookup::teachingClasses(isset($old['class_group_id']) ? (int) $old['class_group_id'] : null));
        $rules   = [
            'name'           => ['label' => 'Nama', 'rules' => 'required|max_length[100]'],
            'subject_id'     => ['label' => 'Mata pelajaran', 'rules' => 'required|in_list[' . implode(',', $subjects ?: [0]) . ']', 'errors' => ['in_list' => 'Pilih mapel yang Anda ajarkan.']],
            // "Semua kelas" (kosong), jenjang ("g7"), atau kelas yang diajar
            'class_group_id' => ['label' => 'Cakupan', 'rules' => 'permit_empty|in_list[' . implode(',', array_merge(array_keys($grades), $classes) ?: [0]) . ']',
                'errors' => ['in_list' => 'Pilih jenjang atau kelas yang Anda ajar.']],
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

        $scope = (string) $this->request->getPost('class_group_id');
        $grade = str_starts_with($scope, 'g') ? (int) substr($scope, 1) : null;
        $data  = [
            'academic_year_id' => $old['academic_year_id'] ?? Period::yearId(),
            'semester_id'      => $old['semester_id'] ?? Period::semesterId(),
            'subject_id'       => (int) $this->request->getPost('subject_id'),
            'class_group_id'   => $grade ? null : ((int) $scope ?: null),
            'name'             => trim((string) $this->request->getPost('name')),
            'is_active'        => $this->request->getPost('is_active') ? 1 : 0,
            'user_id'          => $old['user_id'] ?? Auth::id(),
        ] + $set + (SchemaRepair::hasColumn('grading_configs', 'grade_level') ? ['grade_level' => $grade] : []);
        if (! $data['semester_id']) {
            return $this->back('Belum ada semester aktif.');
        }

        // Satu konfigurasi aktif per cakupan.
        if ($data['is_active']) {
            $dup = (new GradingConfigModel())->where('user_id', $data['user_id'])->where('academic_year_id', $data['academic_year_id'])
                ->where('semester_id', $data['semester_id'])->where('subject_id', $data['subject_id'])
                ->where('class_group_id', $data['class_group_id'])->where('is_active', 1);
            if (array_key_exists('grade_level', $data)) {
                $dup->where('grade_level', $grade);
            }
            if ($old) {
                $dup->where('id !=', $old['id']);
            }
            if ($dup->countAllResults() > 0) {
                return $this->back('Sudah ada pengaturan bobot aktif untuk cakupan mapel, jenjang, atau kelas ini. Nonaktifkan yang lama atau ubah cakupannya.');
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
        } elseif (! empty($cfg['grade_level'])) {
            $cls = array_column(db_connect()->table('class_groups')->select('id')->where('academic_year_id', $cfg['academic_year_id'])
                ->where('grade_level', $cfg['grade_level'])->get()->getResultArray(), 'id');
            $a->whereIn('class_group_id', $cls ?: [0]);
        }
        $ids = array_column($a->findAll(), 'id');

        return $ids ? (new ScoreModel())->whereIn('assessment_id', $ids)->countAllResults() : 0;
    }
}
