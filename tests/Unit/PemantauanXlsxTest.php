<?php

namespace Tests\Unit;

use App\Services\Rekap\PemantauanXlsx;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use Tests\TestCase;

class PemantauanXlsxTest extends TestCase
{
    private function buat(?string $keterangan = null)
    {
        return (new PemantauanXlsx())->buat([
            ['nim' => '6304240068', 'nama' => 'Arsyah Khairizal', 'kelas' => '4C', 'wajib' => 16, 'terlaksana' => 16, 'sisa' => 0, 'status' => 'Selesai', 'pengajuan' => '-'],
            ['nim' => '6304240072', 'nama' => '=1+1', 'kelas' => '4C', 'wajib' => 32, 'terlaksana' => 8, 'sisa' => 24, 'status' => 'Berjalan', 'pengajuan' => '1 aktif'],
        ], 'SEMESTER GANJIL 2026', $keterangan, '23 November 2026, 10:00')->getActiveSheet();
    }

    public function test_judul_dan_judul_kolom(): void
    {
        $ws = $this->buat();

        $this->assertSame('Pemantauan', $ws->getTitle());
        $this->assertSame('PEMANTAUAN KOMPENSASI MAHASISWA', $ws->getCell('A7')->getValue());
        $this->assertSame('SEMESTER GANJIL 2026', $ws->getCell('A8')->getValue());

        $judul = ['NO', 'NIM', 'NAMA', 'KELAS', 'JAM KOMPENSASI', 'TERLAKSANA', 'SISA', 'STATUS', 'PENGAJUAN AKTIF'];
        foreach ($judul as $i => $teks) {
            $this->assertSame($teks, $ws->getCell(chr(65 + $i) . '12')->getValue());
        }
    }

    public function test_isi_baris(): void
    {
        $ws = $this->buat();

        $this->assertEquals(1, $ws->getCell('A13')->getValue());
        $this->assertSame('6304240068', $ws->getCell('B13')->getValue());
        $this->assertSame('Arsyah Khairizal', $ws->getCell('C13')->getValue());
        $this->assertSame('4C', $ws->getCell('D13')->getValue());
        $this->assertEquals(16, $ws->getCell('E13')->getValue());
        $this->assertEquals(16, $ws->getCell('F13')->getValue());
        $this->assertEquals(0, $ws->getCell('G13')->getValue());
        $this->assertSame('Selesai', $ws->getCell('H13')->getValue());
        $this->assertSame('-', $ws->getCell('I13')->getValue());

        $this->assertEquals(2, $ws->getCell('A14')->getValue());
        $this->assertSame('1 aktif', $ws->getCell('I14')->getValue());
    }

    public function test_nama_berawalan_sama_dengan_bukan_rumus(): void
    {
        $sel = $this->buat()->getCell('C14');

        $this->assertSame('=1+1', $sel->getValue());
        $this->assertSame(DataType::TYPE_STRING, $sel->getDataType());
    }

    public function test_keterangan_filter(): void
    {
        $this->assertNull($this->buat()->getCell('A11')->getValue());
        $this->assertSame(
            'PERIODE: Ganjil 2026/2027 | STATUS: Selesai',
            $this->buat('PERIODE: Ganjil 2026/2027 | STATUS: Selesai')->getCell('A11')->getValue()
        );
    }
}
