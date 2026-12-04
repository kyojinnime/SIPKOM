<?php

/**
 * URL aset publik dengan versi mtime.
 *
 * Tanpa versi, browser bisa memakai CSS/JS lama setelah deploy. Aset yang
 * tidak ada di public/ dikembalikan tanpa versi agar tidak memicu warning.
 */
function aset(string $path): string
{
    $url = asset($path);
    $berkas = public_path($path);

    return is_file($berkas) ? $url.'?v='.filemtime($berkas) : $url;
}
