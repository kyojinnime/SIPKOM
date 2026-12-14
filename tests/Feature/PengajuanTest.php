<?php

namespace Tests\Feature;

use App\Models\PengajuanKompen;
use App\Models\Periode;
use App\Models\Ruang;
use App\Models\SesiRuang;
use App\Services\KompenHitung;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\Support\SiapkanData;
use Tests\TestCase;

/** Sprint 4: sesi ruang, pengajuan, terima/tolak, kuota, kedaluwarsa. */
class PengajuanTest extends TestCase
{
    use RefreshDatabase, SiapkanData;

    private function siapkan(int $jamWajib = 16, int $kuotaRuang = 5): array
    {
        $periode = $this->buatPeriode('2025/2026', 'genap');
        $kelas = $this->buatKelas($periode, null);
        $mhs = $this->buatMahasiswa($kelas, '6304240001', 'Mahasiswa Satu', $periode, $jamWajib, true);
        $pengawas = $this->buatPengawas('Pengawas', 'p1');
        $ruang = $this->buatRuang($pengawas, null, ['kuota' => $kuotaRuang]);

        return [$periode, $kelas, $mhs, $pengawas, $ruang];
    }

    private function bukaSesi(Ruang $ruang, int $kuota): SesiRuang
    {
        $pengguna = $ruang->pengawas->user;
        $this->actingAs($pengguna)->patchJson(route('pengawas.lokasi.status', $ruang->id), [
            'tersedia' => true,
            'kuota' => $kuota,
        ])->assertOk();

        return SesiRuang::where('ruang_id', $ruang->id)->whereNull('ditutup_pada')->latest('id')->firstOrFail();
    }

    public function test_buka_ruang_membuat_sesi_dengan_snapshot_kuota(): void
    {
        [, , , , $ruang] = $this->siapkan();

        $sesi = $this->bukaSesi($ruang, 3);

        $this->assertSame(3, $sesi->kuota);
        $this->assertNull($sesi->ditutup_pada);
        $this->assertTrue($ruang->fresh()->status_tersedia);
        $this->assertSame(3, $ruang->fresh()->kuota);
        $this->assertDatabaseHas('log_aktivitas', ['aksi' => 'sesi_buka']);
    }

    public function test_mahasiswa_mengajukan_dan_pengawas_menerima(): void
    {
        [, , $mhs, $pengawas, $ruang] = $this->siapkan();
        $sesi = $this->bukaSesi($ruang, 5);

        $this->actingAs($mhs->user)->post(route('mahasiswa.ajukan', $sesi->id), [
            'catatan' => 'Bisa datang pagi',
        ])->assertRedirect();

        $pengajuan = PengajuanKompen::firstOrFail();
        $this->assertSame(PengajuanKompen::MENUNGGU, $pengajuan->status);
        $this->assertSame($sesi->id, $pengajuan->sesi_ruang_id);
        $this->assertDatabaseHas('notifikasi', [
            'user_id' => $pengawas->user_id, 'jenis' => 'pengajuan',
        ]);

        $this->actingAs($pengawas->user)
            ->patch(route('pengawas.pengajuan.terima', $pengajuan->id))
            ->assertRedirect();

        $this->assertSame(PengajuanKompen::DITERIMA, $pengajuan->fresh()->status);
        $this->assertDatabaseHas('notifikasi', [
            'user_id' => $mhs->user_id, 'jenis' => 'pengajuan',
        ]);
    }

