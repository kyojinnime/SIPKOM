<?php

namespace Tests\Feature;

use App\Models\Kelas;
use App\Models\KompenSnapshot;
use App\Models\Mahasiswa;
use App\Models\Periode;
use App\Models\RiwayatImpor;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\SiapkanData;
use Tests\TestCase;

/** Halaman baca rekap PDF periode lama di Data Kompensasi. */
class DataKompenRekapTest extends TestCase
{
    use RefreshDatabase, SiapkanData;

    /** Periode lama (rekap) + periode aktif (ledger) + dua kelas + tiga mahasiswa. */
    private function siapkan(): array
    {
        $lama = $this->buatPeriode('2025/2026', 'genap', false);
        $aktif = $this->buatPeriode('2026/2027', 'ganjil', true);
        $dosen = $this->buatDosen('Dosen A', 'dosen_rekap');
        $kelasA = $this->buatKelas($lama, $dosen, 'A', 2024);
        $kelasB = $this->buatKelas($lama, null, 'B', 2024);
        $admin = $this->buatAkun('admin', 'admin_rekap');

        $budi = $this->buatMahasiswa($kelasA, '6304240001', 'Budi');
        $sari = $this->buatMahasiswa($kelasA, '6304240002', 'Sari');
        $andi = $this->buatMahasiswa($kelasB, '6304240003', 'Andi');

        $this->rekap($budi, $lama, $kelasA, 10);
        $this->rekap($sari, $lama, $kelasA, 20);
        $this->rekap($andi, $lama, $kelasB, 5);

        return [$lama, $aktif, $kelasA, $kelasB, $admin, $dosen, $budi, $sari, $andi];
    }

    private function rekap(Mahasiswa $mhs, Periode $periode, Kelas $kelas, int $jam, ?int $importId = null): KompenSnapshot
    {
        return KompenSnapshot::forceCreate([
            'import_id'        => $importId,
            'mahasiswa_id'     => $mhs->id,
            'periode_id'       => $periode->id,
            'kelas_id'         => $kelas->id,
            'pdf_total'        => $jam,
            'dicetak_pada'     => now()->subDay(),
            'terlaksana_as_of' => 0,
            'assigned_before'  => 0,
            'delta'            => 0,
            'koreksi'          => 0,
            'status'           => 'rekap',
            'mode'             => 'rekap',
        ]);
    }

    public function test_periode_rekap_tampil_sebagai_daftar_bukan_kosong(): void
    {
        [$lama, , , , $admin] = $this->siapkan();

        $this->actingAs($admin)
            ->get(route('kompen.index', ['periode' => $lama->id]))
            ->assertOk()
            ->assertSee('Rekap PDF')
            ->assertSee('Total jam PDF')
            ->assertSee('Budi')
            ->assertSee('Sari')
            ->assertSee('Andi')
            ->assertSee('10 jam')
            ->assertSee('20 jam')
            ->assertSee('5 jam')
            ->assertDontSee('Belum ada data kompensasi');
    }

    public function test_filter_kelas_rekap_memakai_kelas_historis(): void
    {
        [$lama, , $kelasA, , $admin] = $this->siapkan();

        $this->actingAs($admin)
            ->get(route('kompen.index', ['periode' => $lama->id, 'kelas' => $kelasA->id]))
            ->assertOk()
            ->assertSee('Budi')
            ->assertSee('Sari')
            ->assertDontSee('Andi');
    }

    public function test_pencarian_rekap_berdasarkan_nama_atau_nim(): void
    {
        [$lama, , , , $admin] = $this->siapkan();

        $this->actingAs($admin)
            ->get(route('kompen.index', ['periode' => $lama->id, 'q' => 'Budi']))
            ->assertOk()
            ->assertSee('Budi')
            ->assertDontSee('Sari')
            ->assertDontSee('Andi');
    }

    public function test_snapshot_terbaru_per_mahasiswa_yang_dipakai(): void
    {
        [$lama, , $kelasA, , $admin, , $budi] = $this->siapkan();

        // Import rekap kedua untuk Budi: angka terbaru menang.
        $this->rekap($budi, $lama, $kelasA, 33);

        $this->actingAs($admin)
            ->get(route('kompen.index', ['periode' => $lama->id]))
            ->assertOk()
            ->assertSee('33 jam')
            ->assertDontSee('10 jam');
    }

