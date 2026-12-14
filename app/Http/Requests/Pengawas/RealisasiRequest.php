<?php

namespace App\Http\Requests\Pengawas;

use App\Models\Kompen;
use App\Models\Mahasiswa;
use App\Models\PengajuanKompen;
use App\Models\Ruang;
use App\Services\KompenHitung;
use Illuminate\Contracts\Validation\Validator as ValidatorContract;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Validasi catat dan ubah realisasi (aturan 2.6 rencana Sprint 3).
 * Otorisasi ruang dan kelompok diperiksa di sini lewat policy, sehingga
 * pengawas ruang lain mendapat 403 dan ruang yang tidak ada mendapat 404.
 */
class RealisasiRequest extends FormRequest
{
    public function authorize(): bool
    {
        // Ubah: kelompok harus ada dan boleh dikelola akun ini.
        // Mahasiswa dan ruang adalah identitas catatan, bukan isian bebas:
        // request ubah tidak boleh memindahkan realisasi ke orang/ruang lain.
        $kelompok = $this->route('kelompok');
        if ($kelompok) {
            $baris = Kompen::with('ruang', 'mahasiswa')->where('kelompok_id', $kelompok)->first();
            abort_if($baris === null, 404);

            if (! $this->user()?->can('update', $baris)) {
                return false;
            }

            $mahasiswaId = $this->input('mahasiswa_id');
            $ruangId = $this->input('ruang_id');

            return ($mahasiswaId === null || (int) $mahasiswaId === (int) $baris->mahasiswa_id)
                && ($ruangId === null || (int) $ruangId === (int) $baris->ruang_id);
        }

        // Catat: ruang harus ada dan boleh mencatat realisasi di sana.
        // Field kosong/tidak valid dibiarkan agar aturan required/exists yang memberi 422.
        // Jangan pernah meneruskan array (mis. ruang_id[]) ke policy bertipe Ruang.
        $ruangId = $this->input('ruang_id');
        $ruang = is_scalar($ruangId) ? Ruang::find((int) $ruangId) : null;
        if ($ruang === null) {
            return true;
        }

        return (bool) $this->user()?->can('catatRealisasi', $ruang);
    }

    public function rules(): array
    {
        $ubah = $this->route('kelompok') !== null;

        return [
            // Pengajuan diterima yang mendasari realisasi. Wajib saat catat;
            // opsional saat ubah agar data lama tanpa pengajuan tetap bisa dikoreksi.
            'pengajuan_id' => [$ubah ? 'nullable' : 'required', 'integer', 'exists:pengajuan_kompen,id'],

            'mahasiswa_id' => ['required', 'integer', 'exists:mahasiswa,id'],
            'ruang_id'     => ['required', 'integer', 'exists:ruang,id'],
            'tanggal'      => ['required', 'date', 'before_or_equal:today'],

            // Batas atas dihitung dari sisa jam mahasiswa (ditambah jam kelompok lama saat ubah)
            'jam_kredit'   => ['required', 'integer', 'min:1', 'max:' . $this->sisaUntukValidasi()],

            'jam_mulai'    => ['nullable', 'date_format:H:i'],
            'jam_selesai'  => ['nullable', 'date_format:H:i', 'after:jam_mulai'],

            'kegiatan'     => ['nullable', 'string', 'max:255'],

            // Tambah wajib 1-4 foto; ubah boleh menambah sebagian (total dicek di service)
            'bukti'        => [$ubah ? 'nullable' : 'required', 'array', $ubah ? 'max:4' : 'min:1', 'max:4'],
            'bukti.*'      => ['image', 'mimes:jpeg,png', 'max:3072'],

            'hapus_bukti'   => ['nullable', 'array'],
            'hapus_bukti.*' => ['integer', 'min:1'],
        ];
    }

