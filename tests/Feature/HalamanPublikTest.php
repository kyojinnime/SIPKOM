<?php

namespace Tests\Feature;

use App\Models\JumlahKompen;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\SiapkanData;
use Tests\TestCase;

/**
 * Halaman publik tanpa login: Data Kompensasi, Lokasi Kompensasi, Galeri Kompensasi.
 *
 * Yang dijaga di sini:
 *  - tamu bisa membuka ketiga halaman;
 *  - tidak ada form atau tombol yang bisa mengubah/menghapus data;
 *  - NIM mahasiswa tampil penuh sesuai permintaan klien.
 */
class HalamanPublikTest extends TestCase
{
    use RefreshDatabase, SiapkanData;

    private function siapkan(): array
    {
        $periode = $this->buatPeriode();
        $kelas = $this->buatKelas($periode, null);
        $mhs = $this->buatMahasiswa($kelas, '6304240058', 'Budi Santoso', $periode, 16);
        $pengawas = $this->buatPengawas('Pengawas Satu', 'p1');
        $ruang = $this->buatRuang($pengawas, null, ['nama_ruang' => 'Lab Jaringan', 'kuota' => 4]);
        $this->buatSesi($ruang, $pengawas->user, 4);
        $ruang->update(['status_tersedia' => true]);

        return [$periode, $kelas, $mhs, $ruang];
    }

    public function test_data_kompensasi_publik_bisa_dibuka_tamu_dan_nim_tampil_penuh(): void
    {
        [$periode] = $this->siapkan();

        $res = $this->get(route('publik.data'));

        $res->assertOk()
            ->assertSee('Data Kompensasi')
            ->assertSee('Budi Santoso')
            ->assertSee('6304240058')              // NIM penuh tampil
            ->assertSee(ucfirst($periode->semester).' '.$periode->tahun_ajaran)
            ->assertSee('css/app.css?v=', false);  // aset memakai versi filemtime
    }

    public function test_data_kompensasi_publik_urut_nim_terkecil_dan_memakai_label_baru(): void
    {
        [$periode, $kelas] = $this->siapkan();                    // Budi, NIM 6304240058
        $this->buatMahasiswa($kelas, '6304240002', 'Zulkifli', $periode, 2);
        $this->buatMahasiswa($kelas, '6304240010', 'Andi', $periode, 2);

        $this->get(route('publik.data'))->assertOk()
            ->assertSee('Nama Mahasiswa')
            ->assertSee('Jam Kompensasi')
            // Urut NIM terkecil, bukan abjad nama
            ->assertViewHas('daftar', fn ($d) => $d->pluck('nama')->all() === ['Zulkifli', 'Andi', 'Budi Santoso']);
    }

    public function test_data_kompensasi_publik_tanpa_form_yang_mengubah_data(): void
    {
        $this->siapkan();

        $html = $this->get(route('publik.data'))->assertOk()->getContent();

        // Tidak ada form ubah/hapus/tambah dan tidak ada tautan ke aksi dosen wali
        $this->assertStringNotContainsString(route('kompen.ubah', 1), $html);
        $this->assertStringNotContainsString(route('kompen.batal', 1), $html);
        $this->assertStringNotContainsString(route('kompen.reset', 1), $html);
        $this->assertStringNotContainsString(route('kompen.import'), $html);
        $this->assertStringNotContainsString(route('kompen.kewajiban.simpan'), $html);
        $this->assertStringNotContainsString('data-aksi="hapus"', $html);
        $this->assertStringNotContainsString('data-tambah-kewajiban', $html);
    }

    public function test_kepala_tabel_publik_memakai_grid_tanpa_kolom_centang(): void
    {
        $this->siapkan();

        $res = $this->get(route('publik.data'))->assertOk();

        // Halaman publik tidak punya aksi pilih; modifier ini menjaga 7 kolom
        // kepala sejajar dengan 7 area baris (admin tetap memakai 8 kolom).
        $res->assertSee('kompen-tabel kompen-tabel--publik', false)
            ->assertDontSee('kol-pilih', false);
    }

