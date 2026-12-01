<?php

namespace App\Services\Realisasi;

use App\Models\KompenBukti;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

/**
 * Menyimpan dan menghapus foto bukti realisasi.
 *
 * Aturan:
 * - Disimpan di disk privat (storage/app/private), bukan folder publik.
 * - Nama berkas acak dari store(); nama asli hanya dicatat di database.
 * - Isi berkas diperiksa dengan getimagesize(), bukan sekadar ekstensi atau MIME kiriman.
 * - Satu set bukti terikat ke kelompok_id, jadi pencatatan yang dipecah lintas periode tetap satu set foto.
 */
class BuktiService
{
    /** Disk privat untuk bukti. */
    public const DISK = 'local';

    /** Folder dasar di dalam disk. */
    private const FOLDER = 'bukti';

    /**
     * Simpan 2-4 berkas untuk satu kelompok dan catat baris kompen_bukti.
     *
     * @param  UploadedFile[] $berkas
     *
     * @throws ValidationException bila ada berkas yang bukan gambar JPG/PNG
     */
    public function simpan(array $berkas, string $kelompokId, ?int $pengunggahId = null): void
    {
        foreach ($berkas as $file) {
            if (!$file instanceof UploadedFile) {
                continue;
            }

            $this->pastikanGambar($file);

            // store() memakai nama acak; ekstensi mengikuti isi berkas
            $jalur = $file->store(self::FOLDER . '/' . $kelompokId, self::DISK);
            if (!$jalur) {
                throw ValidationException::withMessages([
                    'bukti' => 'Bukti gagal disimpan. Coba lagi.',
                ]);
            }

            KompenBukti::create([
                'kelompok_id'  => $kelompokId,
                'jalur'        => $jalur,
                'nama_asli'    => mb_substr($file->getClientOriginalName(), 0, 150),
                'ukuran'       => (int) $file->getSize(),
                'diunggah_oleh' => $pengunggahId,
            ]);
        }
    }

    /** Hapus satu baris bukti beserta berkas fisiknya. */
    public function hapus(KompenBukti $bukti): void
    {
        Storage::disk(self::DISK)->delete($bukti->jalur);
        $bukti->delete();
    }

    /**
     * Hapus beberapa bukti berdasarkan id, hanya yang memang milik kelompok ini.
     * Dipakai saat ubah realisasi (kolom hapus_bukti[]).
     *
     * @param  int[] $ids
     */
    public function hapusSebagian(string $kelompokId, array $ids): void
    {
        if (empty($ids)) {
            return;
        }

        KompenBukti::where('kelompok_id', $kelompokId)
            ->whereIn('id', array_map('intval', $ids))
            ->get()
            ->each(fn (KompenBukti $b) => $this->hapus($b));
    }

    /** Jumlah bukti satu kelompok. */
    public function jumlah(string $kelompokId): int
    {
        return KompenBukti::where('kelompok_id', $kelompokId)->count();
    }

    /**
     * Periksa isi berkas benar-benar gambar JPG atau PNG.
     * getimagesize membaca header berkas, jadi berkas teks yang diberi nama .jpg tetap ditolak.
     */
    private function pastikanGambar(UploadedFile $file): void
    {
        $jalur = $file->getRealPath();
        $info = $jalur ? @getimagesize($jalur) : false;
        $tipe = $info[2] ?? null;

        if (!in_array($tipe, [IMAGETYPE_JPEG, IMAGETYPE_PNG], true)) {
            throw ValidationException::withMessages([
                'bukti' => 'Semua bukti harus berupa gambar JPG atau PNG yang valid.',
            ]);
        }
    }
}