    public function test_yang_ditolak_bisa_langsung_mengajukan_ke_ruang_lain(): void
    {
        [, , $mhs, $pengawas, $ruang] = $this->siapkan();
        $sesi = $this->bukaSesi($ruang, 5);

        $this->actingAs($mhs->user)->post(route('mahasiswa.ajukan', $sesi->id))->assertRedirect();
        $pengajuan = PengajuanKompen::where('mahasiswa_id', $mhs->id)->firstOrFail();

        $this->actingAs($pengawas->user)
            ->patch(route('pengawas.pengajuan.tolak', $pengajuan->id), ['alasan' => 'Jadwal penuh'])
            ->assertRedirect();

        // Ruang yang sama masih ditolak pada hari yang sama.
        $this->actingAs($mhs->user)->post(route('mahasiswa.ajukan', $sesi->id))
            ->assertSessionHasErrors('pengajuan');
        $this->assertSame(1, PengajuanKompen::where('mahasiswa_id', $mhs->id)->count());

        // Ruang lain tetap boleh dipakai karena penolakan membebaskan slot.
        $ruangLain = $this->buatRuang($pengawas, null, ['nama_ruang' => 'Lab Lain', 'kuota' => 5]);
        $sesiLain = $this->bukaSesi($ruangLain, 5);
        $this->actingAs($mhs->user)->post(route('mahasiswa.ajukan', $sesiLain->id))->assertRedirect();

        $this->assertSame(2, PengajuanKompen::where('mahasiswa_id', $mhs->id)->count());
    }

    public function test_yang_ditolak_boleh_mengajukan_lagi_ke_ruang_sama_besok(): void
    {
        [, , $mhs, $pengawas, $ruang] = $this->siapkan();
        $sesi = $this->bukaSesi($ruang, 5);

        $this->actingAs($mhs->user)->post(route('mahasiswa.ajukan', $sesi->id))->assertRedirect();
        $pengajuan = PengajuanKompen::where('mahasiswa_id', $mhs->id)->firstOrFail();

        $this->actingAs($pengawas->user)
            ->patch(route('pengawas.pengajuan.tolak', $pengajuan->id), ['alasan' => 'Jadwal penuh'])
            ->assertRedirect();

        $this->travel(1)->days();

        $this->actingAs($mhs->user)->post(route('mahasiswa.ajukan', $sesi->id))->assertRedirect();

        $this->assertSame(2, PengajuanKompen::where('mahasiswa_id', $mhs->id)->count());
    }

    public function test_halaman_pengajuan_tampil_dan_tolak_dengan_alasan(): void
    {
        [, , $mhs, , $ruang] = $this->siapkan();
        $sesi = $this->bukaSesi($ruang, 5);
        $this->actingAs($mhs->user)->post(route('mahasiswa.ajukan', $sesi->id))->assertRedirect();

        $this->actingAs($ruang->pengawas->user)->get(route('pengawas.pengajuan'))
            ->assertOk()
            ->assertSee('Mahasiswa Satu')
            ->assertSee($ruang->nama_ruang);

        $pengajuan = PengajuanKompen::firstOrFail();
        $this->actingAs($ruang->pengawas->user)->patch(
            route('pengawas.pengajuan.tolak', $pengajuan->id), ['alasan' => 'Jadwal penuh']
        )->assertRedirect();

        $this->assertSame(PengajuanKompen::DITOLAK, $pengajuan->fresh()->status);
        $this->assertSame('Jadwal penuh', $pengajuan->fresh()->alasan_tolak);
    }

    public function test_kuota_membatasi_jumlah_pengajuan_bukan_jumlah_diterima(): void
    {
        [$periode, $kelas, $mhs, , $ruang] = $this->siapkan();
        $mhs2 = $this->buatMahasiswa($kelas, '6304240002', 'Mahasiswa Dua', $periode, 16, true);
        $sesi = $this->bukaSesi($ruang, 2);

        $this->actingAs($mhs->user)->post(route('mahasiswa.ajukan', $sesi->id))->assertRedirect();
        $this->actingAs($mhs2->user)->post(route('mahasiswa.ajukan', $sesi->id))->assertRedirect();

        // Kuota 2 penuh: pengajuan ketiga (mahasiswa lain) ditolak sistem
        $mhs3 = $this->buatMahasiswa($kelas, '6304240003', 'Mahasiswa Tiga', $periode, 16, true);
        $this->actingAs($mhs3->user)->post(route('mahasiswa.ajukan', $sesi->id))
            ->assertSessionHasErrors('sesi');

        // Pengawas hanya menerima 1; pengajuan lain tetap menunggu (tidak otomatis ditolak)
        $satu = PengajuanKompen::where('mahasiswa_id', $mhs->id)->firstOrFail();
        $this->actingAs($ruang->pengawas->user)
            ->patch(route('pengawas.pengajuan.terima', $satu->id))->assertRedirect();

        $this->assertSame(1, PengajuanKompen::where('status', PengajuanKompen::MENUNGGU)->count());
    }

