<?php

namespace App\Http\Requests\Pengawas;

use App\Models\Ruang;
use Illuminate\Foundation\Http\FormRequest;

/** Validasi ubah isi ruang oleh pengawas (jenis pekerjaan, deskripsi, kuota, foto). */
class UbahLokasiRequest extends FormRequest
{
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

    /**
     * Tag dipisah koma di antarmuka, tetapi dikirim sebagai larik.
     * Rapikan di server: buang teks kosong, potong spasi tepi, hapus duplikat.
     */
    protected function prepareForValidation(): void
    {
        $tag = $this->input('jenis_pekerjaan');

        if ($tag === null) {
            return;
        }

        // Dukungan kiriman berupa teks berkoma dari alat uji atau API
        if (is_string($tag)) {
            $tag = explode(',', $tag);
        }

        if (!is_array($tag)) {
            return;
        }

        // Rapikan hanya nilai string: potong spasi tepi, buang kosong, hapus duplikat.
        // Nilai non-string (mis. larik bersarang) dibiarkan agar aturan 'string' memberi 422,
        // bukan peringatan "array to string" yang berujung 500.
        $hasil = [];
        $sudah = [];

        foreach ($tag as $t) {
            // Laravel mengubah teks kosong dari klien menjadi null; itu berarti "tidak ada tag"
            if ($t === null) {
                continue;
            }

            if (!is_string($t)) {
                $hasil[] = $t;
                continue;
            }

            $t = trim($t);
            if ($t === '' || isset($sudah[$t])) {
                continue;
            }

            $sudah[$t] = true;
            $hasil[] = $t;
        }

        $this->merge(['jenis_pekerjaan' => $hasil]);
    }

    public function rules(): array
    {
        return [
            // Tag bebas: maksimal 10 tag, tiap tag maksimal 50 karakter
            'jenis_pekerjaan'   => ['nullable', 'array', 'max:10'],
            'jenis_pekerjaan.*' => ['string', 'max:50', 'distinct'],

            'deskripsi' => ['nullable', 'string', 'max:1000'],

            // Kuota = batas pengajuan aktif; bilangan bulat minimal 1
            'kuota' => ['required', 'integer', 'min:1', 'max:10000'],

            'foto' => ['nullable', 'image', 'mimes:jpeg,png', 'max:3072'],
        ];
    }

    public function messages(): array
    {
        return [
            'jenis_pekerjaan.array'      => 'Jenis pekerjaan harus berupa daftar.',
            'jenis_pekerjaan.max'        => 'Jenis pekerjaan maksimal 10 tag.',
            'jenis_pekerjaan.*.max'      => 'Tiap jenis pekerjaan maksimal 50 karakter.',
            'jenis_pekerjaan.*.distinct' => 'Jenis pekerjaan tidak boleh ganda.',
            'deskripsi.max'              => 'Deskripsi maksimal 1000 karakter.',
            'kuota.required'             => 'Kuota wajib diisi.',
            'kuota.integer'              => 'Kuota harus bilangan bulat.',
            'kuota.min'                  => 'Kuota minimal 1.',
            'kuota.max'                  => 'Kuota maksimal 10000.',
            'foto.image'                 => 'File harus berupa gambar.',
            'foto.mimes'                 => 'Foto harus berformat JPG atau PNG.',
            'foto.max'                   => 'Foto maksimal 3 MB.',
        ];
    }

    /** Ruang dari parameter rute {ruang}; null bila tidak ada. */
    public function ruang(): ?Ruang
    {
        return Ruang::find($this->route('ruang'));
    }
}
