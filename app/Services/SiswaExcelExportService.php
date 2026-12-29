<?php

namespace App\Services;

use App\Models\OrangTua;
use App\Models\Siswa;
use App\Models\SiswaPeriodik;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Symfony\Component\HttpFoundation\StreamedResponse;

class SiswaExcelExportService
{
    public const RELASI = [
        'ayah',
        'ibu',
        'wali',
        'periodiks.tahunAjaran',
        'rekamDidik',
        'prestasis',
        'beasiswas',
    ];

    public const HEADERS = [
        'No',
        'Nama lengkap',
        'Rombel',
        'Status keaktifan',
        'Alasan nonaktif',
        'Tanggal nonaktif',
        'NIK',
        'NISN',
        'NISM',
        'NIS',
        'Angkatan',
        'Tempat lahir',
        'Tanggal lahir',
        'Jenis kelamin',
        'Jumlah saudara',
        'Anak ke',
        'Agama',
        'Cita-cita',
        'Hobi',
        'Nomor HP',
        'Alamat email',
        'Yang membiayai sekolah',
        'Pra sekolah',
        'Imunisasi',
        'Nomor KIP',
        'No KK',
        'Nama kepala keluarga',
        'Penghasilan gabungan rata-rata',
        'Nomor KKS',
        'Nomor PKH',
        'Ayah - nama lengkap',
        'Ayah - status',
        'Ayah - NIK',
        'Ayah - tempat lahir',
        'Ayah - tanggal lahir',
        'Ayah - pendidikan terakhir',
        'Ayah - pekerjaan',
        'Ayah - nomor HP',
        'Ayah - status tempat tinggal',
        'Ayah - provinsi',
        'Ayah - kabupaten',
        'Ayah - kecamatan',
        'Ayah - desa',
        'Ayah - RT',
        'Ayah - RW',
        'Ayah - alamat lengkap',
        'Ayah - kode pos',
        'Ibu - nama lengkap',
        'Ibu - status',
        'Ibu - NIK',
        'Ibu - tempat lahir',
        'Ibu - tanggal lahir',
        'Ibu - pendidikan terakhir',
        'Ibu - pekerjaan',
        'Ibu - nomor HP',
        'Ibu - status tempat tinggal',
        'Ibu - provinsi',
        'Ibu - kabupaten',
        'Ibu - kecamatan',
        'Ibu - desa',
        'Ibu - RT',
        'Ibu - RW',
        'Ibu - alamat lengkap',
        'Ibu - kode pos',
        'Wali - status',
        'Wali - hubungan',
        'Wali - nama lengkap',
        'Wali - NIK',
        'Wali - tempat lahir',
        'Wali - tanggal lahir',
        'Wali - pendidikan terakhir',
        'Wali - pekerjaan',
        'Wali - nomor HP',
        'Wali - status tempat tinggal',
        'Wali - provinsi',
        'Wali - kabupaten',
        'Wali - kecamatan',
        'Wali - desa',
        'Wali - RT',
        'Wali - RW',
        'Wali - alamat lengkap',
        'Wali - kode pos',
        'Siswa - status tempat tinggal',
        'Siswa - provinsi',
        'Siswa - kabupaten',
        'Siswa - kecamatan',
        'Siswa - desa',
        'Siswa - RT',
        'Siswa - RW',
        'Siswa - alamat lengkap',
        'Siswa - kode pos',
        'Siswa - koordinat',
        'Jarak tempat tinggal ke madrasah',
        'Transportasi ke sekolah',
        'Waktu tempuh',
        'Kebutuhan khusus',
        'Disabilitas',
        'Nama ijazah',
        'Tempat lahir ijazah',
        'Tanggal lahir ijazah',
        'Jenis kelamin ijazah',
        'Nama ayah ijazah',
        'Nama SD',
        'NPSN SD',
        'Tahun ajaran kelulusan',
        'NIP kepala sekolah',
        'Nama kepala sekolah',
        'Nomor seri ijazah',
        'Tanggal terbit ijazah',
        'Status verval',
        'Ijazah sesuai',
        'Prestasi',
        'Bantuan pendidikan',
    ];