    public function test_terima_membatalkan_pengajuan_aktif_lain_mahasiswa(): void
    {
        [, , $mhs, , $ruang] = $this->siapkan();

        $pengawas2 = $this->buatPengawas('Pengawas Dua', 'p2');
        $ruang2 = $this->buatRuang($pengawas2, null, ['nama_ruang' => 'Lab Dua']);

        $sesiA = $this->bukaSesi($ruang, 5);
        $sesiB = $this->bukaSesi($ruang2, 5);

        $this->actingAs($mhs->user)->post(route('mahasiswa.ajukan', $sesiA->id))->assertRedirect();
        $this->actingAs($mhs->user)->post(route('mahasiswa.ajukan', $sesiB->id))->assertRedirect();

        $pA = PengajuanKompen::where('sesi_ruang_id', $sesiA->id)->firstOrFail();
        $pB = PengajuanKompen::where('sesi_ruang_id', $sesiB->id)->firstOrFail();

        $this->actingAs($ruang->pengawas->user)
            ->patch(route('pengawas.pengajuan.terima', $pA->id))->assertRedirect();

        $this->assertSame(PengajuanKompen::DITERIMA, $pA->fresh()->status);
        $this->assertSame(PengajuanKompen::DIBATALKAN, $pB->fresh()->status);
    }

    public function test_mahasiswa_diterima_tidak_bisa_mengajukan_ke_ruang_lain(): void
    {
        [, , $mhs, $pengawas, $ruang] = $this->siapkan();
        $sesi = $this->bukaSesi($ruang, 5);

        $this->actingAs($mhs->user)->post(route('mahasiswa.ajukan', $sesi->id))->assertRedirect();
        $pengajuan = PengajuanKompen::firstOrFail();
        $this->actingAs($pengawas->user)
            ->patch(route('pengawas.pengajuan.terima', $pengajuan->id))->assertRedirect();

        $ruangLain = $this->buatRuang($pengawas, null, ['nama_ruang' => 'Lab Lain']);
        $sesiLain = $this->bukaSesi($ruangLain, 5);

        // Kuota mahasiswa terkunci di ruang yang sudah menerima.
        $this->actingAs($mhs->user)->post(route('mahasiswa.ajukan', $sesiLain->id))
            ->assertSessionHasErrors('pengajuan');

        $this->assertSame(1, PengajuanKompen::where('mahasiswa_id', $mhs->id)->count());

        // Halaman lokasi juga menjelaskan kunci itu, bukan hanya menolak diam-diam.
        $this->actingAs($mhs->user)->get(route('mahasiswa.lokasi'))
            ->assertOk()
            ->assertSee('masih terikat di')
            ->assertSee('Selesaikan dulu di');
    }

    public function test_selesaikan_tanpa_catat_jam_melepas_kuota(): void
    {
        [, , $mhs, $pengawas, $ruang] = $this->siapkan();
        $sesi = $this->bukaSesi($ruang, 5);
        $this->actingAs($mhs->user)->post(route('mahasiswa.ajukan', $sesi->id))->assertRedirect();

        $pengajuan = PengajuanKompen::firstOrFail();
        $this->actingAs($pengawas->user)
            ->patch(route('pengawas.pengajuan.terima', $pengajuan->id))->assertRedirect();

        $this->actingAs($pengawas->user)
            ->post(route('pengawas.pengajuan.selesaikan', $pengajuan->id), ['catat_jam' => 0],
                ['Accept' => 'application/json'])
            ->assertOk();

        $pengajuan->refresh();
        $this->assertSame(PengajuanKompen::SELESAI, $pengajuan->status);
        $this->assertNotNull($pengajuan->selesai_pada);
        $this->assertDatabaseHas('log_aktivitas', ['aksi' => 'pengajuan_selesai']);

        // Token bebas: pengajuan ke ruang lain diterima lagi.
        $ruangLain = $this->buatRuang($pengawas, null, ['nama_ruang' => 'Lab Lain']);
        $sesiLain = $this->bukaSesi($ruangLain, 5);
        $this->actingAs($mhs->user)->post(route('mahasiswa.ajukan', $sesiLain->id))->assertRedirect();
    }

