<?php

namespace Tests\Feature;

use App\Models\JumlahKompen;
use App\Models\Kompen;
use App\Models\Mahasiswa;
use App\Models\PengajuanKompen;
use App\Models\Periode;
use App\Models\Ruang;
use App\Models\SesiRuang;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Schema;
use Tests\Support\SiapkanData;
use Tests\TestCase;

/** T4 Data diawasi + pencarian mahasiswa, dan T6.2 dashboard pengawas. */
class PengawasanTest extends TestCase
{
    use RefreshDatabase, SiapkanData;

    private function realisasi(Mahasiswa $mhs, Ruang $ruang, int $jam, ?Periode $periode = null): Kompen
    {
        $baris = JumlahKompen::where('mahasiswa_id', $mhs->id)
            ->when($periode, fn ($q) => $q->where('periode_id', $periode->id))
            ->firstOrFail();

        Schema::disableForeignKeyConstraints();
        $kompen = Kompen::forceCreate([
            'jumlah_kompen_id'       => $baris->id,
            'mahasiswa_id'           => $mhs->id,
            'ruang_id'               => $ruang->id,
            'status'                 => 'selesai',
            'tgl_kompen'             => now()->toDateString(),
            'jumlah_jam_pelaksanaan' => $jam,
            'divalidasi_pada'        => now(),
            'kelompok_id'            => 'kelompok-' . $mhs->id . '-' . $jam,
            'kegiatan'               => 'Pekerjaan ' . $mhs->nama_mahasiswa,
        ]);
        Schema::enableForeignKeyConstraints();

        return $kompen;
    }

    private function siapkanDuaRuang(): array
    {
        $periode = $this->buatPeriode();
        $kelas = $this->buatKelas($periode, null);

        $mhsA = $this->buatMahasiswa($kelas, '6304240001', 'Mahasiswa A', $periode, 16, true);
        $mhsB = $this->buatMahasiswa($kelas, '6304240002', 'Mahasiswa B', $periode, 16, true);

        $pa = $this->buatPengawas('Pengawas A', 'pa');
        $pb = $this->buatPengawas('Pengawas B', 'pb');
        $ruangA = $this->buatRuang($pa, null, ['nama_ruang' => 'Lab A']);
        $ruangB = $this->buatRuang($pb, null, ['nama_ruang' => 'Lab B']);

        $this->buatPengajuan($mhsA, $ruangA, null, PengajuanKompen::DITERIMA);
        $this->buatPengajuan($mhsB, $ruangB, null, PengajuanKompen::DITERIMA);

        $this->realisasi($mhsA, $ruangA, 4, $periode);
        $this->realisasi($mhsB, $ruangB, 4, $periode);

        return [$periode, $mhsA, $mhsB, $pa, $pb, $ruangA, $ruangB];
    }

    public function test_daftar_diawasi_hanya_ruang_yang_dipegang(): void
    {
        [, $mhsA, $mhsB, $pa] = $this->siapkanDuaRuang();

        $this->actingAs($pa->user)->get(route('pengawas.pengawasan'))
            ->assertOk()
            ->assertSee('Mahasiswa A')
            ->assertDontSee('Mahasiswa B')
            ->assertViewHas('totalMahasiswa', 1);
    }

    public function test_admin_melihat_semua_ruang(): void
    {
        [, $mhsA, $mhsB] = $this->siapkanDuaRuang();
        $admin = $this->buatAkun('admin', 'admin_uji');

        $this->actingAs($admin)->get(route('pengawas.pengawasan'))
            ->assertOk()
            ->assertSee('Mahasiswa A')
            ->assertSee('Mahasiswa B')
            ->assertViewHas('totalMahasiswa', 2);
    }

