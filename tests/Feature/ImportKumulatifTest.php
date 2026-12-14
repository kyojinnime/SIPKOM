<?php

namespace Tests\Feature;

use App\Models\JumlahKompen;
use App\Models\KompenSnapshot;
use App\Models\KoreksiKompen;
use App\Models\FormKompensasiArsip;
use App\Models\RiwayatImpor;
use App\Services\FormKompensasiData;
use App\Services\Impor\ImportKompenService;
use App\Services\Impor\ImportValidator;
use App\Services\KompenHitung;
use App\Services\Kompen\TampilanKumulatif;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\SiapkanData;
use Tests\TestCase;

/** Import PDF kumulatif: delta, baseline tanggal cetak, dan "selesai tanpa form". */
class ImportKumulatifTest extends TestCase
{
    use RefreshDatabase, SiapkanData;

    /** Bangun struktur minimal keluaran PdfSiakadParser. */
    private function hasil(array $baris, ?Carbon $dicetak = null, int $idSemester = 20252): array
    {
        return [
            'meta' => [
                'dicetak_pada' => $dicetak ?? Carbon::create(2026, 6, 1, 10, 0, 0, 'Asia/Jakarta'),
                'id_semester'  => $idSemester,
                'id_wali'      => null,
            ],
            'blok' => [[
                'prodi'         => 'D4 Rekayasa Perangkat Lunak',
                'semester'      => 4,
                'kelas'         => 'C',
                'dpa'           => '-',
                'jumlah_dibaca' => count($baris),
                'baris'         => $baris,
            ]],
        ];
    }

    private function baris(string $nim, string $nama, int $a): array
    {
        return ['nim' => $nim, 'nama' => $nama, 'a' => $a, 'sp' => null, 'total_sia' => $a];
    }

    public function test_sisa_ganjil_ditambah_pdf_genap_kumulatif_tidak_dobel(): void
    {
        $ganjil = $this->buatPeriode('2024/2025', 'ganjil', false);
        $genap = $this->buatPeriode('2025/2026', 'genap', true);
        $kelas = $this->buatKelas($genap, null, 'C', 2024);
        $admin = $this->buatAkun('admin', 'admin_kum');
        $mhs = $this->buatMahasiswa($kelas, '6304240001', 'Budi', $ganjil, 4);

        // PDF genap 8 = 4 sisa ganjil + 4 baru. Yang dicatat sebagai tambahan hanya 4.
        $r = app(ImportKompenService::class)->simpan(
            $this->hasil([$this->baris('6304240001', 'Budi', 8)]),
            $genap, $admin, 'kumulatif.pdf', 'hash-kumulatif'
        );

        $genapRow = JumlahKompen::where('mahasiswa_id', $mhs->id)->where('periode_id', $genap->id)->firstOrFail();
        $this->assertSame(4, (int) $genapRow->jumlah_jam);
        $this->assertSame(8, (int) JumlahKompen::where('mahasiswa_id', $mhs->id)->sum('jumlah_jam'));

        $snapshot = KompenSnapshot::terakhir($mhs->id);
        $this->assertSame(8, $snapshot->pdf_total);
        $this->assertSame(4, $snapshot->delta);
        $this->assertSame(8, KompenHitung::ringkasan($mhs)['sisa']);
    }

    public function test_baseline_memakai_realisasi_sampai_tanggal_cetak_pdf(): void
    {
        $ganjil = $this->buatPeriode('2024/2025', 'ganjil', false);
        $genap = $this->buatPeriode('2025/2026', 'genap', true);
        $kelas = $this->buatKelas($genap, null, 'C', 2024);
        $admin = $this->buatAkun('admin', 'admin_kum');
        $mhs = $this->buatMahasiswa($kelas, '6304240001', 'Budi', $ganjil, 4);

        $ganjilRow = JumlahKompen::where('mahasiswa_id', $mhs->id)->where('periode_id', $ganjil->id)->firstOrFail();
        $this->buatRealisasi($ganjilRow, 2)->update(['divalidasi_pada' => now()->subDays(3)]);

        // Sisa saat PDF dicetak = 2; PDF 7 = 2 sisa + 5 baru.
        app(ImportKompenService::class)->simpan(
            $this->hasil([$this->baris('6304240001', 'Budi', 7)], now()->subDay()),
            $genap, $admin, 'kumulatif.pdf', 'hash-kumulatif'
        );

        $genapRow = JumlahKompen::where('mahasiswa_id', $mhs->id)->where('periode_id', $genap->id)->firstOrFail();
        $this->assertSame(5, (int) $genapRow->jumlah_jam);
        $this->assertSame(9, (int) JumlahKompen::where('mahasiswa_id', $mhs->id)->sum('jumlah_jam'));
        $this->assertSame(7, KompenHitung::ringkasan($mhs)['sisa']);
    }

