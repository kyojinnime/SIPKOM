<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Validasi pembaruan profil sendiri (nama, email, telepon). NIP hanya diubah admin. */
class ProfilRequest extends FormRequest
{
    public function authorize(): bool
    {
        return (bool) $this->user();
    }

    public function rules(): array
    {
        $user = $this->user();
        $role = $user->role;

        $aturan = [
            'telepon' => ['nullable', 'string', 'max:20'],
        ];

        // Nama tidak bisa diubah mahasiswa (berasal dari SIAKAD)
        if ($role !== 'mahasiswa') {
            $aturan['nama'] = ['required', 'string', 'max:100'];
        }

        // Email wajib untuk semua kecuali mahasiswa (opsional). Dosen wali dan pengawas:
        // email = username, jadi keduanya harus unik. Username admin tetap "admin".
        if ($role === 'mahasiswa') {
            $aturan['email'] = ['nullable', 'email:rfc', 'max:50', Rule::unique('users', 'email')->ignore($user->id)];
        } else {
            $aturan['email'] = [
                'required', 'email:rfc', 'max:50',
                Rule::unique('users', 'email')->ignore($user->id),
                Rule::unique('users', 'username')->ignore($user->id),
            ];
        }

        // Data pribadi hanya untuk dosen wali dan pengawas.
        if (in_array($role, ['dosen_wali', 'pengawas'], true)) {
            $aturan['tempat_lahir']  = ['nullable', 'string', 'max:100'];
            $aturan['tanggal_lahir'] = ['nullable', 'date_format:Y-m-d', 'before_or_equal:today'];
            $aturan['jenis_kelamin'] = ['nullable', Rule::in(['Laki-laki', 'Perempuan'])];
            $aturan['alamat']        = ['nullable', 'string', 'max:255'];
        }

        // Email adalah jalur reset password. Wajib konfirmasi password agar sesi
        // yang tertinggal terbuka tidak bisa dipakai mengambil alih akun.
        if ($this->input('email') !== $user->email) {
            $aturan['password_lama'] = ['required', 'current_password'];
        }

        return $aturan;
    }

    public function messages(): array
    {
        return [
            'nama.required'      => 'Nama wajib diisi.',
            'nama.max'           => 'Nama maksimal 100 karakter.',
            'email.required'     => 'Email wajib diisi.',
            'email.email'        => 'Format email tidak valid.',
            'email.max'          => 'Email maksimal 50 karakter.',
            'email.unique'       => 'Email sudah dipakai akun lain.',
            'telepon.max'        => 'Telepon maksimal 20 karakter.',
            'password_lama.required'         => 'Isi password saat ini untuk mengubah email.',
            'password_lama.current_password' => 'Password saat ini salah.',
            'tempat_lahir.max'           => 'Tempat lahir maksimal 100 karakter.',
            'tanggal_lahir.date_format'  => 'Format tanggal lahir tidak valid.',
            'tanggal_lahir.before_or_equal' => 'Tanggal lahir tidak boleh melewati hari ini.',
            'jenis_kelamin.in'           => 'Jenis kelamin harus Laki-laki atau Perempuan.',
            'alamat.max'                 => 'Alamat maksimal 255 karakter.',
        ];
    }
}
