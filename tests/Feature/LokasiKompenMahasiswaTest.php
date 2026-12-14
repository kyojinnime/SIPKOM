<?php

namespace Tests\Feature;

use App\Models\JumlahKompen;
use App\Models\Kompen;
use App\Models\Mahasiswa;
use App\Models\PengajuanKompen;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\SiapkanData;
use Tests\TestCase;

/** Halaman Lokasi Kompen mahasiswa: ruang terlihat dan alasannya jelas. */
class LokasiKompenMahasiswaTest extends TestCase
{
    use RefreshDatabase, SiapkanData;

    private function mahasiswaDenganSisa(): Mahasiswa
    {
        $periode = $this->buatPeriode();
        $kelas = $this->buatKelas($periode, null);

        return $this->buatMahasiswa($kelas, '6304240001', 'Mahasiswa Satu', $periode, 16, true);
    }

    public function test_sesi_terbuka_tampil_dengan_tombol_ajukan(): void
    {
        $mhs = $this->mahasiswaDenganSisa();
        $pengawas = $this->buatPengawas('Pengawas', 'p1');
        $ruang = $this->buatRuang($pengawas, null, ['nama_ruang' => 'Lab Terbuka', 'kuota' => 4]);
        $this->buatSesi($ruang, $pengawas->user, 4);

        $ruang->update(['status_tersedia' => true]);

        $this->actingAs($mhs->user)->get(route('mahasiswa.lokasi'))
            ->assertOk()
            ->assertSee('Lab Terbuka')
            ->assertSee('Ajukan')
            ->assertSee('Tersedia');
    }

    public function test_ruang_tutup_tetap_terdaftar_tanpa_tombol_ajukan(): void
    {
        $mhs = $this->mahasiswaDenganSisa();
        $pengawas = $this->buatPengawas('Pengawas', 'p1');
        $this->buatRuang($pengawas, null, ['nama_ruang' => 'Lab Tutup', 'kuota' => 4]);

        $this->actingAs($mhs->user)->get(route('mahasiswa.lokasi'))
            ->assertOk()
            ->assertSee('Lab Tutup')
            ->assertSee('Ruang sedang ditutup pengawas')
            ->assertSee('Semua ruang kompen');
    }

    public function test_ruang_terbuka_tanpa_sesi_diberi_penjelasan(): void
    {
        $mhs = $this->mahasiswaDenganSisa();
        $pengawas = $this->buatPengawas('Pengawas', 'p1');
        $this->buatRuang($pengawas, null, [
            'nama_ruang' => 'Lab Yatim', 'kuota' => 2, 'status_tersedia' => true,
        ]);

        $this->actingAs($mhs->user)->get(route('mahasiswa.lokasi'))
            ->assertOk()
            ->assertSee('Lab Yatim')
            ->assertSee('Pengawas perlu membuka ulang sesi ruang ini');
    }

    public function test_sesi_penuh_tidak_bisa_diajukan(): void
    {
        $mhs = $this->mahasiswaDenganSisa();
        $lain = $this->buatMahasiswa($mhs->kelas, '6304240002', 'Mahasiswa Dua');

        $pengawas = $this->buatPengawas('Pengawas', 'p1');
        $ruang = $this->buatRuang($pengawas, null, ['nama_ruang' => 'Lab Penuh']);
        $sesi = $this->buatSesi($ruang, $pengawas->user, 1);
        $ruang->update(['status_tersedia' => true]);

        $this->buatPengajuan($lain, $ruang, $sesi, PengajuanKompen::MENUNGGU);

        $this->actingAs($mhs->user)->get(route('mahasiswa.lokasi'))
            ->assertOk()
            ->assertSee('Kuota pengajuan sesi ini sudah penuh');
    }

    public function test_mahasiswa_dengan_sisa_nol_tidak_bisa_mengajukan(): void
    {
        $periode = $this->buatPeriode();
        $kelas = $this->buatKelas($periode, null);
        $mhs = $this->buatMahasiswa($kelas, '6304240001', 'Mahasiswa Selesai', $periode, 4, true);

        // Realisasi 4 jam = sisa 0
        $baris = JumlahKompen::where('mahasiswa_id', $mhs->id)->firstOrFail();
        $this->buatRealisasi($baris, 4);

        $pengawas = $this->buatPengawas('Pengawas', 'p1');
        $ruang = $this->buatRuang($pengawas, null, ['kuota' => 2]);
        $sesi = $this->buatSesi($ruang, $pengawas->user, 2);
        $ruang->update(['status_tersedia' => true]);

        $this->actingAs($mhs->user)->get(route('mahasiswa.lokasi'))
            ->assertOk()
            ->assertSee('Sisa jam kompensasi kamu 0');

        // Tampilan saja tidak cukup: POST langsung juga harus ditolak di server.
        $this->actingAs($mhs->user)->post(route('mahasiswa.ajukan', $sesi->id))
            ->assertSessionHasErrors('pengajuan');

        $this->assertSame(0, PengajuanKompen::count());
    }