    public function test_penurunan_wajib_ditolak_tanpa_konfirmasi_dan_diterapkan_setelah_setuju(): void
    {
        $periode = $this->buatPeriode();
        $kelas = $this->buatKelas($periode, null, 'C', 2024);
        $admin = $this->buatAkun('admin', 'admin_kum');
        $mhs = $this->buatMahasiswa($kelas, '6304240001', 'Budi', $periode, 4);

        $hasil = $this->hasil([$this->baris('6304240001', 'Budi', 2)]);

        // Tanpa konfirmasi: baris turun dilewati, kewajiban lama tidak berubah.
        app(ImportKompenService::class)->simpan($hasil, $periode, $admin, 'turun.pdf', 'hash-turun');
        $this->assertSame(4, (int) JumlahKompen::where('mahasiswa_id', $mhs->id)->where('periode_id', $periode->id)->value('jumlah_jam'));

        // Dengan konfirmasi: baris boleh turun menjadi total PDF 2.
        app(ImportKompenService::class)->simpan($hasil, $periode, $admin, 'turun.pdf', 'hash-turun', [], [], null, null, true);
        $this->assertSame(2, (int) JumlahKompen::where('mahasiswa_id', $mhs->id)->where('periode_id', $periode->id)->value('jumlah_jam'));
        $this->assertSame(-2, KompenSnapshot::terakhir($mhs->id)->delta);
    }

    public function test_mahasiswa_hilang_dari_pdf_ditandai_selesai_tanpa_form(): void
    {
        $ganjil = $this->buatPeriode('2024/2025', 'ganjil', false);
        $genap = $this->buatPeriode('2025/2026', 'genap', true);
        $kelas = $this->buatKelas($genap, null, 'C', 2024);
        $admin = $this->buatAkun('admin', 'admin_kum');

        $a = $this->buatMahasiswa($kelas, '6304240001', 'Budi', $ganjil, 4, true);
        $this->buatMahasiswa($kelas, '6304240002', 'Sari');   // ada di PDF, tanpa kewajiban

        app(ImportKompenService::class)->simpan(
            $this->hasil([$this->baris('6304240002', 'Sari', 5)]),
            $genap, $admin, 'hilang.pdf', 'hash-hilang', [], [$a->id]
        );

        $this->assertSame(-4, (int) KoreksiKompen::where('mahasiswa_id', $a->id)->sum('jumlah_jam'));
        $this->assertSame(0, KompenHitung::ringkasan($a)['sisa']);
        $this->assertSame(0, (int) JumlahKompen::where('mahasiswa_id', $a->id)->where('periode_id', $genap->id)->value('jumlah_jam'));

        $rowA = JumlahKompen::where('mahasiswa_id', $a->id)->where('periode_id', $genap->id)->firstOrFail();
        $this->assertTrue($rowA->selesai_tanpa_form);
        $this->assertTrue(\Illuminate\Support\Facades\Gate::forUser($admin)->denies('update', $rowA));
        $this->assertTrue(\Illuminate\Support\Facades\Gate::forUser($admin)->denies('delete', $rowA));

        $snapshot = KompenSnapshot::terakhir($a->id);
        $this->assertSame('selesai_tanpa_form', $snapshot->status);
        $this->assertSame(0, $snapshot->pdf_total);
        $this->assertSame('tanpa_form', TampilanKumulatif::untuk($a)['status_form']);

        $this->actingAs($a->user)->get(route('mahasiswa.form'))
            ->assertRedirect(route('kompen-saya'))
            ->assertSessionHas('galat');

        $this->get(route('publik.form', $a->id))
            ->assertRedirect(route('publik.data'))
            ->assertSessionHasErrors('form');
    }

