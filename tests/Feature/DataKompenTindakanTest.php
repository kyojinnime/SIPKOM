<?php

namespace Tests\Feature;

use App\Models\JumlahKompen;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\SiapkanData;
use Tests\TestCase;

/** Tombol ubah/batalkan pada Data Kompensasi, termasuk saat filter "Semua periode". */
class DataKompenTindakanTest extends TestCase
{
    use RefreshDatabase, SiapkanData;

    public function test_semua_periode_menampilkan_aksi_ubah_bila_hanya_ada_satu_kewajiban_aktif(): void
    {
        $periode = $this->buatPeriode();
        $admin = $this->buatAkun('admin', 'admin_uji');
        $kelas = $this->buatKelas($periode, null);
        $this->buatMahasiswa($kelas, '6304240001', 'Mahasiswa Satu', $periode, 16);

        $this->actingAs($admin)
            ->get(route('kompen.index', ['periode' => 'semua']))
            ->assertOk()
            ->assertSee('data-aksi="ubah"', false);
    }

    public function test_daftar_data_kompen_urut_nim_terkecil_dan_memakai_label_baru(): void
    {
        $periode = $this->buatPeriode();
        $admin = $this->buatAkun('admin', 'admin_urut');
        $kelas = $this->buatKelas($periode, null);
        $this->buatMahasiswa($kelas, '6304240002', 'Zulkifli', $periode, 2);
        $this->buatMahasiswa($kelas, '6304240010', 'Andi', $periode, 2);
        $this->buatMahasiswa($kelas, '6304240058', 'Budi', $periode, 2);

        $this->actingAs($admin)
            ->get(route('kompen.index'))
            ->assertOk()
            ->assertSee('Nama Mahasiswa')
            ->assertSee('Jam Kompensasi')
            ->assertViewHas('daftar', fn ($d) => collect($d->items())->pluck('nama')->all() === ['Zulkifli', 'Andi', 'Budi']);
    }

    public function test_dosen_tanpa_penugasan_di_periode_baris_tidak_melihat_aksi(): void
    {
        $periodeLalu = $this->buatPeriode('2024/2025', 'ganjil', false);
        $periodeIni = $this->buatPeriode();
        $dosen = $this->buatDosen('Eva', 'eva');
        $kelas = $this->buatKelas($periodeLalu, $dosen);
        $this->buatMahasiswa($kelas, '6304240001', 'Mahasiswa Satu', $periodeIni, 16);

        $this->actingAs($dosen->user)
            ->get(route('kompen.index', ['periode' => 'semua']))
            ->assertOk()
            ->assertSee('Detail progres Mahasiswa Satu')
            ->assertDontSee('data-aksi="ubah"', false)
            ->assertDontSee('data-aksi="batal"', false)
            ->assertDontSee('data-aksi="hapus"', false);
    }

    public function test_detail_dosen_tanpa_penugasan_di_periode_baris_tidak_menampilkan_aksi(): void
    {
        $periodeLalu = $this->buatPeriode('2024/2025', 'ganjil', false);
        $periodeIni = $this->buatPeriode();
        $dosen = $this->buatDosen('Eva', 'eva');
        $kelas = $this->buatKelas($periodeLalu, $dosen);
        $mhs = $this->buatMahasiswa($kelas, '6304240001', 'Mahasiswa Satu', $periodeIni, 16);

        $this->actingAs($dosen->user)
            ->get(route('kompen.mahasiswa', $mhs->id))
            ->assertOk()
            ->assertDontSee('data-aksi="ubah"', false)
            ->assertDontSee('data-aksi="batal"', false);
    }

    public function test_dosen_di_periode_baris_tetap_melihat_aksi(): void
    {
        $periode = $this->buatPeriode();
        $dosen = $this->buatDosen('Eva', 'eva');
        $kelas = $this->buatKelas($periode, $dosen);
        $mhs = $this->buatMahasiswa($kelas, '6304240001', 'Mahasiswa Satu', $periode, 16);

        $this->actingAs($dosen->user)
            ->get(route('kompen.index', ['periode' => 'semua']))
            ->assertOk()
            ->assertSee('data-aksi="ubah"', false)
            ->assertSee('data-aksi="batal"', false);

        $this->get(route('kompen.mahasiswa', $mhs->id))
            ->assertOk()
            ->assertSee('data-aksi="ubah"', false)
            ->assertSee('data-aksi="batal"', false);
    }

