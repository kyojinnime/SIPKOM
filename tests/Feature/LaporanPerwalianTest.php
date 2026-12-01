<?php

namespace Tests\Feature;

use App\Models\DosenWali;
use App\Models\JumlahKompen;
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
        $this->assertSame('Dosen Wali: Eva Yumami', $h['keterangan']);
    }

    public function test_admin_mendapat_semua_dan_bisa_disaring_kelas(): void
    {
        $semua = app(LaporanPerwalianData::class)->ambil($this->admin, $this->periode, null, null);
        $this->assertSame(['6304240001', '6304240002', '6304230003'], array_column($semua['baris'], 'nim'));
        $this->assertSame('Semua Dosen Wali', $semua['keterangan']);

        $kelasC = \App\Models\Kelas::where('nama_kelas', 'C')->firstOrFail();
        $saring = app(LaporanPerwalianData::class)->ambil($this->admin, $this->periode, $kelasC->id, null);
        $this->assertSame(['6304240001', '6304240002'], array_column($saring['baris'], 'nim'));
    }

    public function test_pdf_terunduh_untuk_dosen_wali(): void
    {
        $res = $this->actingAs($this->eva->user)
            ->get(route('kompen.laporan.perwalian', ['periode' => $this->periode->id]));

        $res->assertOk();
        $res->assertHeader('content-type', 'application/pdf');
        $res->assertDownload();
        $this->assertStringStartsWith('%PDF', (string) $res->getContent());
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
