{{--
    Satu kartu galeri = satu pencatatan pengawas.
    Variabel: $g (array dengan foto[], ruang, kegiatan, tanggal, jam).
    $prioritas = muat gambar pertama tanpa lazy (kartu pertama di halaman).
    Bila fotonya lebih dari satu, foto bisa digeser ke samping tanpa keluar dari kartu.
--}}
@php
    $foto = $g['foto'] ?? [];
    $jumlah = count($foto);
    $prioritas = $prioritas ?? false;
    $unggulan = $unggulan ?? false;
    $aksi = $aksi ?? false;
    $i = $i ?? 0;
@endphp

<article class="kartu-galeri" @if ($unggulan) data-unggulan @endif style="--i: {{ $i }}">
    <div class="kartu-galeri__foto {{ $jumlah > 1 ? 'kartu-galeri__foto--geser' : '' }}">
        @if ($jumlah === 0)
            <span class="kartu-galeri__kosong" aria-hidden="true">Tidak ada foto</span>
        @else
            {{-- Setiap foto satu panel; digeser dengan jari atau panah --}}
            <div class="kartu-galeri__jalur" data-galeri-jalur tabindex="0"
                 aria-label="Foto dokumentasi {{ $g['ruang'] }}{{ $jumlah > 1 ? ", {$jumlah} foto, geser untuk melihat semuanya" : '' }}">
                @foreach ($foto as $n => $url)
                    <a href="{{ $url }}" target="_blank" rel="noopener noreferrer" class="kartu-galeri__panel"
                       data-galeri-buka
                       aria-label="Perbesar dokumentasi {{ $g['ruang'] }}, foto {{ $n + 1 }} dari {{ $jumlah }}">
                        <img src="{{ $url }}"
                             alt="Dokumentasi kompensasi di {{ $g['ruang'] }}{{ $g['kegiatan'] ? ', ' . $g['kegiatan'] : '' }}, foto {{ $n + 1 }}"
                             width="400" height="300"
                             loading="{{ $prioritas && $n === 0 ? 'eager' : 'lazy' }}"
                             @if ($prioritas && $n === 0) fetchpriority="high" @endif
                             decoding="async">
                    </a>
                @endforeach
            </div>

            @if ($jumlah > 1)
                <button type="button" class="kartu-galeri__panah kartu-galeri__panah--kiri"
                        data-galeri-prev aria-label="Foto sebelumnya">&lsaquo;</button>
                <button type="button" class="kartu-galeri__panah kartu-galeri__panah--kanan"
                        data-galeri-next aria-label="Foto berikutnya">&rsaquo;</button>
                <span class="kartu-galeri__hitung" data-galeri-hitung aria-hidden="true">1/{{ $jumlah }}</span>
            @endif
        @endif
    </div>

    <div class="kartu-galeri__isi">
        @if ($unggulan)
            <p class="kartu-galeri__terbaru"><span aria-hidden="true"></span> Dokumentasi terbaru</p>
        @endif
        <h3>{{ $g['ruang'] }}</h3>
        @if ($g['kegiatan'])
            <p class="kartu-galeri__nama">{{ $g['kegiatan'] }}</p>
        @endif
        <p class="kartu-galeri__meta">
            <span class="kartu-galeri__meta-item">
                <svg viewBox="0 0 24 24" aria-hidden="true">
                    <rect x="3" y="5" width="18" height="16" rx="2"/>
                    <path d="M8 3v4M16 3v4M3 10h18"/>
                </svg>
                {{ $g['tanggal'] }}
            </span>
            <span class="kartu-galeri__meta-item">
                <svg viewBox="0 0 24 24" aria-hidden="true">
                    <circle cx="12" cy="12" r="9"/>
                    <path d="M12 7v5l3 2"/>
                </svg>
                {{ $g['jam'] }} Jam Kompensasi
            </span>
        </p>
        @if ($aksi)
            <div class="kartu-galeri__aksi {{ $unggulan ? '' : 'kartu-galeri__aksi--kecil' }}">
                <span class="kartu-galeri__jumlah-foto">{{ $jumlah }} foto</span>
                <a href="{{ $foto[0] ?? '#' }}" target="_blank" rel="noopener noreferrer"
                   class="kartu-galeri__buka {{ $unggulan ? '' : 'kartu-galeri__buka--kecil' }}"
                   data-galeri-buka-caption>
                    Buka pratinjau
                    <svg viewBox="0 0 24 24" aria-hidden="true">
                        <path d="M8 3H5a2 2 0 0 0-2 2v3"/>
                        <path d="M16 3h3a2 2 0 0 1 2 2v3"/>
                        <path d="M8 21H5a2 2 0 0 1-2-2v-3"/>
                        <path d="M16 21h3a2 2 0 0 0 2-2v-3"/>
                    </svg>
                </a>
            </div>
        @endif
    </div>
</article>
