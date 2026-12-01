<?php

namespace Tests\Unit;

use App\Models\JumlahKompen;
use App\Models\Kompen;
use App\Models\Mahasiswa;
use App\Models\Periode;
use App\Services\Realisasi\AlokasiPeriode;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\Support\SiapkanData;
use Tests\TestCase;

/**
 * T3.1 Alokasi jam kredit ke periode terlama (6 kasus sesuai rencana Sprint 3).
 * Memakai database sungguhan karena perlu membaca baris jumlah_kompen dan kompen.
 */
class AlokasiPeriodeTest extends TestCase
{
    use RefreshDatabase, SiapkanData;

    /** Id ruang uji yang dibuat sekali per uji. */
    private ?int $ruangUjiId = null;

    /** Mahasiswa dengan baris jumlah_kompen pada beberapa periode. */
    private function siapkanMahasiswa(array $periodeJam): array
    {
        $genap = $this->buatPeriode('2024/2025', 'genap');
        $ganjil = $this->buatPeriode('2025/2026', 'ganjil', false);

        $kelas = $this->buatKelas($genap, null);
        $mhs = $this->buatMahasiswa($kelas, '6304240001', 'Mahasiswa Satu');

        $baris = [];
        foreach ($periodeJam as $kunci => $jam) {
            $periode = $kunci === 'genap' ? $genap : $ganjil;
            $baris[$kunci] = JumlahKompen::forceCreate([
                'mahasiswa_id' => $mhs->id,
                'periode_id'   => $periode->id,
                'jumlah_jam'   => $jam,
            ]);
        }

        return [$mhs, $genap, $ganjil, $baris];
    }

    /** Menambahkan realisasi tervalidasi; kelompok_id boleh kosong. Ruang dibuat sekali. */
    private function tambahRealisasi(Mahasiswa $mhs, JumlahKompen $baris, int $jam, ?string $kelompok = null): Kompen
    {
        // Kolom ruang_id memakai foreign key; cukup satu ruang per uji
        $ruangId = $this->ruangUjiId
            ??= $this->buatRuang($this->buatPengawas('Pengawas', 'p_alokasi'))->id;

        return Kompen::forceCreate([
            'jumlah_kompen_id'       => $baris->id,
            'mahasiswa_id'           => $mhs->id,
            'ruang_id'               => $ruangId,
            'status'                 => 'selesai',
            'tgl_kompen'             => now()->toDateString(),
            'jumlah_jam_pelaksanaan' => $jam,
            'divalidasi_pada'        => now(),
            'kelompok_id'            => $kelompok,
        ]);
    }

    public function test_satu_periode_semua_jam_masuk_ke_sana(): void
    {
        [$mhs, , , $baris] = $this->siapkanMahasiswa(['ganjil' => 16]);

        $hasil = AlokasiPeriode::bagi($mhs, 10);

        $this->assertSame([['jumlah_kompen_id' => $baris['ganjil']->id, 'jam' => 10]], $hasil);
    }

    public function test_jam_dipecah_ke_periode_terlama_lalu_berikutnya(): void
    {
        // Wajib 10 (genap 2024/2025) dan 8 (ganjil 2025/2026); genap 2024/2025 lebih tua
        [$mhs, , , $baris] = $this->siapkanMahasiswa(['genap' => 10, 'ganjil' => 8]);

        // Terlaksana 4 di periode terlama, sisa 6 di sana
        $this->tambahRealisasi($mhs, $baris['genap'], 4);

        // Contoh resmi rencana: 9 jam -> 6 + 3
        $hasil = AlokasiPeriode::bagi($mhs, 9);

        $this->assertSame([
            ['jumlah_kompen_id' => $baris['genap']->id, 'jam' => 6],
            ['jumlah_kompen_id' => $baris['ganjil']->id, 'jam' => 3],
        ], $hasil);
    }

    public function test_sisa_pas_tidak_membuat_baris_tambahan(): void
    {
        [$mhs, , , $baris] = $this->siapkanMahasiswa(['genap' => 5, 'ganjil' => 10]);

        $hasil = AlokasiPeriode::bagi($mhs, 5);

        $this->assertCount(1, $hasil);
        $this->assertSame($baris['genap']->id, $hasil[0]['jumlah_kompen_id']);
        $this->assertSame(5, $hasil[0]['jam']);
    }

    public function test_jam_melebihi_sisa_ditolak_dengan_pesan_sisa(): void
    {
        [$mhs, , , $baris] = $this->siapkanMahasiswa(['genap' => 5, 'ganjil' => 3]);
        $this->tambahRealisasi($mhs, $baris['genap'], 2); // total sisa = 3 + 3 = 6

        $this->expectException(ValidationException::class);

        try {
            AlokasiPeriode::bagi($mhs, 7);
        } catch (ValidationException $e) {
            $this->assertSame('Jam melebihi sisa kewajiban (sisa 6 jam).', $e->errors()['jam_kredit'][0]);
            throw $e;
        }
    }

    public function test_periode_dibatalkan_dilewati(): void
    {
        [$mhs, , , $baris] = $this->siapkanMahasiswa(['genap' => 10, 'ganjil' => 4]);

        // Periode terlama dibatalkan dosen wali: tidak boleh menerima alokasi
        $baris['genap']->update(['dibatalkan_pada' => now(), 'alasan_batal' => 'surat izin']);

        $hasil = AlokasiPeriode::bagi($mhs, 3);

        $this->assertSame([['jumlah_kompen_id' => $baris['ganjil']->id, 'jam' => 3]], $hasil);
    }

    public function test_kelompok_yang_sedang_diubah_tidak_dihitung_terlaksana(): void
    {
        [$mhs, , , $baris] = $this->siapkanMahasiswa(['genap' => 10, 'ganjil' => 9]);

        // Realisasi lama 8 jam sudah tercatat di periode terlama
        $this->tambahRealisasi($mhs, $baris['genap'], 8, 'kelompok-lama');

        // Saat UBAH kelompok itu, jamnya diabaikan sehingga sisa kembali 10
        $hasil = AlokasiPeriode::bagi($mhs, 9, 'kelompok-lama');

        $this->assertSame([
            ['jumlah_kompen_id' => $baris['genap']->id, 'jam' => 9],
        ], $hasil);

        // Tanpa abaikan, sisa periode terlama hanya 2 sehingga 7 jam sisanya dipecah
        $hasil = AlokasiPeriode::bagi($mhs, 9);
        $this->assertSame([
            ['jumlah_kompen_id' => $baris['genap']->id, 'jam' => 2],
            ['jumlah_kompen_id' => $baris['ganjil']->id, 'jam' => 7],
        ], $hasil);
    }
}
