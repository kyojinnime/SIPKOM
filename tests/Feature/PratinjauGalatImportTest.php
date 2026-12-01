<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Tests\Support\SiapkanData;
use Tests\TestCase;

/**
 * Pratinjau daftar baris galat import: isi tabel harus sama dengan berkas CSV,
 * dan unduhan tetap tersedia dari halaman pratinjau.
 */
class PratinjauGalatImportTest extends TestCase
{
    use RefreshDatabase, SiapkanData;

    private const TOKEN = 'abcdefghijabcdefghijabcdefghijabcdefghij';

    private function isiRingkasan(int $userId): void
    {
        Cache::put("impor_ringkasan:{$userId}:".self::TOKEN, [
            'galat' => [
                ['kelas' => '4C', 'nim' => '6304240001', 'nama' => 'Budi', 'jam' => 16, 'alasan' => 'NIM tidak ditemukan'],
                ['kelas' => '3A', 'nim' => '6304230002', 'nama' => 'Siti', 'jam' => 8, 'alasan' => 'Kelas tidak cocok'],
            ],
            'periode_label' => 'Genap 2025/2026',
        ], now()->addHour());
    }

    public function test_pratinjau_galat_menampilkan_baris_dan_tautan_csv(): void
    {
        $admin = $this->buatAkun('admin', 'admin_uji');
        $this->isiRingkasan($admin->id);

        $this->actingAs($admin)
            ->get(route('kompen.import.galat.pratinjau', self::TOKEN))
            ->assertOk()
            ->assertSee('Pratinjau Daftar Galat')
            ->assertSee('Budi')
            ->assertSee('NIM tidak ditemukan')
            ->assertSee('2 baris tidak disimpan')
            ->assertSee(route('kompen.import.galat', self::TOKEN), false);
    }

    public function test_pratinjau_galat_404_bila_cache_habis(): void
    {
        $admin = $this->buatAkun('admin', 'admin_uji');

        $this->actingAs($admin)
            ->get(route('kompen.import.galat.pratinjau', self::TOKEN))
            ->assertNotFound();
    }

    public function test_pratinjau_galat_ditolak_untuk_peran_lain(): void
    {
        $pengawas = $this->buatPengawas('Pengawas', 'p1');
        $this->isiRingkasan($pengawas->user_id);

        $this->actingAs($pengawas->user)
            ->get(route('kompen.import.galat.pratinjau', self::TOKEN))
            ->assertForbidden();
    }
}