    public function test_pencarian_hanya_pengajuan_diterima_di_ruang_yang_dipegang(): void
    {
        [$periode, $mhsA, , $pa] = $this->siapkanDuaRuang();

        // Hanya pengajuan A yang diterima di Lab A (milik pa)
        $this->actingAs($pa->user)
            ->getJson(route('pengawas.pengawasan.mahasiswa', ['q' => 'Mahasiswa']))
            ->assertOk()
            ->assertJsonCount(1, 'hasil')
            ->assertJsonPath('hasil.0.pengajuan_id', PengajuanKompen::where('mahasiswa_id', $mhsA->id)->first()->id);

        // Kurang dari 3 karakter tidak mencari
        $this->actingAs($pa->user)
            ->getJson(route('pengawas.pengawasan.mahasiswa', ['q' => 'Ma']))
            ->assertOk()->assertJsonCount(0, 'hasil');
    }

    public function test_pencarian_catat_jam_tidak_membocorkan_hasil_dari_nim_di_luar_cakupan(): void
    {
        [, , $mhsB, $pa] = $this->siapkanDuaRuang();

        // NIM B ada di ruang pengawas lain; hasil untuk pengawas A harus kosong.
        $this->actingAs($pa->user)
            ->getJson(route('pengawas.pengawasan.mahasiswa', ['q' => $mhsB->nim]))
            ->assertOk()
            ->assertJsonCount(0, 'hasil');
    }

    public function test_dashboard_menghitung_kartu_dalam_cakupan(): void
    {
        [$periode, $mhsA, , $pa, , $ruangA] = $this->siapkanDuaRuang();

        // Realisasi 4 jam sudah dibuat pada bulan ini; sisa A = 12
        $this->actingAs($pa->user)->get(route('pengawas.dashboard'))
            ->assertOk()
            ->assertViewHas('ruangDipegang', 1)
            ->assertViewHas('mahasiswaBerjalan', 1)
            ->assertViewHas('jamBulanIni', 4)
            ->assertSee('Dashboard Pengawas');
    }

    public function test_dashboard_tidak_menghitung_mahasiswa_yang_sudah_diselesaikan(): void
    {
        [, $mhsA, , $pa] = $this->siapkanDuaRuang();

        $pengajuan = PengajuanKompen::where('mahasiswa_id', $mhsA->id)
            ->where('status', PengajuanKompen::DITERIMA)->firstOrFail();

        $this->actingAs($pa->user)
            ->post(route('pengawas.pengajuan.selesaikan', $pengajuan->id), ['catat_jam' => 0],
                ['Accept' => 'application/json'])
            ->assertOk();

        // Realisasi lama tetap ada, tetapi mahasiswa tidak lagi "berjalan" di ruang itu.
        $this->actingAs($pa->user)->get(route('pengawas.dashboard'))
            ->assertOk()
            ->assertViewHas('mahasiswaBerjalan', 0);
    }

    public function test_dashboard_menampilkan_rincian_status_dan_sisa_jam(): void
    {
        [, , , $pa] = $this->siapkanDuaRuang();

        // Mahasiswa A: wajib 16, ternilai 4 -> berjalan, sisa 12.
        $this->actingAs($pa->user)->get(route('pengawas.dashboard'))
            ->assertOk()
            ->assertViewHas('statusRingkas', [
                'belum_mulai' => 0,
                'berjalan'    => 1,
                'selesai'     => 0,
            ])
            ->assertViewHas('totalSisa', 12);
    }

    public function test_dashboard_menampilkan_pengajuan_menunggu_hanya_di_ruang_yang_dipegang(): void
    {
        [, $mhsA, , $pa, $pb, $ruangA] = $this->siapkanDuaRuang();

        $mhsC = $this->buatMahasiswa($mhsA->kelas, '6304240003', 'Mahasiswa C');
        $sesiA = SesiRuang::where('ruang_id', $ruangA->id)->firstOrFail();
        $this->buatPengajuan($mhsC, $ruangA, $sesiA, PengajuanKompen::MENUNGGU);

        $this->actingAs($pa->user)->get(route('pengawas.dashboard'))
            ->assertOk()
            ->assertViewHas('pengajuanMenunggu', 1)
            ->assertViewHas('pengajuanMenungguTerbaru', fn ($daftar) => $daftar->count() === 1
                && $daftar->first()->mahasiswa->nama_mahasiswa === 'Mahasiswa C')
            ->assertSee('Mahasiswa C');

        // Pengawas ruang lain tidak boleh melihat pengajuan itu.
        $this->actingAs($pb->user)->get(route('pengawas.dashboard'))
            ->assertOk()
            ->assertViewHas('pengajuanMenunggu', 0)
            ->assertDontSee('Mahasiswa C');
    }