    public function test_selesaikan_dengan_realisasi_jam_terakhir(): void
    {
        Storage::fake('local');
        [, , $mhs, $pengawas, $ruang] = $this->siapkan(4);
        $sesi = $this->bukaSesi($ruang, 5);
        $this->actingAs($mhs->user)->post(route('mahasiswa.ajukan', $sesi->id))->assertRedirect();

        $pengajuan = PengajuanKompen::firstOrFail();
        $this->actingAs($pengawas->user)
            ->patch(route('pengawas.pengajuan.terima', $pengajuan->id))->assertRedirect();

        $this->actingAs($pengawas->user)->post(route('pengawas.pengajuan.selesaikan', $pengajuan->id), [
            'catat_jam' => 1,
            'tanggal' => now()->toDateString(),
            'jam_kredit' => 2,
            'kegiatan' => 'Pekerjaan terakhir',
            'bukti' => [UploadedFile::fake()->image('akhir.jpg')],
        ], ['Accept' => 'application/json'])->assertOk();

        $this->assertSame(PengajuanKompen::SELESAI, $pengajuan->fresh()->status);
        $this->assertSame(2, KompenHitung::ringkasan($mhs)['sisa']);
        $this->assertDatabaseHas('kompen', [
            'pengajuan_id' => $pengajuan->id,
            'jumlah_jam_pelaksanaan' => 2,
        ]);
    }

    public function test_pengawas_ruang_lain_tidak_bisa_menyelesaikan(): void
    {
        [, , $mhs, $pengawas, $ruang] = $this->siapkan();
        $sesi = $this->bukaSesi($ruang, 5);
        $this->actingAs($mhs->user)->post(route('mahasiswa.ajukan', $sesi->id))->assertRedirect();

        $pengajuan = PengajuanKompen::firstOrFail();
        $this->actingAs($pengawas->user)
            ->patch(route('pengawas.pengajuan.terima', $pengajuan->id))->assertRedirect();

        $lain = $this->buatPengawas('Pengawas Lain', 'lain2');
        $this->actingAs($lain->user)
            ->post(route('pengawas.pengajuan.selesaikan', $pengajuan->id), ['catat_jam' => 0],
                ['Accept' => 'application/json'])
            ->assertForbidden();

        $this->assertSame(PengajuanKompen::DITERIMA, $pengajuan->fresh()->status);
    }

    public function test_sisa_nol_otomatis_menutup_pengajuan(): void
    {
        Storage::fake('local');
        [, , $mhs, $pengawas, $ruang] = $this->siapkan(2);
        $sesi = $this->bukaSesi($ruang, 5);
        $this->actingAs($mhs->user)->post(route('mahasiswa.ajukan', $sesi->id))->assertRedirect();

        $pengajuan = PengajuanKompen::firstOrFail();
        $this->actingAs($pengawas->user)
            ->patch(route('pengawas.pengajuan.terima', $pengajuan->id))->assertRedirect();

        $this->actingAs($pengawas->user)->post(route('pengawas.realisasi.catat'), [
            'pengajuan_id' => $pengajuan->id,
            'mahasiswa_id' => $mhs->id,
            'ruang_id' => $ruang->id,
            'tanggal' => now()->toDateString(),
            'jam_kredit' => 2,
            'bukti' => [UploadedFile::fake()->image('selesai.jpg')],
        ], ['Accept' => 'application/json'])->assertStatus(201);

        $this->assertSame(0, KompenHitung::ringkasan($mhs)['sisa']);
        $this->assertSame(PengajuanKompen::SELESAI, $pengajuan->fresh()->status);
    }

