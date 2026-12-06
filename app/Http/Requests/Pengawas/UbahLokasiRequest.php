<?php

namespace App\Http\Requests\Pengawas;

use App\Http\Requests\Concerns\AturanIsiRuang;
use App\Models\Ruang;
use Illuminate\Foundation\Http\FormRequest;

/** Validasi ubah isi ruang oleh pengawas (jenis pekerjaan, deskripsi, kuota, foto). */
class UbahLokasiRequest extends FormRequest
{
    use AturanIsiRuang;

    /**
     * Ruang diambil dari parameter rute; ruang yang tidak ada langsung 404
     * (bukan 403, supaya tidak menyamarkan id yang salah).
     */
    public function authorize(): bool
    {
        $ruang = $this->ruang();
        abort_if($ruang === null, 404);

        return (bool) $this->user()?->can('update', $ruang);
    }

    protected function prepareForValidation(): void
    {
        $this->rapikanTagRuang();
    }

    public function rules(): array
    {
        return $this->aturanIsiRuang(true);
    }

    public function messages(): array
    {
        return $this->pesanIsiRuang();
    }

    /** Ruang dari parameter rute {ruang}; null bila tidak ada. */
    public function ruang(): ?Ruang
    {
        return Ruang::find($this->route('ruang'));
    }
}
