<?php

namespace App\Controllers;

use App\Libraries\Audit;
use App\Libraries\Auth;
use App\Libraries\GradeSheet;
use App\Libraries\Lookup;
use App\Libraries\Period;
use App\Libraries\RecapService;
use App\Libraries\Remedial;
use App\Models\AssessmentModel;
use App\Models\AssessmentTypeModel;
use App\Models\ScoreModel;
use CodeIgniter\Model;

class Assessments extends CrudController
{
    protected string $modelClass = AssessmentModel::class;
    protected string $table      = 'assessments';
    protected string $base       = 'assessments';
    protected string $title      = 'Asesmen & Nilai';
    protected string $singular   = 'Asesmen';
    protected string $entity     = 'assessment';
    public const MISSING_POLICIES = ['nol' => 'Dihitung nilai 0', 'abaikan' => 'Tidak dihitung dalam rata-rata'];

    protected ?string $intro     = 'Buat Tugas Harian, UH, ATS, atau AAS per kelas dan mapel pada semester aktif, lalu input nilainya.';
    protected array $searchFields = ['assessments.title'];
    protected array $order       = ['assessment_date', 'DESC', 'assessments.id', 'DESC'];
    protected bool $yearScoped   = true;
    protected bool $audit        = true;
    protected bool $ownerScoped  = true;
    protected bool $taughtOnly   = true;
    protected ?string $deleteLabel   = 'Hapus';
    protected ?string $deleteConfirm = 'Hapus asesmen ini? Nilai yang sudah diinput ikut disembunyikan dari rekap.';

    public function index()
    {
        $type = strtoupper((string) $this->request->getGet('type'));
        if ($type !== '') {
            $t = (new AssessmentTypeModel())->where('code', $type)->first();
            if ($t) {
                $_GET['assessment_type_id'] = $t['id'];
                $this->request->setGlobal('get', $_GET);
            }
        }

        return parent::index();
    }

    /** Tab jenis asesmen (Semua, Tugas Harian, UH, ATS, AAS) beserta jumlahnya. */
    protected function extraIndexData(array $filters): array
    {
        $taught = \App\Libraries\Lookup::teachingSubjectIds();
        $q      = db_connect()->table('assessments')->select('assessment_type_id, COUNT(*) AS n')
            ->where('user_id', (int) \App\Libraries\Auth::id())->where('academic_year_id', (int) \App\Libraries\Period::yearId())->where('deleted_at', null);
        if ($taught !== null) {
            $q->whereIn('subject_id', $taught ?: [0]);
        }
        $counts = array_column($q->groupBy('assessment_type_id')->get()->getResultArray(), 'n', 'assessment_type_id');
        $tabs   = [['code' => '', 'label' => 'Semua', 'n' => array_sum($counts)]];
        foreach (\App\Libraries\Lookup::assessmentTypeRows() as $t) {
            $tabs[] = ['code' => $t['code'], 'label' => $t['code'] === 'TGS' ? 'Tugas Harian' : ($t['code'] === 'DIAG' ? 'Diagnostik' : $t['code']), 'title' => $t['name'], 'n' => (int) ($counts[$t['id']] ?? 0)];
        }

        return ['typeTabs' => $tabs, 'typeActive' => strtoupper((string) $this->request->getGet('type')), 'ajaxDialog' => true];
    }

    protected function filterDefs(): array
    {
        return [
            'assessment_type_id' => ['label' => 'Jenis', 'options' => Lookup::assessmentTypes()],
            'class_group_id'     => ['label' => 'Kelas', 'options' => Lookup::teachingClasses()],
            'subject_id'         => ['label' => 'Mapel', 'options' => Lookup::teachingSubjects()],
        ];
    }

