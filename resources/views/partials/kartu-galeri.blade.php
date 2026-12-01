{{--
    Satu kartu galeri = satu pencatatan pengawas.
    Variabel: $g (array dengan foto[], ruang, kegiatan, tanggal, jam).
    Bila fotonya lebih dari satu, foto bisa digeser ke samping tanpa keluar dari kartu.
--}}
@php
    $foto = $g['foto'] ?? [];
    $jumlah = count($foto);
@endphp

<article class="kartu-galeri">
    <div class="kartu-galeri__foto {{ $jumlah > 1 ? 'kartu-galeri__foto--geser' : '' }}">
        @if ($jumlah === 0)
            <span class="kartu-galeri__kosong" aria-hidden="true">Tidak ada foto</span>
        @else
            {{-- Setiap foto satu panel; digeser dengan jari atau panah --}}
            <div class="kartu-galeri__jalur" data-galeri-jalur tabindex="0"
                 aria-label="Foto dokumentasi {{ $g['ruang'] }}{{ $jumlah > 1 ? ", {$jumlah} foto, geser untuk melihat semuanya" : '' }}">
                @foreach ($foto as $i => $url)
                    <a href="{{ $url }}" target="_blank" rel="noopener" class="kartu-galeri__panel">
                        <img src="{{ $url }}" alt="Dokumentasi kompensasi di {{ $g['ruang'] }}, foto {{ $i + 1 }}"
                             width="400" height="300" loading="lazy">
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
        <h3>{{ $g['ruang'] }}</h3>
        @if ($g['kegiatan'])
            <p class="kartu-galeri__nama">{{ $g['kegiatan'] }}</p>
        @endif
        <p class="kartu-galeri__info">{{ $g['tanggal'] }}</p>
        <p class="kartu-galeri__info">{{ $g['jam'] }} Jam Kompensasi</p>
    </div>
</article>
