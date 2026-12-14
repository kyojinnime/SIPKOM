<?php

namespace Tests\Feature;

use App\Models\JumlahKompen;
use App\Models\Kompen;
use App\Models\KompenBukti;
use App\Models\PesanKonsultasi;
use App\Services\Realisasi\BuktiService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Tests\Support\SiapkanData;
use Tests\TestCase;

/** Beranda publik: label semester dinamis, form cek jam, galeri, dan Tentang SIPKOM. */
class BerandaPublikTest extends TestCase
{
    use RefreshDatabase, SiapkanData;

    public function test_beranda_tampil_dengan_lokasi_di_atas_galeri(): void
    {
        $this->buatPeriode();

        $res = $this->get(route('beranda'));

        $res->assertOk();
        $html = $res->getContent();

        // Urutan bagian: Lokasi Kompen sebelum Galeri Kompen
        $posisiLokasi = strpos($html, 'id="lokasi-kompen"');
        $posisiGaleri = strpos($html, 'id="galeri"');
        $this->assertNotFalse($posisiLokasi);
        $this->assertNotFalse($posisiGaleri);
        $this->assertLessThan($posisiGaleri, $posisiLokasi);
    }

    public function test_formulir_konsultasi_tidak_lagi_di_beranda(): void
    {
        $this->buatPeriode();

        $this->get(route('beranda'))->assertOk()
            ->assertDontSee('ada pertanyaan..?')
            ->assertDontSee(route('konsultasi.kirim'));
    }

    public function test_halaman_tentang_sipkom_menampilkan_formulir_pesan(): void
    {
        $this->buatPeriode();

        $this->get(route('tentang'))->assertOk()
            ->assertSee('Tentang SIPKOM')
            ->assertSee('Pesan ke admin')
            ->assertSee(route('konsultasi.kirim'));
    }

    public function test_label_semester_statistik_mengikuti_periode_aktif(): void
    {
        $periode = $this->buatPeriode('2026/2027', 'ganjil');

        // Bulan berubah, label tetap karena periode aktif belum berubah.
        $this->travelTo(Carbon::create(2026, 11, 15));
        $this->get(route('beranda'))->assertOk()
            ->assertSee('(Semester Ganjil 2026/2027)');

        $this->travelTo(Carbon::create(2027, 3, 10));
        $this->get(route('beranda'))->assertOk()
            ->assertSee('(Semester Ganjil 2026/2027)');

        // Ganti periode aktif -> label ikut berubah.
        $periode->update(['aktif' => false]);
        $this->buatPeriode('2026/2027', 'genap');

        $this->get(route('beranda'))->assertOk()
            ->assertSee('(Semester Genap 2026/2027)');
    }

    public function test_form_cek_jam_mengarah_ke_data_kompensasi(): void
    {
        $periode = $this->buatPeriode();
        $kelas = $this->buatKelas($periode, null);
        $this->buatMahasiswa($kelas, '6304240001', 'Budi Santoso', $periode, 16);

        $this->get(route('beranda'))->assertOk()
            ->assertSee('action="'.route('publik.data').'"', false)
            ->assertSee('Masukkan NIM atau Nama Mahasiswa')
            ->assertSee('name="kelas"', false)
            ->assertSee('Semua Kelas')
            ->assertDontSee('Nama Mahasiswa</span>', false);   // label lama sudah dihapus
    }

    public function test_kelas_di_beranda_terpilih_dan_terkirim_ke_data_kompensasi(): void
    {
        $periode = $this->buatPeriode();
        $kelas = $this->buatKelas($periode, null);
        $this->buatMahasiswa($kelas, '6304240001', 'Budi Santoso', $periode, 16);

        $this->get(route('beranda', ['kelas' => $kelas->id]))->assertOk()
            ->assertSee('<option value="'.$kelas->id.'" selected>', false);
    }

    public function test_kelas_tanpa_kewajiban_tidak_muncul_di_dropdown_beranda(): void
    {
        $periode = $this->buatPeriode();
        $dengan = $this->buatKelas($periode, null, 'A', 2024);
        $tanpa = $this->buatKelas($periode, null, 'B', 2023);
        $this->buatMahasiswa($dengan, '6304240001', 'Budi Santoso', $periode, 8);

        $this->get(route('beranda'))->assertOk()
            ->assertSee('<option value="'.$dengan->id.'"', false)
            ->assertDontSee('<option value="'.$tanpa->id.'"', false);
    }

