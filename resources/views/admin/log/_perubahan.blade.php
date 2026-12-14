@if (empty($ubah))
    <span class="log-nihil">Tidak ada detail</span>
@else
    <dl class="log-diff">
        @foreach ($ubah as $u)
            @include('admin.log._satu', ['u' => $u])
        @endforeach
    </dl>
@endif
