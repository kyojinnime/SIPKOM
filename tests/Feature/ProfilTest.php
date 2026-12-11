<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Tests\Support\SiapkanData;
use Tests\TestCase;

/** Halaman Profil Saya (Langkah 16). */
class ProfilTest extends TestCase
{
    use RefreshDatabase, SiapkanData;

    public function test_dosen_wali_memperbarui_profil_tanpa_mengubah_nip(): void
    {
        $dosen = $this->buatDosen('Eva Yumami', 'eva');
        $dosen->update(['nip' => '11112222']);
        $this->actingAs($dosen->user);

        $this->putJson(route('profil.perbarui'), [
            'nama'          => 'Eva Baru',
            'email'         => 'eva.baru@uji.test',
            'password_lama' => 'rahasia123',
            'telepon'       => '081234567890',
            'tempat_lahir'  => 'Bengkalis',
            'tanggal_lahir' => '1990-01-02',
            'jenis_kelamin' => 'Perempuan',
            'alamat'        => 'Jl. Contoh No. 1',
            'nip'           => '12345678',   // dikirim, tetapi harus diabaikan
        ])->assertOk();

        $this->assertSame('Eva Baru', $dosen->user->fresh()->name);
        $this->assertSame('eva.baru@uji.test', $dosen->user->fresh()->email);
        $this->assertSame('eva.baru@uji.test', $dosen->user->fresh()->username); // username ikut email
        $this->assertSame('Eva Baru', $dosen->fresh()->nama_dosen);
        $this->assertSame('11112222', $dosen->fresh()->nip);   // NIP hanya diubah admin

        $user = $dosen->user->fresh();
        $this->assertSame('Bengkalis', $user->tempat_lahir);
        $this->assertSame('1990-01-02', $user->tanggal_lahir->format('Y-m-d'));
        $this->assertSame('Perempuan', $user->jenis_kelamin);
        $this->assertSame('Jl. Contoh No. 1', $user->alamat);
    }

    public function test_field_pribadi_boleh_kosong(): void
    {
        $dosen = $this->buatDosen('Eva Yumami', 'eva');
        $this->actingAs($dosen->user);

        $this->putJson(route('profil.perbarui'), [
            'nama'          => 'Eva Yumami',
            'email'         => 'eva@uji.test',
            'tempat_lahir'  => '',
            'tanggal_lahir' => '',
            'jenis_kelamin' => '',
            'alamat'        => '',
        ])->assertOk();

        $user = $dosen->user->fresh();
        $this->assertNull($user->tempat_lahir);
        $this->assertNull($user->tanggal_lahir);
        $this->assertNull($user->jenis_kelamin);
        $this->assertNull($user->alamat);
    }

    public function test_tanggal_lahir_masa_depan_ditolak(): void
    {
        $dosen = $this->buatDosen('Eva Yumami', 'eva');
        $this->actingAs($dosen->user);

        $this->putJson(route('profil.perbarui'), [
            'nama'          => 'Eva Yumami',
            'email'         => 'eva@uji.test',
            'tanggal_lahir' => now()->addDay()->toDateString(),
        ])->assertStatus(422)->assertJsonValidationErrors('tanggal_lahir');
    }

    public function test_jenis_kelamin_tidak_valid_ditolak(): void
    {
        $dosen = $this->buatDosen('Eva Yumami', 'eva');
        $this->actingAs($dosen->user);

        $this->putJson(route('profil.perbarui'), [
            'nama'          => 'Eva Yumami',
            'email'         => 'eva@uji.test',
            'jenis_kelamin' => 'Lainnya',
        ])->assertStatus(422)->assertJsonValidationErrors('jenis_kelamin');
    }

    public function test_ganti_password_lewat_halaman_berhasil(): void
    {
        $dosen = $this->buatDosen('Eva Yumami', 'eva');
        $dosen->user->forceFill(['must_change_password' => true])->save();

        $this->actingAs($dosen->user)
            ->put(route('akun.password'), [
                'password_lama'              => 'rahasia123',
                'password_baru'              => 'passwordBaru9',
                'password_baru_confirmation' => 'passwordBaru9',
            ])
            ->assertRedirect()
            ->assertSessionHas('pesan', 'Password berhasil diganti.');

        $user = $dosen->user->fresh();
        $this->assertTrue(Hash::check('passwordBaru9', $user->password));
        $this->assertFalse($user->must_change_password);
    }

