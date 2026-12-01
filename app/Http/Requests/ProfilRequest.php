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
        ];
    }
}