    public function unduh(Builder $query, string $filename = 'data-siswa.xlsx'): StreamedResponse
    {
        if (function_exists('set_time_limit')) {
            set_time_limit(300);
        }

        $spreadsheet = new Spreadsheet;
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setTitle('siswa');
        $sheet->fromArray([self::HEADERS], null, 'A1');
        $sheet->getStyle('A1:'.$this->kolomTerakhir().'1')->getFont()->setBold(true);
        $sheet->freezePane('A2');

        $baris = 2;
        $nomor = 1;

        $query->with(self::RELASI)
            ->lazy(100)
            ->each(function (Siswa $siswa) use ($sheet, &$baris, &$nomor): void {
                $nilai = $this->baris($siswa, $nomor);
                foreach ($nilai as $index => $cell) {
                    $sheet->setCellValueExplicit(
                        Coordinate::stringFromColumnIndex($index + 1).$baris,
                        $cell,
                        DataType::TYPE_STRING,
                    );
                }
                $baris++;
                $nomor++;
            });

        foreach (range(1, count(self::HEADERS)) as $index) {
            $sheet->getColumnDimension(Coordinate::stringFromColumnIndex($index))->setAutoSize(true);
        }

        $writer = new Xlsx($spreadsheet);

        return response()->streamDownload(function () use ($writer): void {
            $writer->save('php://output');
        }, $filename, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ]);
    }

    /**
     * @return list<string>
     */
    public function baris(Siswa $siswa, int $nomor): array
    {
        $periodik = $siswa->periodikAktif();
        $rombel = $siswa->rombels->first();
        $rekam = $siswa->rekamDidik;

        $map = [
            'No' => (string) $nomor,
            'Nama lengkap' => $siswa->nama,
            'Rombel' => $rombel?->label() ?? '',
            'Status keaktifan' => str_replace('_', ' ', (string) $siswa->status_keaktifan),
            'Alasan nonaktif' => $siswa->alasan_nonaktif,
            'Tanggal nonaktif' => $siswa->tanggal_nonaktif,
            'NIK' => $siswa->nik,
            'NISN' => $siswa->nisn,
            'NISM' => $siswa->nism,
            'NIS' => $siswa->nis,
            'Angkatan' => $siswa->angkatan,
            'Tempat lahir' => $siswa->tempat_lahir,
            'Tanggal lahir' => $siswa->tanggal_lahir,
            'Jenis kelamin' => match ($siswa->jenis_kelamin) {
                'L' => 'Laki-laki',
                'P' => 'Perempuan',
                default => '',
            },
            'Jumlah saudara' => $siswa->jumlah_saudara,
            'Anak ke' => $siswa->anak_ke,
            'Agama' => $siswa->agama,
            'Cita-cita' => $siswa->cita_cita,
            'Hobi' => $siswa->hobi,
            'Nomor HP' => $siswa->tidak_punya_hp ? '' : $siswa->no_hp,
            'Alamat email' => $siswa->tidak_punya_email ? '' : $siswa->email,
            'Yang membiayai sekolah' => $periodik?->pembiaya,
            'Pra sekolah' => $this->praSekolah($periodik),
            'Imunisasi' => $periodik?->imunisasi,
            'Nomor KIP' => $periodik?->tidak_punya_kip ? '' : $periodik?->no_kip,
            'No KK' => $periodik?->no_kk,
            'Nama kepala keluarga' => $periodik?->kepala_keluarga,
            'Penghasilan gabungan rata-rata' => $periodik?->penghasilan_gabungan,
            'Nomor KKS' => $periodik?->tidak_punya_kks ? '' : $periodik?->no_kks,
            'Nomor PKH' => $periodik?->tidak_punya_pkh ? '' : $periodik?->no_pkh,
            ...$this->kolomOrtu('Ayah', $siswa->ayah, false),
            ...$this->kolomOrtu('Ibu', $siswa->ibu, false),
            ...$this->kolomOrtu('Wali', $siswa->wali, true),
            'Siswa - status tempat tinggal' => $periodik?->tempat_tinggal,
            'Siswa - provinsi' => $periodik?->provinsi,
            'Siswa - kabupaten' => $periodik?->kota,
            'Siswa - kecamatan' => $periodik?->kecamatan,
            'Siswa - desa' => $periodik?->desa,
            'Siswa - RT' => $periodik?->rt,
            'Siswa - RW' => $periodik?->rw,
            'Siswa - alamat lengkap' => $periodik?->alamat,
            'Siswa - kode pos' => $periodik?->kode_pos,
            'Siswa - koordinat' => $periodik?->koordinat,
            'Jarak tempat tinggal ke madrasah' => $periodik?->jarak,
            'Transportasi ke sekolah' => $periodik?->transportasi,
            'Waktu tempuh' => $periodik?->waktu_tempuh,
            'Kebutuhan khusus' => $this->kebutuhanKhusus($periodik),
            'Disabilitas' => $this->disabilitas($periodik),
            'Nama ijazah' => $rekam?->nama_ijazah,
            'Tempat lahir ijazah' => $rekam?->tempat_lahir_ijazah,
            'Tanggal lahir ijazah' => $rekam?->tanggal_lahir_ijazah,
            'Jenis kelamin ijazah' => $rekam?->jenis_kelamin_ijazah,
            'Nama ayah ijazah' => $rekam?->nama_ayah_ijazah,
            'Nama SD' => $rekam?->nama_sd,
            'NPSN SD' => $rekam?->npsn,
            'Tahun ajaran kelulusan' => $rekam?->tahun_ajaran_kelulusan,
            'NIP kepala sekolah' => $rekam?->nip_kepala_sekolah,
            'Nama kepala sekolah' => $rekam?->nama_kepala_sekolah,
            'Nomor seri ijazah' => $rekam?->nomor_seri_ijazah,
            'Tanggal terbit ijazah' => $rekam?->tanggal_terbit_ijazah,
            'Status verval' => $rekam?->status_verval,
            'Ijazah sesuai' => $rekam?->ijazah_sesuai,
            'Prestasi' => $siswa->prestasis
                ->map(fn ($item) => collect([$item->nama, $item->jenis, $item->tingkat, $item->tahun, $item->penyelenggara])
                    ->filter(fn ($bagian) => filled($bagian))
                    ->implode(' / '))
                ->filter()
                ->implode(' | '),
            'Bantuan pendidikan' => $siswa->beasiswas
                ->map(fn ($item) => collect([$item->tahun, $item->kategori, $item->nama, $item->instansi, $item->nominal])
                    ->filter(fn ($bagian) => filled($bagian))
                    ->implode(' / '))
                ->filter()
                ->implode(' | '),
        ];

        return array_map(fn (string $header): string => $this->nilai($map[$header] ?? ''), self::HEADERS);
    }

    /**
     * @return array<string, mixed>
     */
    private function kolomOrtu(string $label, ?OrangTua $ortu, bool $denganHubungan): array
    {
        $data = [];

        if ($denganHubungan) {
            $data["{$label} - status"] = $ortu?->status;
            $data["{$label} - hubungan"] = $ortu?->hubungan;
        } else {
            $data["{$label} - nama lengkap"] = $ortu?->nama;
            $data["{$label} - status"] = $ortu?->status_hidup;
        }

        if ($denganHubungan) {
            $data["{$label} - nama lengkap"] = $ortu?->nama;
        }

        $data["{$label} - NIK"] = $ortu?->nik;
        $data["{$label} - tempat lahir"] = $ortu?->tempat_lahir;
        $data["{$label} - tanggal lahir"] = $ortu?->tanggal_lahir;
        $data["{$label} - pendidikan terakhir"] = $ortu?->pendidikan;
        $data["{$label} - pekerjaan"] = $ortu?->pekerjaan;
        $data["{$label} - nomor HP"] = $ortu?->tidak_punya_hp ? '' : $ortu?->no_hp;
        $data["{$label} - status tempat tinggal"] = $ortu?->status_tempat_tinggal;
        $data["{$label} - provinsi"] = $ortu?->provinsi;
        $data["{$label} - kabupaten"] = $ortu?->kota;
        $data["{$label} - kecamatan"] = $ortu?->kecamatan;
        $data["{$label} - desa"] = $ortu?->desa;
        $data["{$label} - RT"] = $ortu?->rt;
        $data["{$label} - RW"] = $ortu?->rw;
        $data["{$label} - alamat lengkap"] = $ortu?->alamat;
        $data["{$label} - kode pos"] = $ortu?->kode_pos;

        return $data;
    }

    private function praSekolah(?SiswaPeriodik $periodik): string
    {
        if ($periodik === null) {
            return '';
        }

        $items = [];
        if ($periodik->pernah_tk_ra) {
            $items[] = 'Pernah TK/RA';
        }
        if ($periodik->pernah_paud) {
            $items[] = 'Pernah PAUD';
        }

        return $items === [] ? 'Tidak' : implode(', ', $items);
    }

    private function kebutuhanKhusus(?SiswaPeriodik $periodik): string
    {
        $label = $periodik?->kebutuhanKhususLabel();

        if ($label === 'Lainnya') {
            return (string) ($periodik?->kebutuhan_khusus_lainnya ?: 'Lainnya');
        }

        return $this->nilai($label);
    }

    private function disabilitas(?SiswaPeriodik $periodik): string
    {
        $items = collect($periodik?->disabilitas ?? [])
            ->filter()
            ->map(fn ($item) => $item === 'Lainnya'
                ? ($periodik?->disabilitas_lainnya ?: 'Lainnya')
                : $item)
            ->values()
            ->all();

        return $this->nilai($items);
    }

    private function nilai(mixed $value): string
    {
        if ($value instanceof CarbonInterface) {
            return $value->format('Y-m-d');
        }

        if (is_bool($value)) {
            return $value ? 'Ya' : 'Tidak';
        }

        if (is_array($value)) {
            $items = array_values(array_filter($value, fn ($item) => filled($item)));

            return implode(', ', array_map(fn ($item) => (string) $item, $items));
        }

        if ($value === null) {
            return '';
        }

        return (string) $value;
    }

    private function kolomTerakhir(): string
    {
        return Coordinate::stringFromColumnIndex(count(self::HEADERS));
    }
}
