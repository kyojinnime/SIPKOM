{{-- Navigasi halaman bersama. Dipakai semua daftar (admin, pengawas, mahasiswa, notifikasi).
     Gaya di app.css: .halaman, .halaman__tombol, .halaman__angka. --}}
@if ($paginator->hasPages())
    <nav class="halaman" aria-label="Navigasi halaman">
        @if ($paginator->onFirstPage())
            <span class="halaman__tombol halaman__tombol--mati" aria-disabled="true">&lsaquo; Sebelumnya</span>
        @else
            <a class="halaman__tombol" href="{{ $paginator->previousPageUrl() }}" rel="prev">&lsaquo; Sebelumnya</a>
        @endif

        <span class="halaman__angka">
            @foreach ($elements as $element)
                @if (is_string($element))
                    <span class="halaman__titik">{{ $element }}</span>
                @endif

                @if (is_array($element))
                    @foreach ($element as $page => $url)
                        @if ($page == $paginator->currentPage())
                            <span class="halaman__nomor halaman__nomor--aktif" aria-current="page">{{ $page }}</span>
                        @else
                            <a class="halaman__nomor" href="{{ $url }}">{{ $page }}</a>
                        @endif
                    @endforeach
                @endif
            @endforeach
        </span>

        @if ($paginator->hasMorePages())
            <a class="halaman__tombol" href="{{ $paginator->nextPageUrl() }}" rel="next">Berikutnya &rsaquo;</a>
        @else
            <span class="halaman__tombol halaman__tombol--mati" aria-disabled="true">Berikutnya &rsaquo;</span>
        @endif
    </nav>
@endif