    public function test_rekap_periode_lama_tanpa_tanggal_tidak_mengubah_total_aktif(): void
    {
        $aktif = $this->buatPeriode('2026/2027', 'ganjil', true);
        $lama = $this->buatPeriode('2025/2026', 'genap', false);
        $kelasAktif = $this->buatKelas($aktif, null, 'B', 2023);
        $admin = $this->buatAkun('admin', 'admin_kum');
        $mhs = $this->buatMahasiswa($kelasAktif, '6304240001', 'Budi', $aktif, 10);

        $hasil = $this->hasil([$this->baris('6304240001', 'Budi', 30)], null, 20252);
        $hasil['meta']['dicetak_pada'] = null;   // PDF lama tanpa tanggal cetak

        app(ImportKompenService::class)->simpan(
            $hasil, $lama, $admin, 'rekap.pdf', 'hash-rekap', [], [], null, null, false, 'rekap'
        );

        // Total aktif dan kelas aktif tidak berubah.
        $this->assertSame(10, (int) JumlahKompen::where('mahasiswa_id', $mhs->id)->sum('jumlah_jam'));
        $this->assertSame(10, TampilanKumulatif::untuk($mhs)['total']);
        $this->assertSame((int) $kelasAktif->id, (int) $mhs->fresh()->kelas_id);

        $snap = KompenSnapshot::where('mahasiswa_id', $mhs->id)->where('mode', 'rekap')->firstOrFail();
        $this->assertSame(30, $snap->pdf_total);
        $this->assertSame('rekap', $snap->status);
        $this->assertNull($snap->dicetak_pada);

        // Riwayat rekap terlihat di detail admin.
        $this->actingAs($admin)->get(route('kompen.mahasiswa', $mhs->id))
            ->assertOk()
            ->assertSee('Riwayat rekap PDF')
            ->assertSee('30 jam')
            ->assertSee('tidak tercatat');
    }

    public function test_rekap_tidak_menurunkan_kewajiban_mahasiswa_yang_tidak_ada_di_pdf(): void
    {
        $aktif = $this->buatPeriode('2026/2027', 'ganjil', true);
        $lama = $this->buatPeriode('2025/2026', 'genap', false);
        $kelas = $this->buatKelas($aktif, null, 'C', 2024);
        $admin = $this->buatAkun('admin', 'admin_kum');

        $a = $this->buatMahasiswa($kelas, '6304240001', 'Budi', $aktif, 10);
        $this->buatMahasiswa($kelas, '6304240002', 'Sari');

        // PDF rekap hanya berisi Sari; Budi tidak ada. Mode rekap tidak boleh menurunkan Budi.
        $hasil = $this->hasil([$this->baris('6304240002', 'Sari', 5)], null, 20252);
        $hasil['meta']['dicetak_pada'] = null;

        app(ImportKompenService::class)->simpan(
            $hasil, $lama, $admin, 'rekap.pdf', 'hash-rekap', [], [], null, null, false, 'rekap'
        );

        $this->assertSame(10, (int) JumlahKompen::where('mahasiswa_id', $a->id)->sum('jumlah_jam'));
        $this->assertSame(0, KoreksiKompen::where('mahasiswa_id', $a->id)->count());
        $this->assertSame(0, KompenSnapshot::where('mahasiswa_id', $a->id)->count());
    }

