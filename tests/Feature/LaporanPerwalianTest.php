<?php

namespace Tests\Feature;

use App\Models\DosenWali;
use App\Models\JumlahKompen;
use App\Models\Mahasiswa;
use App\Models\Periode;
use App\Models\User;
use App\Services\Rekap\LaporanPerwalianData;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\SiapkanData;
use Tests\TestCase;

/** Laporan PDF seluruh mahasiswa perwalian (selesai dan belum). */
class LaporanPerwalianTest extends TestCase
{
    use RefreshDatabase, SiapkanData;

    private Periode $periode;
    private User $admin;
    private DosenWali $eva;

    protected function setUp(): void
    {
        parent::setUp();

        $this->periode = $this->buatPeriode();   // Genap 2025/2026
        $this->admin = $this->buatAkun('admin', 'admin_uji');
        $this->eva = $this->buatDosen('Eva Yumami', 'eva_uji');

        $kelasC = $this->buatKelas($this->periode, $this->eva, 'C', 2024);
        $kelasA = $this->buatKelas($this->periode, null, 'A', 2023);

        $this->buatMahasiswa($kelasC, '6304240001', 'ARSYAH KHAIRIZAL', $this->periode, 16);
        $selesai = $this->buatMahasiswa($kelasC, '6304240002', 'SUDAH SELESAI', $this->periode, 5);
        $this->buatRealisasi(JumlahKompen::where('mahasiswa_id', $selesai->id)->first(), 5);
        $this->buatMahasiswa($kelasA, '6304230003', 'ANDRI SAPUTRA', $this->periode, 8);
    }

    public function test_data_memuat_mahasiswa_selesai_dan_belum(): void
    {
        $h = app(LaporanPerwalianData::class)->ambil($this->eva->user, $this->periode, null, null);

        // Dosen wali hanya kelasnya, termasuk mahasiswa yang sudah selesai
        $this->assertSame(['6304240001', '6304240002'], array_column($h['baris'], 'nim'));
        $this->assertSame(['Belum Mulai', 'Selesai'], array_column($h['baris'], 'label'));
        $this->assertSame(['Eva Yumami', 'Eva Yumami'], array_column($h['baris'], 'dosen'));
        $this->assertSame('Dosen Wali: Eva Yumami', $h['keterangan']);
    }

    public function test_admin_mendapat_semua_dan_bisa_disaring_kelas(): void
    {
        $semua = app(LaporanPerwalianData::class)->ambil($this->admin, $this->periode, null, null);
        $this->assertSame(['6304240001', '6304240002', '6304230003'], array_column($semua['baris'], 'nim'));
        // Kelas C punya dosen wali; kelas A tidak punya -> tanda strip
        $this->assertSame(['Eva Yumami', 'Eva Yumami', '-'], array_column($semua['baris'], 'dosen'));
        $this->assertNull($semua['keterangan']);   // tanpa filter: baris keterangan tidak ditampilkan

        $kelasC = \App\Models\Kelas::where('nama_kelas', 'C')->firstOrFail();
        $saring = app(LaporanPerwalianData::class)->ambil($this->admin, $this->periode, $kelasC->id, null);
        $this->assertSame(['6304240001', '6304240002'], array_column($saring['baris'], 'nim'));
        $this->assertSame('Kelas: 4C - D4 Rekayasa Perangkat Lunak', $saring['keterangan']);
    }

    public function test_jam_wajib_terlaksana_dan_sisa_konsisten_lintas_periode(): void
    {
        // Kewajiban periode lalu tetap dihitung: wajib 16 + 16, terlaksana 8, sisa 24.
        $lalu = $this->buatPeriode('2024/2025', 'ganjil', false);
        $mhs = Mahasiswa::where('nim', '6304240001')->firstOrFail();
        $barisLalu = JumlahKompen::forceCreate([
            'mahasiswa_id' => $mhs->id, 'periode_id' => $lalu->id, 'jumlah_jam' => 16,
        ]);
        $this->buatRealisasi($barisLalu, 8);

        $h = app(LaporanPerwalianData::class)->ambil($this->admin, $this->periode, null, null);
        $baris = collect($h['baris'])->firstWhere('nim', '6304240001');

        $this->assertSame(32, $baris['wajib']);
        $this->assertSame(8, $baris['terlaksana']);
        $this->assertSame(24, $baris['sisa']);
    }

    public function test_urutan_kelas_memakai_angka_bukan_teks(): void
    {
        // Semester 2 harus di atas semester 10, walau "10A" < "2A" secara teks.
        $kelas2 = $this->buatKelas($this->periode, null, 'A', 2025);
        $kelas10 = $this->buatKelas($this->periode, null, 'A', 2021);
        $this->buatMahasiswa($kelas2, '6304250002', 'MAHASISWA DUA', $this->periode, 8);
        $this->buatMahasiswa($kelas10, '6304210001', 'MAHASISWA SEPULUH', $this->periode, 8);

        $h = app(LaporanPerwalianData::class)->ambil($this->admin, $this->periode, null, null);
        $nims = array_column($h['baris'], 'nim');

        $idx2 = array_search('6304250002', $nims, true);
        $idx10 = array_search('6304210001', $nims, true);

        $this->assertTrue($idx2 < $idx10, 'Kelas 2A harus di atas 10A');
        $this->assertSame('2A', $h['baris'][$idx2]['kelas']);
        $this->assertSame('10A', $h['baris'][$idx10]['kelas']);
    }

    public function test_pdf_terunduh_untuk_dosen_wali(): void
    {
        $res = $this->actingAs($this->eva->user)
            ->get(route('kompen.laporan.perwalian', ['periode' => $this->periode->id]));

        $res->assertOk();
        $res->assertHeader('content-type', 'application/pdf');
        $res->assertDownload('laporan-kompensasi-genap-2025-eva-yumami.pdf');
        $this->assertStringStartsWith('%PDF', (string) $res->getContent());
        $this->assertDatabaseHas('log_aktivitas', ['aksi' => 'unduh_laporan_kompensasi']);
    }

    public function test_pdf_terunduh_untuk_admin_dengan_filter(): void
    {
        $kelasC = \App\Models\Kelas::where('nama_kelas', 'C')->firstOrFail();

        $res = $this->actingAs($this->admin)->get(route('kompen.laporan.perwalian', [
            'periode' => $this->periode->id,
            'kelas'   => $kelasC->id,
            'dosen'   => $this->eva->id,
        ]));

        $res->assertOk()->assertHeader('content-type', 'application/pdf');
    }

    public function test_peran_lain_ditolak(): void
    {
        $pengawas = $this->buatPengawas('Pengawas', 'pengawas_uji');
        $this->actingAs($pengawas->user)
            ->get(route('kompen.laporan.perwalian', ['periode' => $this->periode->id]))
            ->assertForbidden();

        $mahasiswa = $this->buatAkun('mahasiswa', '6304249999');
        $this->actingAs($mahasiswa)
            ->get(route('kompen.laporan.perwalian', ['periode' => $this->periode->id]))
            ->assertForbidden();
    }
}