    protected function listQuery(Model $m, array $filters): Model
    {
        $sc = db_connect()->prefixTable('assessment_scores');
        $en = db_connect()->prefixTable('student_enrollments');
        $as = db_connect()->prefixTable('assessments');
        $st = db_connect()->prefixTable('students'); // siswa terarsip tidak dihitung
        $m->select('assessments.*, t.code AS type_code, cg.name AS class_name, s.name AS subject_name')
            ->select("(SELECT COUNT(*) FROM {$sc} x WHERE x.assessment_id = {$as}.id) AS graded,
                (SELECT COUNT(*) FROM {$en} e JOIN {$st} st ON st.id = e.student_id AND st.deleted_at IS NULL WHERE e.class_group_id = {$as}.class_group_id AND e.status = 'aktif') AS enrolled", false)
            ->join('assessment_types t', 't.id = assessments.assessment_type_id')
            ->join('class_groups cg', 'cg.id = assessments.class_group_id')
            ->join('subjects s', 's.id = assessments.subject_id')
            ->where('assessments.semester_id', Period::semesterId());

        return parent::listQuery($m, $filters);
    }

    protected function fields(?array $row): array
    {
        $typeId = $this->request->getGet('assessment_type_id');
        if (! $typeId && ($code = $this->request->getGet('type'))) {
            $typeId = (new AssessmentTypeModel())->where('code', strtoupper($code))->first()['id'] ?? null;
        }

        return [
            'assessment_type_id'    => ['label' => 'Jenis asesmen', 'type' => 'select', 'options' => Lookup::assessmentTypes(), 'rules' => 'required|is_natural_no_zero', 'default' => $typeId],
            'assessment_date'       => ['label' => 'Tanggal', 'type' => 'date', 'rules' => 'required|valid_date[Y-m-d]', 'default' => date('Y-m-d')],
            // Judul hanya untuk UH & Tugas Harian; ATS/AAS diberi judul otomatis dari jenisnya
            'title'                 => ['label' => 'Judul', 'rules' => 'permit_empty|max_length[150]', 'placeholder' => 'UH 1 — Bilangan bulat', 'span' => 'full', 'required' => true,
                'showWhen' => ['assessment_type_id', self::titledTypeIds()]],
            'class_group_id'        => ['label' => 'Kelas', 'type' => 'select', 'options' => ($cls = Lookup::teachingClasses(isset($row['class_group_id']) ? (int) $row['class_group_id'] : null)), 'rules' => 'required|in_list[' . implode(',', array_keys($cls) ?: [0]) . ']', 'errors' => ['in_list' => 'Pilih kelas yang Anda ajar.'], 'empty' => '— Pilih kelas —'],
            'subject_id'            => ['label' => 'Mata pelajaran', 'type' => 'select', 'options' => Lookup::teachingSubjectsWith(isset($row['subject_id']) ? (int) $row['subject_id'] : null), 'rules' => 'required|is_natural_no_zero', 'empty' => '— Pilih mapel —'],
            'objective_ids'         => ['label' => 'TP yang diukur (opsional, boleh lebih dari satu)', 'type' => 'checkboxes', 'groups' => Lookup::objectivesForSemester(null, $row ? self::objectivesOf((int) $row['id']) : []), 'filterBy' => 'subject_id', 'span' => 'full', 'compact' => true,
                'suggestUrl' => site_url('assessments/suggest-tp') . ($row ? '?exclude=' . (int) $row['id'] : ''), 'suggestEdit' => (bool) $row,
                'help' => 'TP dicentang otomatis dari agenda mengajar kelas & mapel ini (seperti daftar hadir di agenda); centangan tetap dapat diubah. Nilai asesmen dihitung untuk setiap TP yang dicentang pada rekap KKTP.'],
            'max_score'             => ['label' => 'Nilai maksimum', 'type' => 'number', 'rules' => 'required|decimal|greater_than[0]|less_than_equal_to[1000]', 'default' => 100, 'attrs' => ['min' => '0.01', 'step' => '0.01'], 'help' => 'Nilai dinormalisasi ke skala 0–100 saat rekap.'],
            'status'                => ['label' => 'Status', 'type' => 'select', 'options' => ['terbuka' => 'Terbuka (nilai dapat diubah)', 'selesai' => 'Selesai'], 'rules' => 'required|in_list[terbuka,selesai]', 'default' => 'terbuka'],
            'missing_policy'        => ['label' => 'Siswa tidak mengumpulkan / tidak ikut', 'type' => 'select', 'options' => self::MISSING_POLICIES, 'rules' => 'required|in_list[nol,abaikan]', 'default' => 'nol',
                'help' => 'Berlaku untuk siswa yang ditandai "Tidak kumpul" saat input nilai.'],
        ];
    }

    /**
     * Saran TP untuk asesmen dari agenda mengajar (JSON): kelas + mapel + jenis + tanggal.
     * - UH: TP agenda sejak UH sebelumnya s.d. tanggal asesmen
     * - Tugas Harian: TP agenda pada tanggal itu (atau agenda terakhir sebelumnya)
     * - ATS: TP agenda sejak awal semester s.d. tanggal asesmen
     * - AAS: TP agenda satu semester s.d. tanggal asesmen
     */
    public function suggestTp()
    {
        $g       = $this->request->getGet();
        $classId = (int) ($g['class_group_id'] ?? 0);
        $subId   = (int) ($g['subject_id'] ?? 0);
        $date    = preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) ($g['assessment_date'] ?? '')) ? (string) $g['assessment_date'] : date('Y-m-d');
        $type    = $classId && $subId ? db_connect()->table('assessment_types')->where('id', (int) ($g['assessment_type_id'] ?? 0))->get()->getRowArray() : null;
        if (! $type) {
            return $this->response->setJSON(['ids' => [], 'note' => '']);
        }
        $db   = db_connect();
        $uid  = (int) Auth::id();
        $sem  = $db->table('semesters')->where('id', (int) Period::semesterForDate($date))->get()->getRowArray();
        $from = $sem['start_date'] ?? $date;
        $base = static fn () => $db->table('teaching_agendas')->select('learning_objective_id, agenda_date')->where('user_id', $uid)->where('class_group_id', $classId)
            ->where('subject_id', $subId)->where('deleted_at', null)->where('learning_objective_id IS NOT NULL', null, false)->where('agenda_date <=', $date);
        $label = '';
        switch ($type['code']) {
            case 'UH':
                $prev = $db->table('assessments')->select('assessment_date')->where('user_id', $uid)->where('class_group_id', $classId)->where('subject_id', $subId)
                    ->where('assessment_type_id', (int) $type['id'])->where('deleted_at', null)->where('assessment_date <', $date)->where('assessment_date >=', $from)
                    ->where('id !=', (int) ($g['exclude'] ?? 0))->orderBy('assessment_date', 'DESC')->get(1)->getRowArray();
                $rows  = $base()->where('agenda_date ' . ($prev ? '>' : '>='), $prev['assessment_date'] ?? $from)->get()->getResultArray();
                $label = $prev ? 'agenda sejak UH sebelumnya (' . fmt_date($prev['assessment_date']) . ')' : 'agenda sejak awal semester';
                break;
            case 'TGS':
                $rows = $base()->where('agenda_date', $date)->get()->getResultArray()
                    ?: $base()->where('agenda_date >=', $from)->orderBy('agenda_date', 'DESC')->get(1)->getResultArray();
                $label = 'agenda terakhir';
                break;
            default: // ATS & AAS
                $rows  = $base()->where('agenda_date >=', $from)->get()->getResultArray();
                $label = 'agenda sejak awal semester';
        }
        $ids = array_values(array_unique(array_map(static fn ($r) => (int) $r['learning_objective_id'], $rows)));
        $n   = count($rows);

