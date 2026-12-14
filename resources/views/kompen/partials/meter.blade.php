{{-- Meter ringkas di kepala halaman kompensasi.
     Variabel: $persen (0-100), $teks (label di bawah meter). --}}
@php
    $meterPersen = max(0, min(100, (int) ($persen ?? 0)));
    $meterTeks = $teks ?? ($meterPersen . '% selesai');
@endphp

<div class="ringkas__progres" role="img" aria-label="{{ $meterTeks }}">
    <span class="ringkas__progres-isi" style="width: {{ $meterPersen }}%"></span>
</div>
<p class="ringkas__progres-teks">{{ $meterTeks }}</p>