    public function test_ukuran_halaman_publik_hanya_menerima_pilihan_yang_diizinkan(): void
    {
        [$periode, $kelas] = $this->siapkan();
        for ($i = 1; $i <= 24; $i++) {
            $this->buatMahasiswa($kelas, '63042401'.str_pad((string) $i, 2, '0', STR_PAD_LEFT), 'Mahasiswa '.$i, $periode, 2);
        }

        // Default 20 meski tanpa parameter, dan parameter asing/array jatuh ke default
        $this->get(route('publik.data'))->assertOk()
            ->assertViewHas('perHalaman', 20)
            ->assertViewHas('daftar', fn ($d) => $d->count() === 20);

        $this->get(route('publik.data', ['per_page' => 9999]))->assertOk()
            ->assertViewHas('perHalaman', 20);

        $this->get(route('publik.data', ['per_page' => [50]]))->assertOk()
            ->assertViewHas('perHalaman', 20);

        // Pilihan sah dipakai dan menampilkan seluruh baris bila muat
        $this->get(route('publik.data', ['per_page' => 50]))->assertOk()
            ->assertViewHas('perHalaman', 50)
            ->assertViewHas('daftar', fn ($d) => $d->count() === 25)
            ->assertSee('Baris per halaman');
    }

    public function test_pemilih_ukuran_halaman_selalu_tampil_dan_menandai_pilihan(): void
    {
        [$periode, $kelas] = $this->siapkan();   // baru 1 mahasiswa

        // Tetap tampil walau semua baris sudah muat di satu halaman; pilihan aktif
        // ditandai, dan tautan menjaga daftar tetap di layar lewat anchor #daftar.
        $this->get(route('publik.data'))->assertOk()
            ->assertSee('Baris per halaman')
            ->assertSee('aria-current="true"', false)
            ->assertSee('per_page=50#daftar', false);

        for ($i = 1; $i <= 24; $i++) {
            $this->buatMahasiswa($kelas, '63042402'.str_pad((string) $i, 2, '0', STR_PAD_LEFT), 'Mahasiswa '.$i, $periode, 2);
        }

        // Filter yang sedang aktif tetap terbawa di tautan ukuran halaman
        $this->get(route('publik.data', ['q' => 'Mahasiswa']))->assertOk()
            ->assertSee('q=Mahasiswa', false)
            ->assertSee('per_page=50#daftar', false);
    }

    public function test_data_kompensasi_publik_bisa_disaring_kelas_dan_nama(): void
    {
        [$periode, $kelas, $mhs] = $this->siapkan();
        $lain = $this->buatMahasiswa($kelas, '6304240059', 'Siti Aminah', $periode, 8);

        $this->get(route('publik.data', ['q' => 'Budi']))->assertOk()
            ->assertSee('Budi Santoso')
            ->assertDontSee('Siti Aminah');

        $this->get(route('publik.data', ['kelas' => $kelas->id]))->assertOk()
            ->assertViewHas('total', 2);
    }

    public function test_daftar_kelas_publik_tidak_memuat_kelas_dengan_kewajiban_batal(): void
    {
        [$periode, $kelas] = $this->siapkan();

        $batal = $this->buatKelas($periode, null, 'D', 2023);
        $mhs = $this->buatMahasiswa($batal, '6304240099', 'Dedi Batal', $periode, 8);
        JumlahKompen::where('mahasiswa_id', $mhs->id)->update(['dibatalkan_pada' => now()]);

        $this->get(route('publik.data'))->assertOk()
            ->assertViewHas('daftarKelas', fn ($daftar) => $daftar->has($kelas->id) && ! $daftar->has($batal->id));
    }

    public function test_parameter_q_dan_kelas_berupa_array_tidak_menyebabkan_error(): void
    {
        [$periode, $kelas] = $this->siapkan();

        $this->get(route('publik.data', ['q' => ['Budi'], 'kelas' => [$kelas->id]]))
            ->assertOk()
            ->assertViewHas('q', '')
            ->assertViewHas('kelasId', null);
    }

    public function test_kelas_tidak_valid_diabaikan(): void
    {
        [$periode, $kelas] = $this->siapkan();

        $this->get(route('publik.data', ['kelas' => 'bukan-angka']))
            ->assertOk()->assertViewHas('kelasId', null);
        $this->get(route('publik.data', ['kelas' => 999999]))
            ->assertOk()->assertViewHas('kelasId', null);
    }

    public function test_kombinasi_kelas_dan_kata_kunci_tanpa_hasil_menampilkan_pesan(): void
    {
        [$periode, $kelas] = $this->siapkan();

        $this->get(route('publik.data', ['kelas' => $kelas->id, 'q' => 'TidakAda']))
            ->assertOk()
            ->assertSee('Tidak ada mahasiswa yang cocok');
    }

    public function test_data_kompensasi_publik_menampilkan_pesan_bila_periode_belum_ada(): void
    {
        $this->get(route('publik.data'))->assertOk()
            ->assertSee('Periode kompensasi belum diatur oleh admin');
    }

