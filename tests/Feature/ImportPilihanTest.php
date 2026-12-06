<?php

namespace Tests\Feature;

use App\Models\Kelas;
use App\Models\Mahasiswa;
use App\Models\Prodi;
use App\Services\Impor\ImportValidator;
use App\Services\Impor\PdfSiakadParser;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Tests\Support\SiapkanData;
use Tests\TestCase;

/** Pilihan baris pada halaman pratinjau import PDF. */
class ImportPilihanTest extends TestCase
{
    use RefreshDatabase, SiapkanData;

    private const BERKAS = 'tests/Fixtures/sintetis-1.pdf';

    /** Data dasar + rencana import yang siap disimpan lewat HTTP. */
    private function siapkan(): array
    {
        $this->assertFileExists(base_path(self::BERKAS), 'Jalankan php tests/Fixtures/buat-fixture.php');

        $periode = $this->buatPeriode('2025/2026', 'genap', true);
        Prodi::forceCreate(['nama_prodi' => 'D4 Rekayasa Perangkat Lunak']);
        $admin = $this->buatAkun('admin', 'admin_uji');
        $hasil = app(PdfSiakadParser::class)->parse(base_path(self::BERKAS));

        $token = Str::random(40);
        Cache::put("impor_pratinjau:{$admin->id}:{$token}", app(ImportValidator::class)
            ->analisis($hasil, $periode, $admin, 'uji.pdf', 'hash1'), now()->addMinutes(30));
        Cache::put("impor_pratinjau:{$admin->id}:{$token}:data", [
            'hasil' => $hasil,
            'periode_id' => $periode->id,
            'nama_berkas' => 'uji.pdf',
            'hash' => 'hash1',
        ], now()->addMinutes(30));

        return [$admin, $token, $hasil, $periode];
    }

    private function ringkasan($admin, string $token): array
    {
        return Cache::get("impor_ringkasan:{$admin->id}:{$token}");
    }

    public function test_hanya_baris_terpilih_yang_disimpan_lewat_http(): void
    {
        [$admin, $token] = $this->siapkan();

        $this->actingAs($admin)
            ->post(route('kompen.import.simpan', $token), [
                'pilih_dikirim' => '1',
                'pilih' => ['0:0'],
            ])
            ->assertRedirect(route('kompen.import.selesai', $token));

        $r = $this->ringkasan($admin, $token);
        $this->assertSame(1, $r['total']['disimpan']);
        $this->assertSame(9, $r['total']['dilewati_pengguna']);
        $this->assertSame(1, Mahasiswa::count());
    }

    public function test_tanpa_penanda_pilihan_form_lama_menyimpan_semua(): void
    {
        [$admin, $token] = $this->siapkan();

        $this->actingAs($admin)
            ->post(route('kompen.import.simpan', $token))
            ->assertRedirect(route('kompen.import.selesai', $token));

        $this->assertSame(10, $this->ringkasan($admin, $token)['total']['disimpan']);
    }

    public function test_penanda_tanpa_pilihan_menyimpan_nol_baris(): void
    {
        [$admin, $token] = $this->siapkan();
        $this->semuaBarisBisaDipilih($admin, $token);

        $this->actingAs($admin)
            ->post(route('kompen.import.simpan', $token), ['pilih_dikirim' => '1'])
            ->assertRedirect(route('kompen.import.selesai', $token));

        $r = $this->ringkasan($admin, $token);
        $this->assertSame(0, $r['total']['disimpan']);
        $this->assertSame(10, $r['total']['dilewati_pengguna']);
        $this->assertSame(0, Kelas::count());
    }

    public function test_baris_tanpa_checkbox_di_pratinjau_tetap_disimpan_lewat_http(): void
    {
        [$admin, $token] = $this->siapkan();

        // 0:0 tidak punya checkbox saat pratinjau, jadi tidak ikut terkirim.
        // Saat simpan baris itu valid: harus tetap diproses seperti sebelum fitur pilihan.
        $semua = $this->semuaBarisBisaDipilih($admin, $token);
        $tersedia = array_values(array_diff($semua, ['0:0']));
        $data = Cache::get("impor_pratinjau:{$admin->id}:{$token}:data");
        $data['pilih_tersedia'] = $tersedia;
        Cache::put("impor_pratinjau:{$admin->id}:{$token}:data", $data, now()->addMinutes(30));

        $this->actingAs($admin)->post(route('kompen.import.simpan', $token), [
            'pilih_dikirim' => '1',
            'pilih' => $tersedia,
        ])->assertRedirect(route('kompen.import.selesai', $token));

        $this->assertSame(10, $this->ringkasan($admin, $token)['total']['disimpan']);
    }