    public function test_semua_periode_tanpa_aksi_ubah_bila_kewajiban_lebih_dari_satu(): void
    {
        $periode = $this->buatPeriode();
        $periodeLalu = $this->buatPeriode('2024/2025', 'ganjil', false);
        $admin = $this->buatAkun('admin', 'admin_uji');
        $kelas = $this->buatKelas($periode, null);
        $mhs = $this->buatMahasiswa($kelas, '6304240001', 'Mahasiswa Satu', $periode, 16);
        JumlahKompen::forceCreate([
            'mahasiswa_id' => $mhs->id,
            'periode_id' => $periodeLalu->id,
            'jumlah_jam' => 8,
        ]);

        $this->actingAs($admin)
            ->get(route('kompen.index', ['periode' => 'semua']))
            ->assertOk()
            ->assertDontSee('data-aksi="ubah"', false);
    }

    public function test_detail_menampilkan_pratinjau_form_setelah_semua_jam_selesai(): void
    {
        $periode = $this->buatPeriode();
        $admin = $this->buatAkun('admin', 'admin_form');
        $kelas = $this->buatKelas($periode, null);
        $mhs = $this->buatMahasiswa($kelas, '6304240001', 'Mahasiswa Satu', $periode, 4, true);
        $baris = JumlahKompen::where('mahasiswa_id', $mhs->id)->firstOrFail();
        $this->buatRealisasi($baris, 4);

        $this->actingAs($admin)->get(route('kompen.mahasiswa', $mhs->id))
            ->assertOk()
            ->assertSee('Pratinjau Form')
            ->assertSee(route('kompen.form.pratinjau', $mhs->id), false);
    }

    public function test_pratinjau_form_hanya_untuk_mahasiswa_dalam_cakupan_dosen(): void
    {
        $periode = $this->buatPeriode();
        $dosen = $this->buatDosen('Eva', 'eva_form');
        $kelas = $this->buatKelas($periode, $dosen);
        $mhs = $this->buatMahasiswa($kelas, '6304240001', 'Mahasiswa Satu', $periode, 4, true);
        $baris = JumlahKompen::where('mahasiswa_id', $mhs->id)->firstOrFail();
        $this->buatRealisasi($baris, 4);

        $this->actingAs($dosen->user)->get(route('kompen.form.pratinjau', $mhs->id))
            ->assertOk()
            ->assertSee('Pratinjau Form Pelaksanaan Kompensasi')
            ->assertSee(route('publik.form', $mhs->id), false)
            ->assertSee(route('kompen.mahasiswa', $mhs->id), false);

        $lain = $this->buatKelas($periode, null, 'A');
        $mhsLain = $this->buatMahasiswa($lain, '6304240002', 'Mahasiswa Lain', $periode, 4, true);
        $barisLain = JumlahKompen::where('mahasiswa_id', $mhsLain->id)->firstOrFail();
        $this->buatRealisasi($barisLain, 4);

        $this->actingAs($dosen->user)->get(route('kompen.form.pratinjau', $mhsLain->id))
            ->assertForbidden();
    }

    public function test_data_kompen_menawarkan_ukuran_halaman_dan_menghormati_pilihannya(): void
    {
        $periode = $this->buatPeriode();
        $admin = $this->buatAkun('admin', 'admin_ukuran');
        $kelas = $this->buatKelas($periode, null);
        for ($i = 1; $i <= 24; $i++) {
            $this->buatMahasiswa($kelas, '63042401'.str_pad((string) $i, 2, '0', STR_PAD_LEFT), 'Mahasiswa '.$i, $periode, 2);
        }

        $this->actingAs($admin)
            ->get(route('kompen.index', ['per_page' => 50]))
            ->assertOk()
            ->assertSee('Baris per halaman')                  // selalu tampil, seperti halaman publik
            ->assertSee('per_page=100#daftar', false)         // tautan pilihan lain
            ->assertSee('name="per_page" value="50"', false)  // filter tidak mengembalikannya ke bawaan
            ->assertViewHas('perHalaman', 50)
            ->assertViewHas('daftar', fn ($d) => $d->count() === 24);
    }
}
