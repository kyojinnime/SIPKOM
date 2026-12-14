<?php

namespace App\Http\Requests\Admin;

use App\Http\Requests\Concerns\AturanIsiRuang;
use App\Models\Pengawas;
use App\Models\Ruang;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Validasi tambah/ubah ruang oleh admin.
 * Identitas wajib; isi ruang opsional agar pengawas dapat melengkapinya.
 */
class RuangRequest extends FormRequest
{
    use AturanIsiRuang;

    /** Cache ruang yang diubah agar authorize() dan rules() tidak query dua kali. */
    private ?Ruang $ruangLamaCache = null;
    private bool $ruangLamaSudahDicari = false;

    public function authorize(): bool
    {
        if ($this->user()?->role !== 'admin') {
            return false;
        }

        // Id yang tidak ada tetap 404, bukan 422 karena nama kebetulan duplikat.
        if ($this->route('id') !== null && $this->ruangLama() === null) {
            abort(404);
        }

        return true;
    }

    protected function prepareForValidation(): void
    {
        $this->rapikanTagRuang();
    }

    public function rules(): array
    {
        $lama = $this->ruangLama();

        return array_merge([
            'nama_ruang' => ['required', 'string', 'max:100',
                             Rule::unique('ruang', 'nama_ruang')->ignore($lama?->id)],
            // Kotak centang di dialog: buang foto lama tanpa mengunggah berkas baru
            'hapus_foto' => ['sometimes', 'boolean'],
            // bail: berhenti di aturan pertama yang gagal, closure hanya jalan bila id ada
            'pengawas_id' => ['bail', 'required', 'integer', Rule::exists('pengawas', 'id'),
                              $this->cekPengawasAktif($lama?->pengawas_id)],
            // Pengawas kedua boleh kosong, tapi tidak boleh orang yang sama dengan pengawas utama
            'pengawas_kedua_id' => ['bail', 'nullable', 'integer', Rule::exists('pengawas', 'id'),
                                    'different:pengawas_id',
                                    $this->cekPengawasAktif($lama?->pengawas_kedua_id)],
        ], $this->aturanIsiRuang(false));
    }

    public function messages(): array
    {
        return array_merge([
            'nama_ruang.required'          => 'Nama ruang wajib diisi.',
            'nama_ruang.max'               => 'Nama ruang maksimal 100 karakter.',
            'nama_ruang.unique'            => 'Ruang dengan nama ini sudah ada.',
            'hapus_foto.boolean'           => 'Permintaan hapus foto tidak valid.',
            'pengawas_id.required'         => 'Pengawas utama wajib dipilih.',
            'pengawas_id.exists'           => 'Pengawas yang dipilih tidak valid.',
            'pengawas_kedua_id.exists'     => 'Pengawas kedua yang dipilih tidak valid.',
            'pengawas_kedua_id.different'  => 'Pengawas kedua harus orang yang berbeda dari pengawas utama.',
        ], $this->pesanIsiRuang());
    }

    /**
     * Akun nonaktif tidak boleh ditugaskan baru.
     * $idLama = pengawas yang sudah menjabat di kolom ini; tidak dicek ulang bila tidak diganti.
     */
    private function cekPengawasAktif(?int $idLama): \Closure
    {
        return function ($atribut, $nilai, $gagal) use ($idLama) {
            if ((int) $idLama === (int) $nilai) { return; }
            $p = Pengawas::with('user')->find($nilai);
            if ($p && !$p->user?->is_active) {
                $gagal('Akun pengawas ini nonaktif. Pilih pengawas lain.');
            }
        };
    }

    /** Ruang yang sedang diubah; null saat tambah atau id tidak ada. */
    private function ruangLama(): ?Ruang
    {
        if ($this->ruangLamaSudahDicari) {
            return $this->ruangLamaCache;
        }

        $this->ruangLamaSudahDicari = true;
        $id = $this->route('id');
        $this->ruangLamaCache = $id ? Ruang::find((int) $id) : null;

        return $this->ruangLamaCache;
    }
}
