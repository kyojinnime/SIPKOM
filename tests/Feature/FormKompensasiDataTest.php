<?php

namespace Tests\Feature;

use App\Models\JumlahKompen;
use App\Models\Ruang;
use App\Services\FormKompensasiData;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\SiapkanData;
use Tests\TestCase;

/**
 * Isi FORM PELAKSANAAN KOMPENSASI MAHASISWA yang dibangun dari database:
 * identitas, semester, tingkat, dosen wali, pengawas, dan sisa jam berjalan.
 */
class FormKompensasiDataTest extends TestCase
{
    use RefreshDatabase, SiapkanData;

    public function test_identitas_dan_akademik_diambil_dari_database(): void
    {
        $periode = $this->buatPeriode('2025/2026', 'genap');
        $dosen = $this->buatDosen('Dr. Wali Satu', 'dosen_uji');
        $dosen->update(['nip' => '197907172021012008']);
        $kelas = $this->buatKelas($periode, $dosen, 'C', 2024, 'D3 Teknik Informatika');
        $mhs = $this->buatMahasiswa($kelas, '6304240058', 'Budi Santoso', $periode, 16);

        $hasil = app(FormKompensasiData::class)->ambil($mhs);

        $this->assertSame('Budi Santoso', $hasil['mahasiswa']->nama_mahasiswa);
        $this->assertSame('6304240058', $hasil['mahasiswa']->nim);
        $this->assertSame('Genap 2025/2026', $hasil['semester']);
        $this->assertSame('2', $hasil['tingkat']);           // semester 4 -> tingkat 2
        $this->assertSame('D3 Teknik Informatika', $hasil['prodi']);
        $this->assertSame('Dr. Wali Satu', $hasil['dosen_wali']);
        $this->assertSame('197907172021012008', $hasil['dosen_wali_nip']);
        $this->assertSame(16, $hasil['jumlah_jam']);
    }

    public function test_form_mencetak_nip_dosen_wali_dan_ketua_prodi(): void
    {
        $periode = $this->buatPeriode();
        $dosen = $this->buatDosen('Sri Mawarni', 'sri');
        $dosen->update(['nip' => '197907172021012008']);
        $kelas = $this->buatKelas($periode, $dosen);
        $mhs = $this->buatMahasiswa($kelas, '6304240058', 'Budi Santoso', $periode, 16);

        config([
            'sipkom.kop.ketua_prodi' => 'Ketua Uji',
            'sipkom.kop.nip_ketua_prodi' => '198001012006041001',
        ]);

        $hasil = app(FormKompensasiData::class)->ambil($mhs);
        $html = view('mahasiswa.form-kompensasi', array_merge($hasil, [
            'kop' => config('sipkom.kop'),
            'dibuat' => '11 Desember 2026',
        ]))->render();

        // Kedua tanda tangan memuat jabatan, nama, dan NIP, dengan tanggal di kanan
        $this->assertStringContainsString('Dosen Wali,', $html);
        $this->assertStringContainsString('NIP. 197907172021012008', $html);
        $this->assertStringContainsString('Koordinator Program Studi,', $html);
        $this->assertStringNotContainsString('Progran', $html);
        $this->assertStringContainsString('Ketua Uji', $html);
        $this->assertStringContainsString('NIP. 198001012006041001', $html);
        $this->assertStringContainsString('Bengkalis, 11 Desember 2026', $html);
        $this->assertStringContainsString('Form Pelaksanaan Kompensasi - Budi Santoso (6304240058)', $html);
    }

    public function test_sisa_jam_berjalan_dan_pengawas_dari_realisasi(): void
    {
        $periode = $this->buatPeriode();
        $pengawas = $this->buatPengawas('Pengawas Lapangan Satu', 'p1');
        $ruang = $this->buatRuang($pengawas, null, ['nama_ruang' => 'Lab Jaringan']);
        $kelas = $this->buatKelas($periode, null);
        $mhs = $this->buatMahasiswa($kelas, '6304240058', 'Budi Santoso', $periode, 16);
        $baris = JumlahKompen::where('mahasiswa_id', $mhs->id)->firstOrFail();

        $this->buatRealisasi($baris, 6)->update(['ruang_id' => $ruang->id, 'kegiatan' => 'Instal OS']);
        $this->buatRealisasi($baris, 10)->update(['ruang_id' => $ruang->id, 'kegiatan' => 'Perapian kabel']);

        $hasil = app(FormKompensasiData::class)->ambil($mhs);

        // Sisa berjalan: 16 - 6 = 10, lalu 10 - 10 = 0
        $this->assertSame(10, $hasil['baris'][0]['sisa']);
        $this->assertSame(0, $hasil['baris'][1]['sisa']);
        $this->assertSame(6, $hasil['baris'][0]['jam']);
        $this->assertSame('Lab Jaringan', $hasil['baris'][0]['tempat']);
        $this->assertSame('Pengawas Lapangan Satu', $hasil['pengawas']);
        $this->assertSame('Instal OS', $hasil['baris'][0]['keterangan']);

        // Tabel selalu memuat minimal 12 baris (mengikuti form resmi)
        $this->assertCount(12, $hasil['baris']);
    }

    public function test_penugasan_dosen_wali_tetap_dipakai_bila_periode_aktif_tidak_punya(): void
    {
        $periode = $this->buatPeriode('2025/2026', 'genap', false);   // tidak aktif
        $dosen = $this->buatDosen('Dr. Wali Lama', 'dosen_lama');
        $kelas = $this->buatKelas($periode, $dosen);
        $mhs = $this->buatMahasiswa($kelas, '6304240058', 'Budi Santoso', $periode, 16);

        $hasil = app(FormKompensasiData::class)->ambil($mhs);

        $this->assertSame('Dr. Wali Lama', $hasil['dosen_wali']);
        $this->assertSame('-', $hasil['semester']);   // tanpa periode aktif
    }
}
