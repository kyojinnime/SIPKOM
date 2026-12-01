<?php

namespace App\Http\Requests\Pengawas;

use App\Models\Ruang;
use Illuminate\Foundation\Http\FormRequest;

/** Validasi buka atau tutup ruang oleh pengawas. */
class StatusRuangRequest extends FormRequest
{
    /** Ruang yang tidak ada langsung 404, bukan 403. */
    public function authorize(): bool
    {
        $ruang = $this->ruang();
        abort_if($ruang === null, 404);

        return (bool) $this->user()?->can('ubahStatus', $ruang);
    }

    public function rules(): array
    {
        return [
            'tersedia' => ['required', 'boolean'],

            // Kuota sesi diisi saat membuka. Opsional agar pemanggil lama tetap jalan;
            // bila kosong, controller memakai kuota ruang yang tersimpan.
            'kuota' => ['nullable', 'integer', 'min:1', 'max:10000'],
        ];
    }

    public function messages(): array
    {
        return [
            'tersedia.required' => 'Status ruang wajib diisi.',
            'tersedia.boolean'  => 'Status ruang tidak valid.',
            'kuota.integer'     => 'Kuota harus bilangan bulat.',
            'kuota.min'         => 'Kuota minimal 1.',
            'kuota.max'         => 'Kuota maksimal 10000.',
        ];
    }

    public function ruang(): ?Ruang
    {
        return Ruang::find($this->route('ruang'));
    }
}