    public function test_rekap_tanpa_kode_semester_tetap_bisa_disimpan(): void
    {
        $lama = $this->buatPeriode('2025/2026', 'genap', false);
        $this->buatPeriode('2026/2027', 'ganjil', true);
        $kelas = $this->buatKelas($lama, null, 'C', 2024);
        $admin = $this->buatAkun('admin', 'admin_rekap_kode');
        $mhs = $this->buatMahasiswa($kelas, '6304240001', 'Budi');

        $hasil = $this->hasil([$this->baris('6304240001', 'Budi', 5)]);
        $hasil['meta']['id_semester'] = null;

        // Pratinjau: tetap boleh, tetapi ada peringatan periode tidak bisa dicocokkan.
        $rencana = app(ImportValidator::class)->analisis(
            $hasil, $lama, $admin, 'rekap.pdf', 'hash-rekap-kode', 'rekap'
        );
        $this->assertSame([], $rencana['blok'][0]['galat']);
        $this->assertStringContainsString('Kode semester tidak terbaca', implode(' ', $rencana['peringatan_global']));
        $this->assertSame('rekap', $rencana['blok'][0]['baris'][0]['aksi']);

        // Simpan: rekap tetap berjalan dan hanya membuat snapshot.
        $r = app(ImportKompenService::class)->simpan(
            $hasil, $lama, $admin, 'rekap.pdf', 'hash-rekap-kode', [], [], null, null, false, 'rekap'
        );

        $this->assertSame('disimpan', $r['blok'][0]['status']);
        $this->assertSame(1, $r['total']['disimpan']);
        $this->assertSame(0, JumlahKompen::where('mahasiswa_id', $mhs->id)->count());

        $snap = KompenSnapshot::where('mahasiswa_id', $mhs->id)->where('mode', 'rekap')->firstOrFail();
        $this->assertSame(5, $snap->pdf_total);
    }

    public function test_rekap_ditolak_bila_kode_semester_milik_periode_aktif(): void
    {
        $lama = $this->buatPeriode('2025/2026', 'genap', false);
        $this->buatPeriode('2026/2027', 'ganjil', true);
        $kelas = $this->buatKelas($lama, null, 'C', 2024);
        $admin = $this->buatAkun('admin', 'admin_rekap_aktif');
        $this->buatMahasiswa($kelas, '6304240001', 'Budi');

        // PDF memakai kode semester periode aktif, tetapi dipilih sebagai rekap periode lama.
        $hasil = $this->hasil([$this->baris('6304240001', 'Budi', 5)], null, 20261);

        $r = app(ImportKompenService::class)->simpan(
            $hasil, $lama, $admin, 'rekap.pdf', 'hash-rekap-aktif', [], [], null, null, false, 'rekap'
        );

        $this->assertSame('ditolak', $r['blok'][0]['status']);
        $this->assertStringContainsString('tidak sama dengan periode yang dipilih', (string) $r['blok'][0]['alasan']);
        $this->assertSame(0, $r['total']['disimpan']);
        $this->assertSame(0, RiwayatImpor::where('mode', 'rekap')->count());
        $this->assertSame(0, KompenSnapshot::where('mode', 'rekap')->count());
    }

    public function test_rekap_ditolak_jika_file_sudah_diimpor_aktif_untuk_periode_lain(): void
    {
        $lama = $this->buatPeriode('2025/2026', 'genap', false);
        $aktif = $this->buatPeriode('2026/2027', 'ganjil', true);
        $kelas = $this->buatKelas($lama, null, 'C', 2024);
        $admin = $this->buatAkun('admin', 'admin_rekap_bentrok');
        $this->buatMahasiswa($kelas, '6304240001', 'Budi');

        RiwayatImpor::forceCreate([
            'user_id'      => $admin->id,
            'kelas_id'     => $kelas->id,
            'periode_id'   => $aktif->id,
            'nama_berkas'  => 'aktif.pdf',
            'hash_berkas'  => 'hash-bentrok-aktif',
            'dicetak_pada' => now(),
            'mode'         => 'aktif',
            'status'       => 'diterapkan',
            'ringkasan'    => ['disimpan' => 1],
        ]);

        $hasil = $this->hasil([$this->baris('6304240001', 'Budi', 5)]);

        $r = app(ImportKompenService::class)->simpan(
            $hasil, $lama, $admin, 'rekap.pdf', 'hash-bentrok-aktif', [], [], null, null, false, 'rekap'
        );

        $this->assertSame('ditolak', $r['blok'][0]['status']);
        $this->assertStringContainsString('data aktif', (string) $r['blok'][0]['alasan']);
        $this->assertSame(0, $r['total']['disimpan']);
        $this->assertSame(0, KompenSnapshot::where('mode', 'rekap')->count());
        $this->assertSame(0, RiwayatImpor::where('mode', 'rekap')->count());
    }

