<?php

namespace Tests\Unit;

use App\Models\DosenWali;
use App\Services\Impor\PencocokDosen;
use PHPUnit\Framework\TestCase;

class PencocokDosenTest extends TestCase
{
    /** Nama dengan gelar dan tanpa gelar harus menjadi bentuk baku yang sama. */
    public function test_normalisasi_nama(): void
    {
        $this->assertSame('eva yumami', PencocokDosen::normalisasi('EVA YUMAMI, S.Kom., M.T.'));
        $this->assertSame('eva yumami', PencocokDosen::normalisasi('Eva Yumami'));
        $this->assertSame('eva yumami', PencocokDosen::normalisasi('Eva Yumami S.Kom M.T.'));   // gelar tanpa koma
        $this->assertSame('i gusti agung putu mahendra', PencocokDosen::normalisasi('I GUSTI AGUNG PUTU MAHENDRA, S.Kom.,M.Kom'));
        $this->assertSame('depandi enda', PencocokDosen::normalisasi('Depandi Enda, M.Kom., S.ST'));
        $this->assertSame('ahmad fauzi', PencocokDosen::normalisasi('Dr. Ahmad Fauzi, M.T.'));   // awalan gelar
    }

    /** Inisial "M." pada nama bukan gelar dan harus tetap ada. */
    public function test_inisial_tidak_dibuang(): void
    {
        $this->assertSame('m putra', PencocokDosen::normalisasi('M. PUTRA'));
        $this->assertSame('', PencocokDosen::normalisasi(null));
    }

    /** Kepemilikan kelas hanya dari kesamaan nama DPA, bukan dari NIP di footer file. */
    public function test_cocok_nama_hanya_lewat_nama(): void
    {
        $dosen = new DosenWali(['nama_dosen' => 'Eva Yumami', 'nip' => '0018048907']);
        $pencocok = new PencocokDosen();

        $this->assertTrue($pencocok->cocokNama($dosen, 'EVA YUMAMI, S.Kom., M.T.'));
        $this->assertFalse($pencocok->cocokNama($dosen, 'SRI MAWARNI, S.Si., M.Si.'));

        // NIP yang sama tidak membuat kelas dosen lain menjadi miliknya
        $this->assertTrue($pencocok->cocok($dosen, 'SRI MAWARNI', '0018048907'));
        $this->assertFalse($pencocok->cocokNama($dosen, 'SRI MAWARNI'));
    }
}