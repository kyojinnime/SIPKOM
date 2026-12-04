<?php

namespace Tests\Unit;

use App\Services\Impor\PdfSiakadParser;
use App\Services\Impor\PdfTidakValidException;
use Tests\TestCase;

class PdfSiakadParserTest extends TestCase
{
    /** Jalankan parser pada PDF sintetis. Fixture hilang = tes gagal, bukan dilewati. */
    private function hasil(): array
    {
        $path = base_path('tests/Fixtures/sintetis-1.pdf');
        $this->assertFileExists($path, 'Jalankan php tests/Fixtures/buat-fixture.php');
        return (new PdfSiakadParser())->parse($path);
    }

    /** Ubah blok menjadi peta nim => baris agar mudah diperiksa. */
    private function petaNim(array $blok): array
    {
        $peta = [];
        foreach ($blok['baris'] as $r) {
            $peta[$r['nim']] = $r;
        }
        return $peta;
    }

    public function test_identitas_dua_blok_kelas(): void
    {
        $h = $this->hasil();

        $this->assertCount(2, $h['blok']);

        // Blok 1: Kelas C, semester 4
        $this->assertSame(4, $h['blok'][0]['semester']);
        $this->assertSame('C', $h['blok'][0]['kelas']);
        $this->assertStringContainsString('Rekayasa', $h['blok'][0]['prodi']);
        $this->assertStringContainsString('KARTIKA', $h['blok'][0]['dpa']);
        $this->assertSame(23, $h['blok'][0]['jumlah_dibaca']);   // 23 baris mahasiswa, termasuk yang tanpa A

        // Blok 2: Kelas B, semester 6
        $this->assertSame(6, $h['blok'][1]['semester']);
        $this->assertSame('B', $h['blok'][1]['kelas']);
        $this->assertSame(31, $h['blok'][1]['jumlah_dibaca']);
    }

    public function test_tabel_penerimaan_10_mahasiswa_199_jam(): void
    {
        $h = $this->hasil();

        // Nilai A yang diharapkan untuk tiap NIM sintetis
        $harapan = [
            0 => ['6399990001' => 5.0, '6399990002' => 5.0, '6399990003' => 22.0, '6399990004' => 21.0,
                  '6399990005' => 30.0, '6399990006' => 5.0, '6399990007' => 5.0],
            1 => ['6399991001' => 5.0, '6399991002' => 50.0, '6399991003' => 51.0],
        ];

        $total = 0.0;
        foreach ($harapan as $i => $daftar) {
            $peta = $this->petaNim($h['blok'][$i]);
            // Jumlah mahasiswa dan NIM-nya harus persis
            $this->assertEqualsCanonicalizing(array_keys($daftar), array_keys($peta));
            foreach ($daftar as $nim => $a) {
                $this->assertSame($a, $peta[$nim]['a'], "A untuk {$nim}");
                $this->assertSame($a, $peta[$nim]['total_sia'], "Total SIA untuk {$nim}");
                $total += $peta[$nim]['a'];
            }
        }
        $this->assertSame(199.0, $total);
    }

    public function test_sp_terbaca(): void
    {
        $h = $this->hasil();
        $c = $this->petaNim($h['blok'][0]);
        $b = $this->petaNim($h['blok'][1]);

        $this->assertSame(1, $c['6399990003']['sp']);
        $this->assertSame(1, $c['6399990004']['sp']);
        $this->assertSame(1, $c['6399990005']['sp']);
        $this->assertNull($c['6399990001']['sp']);   // 5 jam tanpa SP
        $this->assertSame(3, $b['6399991002']['sp']);
        $this->assertSame(3, $b['6399991003']['sp']);
    }

    public function test_footer_terbaca(): void
    {
        $meta = $this->hasil()['meta'];

        $this->assertSame('2026-04-17 16:04:39', $meta['dicetak_pada']->format('Y-m-d H:i:s'));
        $this->assertSame('20252', $meta['id_semester']);
        $this->assertSame('0012345678', $meta['id_wali']);
    }

    /** Dipisah dari uji lain: gagal di sini berarti spasi antar kata hilang, bukan kolom A salah. */
    public function test_nama_bertingkat_dan_spasi(): void
    {
        $h = $this->hasil();
        $c = $this->petaNim($h['blok'][0]);

        $this->assertSame('ALIF RAHMAN HAKIM', $c['6399990001']['nama']);
        $this->assertSame('FARHAN ADITYA PRATAMA', $c['6399990003']['nama']);          // dua baris
        $this->assertSame('MUHAMMAD RIZKY PRATAMA', $c['6399990005']['nama']);         // dua baris
        $this->assertSame('MUHAMAD ZAHRAN ANUGRAH PUTRA', $c['6399990006']['nama']);   // tiga baris
    }

    public function test_file_bukan_pdf_ditolak_dengan_pesan_ramah(): void
    {
        $tmp = tempnam(sys_get_temp_dir(), 'bukan_pdf_');
        file_put_contents($tmp, 'ini hanya teks biasa');

        $this->expectException(PdfTidakValidException::class);
        try {
            (new PdfSiakadParser())->parse($tmp);
        } finally {
            @unlink($tmp);
        }
    }

    
    /** Format SIAKAD kedua (tiap huruf satu fragmen, ada kolom Total Evaluasi). */
    private function hasilKedua(): array
    {
        $path = base_path('tests/Fixtures/sintetis-2.pdf');
        $this->assertFileExists($path, 'Jalankan php tests/Fixtures/buat-fixture.php');
        return (new PdfSiakadParser())->parse($path);
    }