    public function test_form_pdf_memakai_total_kumulatif_dan_realisasi_setelah_cetak(): void
    {
        $periode = $this->buatPeriode();
        $kelas = $this->buatKelas($periode, null, 'C', 2024);
        $mhs = $this->buatMahasiswa($kelas, '6304240001', 'Budi', $periode, 13);

        $baris = JumlahKompen::where('mahasiswa_id', $mhs->id)->firstOrFail();
        $lama = $this->buatRealisasi($baris, 8);
        $lama->update(['divalidasi_pada' => now()->subDays(2)]);

        KompenSnapshot::forceCreate([
            'mahasiswa_id' => $mhs->id,
            'periode_id'   => $periode->id,
            'kelas_id'     => $kelas->id,
            'pdf_total'    => 5,
            'dicetak_pada' => now()->subDay(),
            'terlaksana_as_of' => 8,
            'assigned_before'  => 13,
            'delta'        => 0,
            'koreksi'      => 0,
            'status'       => 'tetap',
            'mode'         => 'aktif',
        ]);
        $this->buatRealisasi($baris, 5)->update(['divalidasi_pada' => now()]);

        $form = app(FormKompensasiData::class)->ambil($mhs);

        $this->assertSame(5, $form['jumlah_jam']);
        $this->assertSame(5, $form['baris'][0]['jam']);
        $this->assertSame(0, $form['baris'][0]['sisa']);
        $this->assertCount(12, $form['baris']);
    }

    public function test_as_of_realisasi_setelah_tanggal_cetak_adalah_nol(): void
    {
        $periode = $this->buatPeriode();
        $kelas = $this->buatKelas($periode, null, 'C', 2024);
        $mhs = $this->buatMahasiswa($kelas, '6304240001', 'Budi', $periode, 5);

        $baris = JumlahKompen::where('mahasiswa_id', $mhs->id)->firstOrFail();
        $this->buatRealisasi($baris, 5)->update(['divalidasi_pada' => now()]);

        $peta = KompenHitung::terlaksanaSampai([$mhs->id], now()->subDays(2));

        $this->assertArrayHasKey($mhs->id, $peta);
        $this->assertSame(0, $peta[$mhs->id]);
    }

    public function test_impor_ulang_file_identik_tidak_mengubah_apapun(): void
    {
        $periode = $this->buatPeriode();
        $kelas = $this->buatKelas($periode, null, 'C', 2024);
        $admin = $this->buatAkun('admin', 'admin_sama');
        $mhs = $this->buatMahasiswa($kelas, '6304240001', 'Budi', $periode, 5);

        $hasil = $this->hasil([$this->baris('6304240001', 'Budi', 5)], now()->subDays(5));

        app(ImportKompenService::class)->simpan($hasil, $periode, $admin, 'sama.pdf', 'hash-sama');

        // Mahasiswa menyelesaikan 5 jam setelah PDF dicetak.
        $baris = JumlahKompen::where('mahasiswa_id', $mhs->id)->where('periode_id', $periode->id)->firstOrFail();
        $this->buatRealisasi($baris, 5)->update(['divalidasi_pada' => now()]);

        $riwayat = RiwayatImpor::where('kelas_id', $kelas->id)->count();
        $snapshot = KompenSnapshot::where('mahasiswa_id', $mhs->id)->count();

        $ringkasan = app(ImportKompenService::class)->simpan($hasil, $periode, $admin, 'sama.pdf', 'hash-sama');

        $this->assertSame(5, (int) $baris->fresh()->jumlah_jam);
        $this->assertSame('selesai', KompenHitung::ringkasan($mhs)['status']);
        $this->assertSame($riwayat, RiwayatImpor::where('kelas_id', $kelas->id)->count());
        $this->assertSame($snapshot, KompenSnapshot::where('mahasiswa_id', $mhs->id)->count());
        $this->assertSame('sudah_diimpor', $ringkasan['blok'][0]['status']);
        $this->assertSame(0, $ringkasan['total']['disimpan']);
    }

