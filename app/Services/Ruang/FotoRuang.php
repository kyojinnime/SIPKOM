<?php

namespace App\Services\Ruang;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

/** Satu tempat aturan simpan dan hapus foto ruang. */
final class FotoRuang
{
    public static function simpan(UploadedFile $file): string
    {
        return $file->store('ruang', 'public');
    }

    /**
     * Hapus hanya berkas yang kita unggah sendiri (folder "ruang/").
     * Nilai seperti "images/..." adalah data contoh di folder public, jangan disentuh.
     */
    public static function hapusLama(?string $path): void
    {
        if ($path && str_starts_with($path, 'ruang/')) {
            Storage::disk('public')->delete($path);
        }
    }
}