    public function test_dashboard_menghitung_ruang_penuh_dan_ruang_dibuka(): void
    {
        [, , , $pa, , $ruangA] = $this->siapkanDuaRuang();

        $ruangA->update(['status_tersedia' => true]);
        SesiRuang::where('ruang_id', $ruangA->id)->firstOrFail()->update(['kuota' => 1]);

        // Satu pengajuan diterima di sesi berkuota 1 berarti ruang penuh.
        $this->actingAs($pa->user)->get(route('pengawas.dashboard'))
            ->assertOk()
            ->assertViewHas('ruangDibuka', 1)
            ->assertViewHas('ruangPenuh', 1);
    }

    public function test_dashboard_tidak_menghitung_ruang_nonaktif_sebagai_penuh(): void
    {
        [, , , $pa, , $ruangA] = $this->siapkanDuaRuang();

        // Ruang nonaktif tidak dibuka, jadi tidak boleh dihitung "penuh" walau sesinya berisi.
        $ruangA->update(['aktif' => false, 'status_tersedia' => true]);
        SesiRuang::where('ruang_id', $ruangA->id)->firstOrFail()->update(['kuota' => 1]);

        $this->actingAs($pa->user)->get(route('pengawas.dashboard'))
            ->assertOk()
            ->assertViewHas('ruangDibuka', 0)
            ->assertViewHas('ruangPenuh', 0);
    }

    public function test_hapus_dan_ubah_dari_daftar_tetap_terotorisasi(): void
    {
        [, , , $pa, $pb, $ruangA] = $this->siapkanDuaRuang();

        $kelompok = Kompen::where('ruang_id', $ruangA->id)->firstOrFail()->kelompok_id;

        // Pengawas ruang lain tidak boleh menghapus
        $this->actingAs($pb->user)
            ->deleteJson(route('pengawas.realisasi.hapus', $kelompok))->assertForbidden();

        // Pemilik boleh menghapus
        $this->actingAs($pa->user)
            ->deleteJson(route('pengawas.realisasi.hapus', $kelompok))->assertOk();
    }

    /** Realisasi tanpa pengajuan (data lama) tidak memenuhi daftar default. */
    public function test_mahasiswa_tanpa_pengajuan_tidak_tampil_kecuali_diminta(): void
    {
        $periode = $this->buatPeriode();
        $kelas = $this->buatKelas($periode, null);
        $lama = $this->buatMahasiswa($kelas, '6304240009', 'Mahasiswa Lama', $periode, 16, true);

        $pengawas = $this->buatPengawas('Pengawas', 'p1');
        $ruang = $this->buatRuang($pengawas);

        // Realisasi lama: ada kelompok_id tetap, tetapi tanpa pengajuan diterima
        Schema::disableForeignKeyConstraints();
        Kompen::forceCreate([
            'jumlah_kompen_id'       => JumlahKompen::where('mahasiswa_id', $lama->id)->first()->id,
            'mahasiswa_id'           => $lama->id,
            'ruang_id'               => $ruang->id,
            'status'                 => 'selesai',
            'tgl_kompen'             => now()->toDateString(),
            'jumlah_jam_pelaksanaan' => 4,
            'divalidasi_pada'        => now(),
        ]);
        Schema::enableForeignKeyConstraints();

        // Default: tidak masuk daftar mahasiswa, tetapi jumlah data lama diberitahukan
        $this->actingAs($pengawas->user)->get(route('pengawas.pengawasan'))
            ->assertOk()
            ->assertViewHas('totalMahasiswa', 0)
            ->assertViewHas('jumlahLama', 1)
            ->assertSee('Tampilkan data lama');

        // Dengan ?lama=1: tampil sebagai data lama
        $this->actingAs($pengawas->user)->get(route('pengawas.pengawasan', ['lama' => 1]))
            ->assertOk()
            ->assertSee('Mahasiswa Lama')
            ->assertSee('Data lama');
    }