    public function test_form_arsip_tetap_bisa_diunduh_setelah_kewajiban_dibatalkan(): void
    {
        $periode = $this->buatPeriode();
        $kelas = $this->buatKelas($periode, null, 'C', 2024);
        $admin = $this->buatAkun('admin', 'admin_arsip');
        $mhs = $this->buatMahasiswa($kelas, '6304240001', 'Budi', $periode, 5, true);

        $baris = JumlahKompen::where('mahasiswa_id', $mhs->id)->firstOrFail();
        $this->buatRealisasi($baris, 5)->update(['divalidasi_pada' => now()]);

        KompenSnapshot::forceCreate([
            'mahasiswa_id' => $mhs->id,
            'periode_id'   => $periode->id,
            'kelas_id'     => $kelas->id,
            'pdf_total'    => 5,
            'dicetak_pada' => now()->subDay(),
            'terlaksana_as_of' => 0,
            'assigned_before'  => 5,
            'delta'        => 0,
            'koreksi'      => 0,
            'status'       => 'tetap',
            'mode'         => 'aktif',
        ]);

        $this->assertSame('selesai', KompenHitung::ringkasan($mhs)['status']);

        $this->actingAs($admin)
            ->patchJson(route('kompen.batal', $baris), ['alasan' => 'uji pembatalan'])
            ->assertOk();

        $this->assertNotNull($baris->fresh()->dibatalkan_pada);

        $arsip = FormKompensasiArsip::where('mahasiswa_id', $mhs->id)->firstOrFail();

        $this->actingAs($admin)->get(route('form.arsip', $arsip))
            ->assertOk()
            ->assertHeader('X-Robots-Tag', 'noindex, nofollow');

        $this->actingAs($mhs->user)->get(route('form.arsip', $arsip))->assertOk();

        $lain = $this->buatMahasiswa($kelas, '6304240002', 'Sari', null, 0, true);
        $this->actingAs($lain->user)->get(route('form.arsip', $arsip))->assertForbidden();
    }

    public function test_perbaikan_memulihkan_baris_yang_dibatalkan_akibat_baseline_salah(): void
    {
        $periode = $this->buatPeriode();
        $kelas = $this->buatKelas($periode, null, 'C', 2024);
        $mhs = $this->buatMahasiswa($kelas, '6304240001', 'Budi', $periode, 10);

        $baris = JumlahKompen::where('mahasiswa_id', $mhs->id)->firstOrFail();
        $this->buatRealisasi($baris, 5)->update(['divalidasi_pada' => now()]);
        $baris->update(['dibatalkan_pada' => now(), 'alasan_batal' => 'akibat bug']);

        $snap = KompenSnapshot::forceCreate([
            'mahasiswa_id' => $mhs->id,
            'periode_id'   => $periode->id,
            'kelas_id'     => $kelas->id,
            'pdf_total'    => 5,
            'dicetak_pada' => now()->subDay(),
            'terlaksana_as_of' => 5,
            'assigned_before'  => 5,
            'delta'        => 5,
            'koreksi'      => 0,
            'status'       => 'naik',
            'mode'         => 'aktif',
        ]);

        $this->artisan('kompen:perbaiki-import-kumulatif', [
            '--mahasiswa'        => $mhs->id,
            '--snapshot'         => $snap->id,
            '--terapkan'         => true,
            '--aktifkan-kembali' => true,
        ])->assertSuccessful();

        $baris->refresh();
        $snap->refresh();

        $this->assertSame(5, (int) $baris->jumlah_jam);
        $this->assertNull($baris->dibatalkan_pada);
        $this->assertNull($baris->mulai_dihitung_id);
        $this->assertSame(0, (int) $snap->terlaksana_as_of);
        $this->assertSame(0, (int) $snap->delta);
        $this->assertSame('selesai', KompenHitung::ringkasan($mhs)['status']);
        $this->assertSame(1, FormKompensasiArsip::where('mahasiswa_id', $mhs->id)->count());
    }
}