    public function test_format_kedua_identitas_tiga_blok(): void
    {
        $h = $this->hasilKedua();

        $this->assertCount(3, $h['blok']);
        $this->assertSame(['A', 'B', 'C'], array_column($h['blok'], 'kelas'));
        $this->assertSame([20, 22, 20], array_column($h['blok'], 'jumlah_dibaca'));
        $this->assertSame('D3 - Teknik Informatika', $h['blok'][0]['prodi']);
        $this->assertSame(3, $h['blok'][0]['semester']);
        $this->assertSame('SARI WULANDARI, S.Si.', $h['blok'][0]['dpa']);
        $this->assertSame('MIFTA NURJANNAH, S.Pd.', $h['blok'][1]['dpa']);
        $this->assertSame('2026-11-12 10:16:51', $h['meta']['dicetak_pada']->format('Y-m-d H:i:s'));
        $this->assertSame('20261', $h['meta']['id_semester']);
        $this->assertNull($h['meta']['id_wali']);   // alamat SIAKAD pada file ini tidak memuat id_wali
    }

    public function test_format_kedua_tabel_penerimaan_11_mahasiswa_100_jam(): void
    {
        $h = $this->hasilKedua();

        // Nilai kolom A yang benar, dicocokkan dengan kolom "Total SIA ... Jam" di PDF
        $harapan = [
            0 => ['6399992001' => 5, '6399992002' => 7, '6399992003' => 24, '6399992004' => 2,
                  '6399992005' => 2, '6399992006' => 37, '6399992007' => 2],
            1 => ['6399993001' => 8, '6399993002' => 3],
            2 => ['6399994001' => 8, '6399994002' => 2],
        ];

        $total = 0.0;
        foreach ($harapan as $i => $daftar) {
            $peta = $this->petaNim($h['blok'][$i]);
            $this->assertEqualsCanonicalizing(array_keys($daftar), array_keys($peta));
            foreach ($daftar as $nim => $a) {
                $this->assertSame((float) $a, $peta[$nim]['a'], "A untuk {$nim}");
                $this->assertSame((float) $a, $peta[$nim]['total_sia'], "Total SIA untuk {$nim}");
                $total += $peta[$nim]['a'];
            }
        }
        $this->assertSame(100.0, $total);

        // SP dan nama berbaris dua
        $kelasA = $this->petaNim($h['blok'][0]);
        $this->assertSame(1, $kelasA['6399992003']['sp']);
        $this->assertSame(2, $kelasA['6399992006']['sp']);
        $this->assertSame('ANDI SAPUTRA WIJAYA', $kelasA['6399992003']['nama']);
    }

    public function test_semester_rentang_tidak_dipaksa_menjadi_angka_pertama(): void
    {
        $parser = new PdfSiakadParser();
        $metode = new \ReflectionMethod($parser, 'bacaIdentitas');
        $metode->setAccessible(true);

        $frag = fn (float $x, float $y, string $t) => ['x' => $x, 'y' => $y, 't' => $t, 'n' => trim($t)];

        $hasil = $metode->invoke($parser, [
            $frag(10, 200, 'Program Studi'),
            $frag(100, 200, ': D4 - Keamanan Sistem Informasi'),
            $frag(10, 188, 'Semester'),
            $frag(100, 188, ': 1 - 6'),
            $frag(10, 176, 'Kelas'),
            $frag(100, 176, ': Kelas B'),
        ]);

        $this->assertNull($hasil['semester']);
        $this->assertSame('B', $hasil['kelas']);
    }

    /** Gabung potongan angka: per karakter disatukan, antar kolom dan NIM utuh tidak boleh menempel. */
    public function test_gabung_potongan_angka(): void
    {
        $parser = new PdfSiakadParser();
        $metode = new \ReflectionMethod($parser, 'gabungKarakterAngka');
        $metode->setAccessible(true);

        $frag = fn (float $x, string $t) => ['x' => $x, 'y' => 100.0, 't' => $t, 'n' => trim($t)];

        // Per karakter (jarak 0,05-0,1 pt): "1"+"0"+".0" menjadi "10.0"
        $hasil = $metode->invoke($parser, [$frag(100.0, '1'), $frag(100.1, '0'), $frag(100.2, '.0')]);
        $this->assertSame(['10.0'], array_column($hasil, 't'));

        // Antar kolom: "5.0" (lebar 10 pt) lalu "13.0" berjarak 1,27 pt tetap dua angka
        $hasil = $metode->invoke($parser, [$frag(100.0, '5.0'), $frag(111.27, '13.0')]);
        $this->assertSame(['5.0', '13.0'], array_column($hasil, 't'));

        // NIM 10 digit tidak boleh menempel ke nomor baris di depannya
        $hasil = $metode->invoke($parser, [$frag(61.35, '17'), $frag(69.6, '6404240018')]);
        $this->assertSame(['17', '6404240018'], array_column($hasil, 't'));

        // NIM terpotong beberapa kelompok angka tetap disambung selama masih di kolom NIM
        $hasil = $metode->invoke($parser, [$frag(86.89, '6404221'), $frag(113.76, '103')]);
        $this->assertSame(['6404221103'], array_column($hasil, 't'));

        $hasil = $metode->invoke($parser, [$frag(70.62, '640424001'), $frag(100.45, '1')]);
        $this->assertSame(['6404240011'], array_column($hasil, 't'));

        // Angka utuh di kolom sebelah tidak boleh menempel walau jaraknya sempit
        $hasil = $metode->invoke($parser, [$frag(514.99, '33.0'), $frag(528.7, '11.0')]);
        $this->assertSame(['33.0', '11.0'], array_column($hasil, 't'));
    }
}