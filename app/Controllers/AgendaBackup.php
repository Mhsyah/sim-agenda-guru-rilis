<?php

namespace App\Controllers;

use App\Libraries\Audit;
use App\Libraries\Auth;
use App\Libraries\EkinerjaImport;
use App\Libraries\Period;
use App\Libraries\XlsxWriter;

/**
 * Kalender guru: "Cadangkan" (unduh agenda & kegiatan bulan yang dibuka, format seperti backup e-Kinerja)
 * dan "Impor" (unggah backup aktivitas e-Kinerja atau file cadangan → pratinjau → simpan).
 */
class AgendaBackup extends BaseController
{
    public function backup()
    {
        $month = (string) $this->request->getGet('month');
        if (! preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $month)) {
            $month = date('Y-m');
        }
        $rows = EkinerjaImport::backupRows((int) Auth::id(), $month);
        $bold = array_keys(array_filter($rows, static fn ($r) => isset($r[0]) && ($r[0] === 'WAKTU' || preg_match('/^(A|B)\. |^CADANGAN/', (string) $r[0]))));
        $xlsx = XlsxWriter::build($rows, 'Cadangan ' . $month, $bold, [30, 26, 24, 70, 9, 9, 14]);
        Audit::log('backup', 'agenda', null, null, ['month' => $month]);

        return $this->response->setHeader('Content-Type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet')
            ->setHeader('Content-Disposition', 'attachment; filename="cadangan-agenda-' . $month . '.xlsx"')
            ->setBody($xlsx);
    }

    public function importForm()
    {
        return $this->fragmentOrPage('calendar/ekinerja_form', ['month' => (string) $this->request->getGet('month')], 'Impor Aktivitas e-Kinerja');
    }

    public function importPreview()
    {
        $back  = site_url('calendar/import');
        $month = (string) $this->request->getPost('month');
        $fail  = fn (string $msg) => $this->request->isAJAX()
            ? $this->fragmentOrPage('calendar/ekinerja_form', ['error' => $msg, 'month' => $month], 'Impor Aktivitas e-Kinerja')
            : redirect()->to($back)->with('error', $msg);
        if (! Period::yearId()) {
            return $fail('Belum ada tahun pelajaran aktif.');
        }
        $file = $this->request->getFile('file');
        if (! $file || $file->getError() !== UPLOAD_ERR_OK || ! (is_uploaded_file($file->getTempName()) || ENVIRONMENT === 'testing')) {
            return $fail('Pilih file backup aktivitas (.xls/.xlsx/.csv).');
        }
        if ($file->getSize() > 2 * 1024 * 1024 || ! in_array(strtolower($file->getClientExtension()), ['xls', 'xlsx', 'csv', 'txt'], true)) {
            return $fail('File harus berformat .xls, .xlsx, atau .csv dan maksimal 2 MB.');
        }
        $cells = EkinerjaImport::readFile($file->getTempName(), $file->getClientName());
        if (is_string($cells)) {
            return $fail($cells);
        }
        $res = EkinerjaImport::preview($cells, (int) Auth::id());
        if (is_string($res)) {
            return $fail($res);
        }
        $token   = bin2hex(random_bytes(12));
        $pending = (array) (session('ekinerja_import') ?? []);
        $pending[$token] = ['user' => (int) Auth::id(), 'apply' => $res['apply']];
        session()->set('ekinerja_import', array_slice($pending, -2, null, true));

        return $this->fragmentOrPage('calendar/ekinerja_preview', ['res' => $res, 'token' => $token, 'fileName' => $file->getClientName(), 'month' => $month], 'Pratinjau Impor Aktivitas');
    }

    public function importConfirm()
    {
        $token   = (string) $this->request->getPost('token');
        $pending = (array) (session('ekinerja_import') ?? []);
        $job     = $pending[$token] ?? null;
        $month   = (string) $this->request->getPost('month');
        $to      = site_url('calendar' . (preg_match('/^\d{4}-\d{2}$/', $month) ? '?month=' . $month : ''));
        if (! $job || (int) $job['user'] !== (int) Auth::id()) {
            return redirect()->to($to)->with('error', 'Sesi impor sudah kedaluwarsa. Unggah ulang filenya.');
        }
        unset($pending[$token]);
        session()->set('ekinerja_import', $pending);
        $n = EkinerjaImport::apply((array) $job['apply']);
        if ($n['agenda'] + $n['kegiatan']) {
            Audit::log('import', 'ekinerja', null, null, $n);
        }

        return redirect()->to($to)->with('success', $n['agenda'] + $n['kegiatan']
            ? $n['agenda'] . ' agenda mengajar dan ' . $n['kegiatan'] . ' kegiatan berhasil diimpor.'
            : 'Tidak ada data baru yang diimpor.');
    }

    private function fragmentOrPage(string $view, array $data, string $title): string
    {
        if ($this->request->isAJAX()) {
            return view($view, $data + ['inDialog' => true]);
        }

        return $this->render('assessments/import_page', ['title' => $title, 'inner' => view($view, $data + ['inDialog' => false])]);
    }
}