    /** Semua indeks baris pada hasil PDF yang di-cache, sekaligus menandainya bisa dipilih saat pratinjau. */
    private function semuaBarisBisaDipilih($admin, string $token): array
    {
        $kunci = "impor_pratinjau:{$admin->id}:{$token}:data";
        $data = Cache::get($kunci);
        $semua = [];
        foreach ($data['hasil']['blok'] as $i => $b) {
            foreach ($b['baris'] as $j => $r) {
                $semua[] = "{$i}:{$j}";
            }
        }
        $data['pilih_tersedia'] = $semua;
        Cache::put($kunci, $data, now()->addMinutes(30));

        return $semua;
    }

    public function test_indeks_pilihan_yang_tidak_valid_ditolak(): void
    {
        [$admin, $token] = $this->siapkan();

        $this->actingAs($admin)
            ->post(route('kompen.import.simpan', $token), [
                'pilih_dikirim' => '1',
                'pilih' => ['0:0', 'bukan-indeks'],
            ])
            ->assertSessionHasErrors('pilih.1');
    }

    public function test_halaman_selesai_menampilkan_baris_yang_dilewati(): void
    {
        [$admin, $token] = $this->siapkan();

        $this->actingAs($admin)->post(route('kompen.import.simpan', $token), [
            'pilih_dikirim' => '1',
            'pilih' => ['0:0'],
        ]);

        $this->actingAs($admin)
            ->get(route('kompen.import.selesai', $token))
            ->assertOk()
            ->assertSee('Dilewati')
            ->assertSee('dilewati sesuai pilihan');
    }

    public function test_pratinjau_menampilkan_checkbox_untuk_setiap_baris_bukan_merah(): void
    {
        [$admin, $token] = $this->siapkan();

        $html = $this->actingAs($admin)
            ->get(route('kompen.import.lihat', $token))
            ->assertOk()
            ->getContent();

        $this->assertStringContainsString('name="pilih_dikirim"', $html);
        $this->assertSame(10, substr_count($html, 'data-pilih-baris'));
    }

    public function test_pratinjau_tidak_memberi_checkbox_untuk_baris_merah(): void
    {
        [$admin, $token, $hasil, $periode] = $this->siapkan();
        $hasil['blok'][0]['baris'][0]['total_sia'] = $hasil['blok'][0]['baris'][0]['a'] + 1;
        Cache::put("impor_pratinjau:{$admin->id}:{$token}", app(ImportValidator::class)
            ->analisis($hasil, $periode, $admin, 'uji.pdf', 'hash1'), now()->addMinutes(30));

        $html = $this->actingAs($admin)
            ->get(route('kompen.import.lihat', $token))
            ->assertOk()
            ->getContent();

        $this->assertSame(9, substr_count($html, 'data-pilih-baris'));
    }

    public function test_kontrol_pilih_kelas_tidak_tampil_bila_semua_baris_ditolak(): void
    {
        [$admin, $token, $hasil, $periode] = $this->siapkan();
        foreach ($hasil['blok'][0]['baris'] as $j => $r) {
            $hasil['blok'][0]['baris'][$j]['total_sia'] = $r['a'] + 1;
        }
        Cache::put("impor_pratinjau:{$admin->id}:{$token}", app(ImportValidator::class)
            ->analisis($hasil, $periode, $admin, 'uji.pdf', 'hash1'), now()->addMinutes(30));

        $html = $this->actingAs($admin)
            ->get(route('kompen.import.lihat', $token))
            ->assertOk()
            ->getContent();

        // Hanya blok kedua yang masih punya baris bisa dipilih.
        $this->assertSame(1, substr_count($html, 'data-pilih-blok'));
    }
}
