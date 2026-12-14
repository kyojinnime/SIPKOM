<?php

namespace App\Http\Requests\Kompen;

use App\Models\JumlahKompen;
use App\Models\Mahasiswa;
use App\Services\CakupanKompen;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Validasi tambah kewajiban kompensasi manual (satu baris jumlah_kompen).
 *
 * Dua cara memilih mahasiswa:
 * - mahasiswa_id  : mahasiswa yang sudah terdaftar (hasil import atau tambahan sebelumnya);
 * - nim + nama + kelas : mahasiswa yang belum terdaftar sama sekali. Akun loginnya dibuat
 *   sekalian dengan password awal, sama seperti hasil import.
 */
class TambahKewajibanRequest extends FormRequest
{
    public const MAKS_JAM = 999;

    public function authorize(): bool
    {
        return (bool) $this->user()?->can('create', JumlahKompen::class);
    }

    /** True bila pengguna memilih membuat mahasiswa baru, bukan memilih yang sudah ada. */
    public function mahasiswaBaru(): bool
    {
        return trim((string) $this->input('mahasiswa_id', '')) === '';
    }

    public function rules(): array
    {
        $user = $this->user();
        $periodeId = (int) $this->input('periode_id');

        $aturan = [
            'periode_id' => ['required', 'integer', Rule::exists('periode', 'id')],
            'jumlah_jam' => ['required', 'integer', 'min:1', 'max:'.self::MAKS_JAM],
            'keterangan' => ['nullable', 'string', 'max:100'],
        ];

        if ($this->mahasiswaBaru()) {
            $aturan['mahasiswa_id'] = ['nullable'];
            $aturan['nim'] = ['required', 'string', 'max:20', 'regex:/^[0-9]+$/',
                Rule::unique('mahasiswa', 'nim'),
                // NIM menjadi username akun; cegah bentrok dengan akun non-mahasiswa
                Rule::unique('users', 'username')];
            $aturan['nama_mahasiswa'] = ['required', 'string', 'max:100'];
            $aturan['kelas_id'] = ['required', 'integer', Rule::exists('kelas', 'id'),
                // Dosen wali hanya boleh menambah mahasiswa ke kelas yang ditugaskan padanya
                function ($atribut, $nilai, $gagal) use ($user, $periodeId) {
                    if (! $periodeId) {
                        return;
                    }
                    if (! CakupanKompen::kelas($user, $periodeId)->whereKey($nilai)->exists()) {
                        $gagal('Kelas ini bukan kelas perwalian Anda pada periode tersebut.');
                    }
                },
            ];

            return $aturan;
        }

        $aturan['mahasiswa_id'] = [
            'required', 'integer',
            Rule::exists('mahasiswa', 'id'),
            // Cakupan: dosen wali hanya mahasiswa kelas yang ditugaskan padanya pada periode itu
            function ($atribut, $nilai, $gagal) use ($user, $periodeId) {
                if (! $periodeId) {
                    return;
                }
                $mahasiswa = Mahasiswa::find($nilai);
                if ($mahasiswa && ! CakupanKompen::bolehAkses($user, $mahasiswa, $periodeId)) {
                    $gagal('Mahasiswa ini bukan mahasiswa perwalian Anda pada periode tersebut.');
                }
            },
        ];

        return $aturan;
    }

    public function messages(): array
    {
        return [
            'mahasiswa_id.required' => 'Mahasiswa wajib dipilih.',
            'mahasiswa_id.exists' => 'Mahasiswa tidak ditemukan.',
            'nim.required' => 'NIM wajib diisi untuk mahasiswa baru.',
            'nim.regex' => 'NIM harus berupa angka.',
            'nim.unique' => 'NIM ini sudah dipakai akun lain. Pilih mahasiswanya dari daftar bila sudah terdaftar.',
            'nama_mahasiswa.required' => 'Nama mahasiswa wajib diisi.',
            'kelas_id.required' => 'Kelas wajib dipilih untuk mahasiswa baru.',
            'kelas_id.exists' => 'Kelas yang dipilih tidak valid.',
            'periode_id.required' => 'Periode wajib dipilih.',
            'periode_id.exists' => 'Periode tidak ditemukan.',
            'jumlah_jam.required' => 'Jam Kompensasi harus diisi.',
            'jumlah_jam.integer' => 'Jam Kompensasi harus bilangan bulat.',
            'jumlah_jam.min' => 'Jam Kompensasi minimal 1 jam.',
            'jumlah_jam.max' => 'Jam Kompensasi maksimal '.self::MAKS_JAM.' jam.',
            'keterangan.max' => 'Keterangan maksimal 100 karakter.',
        ];
    }
}