    public function test_perintah_bersihkan_membatalkan_pengajuan_menunggu_saat_sudah_diterima(): void
    {
        [, , $mhs, $pengawas, $ruang] = $this->siapkan();
        $diterima = $this->buatPengajuan($mhs, $ruang, null, PengajuanKompen::DITERIMA);

        $ruangLain = $this->buatRuang($pengawas, null, ['nama_ruang' => 'Lab Lain']);
        $menunggu = $this->buatPengajuan($mhs, $ruangLain, null, PengajuanKompen::MENUNGGU);

        $this->artisan('pengajuan:bersihkan')->assertSuccessful();

        $this->assertSame(PengajuanKompen::DITERIMA, $diterima->fresh()->status);
        $this->assertSame(PengajuanKompen::DIBATALKAN, $menunggu->fresh()->status);
        $this->assertStringContainsString('sudah diterima', (string) $menunggu->fresh()->alasan_tolak);
    }

    public function test_maksimal_dua_pengajuan_aktif(): void
    {
        [, , $mhs, , $ruang] = $this->siapkan();
        $sesi = $this->bukaSesi($ruang, 10);

        // Pengajuan pertama
        $this->actingAs($mhs->user)->post(route('mahasiswa.ajukan', $sesi->id))->assertRedirect();

        // Pengajuan kedua ke sesi lain
        $p2 = $this->buatPengawas('Pengawas Dua', 'p2');
        $ruang2 = $this->buatRuang($p2, null, ['nama_ruang' => 'Lab Dua']);
        $sesi2 = $this->bukaSesi($ruang2, 10);
        $this->actingAs($mhs->user)->post(route('mahasiswa.ajukan', $sesi2->id))->assertRedirect();

        // Pengajuan ketiga ditolak
        $p3 = $this->buatPengawas('Pengawas Tiga', 'p3');
        $ruang3 = $this->buatRuang($p3, null, ['nama_ruang' => 'Lab Tiga']);
        $sesi3 = $this->bukaSesi($ruang3, 10);
        $this->actingAs($mhs->user)->post(route('mahasiswa.ajukan', $sesi3->id))
            ->assertSessionHasErrors('pengajuan');

        $this->assertSame(2, PengajuanKompen::where('mahasiswa_id', $mhs->id)->aktif()->count());
    }

    public function test_tutup_sesi_menolak_pengajuan_menunggu_dan_sesi_baru_tidak_menghitung_yang_lama(): void
    {
        [$periode, $kelas, $mhs, , $ruang] = $this->siapkan();
        $sesi = $this->bukaSesi($ruang, 1);

        $this->actingAs($mhs->user)->post(route('mahasiswa.ajukan', $sesi->id))->assertRedirect();
        $pengajuan = PengajuanKompen::firstOrFail();

        $this->actingAs($ruang->pengawas->user)->patchJson(
            route('pengawas.lokasi.status', $ruang->id), ['tersedia' => false]
        )->assertOk();

        $this->assertSame(PengajuanKompen::DITOLAK, $pengajuan->fresh()->status);
        $this->assertNotNull($sesi->fresh()->ditutup_pada);
        $this->assertFalse($ruang->fresh()->status_tersedia);

        // Sesi baru mulai dari nol; pengajuan diterima lama tidak memakan kuota
        $this->actingAs($ruang->pengawas->user)->patchJson(
            route('pengawas.lokasi.status', $ruang->id), ['tersedia' => true, 'kuota' => 1]
        )->assertOk();

        $mhs2 = $this->buatMahasiswa($kelas, '6304240002', 'Mahasiswa Dua', $periode, 16, true);
        $sesiBaru = SesiRuang::where('ruang_id', $ruang->id)->whereNull('ditutup_pada')->firstOrFail();
        $this->actingAs($mhs2->user)->post(route('mahasiswa.ajukan', $sesiBaru->id))->assertRedirect();

        $this->assertSame(1, PengajuanKompen::where('sesi_ruang_id', $sesiBaru->id)->aktif()->count());
    }