    public function test_halaman_pengawas_menampilkan_lab_aktif_tanpa_duplikat(): void
    {
        $pengawas = $this->buatPengawas('Pak Budi', 'budi');
        $kedua = $this->buatPengawas('Pak Kedua', 'kedua');

        $this->buatRuang($pengawas, $kedua, ['nama_ruang' => 'Lab Jaringan']);
        $this->buatRuang($pengawas, null, ['nama_ruang' => 'Lab Jaringan']); // duplikat
        $this->buatRuang($pengawas, null, ['nama_ruang' => 'lab jaringan']); // duplikat beda huruf
        $this->buatRuang($pengawas, null, ['nama_ruang' => 'Lab Lama', 'aktif' => false]);
        $this->buatRuang($kedua, $pengawas, ['nama_ruang' => 'Lab Kedua']); // pengawas kedua

        $response = $this->actingAs($pengawas->user)->get(route('profil'));

        $response->assertOk()
            ->assertSee('Profil Pengawas Lapangan &amp; Ruang', false)
            ->assertSee('Lab Jaringan')
            ->assertSee('Lab Kedua')
            ->assertDontSee('Lab Lama')
            ->assertDontSee('lab jaringan');

        $this->assertSame(1, substr_count($response->getContent(), 'Lab Jaringan'));
    }

    public function test_halaman_dosen_tidak_menampilkan_lab(): void
    {
        $dosen = $this->buatDosen('Eva Yumami', 'eva');
        $pengawas = $this->buatPengawas('Pak Budi', 'budi');
        $this->buatRuang($pengawas, null, ['nama_ruang' => 'Lab Jaringan']);

        $this->actingAs($dosen->user)
            ->get(route('profil'))
            ->assertOk()
            ->assertSee('Profil Dosen Wali')
            ->assertDontSee('Lab Jaringan');
    }

    public function test_halaman_keamanan_tanpa_field_username(): void
    {
        $dosen = $this->buatDosen('Eva Yumami', 'eva');

        $this->actingAs($dosen->user)
            ->get(route('profil.keamanan'))
            ->assertOk()
            ->assertSee('name="password_lama"', false)
            ->assertSee('name="password_baru"', false)
            ->assertSee('name="password_baru_confirmation"', false)
            ->assertDontSee('name="username"', false);
    }

    public function test_password_salah_tidak_menyimpan_password_di_sesi(): void
    {
        $dosen = $this->buatDosen('Eva Yumami', 'eva');

        $this->actingAs($dosen->user)
            ->from(route('profil.keamanan'))
            ->put(route('akun.password'), [
                'password_lama'              => 'salahSekali',
                'password_baru'              => 'passwordBaru9',
                'password_baru_confirmation' => 'passwordBaru9',
            ])
            ->assertRedirect(route('profil.keamanan'))
            ->assertSessionHasErrors('password_lama');

        $old = session()->getOldInput();
        $this->assertArrayNotHasKey('password_lama', $old);
        $this->assertArrayNotHasKey('password_baru', $old);
        $this->assertArrayNotHasKey('password_baru_confirmation', $old);

        $this->get(route('profil.keamanan'))
            ->assertOk()
            ->assertSee('field--galat', false)
            ->assertSee('aria-invalid="true"', false);
    }

    public function test_input_foto_bisa_difokus(): void
    {
        $dosen = $this->buatDosen('Eva Yumami', 'eva');

        $this->actingAs($dosen->user)
            ->get(route('profil'))
            ->assertOk()
            ->assertSee('class="profil-identitas__input"', false)
            ->assertDontSee('data-url="' . route('profil.foto') . '" hidden', false);
    }

    public function test_email_bentrok_ditolak(): void
    {
        $dosenA = $this->buatDosen('Dosen A', 'a');
        $this->buatDosen('Dosen B', 'b');
        $this->actingAs($dosenA->user);

        $this->putJson(route('profil.perbarui'), [
            'nama'  => 'Dosen A',
            'email' => 'b@uji.test', // sudah dipakai Dosen B
            'password_lama' => 'rahasia123',
        ])->assertStatus(422)->assertJsonValidationErrors('email');
    }

