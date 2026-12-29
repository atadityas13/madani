<?php

namespace App\Http\Controllers\Manajemen;

use App\Http\Controllers\Controller;
use App\Models\Siswa;
use App\Models\TahunAjaran;
use App\Services\Manajemen\DatabaseResetService;
use App\Services\Manajemen\JurnalSimpatisansImportService;
use App\Services\Manajemen\SiswaExcelImportService;
use App\Services\SiswaExcelExportService;
use Illuminate\Support\Facades\DB;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\View\View;
use InvalidArgumentException;
use Symfony\Component\HttpFoundation\StreamedResponse;

class DatabaseController extends Controller
{
    public function __construct(
        private DatabaseResetService $reset,
        private SiswaExcelImportService $siswaExcel,
        private JurnalSimpatisansImportService $jurnalImport,
        private SiswaExcelExportService $siswaExcelExport,
    ) {}

    public function index(): View
    {
        $duplikat = null;
        $token = session('impor_siswa_duplikat_token');

        if (is_string($token) && $token !== '') {
            $payload = Cache::get('impor_siswa_duplikat_'.$token);
            if (is_array($payload) && isset($payload['conflicts'], $payload['pesan_duplikat'])) {
                $duplikat = [
                    'token' => $token,
                    'pesan' => $payload['pesan_duplikat'],
                    'conflicts' => $payload['conflicts'],
                    'jumlah' => count($payload['conflicts']),
                ];
            }
        }

        return view('manajemen.database', [
            'kartu' => $this->reset->kartu(),
            'imporDuplikat' => $duplikat,
            'imporSuksesJumlah' => session('impor_siswa_sukses_jumlah'),
            'imporJurnalHasil' => session('impor_jurnal_hasil'),
        ]);
    }

    public function kosongkan(string $modul): RedirectResponse
    {
        try {
            $hasil = $this->reset->kosongkan($modul);
        } catch (InvalidArgumentException) {
            abort(404);
        }

        return redirect()
            ->route('manajemen.database')
            ->with('status', $hasil['pesan']);
    }

    public function templateSiswa(): StreamedResponse
    {
        return $this->siswaExcel->unduhTemplate();
    }

    public function eksporSiswa(): StreamedResponse
    {
        $tahun = TahunAjaran::aktif();

        $rombelUrut = DB::table('rombel_siswas')
            ->join('rombels', 'rombels.id', '=', 'rombel_siswas.rombel_id')
            ->where('rombel_siswas.status', 'aktif')
            ->when($tahun, fn ($join) => $join->where('rombels.tahun_ajaran_id', $tahun->id))
            ->select('rombel_siswas.siswa_id', 'rombels.nama as rombel_nama');

        $query = Siswa::query()
            ->with([
                'rombels' => function ($rombelQuery) use ($tahun) {
                    $rombelQuery->wherePivot('status', 'aktif')
                        ->when($tahun, fn ($inner) => $inner->where('tahun_ajaran_id', $tahun->id));
                },
            ])
            ->leftJoinSub($rombelUrut, 'rombel_urut', 'rombel_urut.siswa_id', '=', 'siswas.id')
            ->select('siswas.*')
            ->orderByRaw("CASE siswas.angkatan WHEN 'VII' THEN 1 WHEN 'VIII' THEN 2 WHEN 'IX' THEN 3 ELSE 9 END")
            ->orderByRaw('CAST(rombel_urut.rombel_nama AS UNSIGNED)')
            ->orderBy('rombel_urut.rombel_nama')
            ->orderBy('siswas.nama');

        return $this->siswaExcelExport->unduh($query, 'data-siswa-lengkap.xlsx');
    }

    public function imporSiswa(Request $request): RedirectResponse
    {
        if (function_exists('set_time_limit')) {
            set_time_limit(300);
        }

        if ($request->boolean('skip_duplikat')) {
            $request->validate([
                'token' => ['required', 'string'],
            ]);

            $hasil = $this->siswaExcel->imporLewatiDuplikat($request->string('token')->toString());

            return redirect()
                ->route('manajemen.database')
                ->with('impor_siswa_sukses_jumlah', $hasil['imported']);
        }

        $request->validate([
            'file' => ['required', 'file', 'mimes:xlsx,xls', 'max:10240'],
        ], [
            'file.required' => 'Pilih file Excel terlebih dahulu.',
            'file.mimes' => 'File harus berformat .xlsx atau .xls.',
        ]);

        $hasil = $this->siswaExcel->impor($request->file('file'));

        if ($hasil['status'] === 'duplikat') {
            return redirect()
                ->route('manajemen.database')
                ->with('impor_siswa_duplikat_token', $hasil['token']);
        }

        return redirect()
            ->route('manajemen.database')
            ->with('impor_siswa_sukses_jumlah', $hasil['imported']);
    }

    public function eksporDuplikatSiswa(Request $request): StreamedResponse
    {
        $request->validate([
            'token' => ['required', 'string'],
        ]);

        return $this->siswaExcel->unduhDuplikat($request->string('token')->toString());
    }

    public function imporJurnal(Request $request): RedirectResponse
    {
        if (function_exists('set_time_limit')) {
            set_time_limit(300);
        }

        $request->validate([
            'file' => ['required', 'file', 'extensions:sql,txt', 'max:51200'],
        ], [
            'file.required' => 'Pilih file SQL Simpatisans terlebih dahulu.',
            'file.extensions' => 'File harus berformat .sql.',
            'file.max' => 'Ukuran file maksimal 50 MB.',
        ]);

        try {
            $hasil = $this->jurnalImport->imporDariUpload($request->file('file'));
        } catch (InvalidArgumentException $e) {
            return redirect()
                ->route('manajemen.database')
                ->withErrors(['file' => $e->getMessage()]);
        }

        return redirect()
            ->route('manajemen.database')
            ->with('impor_jurnal_hasil', $hasil);
    }
}