    public function test_kedaluwarsa_setelah_tiga_hari(): void
    {
        [, , $mhs, , $ruang] = $this->siapkan();
        $sesi = $this->bukaSesi($ruang, 5);
        $pengajuan = $this->buatPengajuan($mhs, $ruang, $sesi);
        $pengajuan->update(['batas_waktu' => now()->subHour()]);

        $this->artisan('pengajuan:kedaluwarsa')->assertSuccessful();

        $this->assertSame(PengajuanKompen::KEDALUWARSA, $pengajuan->fresh()->status);
        $this->assertDatabaseHas('notifikasi', ['user_id' => $mhs->user_id, 'jenis' => 'pengajuan']);
    }

    public function test_pengawas_lain_tidak_bisa_memproses_dan_mahasiswa_lain_tidak_bisa_membatalkan(): void
    {
        [, , $mhs, , $ruang] = $this->siapkan();
        $sesi = $this->bukaSesi($ruang, 5);
        $this->actingAs($mhs->user)->post(route('mahasiswa.ajukan', $sesi->id))->assertRedirect();
        $pengajuan = PengajuanKompen::firstOrFail();

        $lain = $this->buatPengawas('Pengawas Lain', 'lain');
        $this->actingAs($lain->user)
            ->patch(route('pengawas.pengajuan.terima', $pengajuan->id))->assertForbidden();

        $periode = Periode::first();
        $kelas = $mhs->kelas;
        $mhsLain = $this->buatMahasiswa($kelas, '6304240009', 'Mahasiswa Lain', $periode, 16, true);
        $this->actingAs($mhsLain->user)
            ->patch(route('mahasiswa.batal', $pengajuan->id))->assertForbidden();

        // Pemilik boleh membatalkan
        $this->actingAs($mhs->user)
            ->patch(route('mahasiswa.batal', $pengajuan->id))->assertRedirect();
        $this->assertSame(PengajuanKompen::DIBATALKAN, $pengajuan->fresh()->status);
    }

    public function test_halaman_lokasi_dan_pengajuan_tampil_serta_form_pdf(): void
    {
        Storage::fake('local');
        [$periode, , $mhs, $pengawas, $ruang] = $this->siapkan(2);
        $sesi = $this->bukaSesi($ruang, 5);

        $this->actingAs($mhs->user)->get(route('mahasiswa.lokasi'))
            ->assertOk()->assertSee($ruang->nama_ruang)->assertSee('Ajukan');

        $this->actingAs($mhs->user)->post(route('mahasiswa.ajukan', $sesi->id))->assertRedirect();
        $this->actingAs($mhs->user)->get(route('mahasiswa.lokasi'))
            ->assertOk()->assertSee('Menunggu');

        // Terima lalu catat realisasi sampai sisa 0
        $pengajuan = PengajuanKompen::firstOrFail();
        $this->actingAs($pengawas->user)
            ->patch(route('pengawas.pengajuan.terima', $pengajuan->id))->assertRedirect();

        $this->actingAs($pengawas->user)->post(route('pengawas.realisasi.catat'), [
            'pengajuan_id' => $pengajuan->id,
            'mahasiswa_id' => $mhs->id,
            'ruang_id' => $ruang->id,
            'tanggal' => now()->toDateString(),
            'jam_kredit' => 2,
            'bukti' => [
                UploadedFile::fake()->image('a.jpg'),
                UploadedFile::fake()->image('b.jpg'),
            ],
        ], ['Accept' => 'application/json'])->assertStatus(201);

        $this->assertSame(0, KompenHitung::ringkasan($mhs)['sisa']);

        $this->actingAs($mhs->user)->get(route('kompen-saya'))->assertOk()->assertSee('Form Kompensasi');

        // Halaman pratinjau memuat dokumen asli; berkas PDF diunduh dari rute yang sama
        $this->actingAs($mhs->user)->get(route('mahasiswa.form.pratinjau'))->assertOk()
            ->assertSee('pratinjau=1', false);

        $res = $this->actingAs($mhs->user)->get(route('mahasiswa.form'));
        $res->assertOk()->assertHeader('content-type', 'application/pdf');
        $this->assertStringStartsWith('%PDF', (string) $res->getContent());
    }