    public function messages(): array
    {
        return [
            'pengajuan_id.required' => 'Pilih pengajuan mahasiswa yang sudah diterima.',
            'pengajuan_id.exists'   => 'Pengajuan yang dipilih tidak valid.',
            'mahasiswa_id.required' => 'Mahasiswa wajib dipilih.',
            'mahasiswa_id.exists'   => 'Mahasiswa yang dipilih tidak valid.',
            'ruang_id.required'     => 'Ruang wajib dipilih.',
            'ruang_id.exists'       => 'Ruang yang dipilih tidak valid.',
            'tanggal.required'      => 'Tanggal wajib diisi.',
            'tanggal.date'          => 'Tanggal tidak valid.',
            'tanggal.before_or_equal' => 'Tanggal tidak boleh di masa depan.',
            'jam_kredit.required'   => 'Realisasi jam kompensasi wajib diisi.',
            'jam_kredit.integer'    => 'Realisasi jam kompensasi harus bilangan bulat.',
            'jam_kredit.min'        => 'Realisasi jam kompensasi minimal 1 jam.',
            'jam_kredit.max'        => 'Realisasi jam kompensasi melebihi sisa jam mahasiswa.',
            'jam_mulai.date_format' => 'Jam mulai harus berformat HH:MM.',
            'jam_selesai.date_format' => 'Jam selesai harus berformat HH:MM.',
            'jam_selesai.after'     => 'Jam selesai harus setelah jam mulai.',
            'kegiatan.max'          => 'Deskripsi kegiatan kompensasi maksimal 255 karakter.',
            'bukti.required'        => 'Bukti foto wajib diunggah (1 sampai 4 foto).',
            'bukti.array'           => 'Bukti harus berupa daftar foto.',
            'bukti.min'             => 'Bukti minimal 1 foto.',
            'bukti.max'             => 'Bukti maksimal 4 foto.',
            'bukti.*.image'         => 'Semua bukti harus berupa gambar.',
            'bukti.*.mimes'         => 'Bukti harus berformat JPG atau PNG.',
            'bukti.*.max'           => 'Tiap foto bukti maksimal 3 MB.',
        ];
    }

    /**
     * Pemeriksaan setelah aturan dasar: pengajuan harus diterima dan cocok
     * dengan mahasiswa serta ruang yang dikirim.
     */
    public function after(): array
    {
        return [
            function (ValidatorContract $validator) {
                if ($validator->errors()->isNotEmpty() || !$this->input('pengajuan_id')) {
                    return;
                }

                $pengajuan = PengajuanKompen::find((int) $this->input('pengajuan_id'));
                if ($pengajuan === null) {
                    return;
                }

                // Catatan lama dari pengajuan yang sudah selesai tetap boleh diubah;
                // jam baru hanya boleh menempel ke pengajuan yang masih diterima.
                $boleh = $pengajuan->status === PengajuanKompen::DITERIMA
                    || ($this->route('kelompok') !== null && $pengajuan->status === PengajuanKompen::SELESAI);

                if (!$boleh) {
                    $validator->errors()->add('pengajuan_id', 'Pengajuan ini belum diterima.');
                }
                if ((int) $pengajuan->mahasiswa_id !== (int) $this->input('mahasiswa_id')) {
                    $validator->errors()->add('pengajuan_id', 'Pengajuan bukan milik mahasiswa yang dipilih.');
                }
                if ((int) $pengajuan->ruang_id !== (int) $this->input('ruang_id')) {
                    $validator->errors()->add('pengajuan_id', 'Pengajuan bukan untuk ruang yang dipilih.');
                }
            },
        ];
    }

    /**
     * Sisa jam yang boleh dicatat. Saat ubah, jam kelompok yang sedang diubah
     * dikembalikan dulu karena barisnya akan dihitung ulang dari nol.
     */
    private function sisaUntukValidasi(): int
    {
        $mahasiswa = Mahasiswa::find((int) $this->input('mahasiswa_id'));
        if ($mahasiswa === null) {
            return 1;   // aturan exists yang akan memberi pesan
        }

        $sisa = (int) KompenHitung::ringkasan($mahasiswa)['sisa'];

        $kelompok = $this->route('kelompok');
        if ($kelompok) {
            $sisa += (int) Kompen::where('kelompok_id', $kelompok)->sum('jumlah_jam_pelaksanaan');
        }

        return max(1, $sisa);
    }
}