    public function test_dropdown_kelas_beranda_tidak_tampil_tanpa_periode_aktif(): void
    {
        $this->get(route('beranda'))->assertOk()
            ->assertDontSee('name="kelas"', false)
            ->assertSee('(Periode kompensasi belum diatur)');
    }

    public function test_parameter_q_berupa_array_tidak_menyebabkan_error_di_beranda(): void
    {
        $periode = $this->buatPeriode();
        $kelas = $this->buatKelas($periode, null);
        $this->buatMahasiswa($kelas, '6304240001', 'Budi Santoso', $periode, 16);

        $this->get(route('beranda', ['q' => ['Budi'], 'kelas' => [$kelas->id]]))->assertOk();
    }

    public function test_hasil_cari_tampil_di_halaman_data_kompensasi(): void
    {
        $periode = $this->buatPeriode();
        $kelas = $this->buatKelas($periode, null);
        $this->buatMahasiswa($kelas, '6304240001', 'Budi Santoso', $periode, 16);
        $this->buatMahasiswa($kelas, '6304240002', 'Siti Aminah', $periode, 8);

        $this->get(route('publik.data', ['q' => 'Budi']))->assertOk()
            ->assertSee('Hasil pencarian')
            ->assertSee('Budi Santoso')
            ->assertDontSee('Siti Aminah');

        // Kata kunci pendek tetap dicari (tidak ada batas minimal huruf)
        $this->get(route('publik.data', ['q' => 'bu']))->assertOk()
            ->assertSee('Budi Santoso')
            ->assertDontSee('Siti Aminah');
    }

    public function test_beranda_tidak_lagi_menampilkan_hasil_pencarian(): void
    {
        $periode = $this->buatPeriode();
        $kelas = $this->buatKelas($periode, null);
        $this->buatMahasiswa($kelas, '6304240001', 'Budi Santoso', $periode, 16);

        $this->get(route('beranda', ['q' => 'Budi']))->assertOk()
            ->assertDontSee('Sisa Jam');
    }

    public function test_galeri_tidak_memakai_kolom_dokumentasi_lagi(): void
    {
        $periode = $this->buatPeriode();
        $pengawas = $this->buatPengawas('Pengawas', 'p1');
        $ruang = $this->buatRuang($pengawas, null, ['nama_ruang' => 'Lab Jaringan']);
        $kelas = $this->buatKelas($periode, null);
        $mhs = $this->buatMahasiswa($kelas, '6304240001', 'Nama Rahasia', $periode, 8);
        $baris = JumlahKompen::where('mahasiswa_id', $mhs->id)->firstOrFail();

        // Data lama hanya punya kolom dokumentasi (tanpa baris kompen_bukti).
        // Galeri harus mengabaikannya, karena foto asli berasal dari unggahan pengawas.
        $this->buatRealisasi($baris, 4)->update([
            'ruang_id' => $ruang->id,
            'dokumentasi' => 'images/galeri/g1.jpg',
            'kegiatan' => 'Instalasi jaringan',
        ]);

        $this->get(route('beranda'))->assertOk()
            ->assertDontSee('images/galeri/g1.jpg', false)
            ->assertSee('Belum ada dokumentasi kompensasi')
            ->assertDontSee('Nama Rahasia');   // aturan B32: galeri publik tanpa nama
    }