    public function test_mahasiswa_tanpa_kewajiban_tidak_bisa_mengajukan(): void
    {
        $periode = $this->buatPeriode();
        $kelas = $this->buatKelas($periode, null);
        $mhs = $this->buatMahasiswa($kelas, '6304240001', 'Tanpa Kewajiban', $periode, 0, true);

        $pengawas = $this->buatPengawas('Pengawas', 'p1');
        $ruang = $this->buatRuang($pengawas, null, ['kuota' => 2]);
        $sesi = $this->buatSesi($ruang, $pengawas->user, 2);
        $ruang->update(['status_tersedia' => true]);

        $this->actingAs($mhs->user)->post(route('mahasiswa.ajukan', $sesi->id))
            ->assertSessionHasErrors('pengajuan');

        $this->assertSame(0, PengajuanKompen::count());
    }

    public function test_pengajuan_di_sesi_yang_sama_ditandai(): void
    {
        $mhs = $this->mahasiswaDenganSisa();
        $pengawas = $this->buatPengawas('Pengawas', 'p1');
        $ruang = $this->buatRuang($pengawas, null, ['kuota' => 4]);
        $sesi = $this->buatSesi($ruang, $pengawas->user, 4);
        $ruang->update(['status_tersedia' => true]);

        $this->buatPengajuan($mhs, $ruang, $sesi, PengajuanKompen::MENUNGGU);

        $this->actingAs($mhs->user)->get(route('mahasiswa.lokasi'))
            ->assertOk()
            ->assertSee('Kamu sudah mengajukan di sesi ini');
    }

    public function test_halaman_aksi_memakai_aset_khusus_dan_foto_thumbnail(): void
    {
        $mhs = $this->mahasiswaDenganSisa();
        $pengawas = $this->buatPengawas('Pengawas', 'p1');
        $ruang = $this->buatRuang($pengawas, null, [
            'nama_ruang' => 'Lab Foto',
            'kuota' => 4,
            'foto' => 'images/lab-jaringan.jpg',
        ]);
        $this->buatSesi($ruang, $pengawas->user, 4);
        $ruang->update(['status_tersedia' => true]);

        $this->actingAs($mhs->user)->get(route('mahasiswa.lokasi'))
            ->assertOk()
            ->assertSee('css/lokasi-kompen.css', false)
            ->assertSee('css/lokasi-kompensasi.css', false)
            ->assertSee('css/kelola-akun.css', false)
            ->assertSee('js/lokasi-kompen.js', false)
            // CSS halaman pengawas/data kompen tidak lagi dimuat di halaman ini.
            ->assertDontSee('css/pengawas.css', false)
            ->assertDontSee('css/data-kompen.css', false)
            ->assertSee('loading="lazy"', false)
            ->assertSee('alt="Foto ruang Lab Foto"', false)
            ->assertSee('width="640"', false)
            ->assertSee('/lokasi-kompensasi/foto/'.$ruang->id, false);
    }

    public function test_halaman_aksi_meminta_konfirmasi_sebelum_membatalkan(): void
    {
        $mhs = $this->mahasiswaDenganSisa();
        $pengawas = $this->buatPengawas('Pengawas', 'p1');
        $ruang = $this->buatRuang($pengawas, null, ['kuota' => 4]);
        $sesi = $this->buatSesi($ruang, $pengawas->user, 4);
        $ruang->update(['status_tersedia' => true]);
        $this->buatPengajuan($mhs, $ruang, $sesi, PengajuanKompen::MENUNGGU);

        $this->actingAs($mhs->user)->get(route('mahasiswa.lokasi'))
            ->assertOk()
            ->assertSee('Batalkan')
            ->assertSee('data-konfirmasi="Batalkan pengajuan ini?"', false)
            ->assertSee('js/lokasi-kompen.js', false);
    }

    public function test_tabel_semua_ruang_menandai_tutup_meski_ada_sesi_lama(): void
    {
        $mhs = $this->mahasiswaDenganSisa();
        $pengawas = $this->buatPengawas('Pengawas', 'p1');
        $ruang = $this->buatRuang($pengawas, null, ['nama_ruang' => 'Lab Lama', 'kuota' => 4]);
        $this->buatSesi($ruang, $pengawas->user, 4);

        $this->actingAs($mhs->user)->get(route('mahasiswa.lokasi'))
            ->assertOk()
            ->assertSee('Lab Lama')
            ->assertSee('Ruang sedang ditutup pengawas.')
            ->assertViewHas('ruangAktif', function ($daftar) use ($ruang) {
                $baris = $daftar->first(fn (array $item) => $item['ruang']->id === $ruang->id);

                return $baris !== null && $baris['status'] === 'tutup';
            });
    }

    public function test_catatan_berupa_array_tidak_menyebabkan_error_halaman(): void
    {
        $mhs = $this->mahasiswaDenganSisa();
        $pengawas = $this->buatPengawas('Pengawas', 'p1');
        $ruang = $this->buatRuang($pengawas, null, ['kuota' => 4]);
        $sesi = $this->buatSesi($ruang, $pengawas->user, 4);
        $ruang->update(['status_tersedia' => true]);

        $this->actingAs($mhs->user)->post(route('mahasiswa.ajukan', $sesi->id), [
            'catatan' => ['bukan-string'],
        ])->assertSessionHasErrors('catatan');

        // Old input berbentuk array tidak boleh membuat view 500 saat dirender ulang.
        $this->actingAs($mhs->user)->get(route('mahasiswa.lokasi'))->assertOk();
    }
}
