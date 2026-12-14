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
<div class="log-diff__baris">
    <dt class="log-diff__kunci">{{ $label }}</dt>
    <dd class="log-diff__nilai">
        @if ($u['adaLama'])
            <span class="sr-only">Sebelum: </span>
            <span class="log-lama">{{ $teks($u['lama']) }}</span>
        @endif

        @if ($u['adaLama'] && $u['adaBaru'])
            <span class="log-panah" aria-hidden="true">&rarr;</span>
        @endif

        @if ($u['adaBaru'])
            <span class="sr-only">Sesudah: </span>
            <span class="log-baru">{{ $teks($u['baru']) }}</span>
        @endif

        @if (! $u['adaLama'] && ! $u['adaBaru'])
            <span class="log-nihil">—</span>
        @endif
    </dd>
</div>