    public function test_lokasi_kompensasi_publik_menampilkan_ruang_tanpa_tombol_ajukan(): void
    {
        $this->siapkan();

        $html = $this->get(route('publik.lokasi'))->assertOk()
            ->assertSee('Lokasi Kompensasi')
            ->assertSee('Lab Jaringan')
            ->assertSee('Tersedia')
            ->assertSee('Login untuk mengajukan')
            ->assertDontSee('name="catatan"', false)
            ->getContent();

        // Tidak ada tautan ke halaman pengajuan mahasiswa (menyertakan tanda kutip agar
        // tidak tertukar dengan alamat halaman publik /lokasi-kompensasi)
        $this->assertStringNotContainsString('href="'.route('mahasiswa.lokasi').'"', $html);
    }

    public function test_lokasi_kompensasi_publik_menandai_ruang_tutup(): void
    {
        $pengawas = $this->buatPengawas('Pengawas', 'p1');
        $this->buatRuang($pengawas, null, ['nama_ruang' => 'Lab Tutup']);

        $this->get(route('publik.lokasi'))->assertOk()
            ->assertSee('Lab Tutup')
            ->assertSee('Tutup');
    }

    public function test_lokasi_publik_tidak_menawarkan_login_ke_pengawas_dan_dosen(): void
    {
        $this->siapkan();
        $pengawas = $this->buatPengawas('Pengawas Dua', 'p2');
        $dosen = $this->buatDosen('Dosen', 'dosen_uji');

        foreach ([$pengawas->user, $dosen->user] as $user) {
            $this->actingAs($user)->get(route('publik.lokasi'))
                ->assertOk()
                ->assertSee('Halaman ini hanya untuk melihat')
                ->assertDontSee('Login untuk mengajukan');
        }
    }

    public function test_lokasi_publik_menautkan_mahasiswa_ke_halaman_pengajuan(): void
    {
        $this->siapkan();
        $akun = $this->buatAkun('mahasiswa', '6304240099', 'Akun Uji');

        $this->actingAs($akun)->get(route('publik.lokasi'))
            ->assertOk()
            ->assertSee('href="'.route('mahasiswa.lokasi').'"', false)
            ->assertSee('Ajukan Kompensasi')
            ->assertDontSee('Login untuk mengajukan');
    }

    public function test_galeri_kompensasi_publik_bisa_dibuka_tamu(): void
    {
        $this->siapkan();

        $this->get(route('publik.galeri'))->assertOk()
            ->assertSee('GALERI KOMPENSASI')
            ->assertSee('Belum ada dokumentasi kompensasi');
    }

    public function test_galeri_satu_kartu_per_pencatatan_dengan_semua_foto(): void
    {
        $periode = $this->buatPeriode();
        $pengawas = $this->buatPengawas('Pengawas', 'p1');
        $ruang = $this->buatRuang($pengawas, null, ['nama_ruang' => 'Lab Jaringan']);
        $kelas = $this->buatKelas($periode, null);
        $mhs = $this->buatMahasiswa($kelas, '6304240001', 'Nama Rahasia', $periode, 16);
        $baris = JumlahKompen::where('mahasiswa_id', $mhs->id)->firstOrFail();

        // Satu pencatatan 8 jam, dipecah dua baris (periode berbeda) dengan kelompok_id sama
        $kelompok = 'kk-galeri-uji';
        $this->buktiUntuk($kelompok, $pengawas->user_id, 3);

        $realisasi = $this->buatRealisasi($baris, 8);
        $realisasi->update(['ruang_id' => $ruang->id, 'kelompok_id' => $kelompok, 'kegiatan' => 'Perapian kabel']);
        $periode2 = $this->buatPeriode('2026/2027', 'ganjil', false);
        $baris2 = JumlahKompen::forceCreate([
            'mahasiswa_id' => $mhs->id, 'periode_id' => $periode2->id, 'jumlah_jam' => 8,
        ]);
        $this->buatRealisasi($baris2, 4)->update([
            'ruang_id' => $ruang->id, 'kelompok_id' => $kelompok,
        ]);

        $res = $this->get(route('publik.galeri'))->assertOk();
        $html = $res->getContent();

        // Hanya satu kartu walau baris kompen-nya dua
        $this->assertSame(1, substr_count($html, 'class="kartu-galeri"'));
        // Total jam pencatatan digabung, dan ketiga foto tampil di kartu itu
        $res->assertSee('12 Jam Kompensasi')->assertSee('Perapian kabel');
        $this->assertSame(3, substr_count($html, 'kartu-galeri__panel'));
        // Penghitung foto dan tombol geser hanya muncul bila foto lebih dari satu
        $res->assertSee('1/3')->assertSee('data-galeri-next', false);
    }

