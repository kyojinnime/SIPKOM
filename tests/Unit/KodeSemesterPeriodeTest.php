<?php

namespace Tests\Unit;

use App\Models\Periode;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Once;
use Tests\Support\SiapkanData;
use Tests\TestCase;

/** Kode semester SIAKAD di footer PDF dipetakan ke periode Data Master. */
class KodeSemesterPeriodeTest extends TestCase
{
    use RefreshDatabase, SiapkanData;

    public function test_kode_siakad_dipetakan_ke_periode(): void
    {
        $genap = $this->buatPeriode('2025/2026', 'genap', true);
        $ganjil = $this->buatPeriode('2026/2027', 'ganjil', false);

        $this->assertSame($genap->id, Periode::dariKodeSiakad('20252')?->id);
        $this->assertSame($ganjil->id, Periode::dariKodeSiakad('20261')?->id);
    }

    public function test_kode_tidak_dikenal_atau_periode_tidak_ada(): void
    {
        $this->buatPeriode('2025/2026', 'genap', true);

        $this->assertNull(Periode::dariKodeSiakad(null));
        $this->assertNull(Periode::dariKodeSiakad(''));
        $this->assertNull(Periode::dariKodeSiakad('20253'));   // indeks semester tidak ada
        $this->assertNull(Periode::dariKodeSiakad('20262'));   // periode 2026/2027 genap belum dibuat
    }

    public function test_periode_aktif_dibaca_sekali_per_request(): void
    {
        $this->buatPeriode('2025/2026', 'genap', true);
        Once::flush();   // mulai dari cache kosong, terlepas dari query sebelumnya

        $jumlah = 0;
        DB::listen(function () use (&$jumlah) {
            $jumlah++;
        });

        Periode::yangAktif();
        Periode::yangAktif();
        Periode::yangAktif();

        $this->assertSame(1, $jumlah);
    }
}