    public function test_periode_ledger_tetap_memakai_halaman_lama(): void
    {
        [, $aktif, , , $admin] = $this->siapkan();

        $kelas = $this->buatKelas($aktif, null, 'C', 2024);
        $this->buatMahasiswa($kelas, '6304240009', 'Ledger', $aktif, 8);

        $this->actingAs($admin)
            ->get(route('kompen.index', ['periode' => $aktif->id]))
            ->assertOk()
            ->assertSee('Mahasiswa berkompensasi')
            ->assertDontSee('Total jam PDF');
    }

    public function test_periode_campuran_ledger_dan_rekap_bisa_dipilih(): void
    {
        [$lama, , $kelasA, , $admin] = $this->siapkan();

        // Tambah satu kewajiban aktif pada periode lama agar halaman punya dua sumber.
        $this->buatMahasiswa($kelasA, '6304240010', 'Ledger Lama', $lama, 4);

        $this->actingAs($admin)
            ->get(route('kompen.index', ['periode' => $lama->id]))
            ->assertOk()
            ->assertSee('Mahasiswa berkompensasi')
            ->assertSee('Lihat rekap PDF periode ini');

        $this->actingAs($admin)
            ->get(route('kompen.index', ['periode' => $lama->id, 'tampilan' => 'rekap']))
            ->assertOk()
            ->assertSee('Total jam PDF')
            ->assertSee('Kewajiban Aktif');
    }

    public function test_dosen_hanya_melihat_kelas_dalam_cakupannya(): void
    {
        [$lama, , , , , $dosen] = $this->siapkan();

        $this->actingAs($dosen->user)
            ->get(route('kompen.index', ['periode' => $lama->id]))
            ->assertOk()
            ->assertSee('Budi')
            ->assertSee('Sari')
            ->assertDontSee('Andi');
    }

    public function test_tautan_sumber_import_menyaring_satu_kelas(): void
    {
        [$lama, , $kelasA, , $admin, , $budi, $sari] = $this->siapkan();

        $import = RiwayatImpor::forceCreate([
            'user_id'      => $admin->id,
            'kelas_id'     => $kelasA->id,
            'periode_id'   => $lama->id,
            'nama_berkas'  => 'rekap-kelas-a.pdf',
            'hash_berkas'  => str_repeat('a', 64),
            'dicetak_pada' => now()->subDay(),
            'mode'         => 'rekap',
            'status'       => 'diterapkan',
            'ringkasan'    => ['disimpan' => 2],
        ]);

        // Snapshot milik import ini.
        KompenSnapshot::where('mahasiswa_id', $budi->id)->update(['import_id' => $import->id]);
        KompenSnapshot::where('mahasiswa_id', $sari->id)->update(['import_id' => $import->id]);

        $this->actingAs($admin)
            ->get(route('kompen.index', ['periode' => $lama->id, 'tampilan' => 'rekap', 'import' => $import->id]))
            ->assertOk()
            ->assertSee('Sumber:')
            ->assertSee('rekap-kelas-a.pdf')
            ->assertSee('Budi')
            ->assertDontSee('Andi');
    }

    public function test_halaman_rekap_tidak_memiliki_aksi_ubah_atau_batal(): void
    {
        [$lama, , , , $admin] = $this->siapkan();

        $this->actingAs($admin)
            ->get(route('kompen.index', ['periode' => $lama->id]))
            ->assertOk()
            ->assertDontSee('Tambah Data Kompensasi')
            ->assertDontSee('Batalkan Kewajiban');
    }

    public function test_rekap_terakhir_di_halaman_import_punya_tautan_lihat(): void
    {
        [$lama, , $kelasA, , $admin] = $this->siapkan();

        RiwayatImpor::forceCreate([
            'user_id'      => $admin->id,
            'kelas_id'     => $kelasA->id,
            'periode_id'   => $lama->id,
            'nama_berkas'  => 'rekap-terakhir.pdf',
            'hash_berkas'  => str_repeat('b', 64),
            'dicetak_pada' => now()->subDay(),
            'mode'         => 'rekap',
            'status'       => 'diterapkan',
            'ringkasan'    => ['disimpan' => 2],
        ]);

        $this->actingAs($admin)
            ->get(route('kompen.import'))
            ->assertOk()
            ->assertSee('Rekap terakhir')
            ->assertSee('rekap-terakhir.pdf')
            ->assertSee('tampilan=rekap', false);
    }
}
