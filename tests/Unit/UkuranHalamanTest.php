<?php

namespace Tests\Unit;

use App\Services\UkuranHalaman;
use Tests\TestCase;

class UkuranHalamanTest extends TestCase
{
    public function test_hanya_pilihan_sah_yang_dipakai_sisanya_jatuh_ke_bawaan(): void
    {
        $this->assertSame(50, UkuranHalaman::dari('50'));
        $this->assertSame(20, UkuranHalaman::dari(9999));
        $this->assertSame(20, UkuranHalaman::dari(['50']));
        $this->assertSame(20, UkuranHalaman::dari(null));
    }
}
