<?php

namespace Tests\Unit;

use Illuminate\Support\Facades\File;
use Tests\TestCase;

/** Versi aset publik: CSS/JS memakai ?v=filemtime agar tidak basi setelah deploy. */
class AsetTest extends TestCase
{
    public function test_aset_menambahkan_versi_filemtime(): void
    {
        $path = 'css/app.css';

        $this->assertSame(
            asset($path).'?v='.filemtime(public_path($path)),
            aset($path)
        );
    }

    public function test_aset_tanpa_versi_bila_file_tidak_ada(): void
    {
        $this->assertSame(asset('css/tidak-ada.css'), aset('css/tidak-ada.css'));
    }

    public function test_view_tidak_memuat_css_js_tanpa_versi(): void
    {
        $pelanggaran = [];

        foreach (File::allFiles(resource_path('views')) as $berkas) {
            if (preg_match("/asset\('(?:css|js)\//", File::get($berkas->getPathname()))) {
                $pelanggaran[] = str_replace(
                    resource_path('views').DIRECTORY_SEPARATOR,
                    '',
                    $berkas->getPathname()
                );
            }
        }

        $this->assertSame([], $pelanggaran);
    }
}
