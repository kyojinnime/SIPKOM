@php
    // Peran pengawas ini di ruang tersebut: utama atau kedua
    $sebagaiKedua = (int) $item->pengawas_kedua_id === (int) $pengawas?->id
        && (int) $item->pengawas_id !== (int) $pengawas?->id;

    // Badge: Nonaktif mengalahkan status buka/tutup
    $status = !$item->aktif ? 'nonaktif' : ($item->status_tersedia ? 'dibuka' : 'tutup');
    $labelStatus = ['nonaktif' => 'Nonaktif', 'dibuka' => 'Dibuka', 'tutup' => 'Tutup'][$status];
@endphp

<article class="kartu-lokasi" data-ruang="{{ $item->id }}">
    <div class="kartu-lokasi__foto">
        @if ($item->url_foto)
            <img src="{{ $item->url_foto }}" alt="" loading="lazy">
        @else
            <span class="kartu-lokasi__foto-kosong" aria-hidden="true">Ruang</span>
        @endif
        <span class="status-akun status-akun--{{ $status }}">{{ $labelStatus }}</span>
    </div>

    <div class="kartu-lokasi__isi">
        <h2>{{ $item->nama_ruang }}</h2>
        <p class="kartu-lokasi__peran">
            @if ($pengawas === null)
                Pengawas: {{ $item->pengawas?->nama_pengawas ?? '-' }}
                @if ($item->pengawasKedua)
                    / {{ $item->pengawasKedua->nama_pengawas }}
                @endif
            @else
                Sebagai {{ $sebagaiKedua ? 'Pengawas Kedua' : 'Pengawas Utama' }}
            @endif
        </p>

        <dl class="kartu-lokasi__meta">
            <div>
                <dt>Kuota</dt>
                <dd>{{ $item->kuota ?: 'Belum diisi' }}</dd>
            </div>
        </dl>

        @if ($item->jenis_pekerjaan)
            <ul class="tag">
                @foreach ($item->jenis_pekerjaan as $tag)
                    <li>{{ $tag }}</li>
                @endforeach
            </ul>
        @endif

        <p class="kartu-lokasi__deskripsi">{{ $item->deskripsi ?: 'Belum ada deskripsi.' }}</p>

        <div class="kartu-lokasi__aksi">
            @if ($item->aktif)
                <button type="button" class="btn btn--garis btn--kecil" data-ubah
                        data-id="{{ $item->id }}"
                        data-pekerjaan="{{ json_encode($item->jenis_pekerjaan ?? []) }}"
                        data-deskripsi="{{ $item->deskripsi }}"
                        data-kuota="{{ $item->kuota }}"
                        data-url="{{ route('pengawas.lokasi.ubah', $item->id) }}">Ubah</button>

                @if ($item->status_tersedia)
                    <button type="button" class="btn btn--bahaya btn--kecil" data-status
                            data-tersedia="0" data-id="{{ $item->id }}"
                            data-url="{{ route('pengawas.lokasi.status', $item->id) }}">Tutup</button>
                @else
                    <button type="button" class="btn btn--solid btn--kecil" data-buka
                            data-id="{{ $item->id }}" data-kuota="{{ $item->kuota }}"
                            data-nama="{{ $item->nama_ruang }}"
                            data-url="{{ route('pengawas.lokasi.status', $item->id) }}">Buka</button>
                @endif
            @else
                <span class="kartu-lokasi__nonaktif">Ruang nonaktif, hubungi admin.</span>
            @endif
        </div>
    </div>
</article>