    /** Baris realisasi tanpa kelompok/bukti tidak boleh punya tombol ubah/hapus. */
    public function test_baris_lama_tidak_bisa_diubah_atau_dihapus(): void
    {
        $periode = $this->buatPeriode();
        $kelas = $this->buatKelas($periode, null);
        $lama = $this->buatMahasiswa($kelas, '6304240009', 'Mahasiswa Lama', $periode, 16, true);

        $pengawas = $this->buatPengawas('Pengawas', 'p1');
        $ruang = $this->buatRuang($pengawas);

        // Tanpa kelompok_id = catatan lama sebelum fitur bukti ada
        Schema::disableForeignKeyConstraints();
        Kompen::forceCreate([
            'jumlah_kompen_id'       => JumlahKompen::where('mahasiswa_id', $lama->id)->first()->id,
            'mahasiswa_id'           => $lama->id,
            'ruang_id'               => $ruang->id,
            'status'                 => 'selesai',
            'tgl_kompen'             => now()->toDateString(),
            'jumlah_jam_pelaksanaan' => 4,
            'divalidasi_pada'        => now(),
        ]);
        Schema::enableForeignKeyConstraints();

        $this->actingAs($pengawas->user)->get(route('pengawas.pengawasan'))
            ->assertOk()
            ->assertSee('Catatan lama')
            ->assertDontSee('data-hapus-realisasi', false);
    }

    public function test_admin_melihat_aksi_operasional(): void
    {
        $this->siapkanDuaRuang();
        $admin = $this->buatAkun('admin', 'admin_uji');

        $this->actingAs($admin)->get(route('pengawas.pengawasan'))
            ->assertOk()
            ->assertDontSee('Mode lihat')
            ->assertSee('data-catat-buka', false)
            ->assertSee('data-ubah-realisasi', false)
            ->assertSee('data-hapus-realisasi', false);
    }

    /** Kompensasi yang sudah ditutup tetap terlihat agar riwayat tidak hilang. */
    public function test_pengajuan_selesai_tetap_tampil_di_daftar(): void
    {
        $periode = $this->buatPeriode();
        $kelas = $this->buatKelas($periode, null);
        $mhs = $this->buatMahasiswa($kelas, '6304240001', 'Mahasiswa Selesai', $periode, 16, true);
        $pengawas = $this->buatPengawas('Pengawas', 'p1');
        $ruang = $this->buatRuang($pengawas);

        $pengajuan = $this->buatPengajuan($mhs, $ruang, null, PengajuanKompen::DITERIMA);
        $pengajuan->update([
            'status'      => PengajuanKompen::SELESAI,
            'selesai_pada' => now(),
        ]);

        $this->actingAs($pengawas->user)->get(route('pengawas.pengawasan'))
            ->assertOk()
            ->assertSee('Mahasiswa Selesai')
            ->assertSee('Sudah ditutup')
            ->assertViewHas('totalMahasiswa', 1);
    }

    /** Ruang nonaktif tidak dihitung sebagai ruang yang sedang dibuka. */
    public function test_ringkasan_ruang_dibuka_hanya_menghitung_ruang_aktif(): void
    {
        $pengawas = $this->buatPengawas('Pengawas', 'p1');
        $this->buatRuang($pengawas, null, ['status_tersedia' => true]);
        $this->buatRuang($pengawas, null, [
            'nama_ruang'     => 'Lab Nonaktif',
            'status_tersedia' => true,
            'aktif'           => false,
        ]);

        $this->actingAs($pengawas->user)->get(route('pengawas.pengawasan'))
            ->assertOk()
            ->assertViewHas('ruangDibuka', 1);
    }