    public function test_form_kompensasi_ditolak_bila_sisa_belum_nol(): void
    {
        [, , $mhs] = $this->siapkan(16);

        $this->actingAs($mhs->user)->get(route('mahasiswa.form'))
            ->assertRedirect(route('kompen-saya'))
            ->assertSessionHas('galat');
    }

    public function test_role_lain_tidak_bisa_membuka_halaman_mahasiswa(): void
    {
        [, , , $pengawas] = $this->siapkan();

        $this->actingAs($pengawas->user)->get(route('mahasiswa.lokasi'))->assertForbidden();
        $this->actingAs($pengawas->user)->get(route('mahasiswa.form'))->assertForbidden();
    }

    public function test_admin_menyelesaikan_pengajuan_menotifikasi_pengawas(): void
    {
        [, , $mhs, $pengawas, $ruang] = $this->siapkan();
        $sesi = $this->bukaSesi($ruang, 5);
        $this->actingAs($mhs->user)->post(route('mahasiswa.ajukan', $sesi->id))->assertRedirect();

        $pengajuan = PengajuanKompen::firstOrFail();
        $this->actingAs($pengawas->user)
            ->patch(route('pengawas.pengajuan.terima', $pengajuan->id))->assertRedirect();

        $admin = $this->buatAkun('admin', 'admin_uji');
        $this->actingAs($admin)
            ->post(route('pengawas.pengajuan.selesaikan', $pengajuan->id), ['catat_jam' => 0],
                ['Accept' => 'application/json'])
            ->assertOk();

        $this->assertSame(PengajuanKompen::SELESAI, $pengajuan->fresh()->status);
        $this->assertDatabaseHas('notifikasi', [
            'user_id' => $pengawas->user_id,
            'jenis'   => 'pengajuan',
        ]);
    }

    public function test_admin_bisa_memproses_pengajuan(): void
    {
        [, , $mhs, , $ruang] = $this->siapkan();
        $sesi = $this->bukaSesi($ruang, 5);
        $this->actingAs($mhs->user)->post(route('mahasiswa.ajukan', $sesi->id))->assertRedirect();
        $pengajuan = PengajuanKompen::firstOrFail();
        $admin = $this->buatAkun('admin', 'admin_uji');

        $this->actingAs($admin)->get(route('pengawas.pengajuan'))
            ->assertOk()
            ->assertDontSee('Mode lihat')
            ->assertSee('Mahasiswa Satu')
            ->assertSee('>Terima<', false)
            ->assertSee('>Tolak<', false);

        $this->actingAs($admin)
            ->patch(route('pengawas.pengajuan.terima', $pengajuan->id))
            ->assertRedirect();

        $pengajuan->refresh();
        $this->assertSame(PengajuanKompen::DITERIMA, $pengajuan->status);
        $this->assertSame($admin->id, (int) $pengajuan->diproses_oleh);
        $this->assertDatabaseHas('log_aktivitas', ['aksi' => 'pengajuan_terima']);
    }

    public function test_filter_ruang_hanya_menampilkan_sesi_ruang_itu(): void
    {
        [, , , $pengawas, $ruang] = $this->siapkan();
        $ruangLain = $this->buatRuang($pengawas, null, ['nama_ruang' => 'Lab Lain']);

        $this->buatSesi($ruang, $pengawas->user, 5);
        $this->buatSesi($ruangLain, $pengawas->user, 5);

        $this->actingAs($pengawas->user)
            ->get(route('pengawas.pengajuan', ['ruang' => $ruang->id]))
            ->assertOk()
            ->assertSee('data-ruang="' . $ruang->id . '"', false)
            ->assertDontSee('data-ruang="' . $ruangLain->id . '"', false);
    }

