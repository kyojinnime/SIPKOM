{{-- Kop surat untuk pratinjau laporan: logo kiri, lima baris teks tengah, garis ganda.
     Variabel: $kop (array config sipkom.kop). --}}
@php
    $logoPath = public_path((string) ($kop['logo'] ?? ''));
@endphp
<div class="kop">
    <div class="kop__logo">
        @if (is_file($logoPath))
            <img src="data:image/png;base64,{{ base64_encode(file_get_contents($logoPath)) }}" alt="Logo">
        @endif
    </div>
    <div class="kop__teks">
        @foreach (array_slice(array_values((array) ($kop['baris'] ?? [])), 0, 5) as $i => $teks)
            <div class="{{ $i === 1 ? 'kop__institusi' : '' }}">{{ $teks }}</div>
        @endforeach
    </div>
    {{-- Penyeimbang lebar logo agar teks kop benar-benar di tengah halaman --}}
    <div class="kop__logo" aria-hidden="true"></div>
</div>
<div class="kop__garis"></div>