    /** Satu mahasiswa dengan dua pengajuan diterima hanya muncul sekali di pencarian. */
    public function test_pencarian_tidak_mengembalikan_mahasiswa_ganda(): void
    {
        $periode = $this->buatPeriode();
        $kelas = $this->buatKelas($periode, null);
        $mhs = $this->buatMahasiswa($kelas, '6304240001', 'Mahasiswa Ganda', $periode, 16, true);
        $pengawas = $this->buatPengawas('Pengawas', 'p1');
        $ruangA = $this->buatRuang($pengawas, null, ['nama_ruang' => 'Lab A']);
        $ruangB = $this->buatRuang($pengawas, null, ['nama_ruang' => 'Lab B']);

        $this->buatPengajuan($mhs, $ruangA, null, PengajuanKompen::DITERIMA);
        $this->buatPengajuan($mhs, $ruangB, null, PengajuanKompen::DITERIMA);

        $this->actingAs($pengawas->user)
            ->getJson(route('pengawas.pengawasan.mahasiswa', ['q' => 'Ganda']))
            ->assertOk()
            ->assertJsonCount(1, 'hasil');
    }

    /** Ruang nonaktif menolak jam baru, tetapi riwayat lama tetap bisa dikoreksi. */
    public function test_catat_realtisasi_di_ruang_nonaktif_ditolak(): void
    {
        $periode = $this->buatPeriode();
        $kelas = $this->buatKelas($periode, null);
        $mhs = $this->buatMahasiswa($kelas, '6304240001', 'Mahasiswa Nonaktif', $periode, 16, true);
        $pengawas = $this->buatPengawas('Pengawas', 'p1');
        $ruang = $this->buatRuang($pengawas, null, ['aktif' => false]);
        $pengajuan = $this->buatPengajuan($mhs, $ruang, null, PengajuanKompen::DITERIMA);

        $this->actingAs($pengawas->user)
            ->postJson(route('pengawas.realisasi.catat'), [
                'pengajuan_id' => $pengajuan->id,
                'mahasiswa_id' => $mhs->id,
                'ruang_id'     => $ruang->id,
                'tanggal'      => now()->toDateString(),
                'jam_kredit'   => 2,
                'bukti'        => [UploadedFile::fake()->image('bukti.jpg', 100, 100)],
            ])
            ->assertForbidden();
    }

    /** Menutup pengajuan tanpa jam tetap boleh walau ruangnya nonaktif. */
    public function test_selesaikan_dengan_jam_baru_di_ruang_nonaktif_ditolak(): void
    {
        $periode = $this->buatPeriode();
        $kelas = $this->buatKelas($periode, null);
        $mhs = $this->buatMahasiswa($kelas, '6304240001', 'Mahasiswa Nonaktif', $periode, 16, true);
        $pengawas = $this->buatPengawas('Pengawas', 'p1');
        $ruang = $this->buatRuang($pengawas, null, ['aktif' => false]);
        $pengajuan = $this->buatPengajuan($mhs, $ruang, null, PengajuanKompen::DITERIMA);

        $this->actingAs($pengawas->user)
            ->postJson(route('pengawas.pengajuan.selesaikan', $pengajuan->id), [
                'catat_jam'  => 1,
                'tanggal'    => now()->toDateString(),
                'jam_kredit' => 2,
                'bukti'      => [UploadedFile::fake()->image('bukti.jpg', 100, 100)],
            ])
            ->assertStatus(422)
            ->assertJsonPath(
                'errors.catat_jam.0',
                'Ruang sudah nonaktif. Tutup pengajuan tanpa menambah jam baru.'
            );
    }
}