    public function test_galeri_memakai_foto_bukti_unggahan_pengawas(): void
    {
        $periode = $this->buatPeriode();
        $pengawas = $this->buatPengawas('Pengawas', 'p1');
        $ruang = $this->buatRuang($pengawas, null, ['nama_ruang' => 'Lab Jaringan']);
        $kelas = $this->buatKelas($periode, null);
        $mhs = $this->buatMahasiswa($kelas, '6304240001', 'Nama Rahasia', $periode, 8);
        $baris = JumlahKompen::where('mahasiswa_id', $mhs->id)->firstOrFail();

        $realisasi = $this->buatRealisasi($baris, 4);
        $realisasi->update(['ruang_id' => $ruang->id, 'kelompok_id' => 'kk-uji-galeri']);

        // Foto bukti asli hasil unggahan pengawas (disimpan di disk privat)
        $bukti = KompenBukti::forceCreate([
            'kelompok_id' => 'kk-uji-galeri',
            'jalur' => 'bukti/kk-uji-galeri/foto.jpg',
            'nama_asli' => 'foto.jpg',
            'ukuran' => 1024,
            'diunggah_oleh' => $pengawas->user_id,
        ]);
        Storage::fake(BuktiService::DISK);
        Storage::disk(BuktiService::DISK)
            ->put($bukti->jalur, 'isi-gambar');

        // Galeri harus menunjuk rute foto bukti, bukan gambar statis kolom dokumentasi
        $res = $this->get(route('beranda'));
        $res->assertOk();
        $res->assertSee(route('galeri.bukti', $bukti->id), false);

        // Rutenya hanya melayani sesi tervalidasi
        $unduh = $this->get(route('galeri.bukti', $bukti->id))->assertOk();

        // Nama unduhan netral (tanpa nama asli unggahan) dan berkas tidak disalahartikan browser
        $this->assertStringContainsString('bukti-kompen-'.$bukti->id, $unduh->headers->get('Content-Disposition'));
        $this->assertStringNotContainsString('foto.jpg', $unduh->headers->get('Content-Disposition'));
        $this->assertSame('nosniff', $unduh->headers->get('X-Content-Type-Options'));
    }

    public function test_foto_galeri_ditolak_bila_sesi_tidak_tervalidasi(): void
    {
        $periode = $this->buatPeriode();
        $pengawas = $this->buatPengawas('Pengawas', 'p1');
        $ruang = $this->buatRuang($pengawas);
        $kelas = $this->buatKelas($periode, null);
        $mhs = $this->buatMahasiswa($kelas, '6304240001', 'Mahasiswa', $periode, 8);
        $baris = JumlahKompen::where('mahasiswa_id', $mhs->id)->firstOrFail();

        $realisasi = $this->buatRealisasi($baris, 4);
        $realisasi->update(['ruang_id' => $ruang->id, 'kelompok_id' => 'kk-belum', 'divalidasi_pada' => null]);

        $bukti = KompenBukti::forceCreate([
            'kelompok_id' => 'kk-belum', 'jalur' => 'bukti/kk-belum/a.jpg',
            'nama_asli' => 'a.jpg', 'ukuran' => 10,
        ]);
        Storage::fake(BuktiService::DISK);
        Storage::disk(BuktiService::DISK)
            ->put($bukti->jalur, 'isi');

        $this->get(route('galeri.bukti', $bukti->id))->assertNotFound();
    }

    public function test_footer_hanya_identitas_tanpa_tautan_navigasi(): void
    {
        $this->buatPeriode();

        $html = $this->get(route('beranda'))->assertOk()->getContent();

        // Footer hanya berisi logo, nama sistem, dan hak cipta
        $footer = substr($html, strpos($html, '<footer'));
        $footer = substr($footer, 0, strpos($footer, '</footer>') + 9);

        $this->assertStringNotContainsString('href=', $footer);
        $this->assertStringNotContainsString('Beranda', $footer);
        $this->assertStringNotContainsString('Pesan ke Admin', $footer);
        $this->assertStringNotContainsString('Login', $footer);
        $this->assertStringContainsString('SIPKOM', $footer);
    }

    public function test_tamu_tidak_melihat_menu_lokasi_kompen_di_header(): void
    {
        $this->buatPeriode();

        // Header tidak lagi punya tautan menu Lokasi Kompen (bagiannya tetap ada di Beranda,
        // dan tombol hero "Temukan Lokasi Kompen" tetap boleh muncul).
        $this->get(route('beranda'))->assertOk()
            ->assertSee('Tentang Sipkom')
            ->assertDontSee('href="'.route('beranda').'#lokasi-kompen"', false);
    }

