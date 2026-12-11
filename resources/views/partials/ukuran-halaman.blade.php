{{-- Pemilih jumlah baris per halaman, dipakai semua daftar kompensasi.
     Selalu tampil agar mudah ditemukan. Tautan biasa: tetap bekerja tanpa
     JavaScript, filter aktif ikut terbawa, halaman kembali ke 1, dan #daftar
     menjaga layar tetap di daftar setelah halaman dimuat ulang. --}}
<div class="ukuran">
    <span class="ukuran__label">Baris per halaman</span>
    <span class="ukuran__pilihan">
        @foreach ($ukuranHalaman as $n)
            @if ($perHalaman === $n)
                <span class="ukuran__pilih ukuran__pilih--aktif" aria-current="true">{{ $n }}</span>
            @else
                <a class="ukuran__pilih"
                   href="{{ request()->fullUrlWithQuery(['per_page' => $n, 'page' => null]) }}#daftar"
                   aria-label="Tampilkan {{ $n }} baris per halaman">{{ $n }}</a>
            @endif
        @endforeach
    </span>
</div>