    public function test_pengajuan_diterima_menawarkan_langkah_selesai(): void
    {
        [, , $mhs, , $ruang] = $this->siapkan();
        $sesi = $this->buatSesi($ruang, $ruang->pengawas->user, 5);
        $this->buatPengajuan($mhs, $ruang, $sesi, PengajuanKompen::DITERIMA);

        $this->actingAs($ruang->pengawas->user)
            ->get(route('pengawas.pengajuan', ['status' => 'diterima']))
            ->assertOk()
            ->assertSee('Catat &amp; selesaikan', false)
            ->assertSee(route('pengawas.pengawasan', ['ruang' => $ruang->id, 'q' => $mhs->nim]));
    }

    public function test_tab_kosong_menjelaskan_status_yang_dipilih(): void
    {
        [, , $mhs, , $ruang] = $this->siapkan();
        $sesi = $this->buatSesi($ruang, $ruang->pengawas->user, 5);
        $this->buatPengajuan($mhs, $ruang, $sesi, PengajuanKompen::SELESAI);

        $this->actingAs($ruang->pengawas->user)
            ->get(route('pengawas.pengajuan'))
            ->assertOk()
            ->assertSee('Tidak ada pengajuan berstatus')
            ->assertSee('<strong>Menunggu</strong>', false)
            ->assertSee('Ada 1 pengajuan');
    }

    public function test_pencarian_tidak_menampilkan_pengajuan_saat_nim_hanya_cocok_di_luar_cakupan(): void
    {
        [$periode, $kelas, $mhs, $pengawas, $ruang] = $this->siapkan();
        $sesi = $this->buatSesi($ruang, $pengawas->user, 5);
        $this->buatPengajuan($mhs, $ruang, $sesi, PengajuanKompen::DITERIMA);

        $pengawasLain = $this->buatPengawas('Pengawas Luar', 'luar');
        $ruangLain = $this->buatRuang($pengawasLain, null, ['nama_ruang' => 'Lab Luar']);
        $mhsLuar = $this->buatMahasiswa($kelas, '6304240098', 'Mahasiswa Luar', $periode, 16, true);
        $this->buatPengajuan($mhsLuar, $ruangLain, null, PengajuanKompen::DITERIMA);

        // NIM di luar cakupan tidak boleh membuat pengajuan dalam cakupan ikut tampil.
        $this->actingAs($pengawas->user)
            ->get(route('pengawas.pengajuan', ['status' => 'diterima', 'q' => $mhsLuar->nim]))
            ->assertOk()
            ->assertDontSee('Mahasiswa Satu')
            ->assertViewHas('total', 0);
    }

    public function test_input_pencarian_berbentuk_array_tidak_merusak_halaman(): void
    {
        [, , , , $ruang] = $this->siapkan();

        $this->actingAs($ruang->pengawas->user)
            ->get(route('pengawas.pengajuan', ['q' => ['bukan-string']]))
            ->assertOk();
    }

    public function test_role_selain_pengawas_dan_admin_tidak_bisa_membuka_pengajuan(): void
    {
        [, $kelas] = $this->siapkan();
        $dosen = $this->buatDosen('Dosen Uji', 'dosen_uji');
        $mhs = $this->buatMahasiswa($kelas, '6304240099', 'Mahasiswa Uji', null, 0, true);

        $this->actingAs($dosen->user)->get(route('pengawas.pengajuan'))->assertForbidden();
        $this->actingAs($mhs->user)->get(route('pengawas.pengajuan'))->assertForbidden();

        auth()->logout();
        $this->get(route('pengawas.pengajuan'))->assertRedirect(route('login'));
    }
}
