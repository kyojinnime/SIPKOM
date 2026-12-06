@php
    $awal = array_slice($ubah, 0, 3);
    $sisa = array_slice($ubah, 3);
@endphp

@if (empty($ubah))
    <span class="log-nihil">Tidak ada detail</span>
@else
    <ul class="log-perubahan">
        @foreach ($awal as $u)
            @include('admin.log._satu', ['u' => $u])
        @endforeach
    </ul>

    @if ($sisa !== [])
        <details class="log-lainnya">
            <summary>{{ count($sisa) }} perubahan lain</summary>
            <ul class="log-perubahan">
                @foreach ($sisa as $u)
                    @include('admin.log._satu', ['u' => $u])
                @endforeach
            </ul>
        </details>
    @endif
@endif