    public function test_galeri_menampilkan_penghitung_hanya_bila_foto_lebih_dari_satu(): void
    {
        $periode = $this->buatPeriode();
        $pengawas = $this->buatPengawas('Pengawas', 'p1');
        $ruang = $this->buatRuang($pengawas);
        $kelas = $this->buatKelas($periode, null);
        $mhs = $this->buatMahasiswa($kelas, '6304240001', 'Mahasiswa', $periode, 8);
        $baris = JumlahKompen::where('mahasiswa_id', $mhs->id)->firstOrFail();

        $this->buktiUntuk('kk-tunggal', $pengawas->user_id, 1);
        $this->buatRealisasi($baris, 4)->update(['ruang_id' => $ruang->id, 'kelompok_id' => 'kk-tunggal']);

        $html = $this->get(route('publik.galeri'))->assertOk()->getContent();

        $this->assertSame(1, substr_count($html, 'kartu-galeri__panel'));
        // Satu foto: tidak ada tombol geser maupun penghitung
        $this->assertStringNotContainsString('data-galeri-next', $html);
        $this->assertStringNotContainsString('data-galeri-hitung', $html);
    }

    public function test_halaman_publik_tetap_terbuka_untuk_pengguna_yang_sudah_login(): void
    {
        [, $kelas, $mhs] = $this->siapkan();
        $akun = $this->buatAkun('mahasiswa', '6304240099', 'Akun Uji');
        $mhs->update(['user_id' => $akun->id]);

        $this->actingAs($akun)->get(route('publik.data'))->assertOk();
        $this->actingAs($akun)->get(route('publik.lokasi'))->assertOk();
        $this->actingAs($akun)->get(route('publik.galeri'))->assertOk();
    }

    public function test_form_kompensasi_publik_tersedia_untuk_mahasiswa_selesai(): void
    {
        $periode = $this->buatPeriode();
        $kelas = $this->buatKelas($periode, null);
        $mhs = $this->buatMahasiswa($kelas, '6304240058', 'Budi Santoso', $periode, 16);
        $baris = JumlahKompen::where('mahasiswa_id', $mhs->id)->firstOrFail();
        $this->buatRealisasi($baris, 16);

        // Daftar publik menawarkan tombol pratinjau/unduh untuk yang sudah selesai
        $this->get(route('publik.data'))->assertOk()
            ->assertSee(route('publik.form.pratinjau', $mhs->id), false)
            ->assertSee('Pratinjau &amp; unduh Form Pelaksanaan Kompensasi', false);

        // Halaman pratinjau memuat dokumen asli di iframe dan menautkan berkas unduhan
        $this->get(route('publik.form.pratinjau', $mhs->id))->assertOk()
            ->assertSee('pratinjau=1', false)
            ->assertSee(route('publik.form', $mhs->id), false);

        // Siapa pun (tamu) boleh mengunduh, tanpa login
        $res = $this->get(route('publik.form', $mhs->id));
        $res->assertOk()->assertHeader('content-type', 'application/pdf');
        $this->assertStringStartsWith('%PDF', (string) $res->getContent());

        // Mode tampil (iframe) berisi berkas yang sama, hanya disposisinya inline
        $inline = $this->get(route('publik.form', $mhs->id).'?pratinjau=1');
        $inline->assertOk()->assertHeader('content-type', 'application/pdf');
        $this->assertStringContainsString('inline', $inline->headers->get('content-disposition'));
    }

    public function test_form_kompensasi_publik_ditolak_bila_belum_selesai(): void
    {
        [$periode, $kelas, $mhs] = $this->siapkan();   // 16 jam wajib, belum ada realisasi

        $this->get(route('publik.data'))->assertOk()
            ->assertSee('Belum selesai')
            ->assertDontSee(route('publik.form.pratinjau', $mhs->id), false);

        $this->get(route('publik.form', $mhs->id))
            ->assertRedirect(route('publik.data'))
            ->assertSessionHasErrors('form');
    }

    public function test_form_kompensasi_publik_404_bila_mahasiswa_tidak_ada(): void
    {
        $this->get(route('publik.form', 999999))->assertNotFound();
    }

    public function test_form_kompensasi_publik_dibatasi_per_ip(): void
    {
        // Middleware throttle menghitung permintaan sebelum controller, jadi 404 pun ikut dihitung.
        for ($i = 1; $i <= 30; $i++) {
            $this->get(route('publik.form', 999999))->assertNotFound();
        }

        $this->get(route('publik.form', 999999))->assertStatus(429);
    }

    public function test_saring_publik_memakai_filter_otomatis(): void
    {
        $this->siapkan();

        $this->get(route('publik.data'))->assertOk()
            ->assertSee('data-form-saring', false)
            ->assertSee('data-otomatis', false)
            ->assertSee('js/saring.js', false);
    }
}
