<?php

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Password;
use Illuminate\View\View;

/**
 * Lupa password.
 * Admin, pengawas, dan dosen wali punya email nyata sehingga menerima tautan reset.
 * Mahasiswa tidak punya email: reset dilakukan dosen wali atau admin, jadi halaman ini
 * hanya menampilkan petunjuk.
 */
class LupaPasswordController extends Controller
{
    /** Domain email akun bawaan seeder yang belum bisa menerima email. */
    private const DOMAIN_EMAIL_CONTOH = '@sipkom.local';

    /**
     * Satu pesan untuk semua kasus agar keberadaan akun dan perannya tidak bocor.
     * Mahasiswa tetap diberi petunjuk karena mereka memang tidak memakai email.
     */
    private const PESAN_UMUM = 'Jika akun terdaftar dan memakai email, tautan atur password baru sudah dikirim. '
        . 'Periksa kotak masuk atau folder spam. Mahasiswa yang tidak memakai email dapat meminta reset kepada '
        . 'dosen wali atau admin.';

    /** Menampilkan form permintaan tautan reset. */
    public function tampil(): View
    {
        return view('auth.lupa-password');
    }

    /** Mencari akun lalu mengirim tautan reset bila akun berhak menerimanya. */
    public function kirim(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'email' => ['required', 'string', 'max:50'],
        ], [
            'email.required' => 'Email atau NIM wajib diisi.',
            'email.max'      => 'Email atau NIM maksimal 50 karakter.',
        ]);

        $kunci = trim($data['email']);

        // Satu kolom menerima email atau NIM/username, sama seperti halaman masuk
        $user = User::where('email', $kunci)->first()
            ?? User::where('username', $kunci)->first();

        // Akun tidak ada, nonaktif, atau tidak punya email nyata: jangan kirim apa pun,
        // tetapi balas dengan pesan yang sama seperti akun yang valid.
        if (!$user || !$user->is_active || !$this->bolehEmail($user)) {
            return back()->withInput()->with('status', self::PESAN_UMUM);
        }

        try {
            Password::broker()->sendResetLink(['email' => $user->email]);
        } catch (\Throwable $e) {
            // Jangan tampilkan galat internal; pengguna tetap melihat pesan umum.
            report($e);
        }

        return back()->withInput()->with('status', self::PESAN_UMUM);
    }

    /** Form atur password baru dari tautan email. */
    public function form(Request $request, string $token): View
    {
        return view('auth.reset-password', [
            'token' => $token,
            'email' => (string) $request->query('email', ''),
        ]);
    }

    /** Menyimpan password baru dari tautan reset. */
    public function simpan(Request $request): RedirectResponse
    {
        $request->validate([
            'token'    => ['required', 'string'],
            'email'    => ['required', 'email', 'max:50'],
            'password' => [
                'required', 'string', 'min:8', 'max:100', 'confirmed',
                function (string $atribut, mixed $nilai, \Closure $gagal) {
                    if ($nilai === config('sipkom.password_awal')) {
                        $gagal('Password baru tidak boleh sama dengan password awal.');
                    }
                },
            ],
        ], [
            'token.required'      => 'Tautan reset tidak valid. Minta tautan baru.',
            'email.required'      => 'Email wajib diisi.',
            'email.email'         => 'Format email tidak valid.',
            'password.required'   => 'Password baru wajib diisi.',
            'password.min'        => 'Password baru minimal 8 karakter.',
            'password.max'        => 'Password baru maksimal 100 karakter.',
            'password.confirmed'  => 'Konfirmasi password tidak cocok.',
        ]);

        $hasil = Password::broker()->reset(
            $request->only('email', 'password', 'password_confirmation', 'token'),
            function (User $user, string $password) {
                // Cast 'hashed' pada model meng-hash otomatis
                $user->forceFill([
                    'password'             => $password,
                    'must_change_password' => false,
                    'remember_token'       => null,
                ])->save();

                // Keluarkan semua perangkat/browser yang masih memakai akun ini
                DB::table(config('session.table', 'sessions'))
                    ->where('user_id', $user->id)
                    ->delete();
            }
        );

        if ($hasil === Password::PASSWORD_RESET) {
            return redirect()->route('login')
                ->with('status', 'Password berhasil diubah. Silakan masuk dengan password baru.');
        }

        return back()
            ->withInput($request->only('email'))
            ->withErrors(['email' => 'Tautan reset tidak valid atau sudah kedaluwarsa. Minta tautan baru.']);
    }

    /** Apakah akun ini memakai email yang benar-benar bisa menerima surat. */
    private function bolehEmail(User $user): bool
    {
        if ($user->role === 'mahasiswa' || !$user->email) {
            return false;
        }

        // Email admin bawaan seeder (admin@sipkom.local) bukan alamat sungguhan
        return !str_ends_with(strtolower($user->email), self::DOMAIN_EMAIL_CONTOH);
    }
}