        return $this->response->setJSON(['ids' => $ids, 'note' => $ids
            ? count($ids) . ' TP dicentang otomatis dari ' . $n . ' ' . $label . ' s.d. ' . fmt_date($date) . '. Centangan tetap dapat diubah.'
            : 'Belum ada agenda ber-TP untuk kelas & mapel ini (' . $label . '); centang TP secara manual.']);
    }

    /** Jenis asesmen yang memakai judul isian (UH & Tugas Harian). @return list<int> */
    public static function titledTypeIds(): array
    {
        return array_map('intval', array_column(db_connect()->table('assessment_types')->select('id')->whereIn('code', ['UH', 'TGS'])->get()->getResultArray(), 'id'));
    }

    /** @return list<int> TP yang diukur asesmen */
    public static function objectivesOf(int $assessmentId): array
    {
        return array_map('intval', array_column(db_connect()->table('assessment_objectives')->select('learning_objective_id')
            ->where('assessment_id', $assessmentId)->orderBy('id')->get()->getResultArray(), 'learning_objective_id'));
    }

    protected function formValues(?array $row): array
    {
        return $row ? $row + ['objective_ids' => self::objectivesOf((int) $row['id'])] : [];
    }

    protected function columns(): array
    {
        return [
            'assessment_date' => ['label' => 'Tanggal', 'fn' => static fn ($r) => '<span class="whitespace-nowrap">' . fmt_date($r['assessment_date']) . '</span>'],
            'title'           => ['label' => 'Asesmen', 'class' => 'col-main', 'fn' => static fn ($r) => badge($r['type_code'], 'info') . ' <strong>' . esc($r['title']) . '</strong><span class="block text-sm text-muted">Maks. ' . fmt_num($r['max_score']) . '</span>'],
            'class'           => ['label' => 'Kelas · Mapel', 'fn' => static fn ($r) => esc($r['class_name']) . '<span class="block text-sm text-muted">' . esc($r['subject_name']) . '</span>'],
            'progress'        => ['label' => 'Nilai terisi', 'fn' => static function ($r) {
                $g = (int) $r['graded'];
                $e = (int) $r['enrolled'];
                $tone = $e > 0 && $g >= $e ? 'success' : ($g > 0 ? 'warning' : 'neutral');

                return badge($g . ' / ' . $e . ($e > 0 && $g >= $e ? ' · Lengkap' : ' · Belum lengkap'), $tone);
            }],
        ];
    }

    protected function rowLinks(array $row): array
    {
        return [
            ['label' => 'Input nilai', 'url' => site_url('assessments/' . $row['id'] . '/scores'), 'icon' => 'pen'],
            ['label' => 'Impor nilai', 'url' => site_url('assessments/' . $row['id'] . '/scores/import'), 'icon' => 'upload',
                'attrs' => 'data-ajax-dialog="' . site_url('assessments/' . $row['id'] . '/scores/import') . '"'],
        ];
    }

    protected function prepare(array $data, ?array $old)
    {
        $typeId = (int) ($data['assessment_type_id'] ?? 0);
        if (in_array($typeId, self::titledTypeIds(), true)) {
            if (trim((string) ($data['title'] ?? '')) === '') {
                return 'Judul wajib diisi untuk UH dan Tugas Harian.';
            }
        } else {
            // ATS/AAS: judul otomatis = nama jenis asesmen
            $type          = db_connect()->table('assessment_types')->where('id', $typeId)->get()->getRowArray();
            $data['title'] = $type ? $type['name'] : 'Asesmen';
        }
        if (! $old) {
            if (! Period::semesterId()) {
                return 'Belum ada semester aktif. Tambahkan semester terlebih dahulu.';
            }
            $data['semester_id'] = Period::semesterId();
        } else {
            $max = db_connect()->table('assessment_scores')->selectMax('score')
                ->where('assessment_id', $old['id'])->get()->getRowArray()['score'] ?? null;
            if (Remedial::ready()) {
                $rem = db_connect()->table('assessment_scores')->selectMax('remedial')->where('assessment_id', $old['id'])->get()->getRowArray()['remedial'] ?? null;
                $max = $rem !== null ? max((float) $max, (float) $rem) : $max;
            }
            if ($max !== null && (float) $data['max_score'] < (float) $max) {
                return 'Nilai maksimum tidak boleh lebih kecil dari nilai tertinggi yang sudah diinput (' . fmt_num($max) . ').';
            }
        }

        return $data;
    }

    protected function afterSave(int $id, array $data, ?array $old): void
    {
        // TP yang diukur (boleh lebih dari satu) — hanya TP mapel asesmen; kolom lama diisi TP pertama
        $ids = array_values(array_unique(array_filter(array_map('intval', (array) ($this->request->getPost('objective_ids') ?? [])))));
        $db  = db_connect();
        if ($ids) {
            $ids = array_map('intval', array_column($db->table('learning_objectives')->select('id')->whereIn('id', $ids)
                ->where('subject_id', (int) $data['subject_id'])->where('deleted_at', null)->get()->getResultArray(), 'id'));
        }
        $db->table('assessment_objectives')->where('assessment_id', $id)->delete();
        foreach ($ids as $tid) {
            $db->table('assessment_objectives')->insert(['assessment_id' => $id, 'learning_objective_id' => $tid]);
        }
        $db->table('assessments')->where('id', $id)->update(['learning_objective_id' => $ids[0] ?? null]);
    }

    protected function redirectAfterSave(int $id): string
    {
        return site_url('assessments/' . $id . '/scores');
    }

    // ---------------------------------------------------------------- Input nilai

    public function scores(int $id)
    {
        $a = $this->detail($id);

        return $this->render('assessments/scores', [
            'title'    => 'Input Nilai — ' . $a['title'],
            'a'        => $a,
            'students' => RecapService::enrolledStudents((int) $a['class_group_id']),
            'scores'   => array_column((new ScoreModel())->where('assessment_id', $id)->findAll(), null, 'student_id'),
            'remKktp'  => self::remedialKktp($a),
            // KKTP dari TP yang diukur (bila asesmen terhubung ke TP)
            'kktp'     => $a['learning_objective_id'] ? db_connect()->table('learning_objectives')->select('code, description, kktp_criteria, kktp_intervals')
                ->where('id', (int) $a['learning_objective_id'])->get()->getRowArray() : null,
            'tpCodes'  => ($ids = self::objectivesOf($id)) ? array_column(db_connect()->table('learning_objectives')->select('code')->whereIn('id', $ids)->get()->getResultArray(), 'code') : [],
        ]);
    }

    /** KKTP untuk aturan remedial, atau null bila jenis asesmen ini tidak memakai remedial. */
    private static function remedialKktp(array $a): ?float
    {
        return in_array($a['type_code'], Remedial::TYPES, true) && Remedial::ready()
            ? GradeSheet::settings((int) $a['user_id'], (int) $a['subject_id'], (int) $a['academic_year_id'], (int) $a['semester_id'], (int) $a['class_group_id'])['kktp'] : null;
    }

    // ---------------------------------------------------------------- Impor nilai (template → pratinjau → simpan)

    public function scoreTemplate(int $id)
    {
        $a        = $this->detail($id);
        $students = RecapService::enrolledStudents((int) $a['class_group_id']);
        $scores   = array_column((new ScoreModel())->where('assessment_id', $id)->findAll(), null, 'student_id');
        $name     = 'nilai-' . url_title($a['type_code'] . ' ' . $a['title'] . ' ' . $a['class_name'], '-', true) . '.csv';

        return $this->response->setHeader('Content-Type', 'text/csv; charset=utf-8')
            ->setHeader('Content-Disposition', 'attachment; filename="' . $name . '"')
            ->setBody(\App\Libraries\ScoreImport::template($a, $students, $scores));
    }

    public function importForm(int $id)
    {
        $a = $this->detail($id);

        return $this->fragmentOrPage('assessments/import_form', ['a' => $a], 'Impor Nilai — ' . $a['title']);
    }

    public function importPreview(int $id)
    {
        $a    = $this->detail($id);
        $back = site_url('assessments/' . $id . '/scores/import');
        $fail = fn (string $msg) => $this->request->isAJAX()
            ? $this->fragmentOrPage('assessments/import_form', ['a' => $a, 'error' => $msg], 'Impor Nilai')
            : redirect()->to($back)->with('error', $msg);
        if ($a['status'] === 'selesai') {
            return $fail('Asesmen berstatus selesai. Ubah status menjadi terbuka untuk mengimpor nilai.');
        }
        $file = $this->request->getFile('file');
        if (! $file || $file->getError() !== UPLOAD_ERR_OK || ! (is_uploaded_file($file->getTempName()) || ENVIRONMENT === 'testing')) {
            return $fail('Pilih file nilai (.csv atau .xlsx).');
        }
        $ext = strtolower($file->getClientExtension());
        if ($file->getSize() > 2 * 1024 * 1024 || ! in_array($ext, ['csv', 'txt', 'xlsx'], true)) {
            return $fail('File harus berformat .csv atau .xlsx dan maksimal 2 MB.');
        }
        if ($ext === 'xlsx') {
            $xl = \App\Libraries\SimpleXlsx::rows($file->getTempName());
            if (is_string($xl)) {
                return $fail($xl);
            }
            $content = implode("\n", array_map(static fn ($r) => implode(';', array_map(static fn ($v) => '"' . str_replace('"', '""', (string) $v) . '"', $r)),
                array_filter($xl, static fn ($r) => trim(implode('', $r)) !== '')));
        } else {
            $content = (string) file_get_contents($file->getTempName());
        }
        $students = RecapService::enrolledStudents((int) $a['class_group_id']);
        $scores   = array_column((new ScoreModel())->where('assessment_id', $id)->findAll(), null, 'student_id');
        $res      = \App\Libraries\ScoreImport::preview($a, $content, $students, $scores);
        if (is_string($res)) {
            return $fail($res);
        }
        $token   = bin2hex(random_bytes(12));
        $pending = (array) (session('score_import') ?? []);
        $pending[$token] = ['assessment_id' => $id, 'apply' => $res['apply']];
        session()->set('score_import', array_slice($pending, -3, null, true));

        return $this->fragmentOrPage('assessments/import_preview', ['a' => $a, 'res' => $res, 'token' => $token, 'fileName' => $file->getClientName()], 'Pratinjau Impor Nilai');
    }

    public function importConfirm(int $id)
    {
        $a       = $this->detail($id);
        $token   = (string) $this->request->getPost('token');
        $pending = (array) (session('score_import') ?? []);
        $job     = $pending[$token] ?? null;
        if (! $job || (int) $job['assessment_id'] !== $id) {
            return redirect()->to(site_url('assessments/' . $id . '/scores'))->with('error', 'Sesi impor sudah kedaluwarsa. Unggah ulang file nilainya.');
        }
        unset($pending[$token]);
        session()->set('score_import', $pending);
        if ($a['status'] === 'selesai') {
            return redirect()->to(site_url('assessments/' . $id . '/scores'))->with('error', 'Asesmen berstatus selesai. Ubah status menjadi terbuka untuk mengimpor nilai.');
        }
        $valid    = array_column(RecapService::enrolledStudents((int) $a['class_group_id']), null, 'id');
        $clean    = [];
        $notes    = [];
        $remedial = [];
        foreach ((array) $job['apply'] as $sid => $item) {
            if (isset($valid[(int) $sid])) {
                $clean[(int) $sid] = $item[0];
                $notes[(int) $sid] = $item[1];
                if (isset($item[2])) { // remedial kosong di file = remedial lama dipertahankan
                    $remedial[(int) $sid] = $item[2];
                }
            }
        }
        $changes = $this->persistScores($id, $clean, $notes, 'scores_import', $remedial);

        return redirect()->to(site_url('assessments/' . $id . '/scores'))
            ->with('success', $changes ? count($changes) . ' nilai berhasil diimpor.' : 'Tidak ada perubahan nilai dari file.');
    }

    /** Fragmen untuk popup (permintaan AJAX) atau halaman penuh bila JavaScript tidak aktif. */
    private function fragmentOrPage(string $view, array $data, string $title): string
    {
        if ($this->request->isAJAX()) {
            return view($view, $data + ['inDialog' => true]);
        }

        return $this->render('assessments/import_page', ['title' => $title, 'inner' => view($view, $data + ['inDialog' => false])]);
    }

    public function saveScores(int $id)
    {
        $a = $this->detail($id);
        if ($a['status'] === 'selesai') {
            return redirect()->back()->with('error', 'Asesmen berstatus selesai. Ubah status menjadi terbuka untuk mengedit nilai.');
        }
        $max      = (float) $a['max_score'];
        $students = array_column(RecapService::enrolledStudents((int) $a['class_group_id']), null, 'id');
        $input    = (array) ($this->request->getPost('score') ?? []);
        $notes    = (array) ($this->request->getPost('notes') ?? []);
        $missing  = array_map('intval', array_keys((array) ($this->request->getPost('missing') ?? [])));
        $existing = array_column((new ScoreModel())->where('assessment_id', $id)->findAll(), null, 'student_id');

        $errors = [];
        $clean  = [];
        foreach ($input as $sid => $raw) {
            $sid = (int) $sid;
            if (! isset($students[$sid])) {
                continue;
            }
            if (in_array($sid, $missing, true)) {
                $clean[$sid] = 'missing'; // tidak mengumpulkan: disimpan 0 + penanda

                continue;
            }
            $raw = str_replace(',', '.', trim((string) $raw));
            if ($raw === '') {
                $clean[$sid] = null;

                continue;
            }
            if (! is_numeric($raw) || (float) $raw < 0 || (float) $raw > $max) {
                $errors['score.' . $sid] = $students[$sid]['full_name'] . ': nilai harus angka 0–' . fmt_num($max) . '.';

                continue;
            }
            $clean[$sid] = round((float) $raw, 2);
        }
        $remedial = [];
        foreach (self::remedialKktp($a) !== null ? (array) ($this->request->getPost('remedial') ?? []) : [] as $sid => $raw) {
            $sid = (int) $sid;
            $raw = str_replace(',', '.', trim((string) $raw));
            if (! isset($students[$sid]) || isset($errors['score.' . $sid])) {
                continue;
            }
            if ($raw === '') {
                $remedial[$sid] = null;
            } elseif (! is_numeric($raw) || (float) $raw < 0 || (float) $raw > $max) {
                $errors['remedial.' . $sid] = 'Remedial harus angka 0–' . fmt_num($max) . '.';
            } elseif (($clean[$sid] ?? null) === null) {
                $errors['remedial.' . $sid] = 'Isi nilai murni dulu, atau centang Tidak kumpul.';
            } else {
                $remedial[$sid] = round((float) $raw, 2);
            }
        }
        if ($errors) {
            return redirect()->back()->withInput()->with('errors', $errors)
                ->with('error', count($errors) . ' isian belum benar (rentang nilai 0–' . fmt_num($max) . ') dan belum disimpan. Perbaiki isian yang ditandai.');
        }

        $changes = $this->persistScores($id, $clean, $notes, 'scores_update', $remedial);

        return redirect()->to(site_url('assessments/' . $id . '/scores'))
            ->with('success', $changes ? count($changes) . ' perubahan nilai tersimpan.' : 'Tidak ada perubahan nilai.');
    }

    /**
     * Simpan nilai: $clean[sid] = angka | 'missing' | null (hapus); $remedial[sid] = angka | null (hapus), tanpa kunci = tidak diubah.
     * Mengembalikan daftar perubahan (untuk audit).
     *
     * @return array<int, array{0: mixed, 1: mixed}>
     */
    private function persistScores(int $id, array $clean, array $notes, string $action, array $remedial = []): array
    {
        $existing = array_column((new ScoreModel())->where('assessment_id', $id)->findAll(), null, 'student_id');
        $changes  = [];
        $db       = db_connect();
        $db->transException(true)->transStart();
        foreach ($clean as $sid => $val) {
            $note = trim((string) ($notes[$sid] ?? '')) ?: null;
            $cur  = $existing[$sid] ?? null;
            if ($val === null) {
                if ($cur) {
                    (new ScoreModel())->delete($cur['id']);
                    $changes[$sid] = [(float) $cur['score'], null];
                }

                continue;
            }
            $miss = $val === 'missing' ? 1 : 0;
            $num  = $miss ? 0.0 : $val;
            $was  = isset($cur['remedial']) ? (float) $cur['remedial'] : null;
            $rem  = array_key_exists($sid, $remedial) ? $remedial[$sid] : $was;
            $text = static fn ($missing, $score, $r) => ($missing ? 'tidak kumpul' : $score) . ($r !== null ? ' (remedial ' . $r . ')' : '');
            $log  = $rem === null ? ($miss ? 'tidak kumpul' : $val) : $text($miss, $num, $rem);
            $data = ['score' => $num, 'notes' => $note, 'is_missing' => $miss] + ($rem !== $was ? ['remedial' => $rem] : []);
            if ($cur) {
                $wasMiss = (int) ($cur['is_missing'] ?? 0);
                $scored  = (float) $cur['score'] !== $num || $wasMiss !== $miss || $rem !== $was;
                if ($scored || ($cur['notes'] ?? null) !== $note) {
                    (new ScoreModel())->update($cur['id'], $data);
                    if ($scored) {
                        $changes[$sid] = [$was === null ? ($wasMiss ? 'tidak kumpul' : (float) $cur['score']) : $text($wasMiss, (float) $cur['score'], $was), $log];
                    }
                }
            } else {
                (new ScoreModel())->insert(['assessment_id' => $id, 'student_id' => $sid] + $data);
                $changes[$sid] = [null, $log];
            }
        }
        $db->transComplete();

        if ($changes) {
            Audit::log($action, 'assessment', $id,
                array_map(static fn ($c) => $c[0], $changes),
                array_map(static fn ($c) => $c[1], $changes));
        }

        return $changes;
    }

    private function detail(int $id): array
    {
        $a = (new AssessmentModel())
            ->select('assessments.*, t.code AS type_code, t.name AS type_name, cg.name AS class_name, s.name AS subject_name, lo.code AS tp_code, lo.description AS tp_desc')
            ->join('assessment_types t', 't.id = assessments.assessment_type_id')
            ->join('class_groups cg', 'cg.id = assessments.class_group_id')
            ->join('subjects s', 's.id = assessments.subject_id')
            ->join('learning_objectives lo', 'lo.id = assessments.learning_objective_id', 'left')
            ->where('assessments.id', $id)->where('assessments.user_id', Auth::id())->first();
        if (! $a) {
            throw \CodeIgniter\Exceptions\PageNotFoundException::forPageNotFound('Asesmen tidak ditemukan.');
        }

        return $a;
    }
}