    public function test_ubah_email_wajib_password_saat_ini(): void
    {
        $dosen = $this->buatDosen('Eva Yumami', 'eva');
        $this->actingAs($dosen->user);

        $this->putJson(route('profil.perbarui'), [
            'nama'  => 'Eva Yumami',
            'email' => 'eva.baru@uji.test',
        ])->assertStatus(422)->assertJsonValidationErrors('password_lama');

        $this->putJson(route('profil.perbarui'), [
            'nama'          => 'Eva Yumami',
            'email'         => 'eva.baru@uji.test',
            'password_lama' => 'salahSekali',
        ])->assertStatus(422)->assertJsonValidationErrors('password_lama');

        $this->assertSame('eva@uji.test', $dosen->user->fresh()->email);

        $this->putJson(route('profil.perbarui'), [
            'nama'          => 'Eva Yumami',
            'email'         => 'eva.baru@uji.test',
            'password_lama' => 'rahasia123',
        ])->assertOk();

        $this->assertSame('eva.baru@uji.test', $dosen->user->fresh()->email);
    }

    public function test_mahasiswa_tidak_bisa_mengubah_nama(): void
    {
        $periode = $this->buatPeriode();
        $kelas = $this->buatKelas($periode, null);
        $mhs = $this->buatMahasiswa($kelas, '6304240001', 'Nama Asli', null, 0, true);
        $this->actingAs($mhs->user);

        $this->putJson(route('profil.perbarui'), [
            'nama'  => 'Nama Palsu',
            'email' => 'mhs@uji.test',
            'password_lama' => 'rahasia123',
        ])->assertOk();

        $this->assertSame('Nama Asli', $mhs->user->fresh()->name);
        $this->assertSame('6304240001', $mhs->user->fresh()->username); // username tetap NIM
    }

    public function test_foto_salah_tipe_ditolak(): void
    {
        Storage::fake('public');
        $admin = $this->buatAkun('admin', 'admin_uji');
        $this->actingAs($admin);

        $berkas = UploadedFile::fake()->create('foto.txt', 100, 'text/plain');

        $this->postJson(route('profil.foto'), ['foto' => $berkas])
            ->assertStatus(422)->assertJsonValidationErrors('foto');
    }

    public function test_foto_profil_diunggah_dan_dihapus(): void
    {
        Storage::fake('public');
        $dosen = $this->buatDosen('Eva Yumami', 'eva');
        $this->actingAs($dosen->user);

        $this->postJson(route('profil.foto'), [
            'foto' => UploadedFile::fake()->image('foto.jpg', 160, 160),
        ])->assertOk();

        $foto = $dosen->user->fresh()->foto;
        $this->assertNotNull($foto);
        Storage::disk('public')->assertExists($foto);

        $this->deleteJson(route('profil.foto.hapus'))->assertOk();

        $this->assertNull($dosen->user->fresh()->foto);
        Storage::disk('public')->assertMissing($foto);
    }

    public function test_foto_baru_menghapus_foto_lama(): void
    {
        Storage::fake('public');
        $dosen = $this->buatDosen('Eva Yumami', 'eva');
        $this->actingAs($dosen->user);

        $this->postJson(route('profil.foto'), [
            'foto' => UploadedFile::fake()->image('lama.jpg', 160, 160),
        ])->assertOk();
        $lama = $dosen->user->fresh()->foto;

        $this->postJson(route('profil.foto'), [
            'foto' => UploadedFile::fake()->image('baru.jpg', 160, 160),
        ])->assertOk();
        $baru = $dosen->user->fresh()->foto;

        $this->assertNotSame($lama, $baru);
        Storage::disk('public')->assertMissing($lama);
        Storage::disk('public')->assertExists($baru);
    }

    public function test_halaman_profil_tidak_memuat_css_admin_dan_punya_penanda_avatar(): void
    {
        $dosen = $this->buatDosen('Eva Yumami', 'eva');

        $this->actingAs($dosen->user)->get(route('profil'))
            ->assertOk()
            ->assertSee('data-profil-nama', false)
            ->assertSee('data-akun-avatar', false)
            ->assertSee('id="field-sandi-email"', false)
            ->assertDontSee('css/kelola-akun.css', false);
    }

    public function test_halaman_profil_terbuka_untuk_semua_peran(): void
    {
        $periode = $this->buatPeriode();

        foreach (['admin', 'dosen_wali', 'pengawas'] as $role) {
            $user = $this->buatAkun($role, 'akun_' . $role);
            $this->actingAs($user)->get(route('profil'))->assertOk();
        }

        $kelas = $this->buatKelas($periode, null);
        $mhs = $this->buatMahasiswa($kelas, '6304240001', 'Nama Asli', null, 0, true);
        $this->actingAs($mhs->user)->get(route('profil'))->assertOk();
    }
}
