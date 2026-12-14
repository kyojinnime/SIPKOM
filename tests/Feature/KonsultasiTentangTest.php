<?php

namespace Tests\Feature;

use App\Models\Notifikasi;
use App\Models\PesanKonsultasi;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\SiapkanData;
use Tests\TestCase;

/** Regresi halaman Tentang SIPKOM: header keamanan dan input form yang tidak valid. */
class KonsultasiTentangTest extends TestCase
{
    use RefreshDatabase, SiapkanData;

    public function test_halaman_tentang_memakai_header_keamanan(): void
    {
        $this->get(route('tentang'))
            ->assertOk()
            ->assertHeader('X-Frame-Options', 'SAMEORIGIN')
            ->assertHeader('X-Content-Type-Options', 'nosniff')
            ->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin');
    }

    public function test_kredit_pembuat_tampil_di_blok_kontak(): void
    {
        $this->get(route('tentang'))
            ->assertOk()
            ->assertSee('Adelia Fitriyani')
            ->assertSee('Rekayasa Perangkat Lunak');
    }

    public function test_kirim_pesan_dengan_input_array_tidak_menyebabkan_500(): void
    {
        $this->post(route('konsultasi.kirim'), [
            'email' => ['bukan@email.test'],
            'pertanyaan' => ['Pertanyaan array'],
        ])->assertRedirect();

        // old() berbentuk array tidak boleh membuat halaman Tentang gagal dirender.
        $this->get(route('tentang'))->assertOk();
    }

    public function test_pesan_baru_membuat_notifikasi_berjangkar_ke_pesan(): void
    {
        $admin = $this->buatAkun('admin', 'admin_uji');

        $this->post(route('konsultasi.kirim'), [
            'email' => 'tanya@uji.test',
            'pertanyaan' => 'Apa itu SIPKOM?',
        ])->assertRedirect(route('tentang').'#pesan');

        $pesan = PesanKonsultasi::firstOrFail();
        $notif = Notifikasi::where('user_id', $admin->id)->firstOrFail();

        $this->assertSame('pesan_konsultasi', $notif->jenis);
        $this->assertSame(route('admin.pesan.index', [], false).'#pesan-'.$pesan->id, $notif->tautan);
    }
}