    public function test_kirim_pesan_konsultasi_membuat_notifikasi_admin(): void
    {
        $admin = $this->buatAkun('admin', 'admin_uji');

        $this->post(route('konsultasi.kirim'), [
            'email' => 'penanya@uji.test',
            'pertanyaan' => 'Bagaimana cara mengajukan kompen?',
        ])->assertRedirect(route('tentang').'#pesan');

        $this->assertDatabaseHas('pesan_konsultasi', [
            'email' => 'penanya@uji.test',
            'sudah_dibaca' => false,
        ]);
        $this->assertDatabaseHas('notifikasi', [
            'user_id' => $admin->id,
            'jenis' => 'pesan_konsultasi',
        ]);
    }

    public function test_kirim_pesan_dibatasi_lima_per_menit(): void
    {
        $this->buatAkun('admin', 'admin_uji');

        for ($i = 0; $i < 5; $i++) {
            $this->post(route('konsultasi.kirim'), [
                'email' => "penanya{$i}@uji.test",
                'pertanyaan' => 'Pesan uji ke admin',
            ])->assertRedirect();
        }

        $this->post(route('konsultasi.kirim'), [
            'email' => 'penanya6@uji.test',
            'pertanyaan' => 'Pesan uji ke admin',
        ])->assertStatus(429);

        $this->assertSame(5, PesanKonsultasi::count());
    }

    public function test_kirim_pesan_validasi_email(): void
    {
        $this->from(route('tentang'))->post(route('konsultasi.kirim'), [
            'email' => 'bukan-email',
            'pertanyaan' => 'Halo admin',
        ])->assertRedirect(route('tentang'))
            ->assertSessionHasErrors('email');

        $this->assertSame(0, PesanKonsultasi::count());
    }

    /**
     * Animasi statistik memakai data-statistik, bukan data-hitung.
     * data-hitung dipakai hitung mundur popup password; kalau bentrok,
     * beranda.js menghapus isi popup dan menyisakan angka 0.
     */
    public function test_atribut_animasi_statistik_tidak_bentrok_dengan_popup_password(): void
    {
        $periode = $this->buatPeriode();
        $kelas = $this->buatKelas($periode, null);
        $mhs = $this->buatMahasiswa($kelas, '6304240001', 'Mahasiswa Satu', $periode, 16, true);
        $mhs->user->forceFill(['must_change_password' => true])->save();

        $html = $this->actingAs($mhs->user)->get(route('beranda'))->assertOk()->getContent();

        // Tiga angka statistik memakai atribut baru; popup password tetap satu-satunya data-hitung.
        $this->assertSame(3, substr_count($html, 'data-statistik="'));
        $this->assertSame(1, substr_count($html, 'data-hitung'));
    }

    /** Tombol lokasi di kartu Beranda mengikuti peran, bukan selalu meminta login. */
    public function test_tombol_ajukan_lokasi_mengikuti_peran(): void
    {
        $periode = $this->buatPeriode();
        $kelas = $this->buatKelas($periode, null);
        $pengawas = $this->buatPengawas('Pengawas', 'p1');
        $ruang = $this->buatRuang($pengawas, null, ['nama_ruang' => 'Lab Beranda', 'kuota' => 3]);
        $this->buatSesi($ruang, $pengawas->user, 3);
        $ruang->update(['status_tersedia' => true]);

        // Tamu: diarahkan login, bukan ke halaman pengajuan mahasiswa.
        $this->get(route('beranda'))->assertOk()
            ->assertSee('Login untuk mengajukan')
            ->assertDontSee('href="'.route('mahasiswa.lokasi').'"', false);

        // Mahasiswa: tombol langsung membuka halaman pengajuan.
        $mhs = $this->buatMahasiswa($kelas, '6304240001', 'Mahasiswa Satu', $periode, 16, true);
        $this->actingAs($mhs->user)->get(route('beranda'))->assertOk()
            ->assertSee('href="'.route('mahasiswa.lokasi').'"', false)
            ->assertSee('Lokasi Kompensasi');

        // Peran lain hanya melihat keterangan, tanpa tautan pengajuan.
        $dosen = $this->buatDosen('Dosen', 'dosen_uji');
        $this->actingAs($dosen->user)->get(route('beranda'))->assertOk()
            ->assertSee('Pengajuan dilakukan mahasiswa')
            ->assertDontSee('href="'.route('mahasiswa.lokasi').'"', false);
    }
}
