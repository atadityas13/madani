<?php

namespace Tests\Feature;

use App\Models\Gtk;
use App\Models\OrangTua;
use App\Models\RekamDidik;
use App\Models\Rombel;
use App\Models\Siswa;
use App\Models\TahunAjaran;
use App\Models\User;
use App\Services\SiswaExcelExportService;
use App\Support\Peran;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class SiswaExcelExportTest extends TestCase
{
    use RefreshDatabase;

    public function test_unauthenticated_export_redirects_to_login(): void
    {
        $this->get(route('siswa.export'))
            ->assertRedirect(route('login'));
    }

    public function test_guru_bukan_wali_dilarang_ekspor(): void
    {
        $this->seed();
        Role::findOrCreate(Peran::GURU);

        $user = User::factory()->create(['is_aktif' => true]);
        $user->syncRoles([Peran::GURU]);

        $this->actingAs($user)
            ->get(route('siswa.export'))
            ->assertForbidden();
    }

    public function test_ekspor_berisi_data_lengkap_dan_menyembunyikan_nonaktif(): void
    {
        $this->seed();
        $tahun = TahunAjaran::aktif();
        $rombel = Rombel::query()->create([
            'tahun_ajaran_id' => $tahun->id,
            'tingkat' => 'VII',
            'nama' => '1',
        ]);

        $siswa = Siswa::query()->create([
            'nama' => 'Adam Muhamad Albar',
            'nisn' => '3127710305',
            'nis' => '2026001',
            'nik' => '3210230911120003',
            'tempat_lahir' => 'Majalengka',
            'tanggal_lahir' => '2012-11-09',
            'jenis_kelamin' => 'L',
            'agama' => 'Islam',
            'angkatan' => 'VII',
            'hobi' => 'Membaca',
            'status_keaktifan' => 'aktif',
        ]);
        $rombel->siswas()->attach($siswa->id, ['status' => 'aktif']);

        OrangTua::query()->create([
            'siswa_id' => $siswa->id,
            'peran' => 'ayah',
            'nama' => 'Ayah Adam',
            'nik' => '3210010101700001',
            'status_hidup' => 'Masih hidup',
            'alamat' => 'Blok Cigasong',
            'desa' => 'Cigasong',
        ]);
        OrangTua::query()->create([
            'siswa_id' => $siswa->id,
            'peran' => 'ibu',
            'nama' => 'Ibu Adam',
            'status_hidup' => 'Masih hidup',
        ]);

        $siswa->periodiks()->create([
            'tahun_ajaran_id' => $tahun->id,
            'alamat' => 'Kp. Cigasong RT 01',
            'desa' => 'Cigasong',
            'kecamatan' => 'Cigasong',
            'kota' => 'Majalengka',
            'no_kk' => '3210230911120000',
            'kepala_keluarga' => 'Ayah Adam',
            'pembiaya' => 'Orang tua',
        ]);

        RekamDidik::query()->create([
            'siswa_id' => $siswa->id,
            'nama_sd' => 'SD Negeri 1 Cigasong',
            'npsn' => '20200001',
            'nomor_seri_ijazah' => 'DN-999',
        ]);

        $siswa->prestasis()->create([
            'nama' => 'Juara 1 MTQ',
            'jenis' => 'Seni',
            'tingkat' => 'Kabupaten',
            'tahun' => 2025,
        ]);

        Siswa::query()->create([
            'nama' => 'Siswa Sudah DO',
            'nisn' => '2000000002',
            'status_keaktifan' => 'nonaktif',
            'angkatan' => 'VII',
        ]);

        $admin = User::query()->where('username', 'admin')->first();
        $rows = $this->bacaExcel(
            $this->actingAs($admin)
                ->get(route('siswa.export'))
                ->assertOk()
                ->assertHeader('content-type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet')
                ->assertHeader('content-disposition')
                ->streamedContent()
        );

        $this->assertSame(SiswaExcelExportService::HEADERS, $rows[0]);
        $this->assertSame('Adam Muhamad Albar', $rows[1][1]);
        $this->assertSame('VII-1', $rows[1][2]);
        $this->assertSame('3210230911120003', $rows[1][6]);
        $this->assertSame('3127710305', $rows[1][7]);
        $this->assertSame('Laki-laki', $rows[1][13]);
        $this->assertSame('Ayah Adam', $rows[1][array_search('Ayah - nama lengkap', SiswaExcelExportService::HEADERS, true)]);
        $this->assertSame('Kp. Cigasong RT 01', $rows[1][array_search('Siswa - alamat lengkap', SiswaExcelExportService::HEADERS, true)]);
        $this->assertSame('SD Negeri 1 Cigasong', $rows[1][array_search('Nama SD', SiswaExcelExportService::HEADERS, true)]);
        $this->assertSame('Juara 1 MTQ / Seni / Kabupaten / 2025', $rows[1][array_search('Prestasi', SiswaExcelExportService::HEADERS, true)]);
        $this->assertCount(2, $rows);

        $isi = collect($rows)->flatten()->implode(' ');
        $this->assertStringNotContainsString('Siswa Sudah DO', $isi);
    }

    public function test_ekspor_mengikuti_filter_rombel(): void
    {
        $this->seed();
        $tahun = TahunAjaran::aktif();
        $rombelA = Rombel::query()->create([
            'tahun_ajaran_id' => $tahun->id,
            'tingkat' => 'VII',
            'nama' => 'A',
        ]);
        $rombelB = Rombel::query()->create([
            'tahun_ajaran_id' => $tahun->id,
            'tingkat' => 'VIII',
            'nama' => 'B',
        ]);

        $siswaA = Siswa::query()->create([
            'nama' => 'Siswa Tujuh A',
            'nisn' => '1111111111',
            'status_keaktifan' => 'aktif',
        ]);
        $siswaB = Siswa::query()->create([
            'nama' => 'Siswa Delapan B',
            'nisn' => '2222222222',
            'status_keaktifan' => 'aktif',
        ]);
        $rombelA->siswas()->attach($siswaA->id, ['status' => 'aktif']);
        $rombelB->siswas()->attach($siswaB->id, ['status' => 'aktif']);

        $admin = User::query()->where('username', 'admin')->first();
        $rows = $this->bacaExcel(
            $this->actingAs($admin)
                ->get(route('siswa.export', ['rombel_id' => $rombelB->id]))
                ->assertOk()
                ->streamedContent()
        );

        $nama = collect($rows)->skip(1)->pluck(1)->all();
        $this->assertSame(['Siswa Delapan B'], $nama);
    }

    public function test_wali_hanya_mengekspor_siswa_rombelya(): void
    {
        $this->seed();
        Role::findOrCreate(Peran::WALI_KELAS);
        Role::findOrCreate(Peran::GURU);

        $gtk = Gtk::query()->create([
            'nama' => 'Wali Ekspor',
            'nip' => '198801012010011099',
            'jenis' => 'guru',
            'status' => 'aktif',
        ]);
        $wali = User::factory()->create([
            'username' => '198801012010011099',
            'gtk_id' => $gtk->id,
            'is_aktif' => true,
        ]);
        $wali->syncRoles([Peran::WALI_KELAS, Peran::GURU]);

        $tahun = TahunAjaran::aktif();
        $rombelWali = Rombel::query()->create([
            'tahun_ajaran_id' => $tahun->id,
            'tingkat' => 'VII',
            'nama' => 'A',
            'gtk_id' => $gtk->id,
        ]);
        $rombelLain = Rombel::query()->create([
            'tahun_ajaran_id' => $tahun->id,
            'tingkat' => 'VII',
            'nama' => 'B',
        ]);

        $milikWali = Siswa::query()->create([
            'nama' => 'Anak Wali',
            'nisn' => '3333333333',
            'status_keaktifan' => 'aktif',
        ]);
        $bukanWali = Siswa::query()->create([
            'nama' => 'Anak Rombel Lain',
            'nisn' => '4444444444',
            'status_keaktifan' => 'aktif',
        ]);
        $rombelWali->siswas()->attach($milikWali->id, ['status' => 'aktif']);
        $rombelLain->siswas()->attach($bukanWali->id, ['status' => 'aktif']);

        $rows = $this->bacaExcel(
            $this->actingAs($wali)
                ->get(route('siswa.export'))
                ->assertOk()
                ->streamedContent()
        );

        $nama = collect($rows)->skip(1)->pluck(1)->all();
        $this->assertSame(['Anak Wali'], $nama);
    }

    public function test_ekspor_manajemen_superadmin_termasuk_nonaktif(): void
    {
        $this->seed();

        Siswa::query()->create([
            'nama' => 'Siswa Aktif Backup',
            'nisn' => '5555555555',
            'status_keaktifan' => 'aktif',
        ]);
        Siswa::query()->create([
            'nama' => 'Siswa Nonaktif Backup',
            'nisn' => '6666666666',
            'status_keaktifan' => 'nonaktif',
        ]);

        $superadmin = User::query()->where('username', 'admin')->first();
        $rows = $this->bacaExcel(
            $this->actingAs($superadmin)
                ->get(route('manajemen.database.siswa.ekspor'))
                ->assertOk()
                ->streamedContent()
        );

        $nama = collect($rows)->skip(1)->pluck(1)->all();
        $this->assertContains('Siswa Aktif Backup', $nama);
        $this->assertContains('Siswa Nonaktif Backup', $nama);
    }

    public function test_ekspor_manajemen_hanya_superadmin(): void
    {
        $this->seed();
        Role::findOrCreate(Peran::ADMIN);
        $admin = User::factory()->create(['is_aktif' => true]);
        $admin->syncRoles([Peran::ADMIN]);

        $this->actingAs($admin)
            ->get(route('manajemen.database.siswa.ekspor'))
            ->assertForbidden();
    }

    public function test_halaman_database_menampilkan_tombol_ekspor_siswa(): void
    {
        $this->seed();
        $superadmin = User::query()->where('username', 'admin')->first();

        $this->actingAs($superadmin)
            ->get(route('manajemen.database'))
            ->assertOk()
            ->assertSee(route('manajemen.database.siswa.ekspor'), false)
            ->assertSee('Ekspor Excel', false);
    }

    /**
     * @return list<list<mixed>>
     */
    private function bacaExcel(string $content): array
    {
        $path = tempnam(sys_get_temp_dir(), 'siswa-export-').'.xlsx';
        file_put_contents($path, $content);

        $rows = IOFactory::load($path)->getActiveSheet()->toArray(null, true, true, false);
        unlink($path);

        return $rows;
    }
}
