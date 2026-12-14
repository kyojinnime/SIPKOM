<?php

namespace Tests\Feature;

use App\Models\JumlahKompen;
use App\Models\Kompen;
use App\Models\KompenBukti;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Tests\Support\SiapkanData;
use Tests\TestCase;

/** M2 Data Kompen mahasiswa (T5.1). */
class DataKompenMahasiswaTest extends TestCase
{
    use RefreshDatabase, SiapkanData;

    private function mahasiswaDenganRealisasi(int $jamWajib, int $jamLaksana): array
    {
        $periode = $this->buatPeriode('2025/2026', 'genap');
        $kelas = $this->buatKelas($periode, null);
        $mhs = $this->buatMahasiswa($kelas, '6304240001', 'Mahasiswa Satu', $periode, $jamWajib, true);
        $pengawas = $this->buatPengawas('Pengawas', 'p1');
        $ruang = $this->buatRuang($pengawas);

        $baris = JumlahKompen::where('mahasiswa_id', $mhs->id)->firstOrFail();

        Schema::disableForeignKeyConstraints();
        $kompen = Kompen::forceCreate([
            'jumlah_kompen_id'       => $baris->id,
            'mahasiswa_id'           => $mhs->id,
            'ruang_id'               => $ruang->id,
            'status'                 => 'selesai',
            'tgl_kompen'             => now()->toDateString(),
            'jumlah_jam_pelaksanaan' => $jamLaksana,
            'divalidasi_pada'        => now(),
            'kelompok_id'            => 'kelompok-uji',
            'kegiatan'               => 'Perawatan jaringan',
        ]);
        Schema::enableForeignKeyConstraints();

        KompenBukti::create([
            'kelompok_id'  => 'kelompok-uji',
            'jalur'        => 'bukti/uji/foto.jpg',
            'nama_asli'    => 'foto.jpg',
            'ukuran'       => 1000,
            'diunggah_oleh' => $pengawas->user_id,
        ]);

        return [$mhs, $kompen, $periode];
    }

    public function test_mahasiswa_melihat_data_dirinya(): void
    {
        [$mhs] = $this->mahasiswaDenganRealisasi(16, 4);

        $this->actingAs($mhs->user)->get(route('kompen-saya'))
            ->assertOk()
            ->assertSee('Data Kompensasi Saya')
            ->assertSee('Mahasiswa Satu')
            ->assertSee('Perawatan jaringan')
            ->assertViewHas('ring', fn ($r) => $r['wajib'] === 16 && $r['terlaksana'] === 4 && $r['sisa'] === 12);
    }

    public function test_mahasiswa_tidak_melihat_data_mahasiswa_lain(): void
    {
        [$mhs] = $this->mahasiswaDenganRealisasi(16, 4);

        $periode = $this->buatPeriode('2024/2025', 'ganjil', false);
        $kelas = $this->buatKelas($periode, null, 'D', 2023);
        $lain = $this->buatMahasiswa($kelas, '6304240002', 'Mahasiswa Dua', $periode, 8, true);

        $this->actingAs($mhs->user)->get(route('kompen-saya'))
            ->assertOk()
            ->assertSee('Mahasiswa Satu')
            ->assertDontSee('Mahasiswa Dua');
    }

    public function test_role_lain_tidak_bisa_membuka_kompen_saya(): void
    {
        $dosen = $this->buatDosen('Dosen', 'dosen_uji');
        $pengawas = $this->buatPengawas('Pengawas', 'p1');

        $this->actingAs($dosen->user)->get(route('kompen-saya'))->assertForbidden();
        $this->actingAs($pengawas->user)->get(route('kompen-saya'))->assertForbidden();
    }

    public function test_akun_mahasiswa_tanpa_data_master_tampil_kosong(): void
    {
        $akun = $this->buatAkun('mahasiswa', '6304249999', 'Tanpa Data');

        $this->actingAs($akun)->get(route('kompen-saya'))
            ->assertOk()
            ->assertSee('belum terdaftar');
    }

    public function test_keterangan_kewajiban_tampil_di_halaman_mahasiswa(): void
    {
        [$mhs] = $this->mahasiswaDenganRealisasi(16, 4);
        JumlahKompen::where('mahasiswa_id', $mhs->id)->update(['keterangan' => 'SP I']);

        $this->actingAs($mhs->user)->get(route('kompen-saya'))
            ->assertOk()
            ->assertSee('Keterangan')
            ->assertSee('SP I');
    }

    public function test_password_awal_hanya_pengingat_tidak_menghalangi_data(): void
    {
        [$mhs] = $this->mahasiswaDenganRealisasi(16, 4);
        $mhs->user->forceFill(['must_change_password' => true])->save();

        // Client ingin data tetap terbuka; pengingat cukup lewat popup dan penanda header.
        $this->actingAs($mhs->user)->get(route('kompen-saya'))
            ->assertOk()
            ->assertSee('Data Kompensasi Saya')
            ->assertSee('Password awal belum diganti');
    }
}
