<?php

namespace App\Http\Requests\Pengawas;

use App\Models\PengajuanKompen;
use App\Services\KompenHitung;
use Illuminate\Contracts\Validation\Validator as ValidatorContract;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Tutup pengajuan yang sudah diterima, dengan atau tanpa realisasi jam terakhir.
 * Identitas mahasiswa/ruang selalu diambil dari pengajuan, bukan dari input,
 * agar request tidak bisa menutup ruang milik orang lain.
 */
class SelesaikanPengajuanRequest extends FormRequest
{
    public function authorize(): bool
    {
        $pengajuan = $this->route('pengajuan');

        return $pengajuan instanceof PengajuanKompen
            && (bool) $this->user()?->can('proses', $pengajuan);
    }

    public function rules(): array
    {
        $aturan = [
            'catat_jam' => ['required', 'boolean'],
        ];

        if (!$this->boolean('catat_jam')) {
            return $aturan;
        }

        $pengajuan = $this->route('pengajuan');
        $sisa = $pengajuan instanceof PengajuanKompen
            ? (int) KompenHitung::ringkasan($pengajuan->mahasiswa_id)['sisa']
            : 0;

        return $aturan + [
            'tanggal' => ['required', 'date', 'before_or_equal:today'],

            // Batas atas sisa jam; service tetap memeriksa ulang di transaksi.
            'jam_kredit' => ['required', 'integer', 'min:1', 'max:' . max(1, $sisa)],

            'jam_mulai'    => ['nullable', 'date_format:H:i'],
            'jam_selesai'  => ['nullable', 'date_format:H:i', 'after:jam_mulai'],
            'kegiatan'     => ['nullable', 'string', 'max:255'],

            // Aturan baru: cukup 1 foto sebagai bukti minimal.
            'bukti'        => ['required', 'array', 'min:1', 'max:4'],
            'bukti.*'      => ['image', 'mimes:jpeg,png', 'max:3072'],
        ];
    }

    public function messages(): array
    {
        return [
            'catat_jam.required'   => 'Pilihan catat jam tidak valid.',
            'catat_jam.boolean'    => 'Pilihan catat jam tidak valid.',
            'tanggal.required'     => 'Tanggal wajib diisi.',
            'tanggal.date'         => 'Tanggal tidak valid.',
            'tanggal.before_or_equal' => 'Tanggal tidak boleh di masa depan.',
            'jam_kredit.required'  => 'Realisasi jam kompensasi wajib diisi.',
            'jam_kredit.integer'   => 'Realisasi jam kompensasi harus bilangan bulat.',
            'jam_kredit.min'       => 'Realisasi jam kompensasi minimal 1 jam.',
            'jam_kredit.max'       => 'Realisasi jam kompensasi melebihi sisa jam mahasiswa.',
            'jam_mulai.date_format' => 'Jam mulai harus berformat HH:MM.',
            'jam_selesai.date_format' => 'Jam selesai harus berformat HH:MM.',
            'jam_selesai.after'    => 'Jam selesai harus setelah jam mulai.',
            'kegiatan.max'         => 'Deskripsi kegiatan kompensasi maksimal 255 karakter.',
            'bukti.required'       => 'Bukti foto wajib diunggah (1 sampai 4 foto).',
            'bukti.array'          => 'Bukti harus berupa daftar foto.',
            'bukti.min'            => 'Bukti minimal 1 foto.',
            'bukti.max'            => 'Bukti maksimal 4 foto.',
            'bukti.*.image'        => 'Semua bukti harus berupa gambar.',
            'bukti.*.mimes'        => 'Bukti harus berformat JPG atau PNG.',
            'bukti.*.max'          => 'Tiap foto bukti maksimal 3 MB.',
        ];
    }

    /** Pengajuan harus masih diterima saat tombol ditekan. */
    public function after(): array
    {
        return [
            function (ValidatorContract $validator) {
                if ($validator->errors()->isNotEmpty()) {
                    return;
                }

                $pengajuan = $this->route('pengajuan');
                if ($pengajuan instanceof PengajuanKompen
                    && $pengajuan->status !== PengajuanKompen::DITERIMA) {
                    $validator->errors()->add('pengajuan', 'Pengajuan ini sudah diproses.');

                    return;
                }

                // Ruang nonaktif tidak menerima jam baru. Pengajuan tetap boleh
                // ditutup tanpa jam agar tidak menggantung.
                if ($this->boolean('catat_jam')
                    && $pengajuan instanceof PengajuanKompen
                    && $pengajuan->ruang
                    && ! $pengajuan->ruang->aktif) {
                    $validator->errors()->add(
                        'catat_jam',
                        'Ruang sudah nonaktif. Tutup pengajuan tanpa menambah jam baru.'
                    );
                }
            },
        ];
    }
}
