@php
    $label = \App\Models\LogAktivitas::labelKolom($u['kunci']);
    $peta = $namaReferensi[$u['kunci']] ?? null;
    $teks = function ($nilai) use ($u, $peta) {
        if ($peta !== null && is_numeric($nilai) && isset($peta[(int) $nilai])) {
            return $peta[(int) $nilai];
        }

        return \App\Models\LogAktivitas::nilaiTeks($nilai, $u['kunci']);
    };
@endphp
<li class="log-ubah">
    <span class="log-kunci">{{ $label }}</span>
    @if ($u['adaLama'] && $u['adaBaru'])
        <span class="log-lama">{{ $teks($u['lama']) }}</span>
        <span class="log-panah" aria-hidden="true">&rarr;</span>
        <span class="log-baru">{{ $teks($u['baru']) }}</span>
    @elseif ($u['adaBaru'])
        <span class="log-baru">{{ $teks($u['baru']) }}</span>
    @else
        <span class="log-lama">{{ $teks($u['lama']) }}</span>
    @endif
</li>
