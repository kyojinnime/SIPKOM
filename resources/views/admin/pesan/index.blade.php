@extends('layouts.app')

@section('judul', 'Pesan Masuk')

@push('css')
    <link rel="stylesheet" href="{{ aset('css/kelola-akun.css') }}">
    <link rel="stylesheet" href="{{ aset('css/pesan-admin.css') }}">
@endpush

@section('konten')
<section class="kelola-kepala pesan-hero">
    <div class="kontainer">
        <h1>Pesan Masuk</h1>
        <p>Pesan dari formulir "Pesan ke admin" di halaman Tentang SIPKOM. Balas lewat email yang dicantumkan pengirim.</p>
    </div>
</section>

<section class="kontainer kelola">
    <div class="panel pesan-panel">
        <div class="panel__bar pesan-alat">
            <nav class="tab" aria-label="Filter pesan">
                <a href="{{ route('admin.pesan.index', $q !== '' ? ['q' => $q] : []) }}"
                   class="tab__btn {{ $filter === 'semua' ? 'tab__btn--aktif' : '' }}"
                   @if ($filter === 'semua') aria-current="page" @endif>
                    Semua <span class="tab__jumlah tab__jumlah--netral">{{ $jumlahSemua }}</span>
                </a>
                <a href="{{ route('admin.pesan.index', $q !== '' ? ['filter' => 'belum', 'q' => $q] : ['filter' => 'belum']) }}"
                   class="tab__btn {{ $filter === 'belum' ? 'tab__btn--aktif' : '' }}"
                   @if ($filter === 'belum') aria-current="page" @endif>
                    Belum dibaca <span class="tab__jumlah" data-pesan-baru>{{ $jumlahBaru }}</span>
                </a>
            </nav>

            <div class="panel__alat">
                <form class="cari pesan-cari" method="GET" action="{{ route('admin.pesan.index') }}" role="search">
                    @if ($filter === 'belum')
                        <input type="hidden" name="filter" value="belum">
                    @endif
                    <label class="sr-only" for="cari-pesan">Cari pesan</label>
                    <svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="11" cy="11" r="7"/><path d="m16 16 4 4"/></svg>
                    <input id="cari-pesan" type="search" name="q" value="{{ $q }}"
                           placeholder="Cari email atau isi pesan" maxlength="100"
                           autocomplete="off" enterkeyhint="search">
                    <button class="sr-only" type="submit">Cari pesan</button>
                </form>

                @if ($jumlahBaru > 0)
                    <button type="button" class="btn btn--garis btn--kecil" data-dibaca-semua
                            data-url="{{ route('admin.pesan.dibaca_semua') }}">Tandai semua dibaca</button>
                @endif
            </div>
        </div>

        <span class="sr-only" role="status" data-pesan-pengumuman></span>

        @if ($q !== '')
            <p class="pesan-hasil" role="status">
                {{ $daftar->total() }} pesan cocok dengan <strong>“{{ $q }}”</strong>.
            </p>
        @endif

        <ul class="pesan-daftar" data-pesan-daftar data-filter="{{ $filter }}"
            @if ($daftar->isEmpty()) hidden @endif>
            @foreach ($daftar as $p)
                <li id="pesan-{{ $p->id }}"
                    class="pesan-baris {{ $p->sudah_dibaca ? '' : 'pesan-baris--baru' }}"
                    data-baris-pesan data-id="{{ $p->id }}">
                    <span class="pesan-avatar" aria-hidden="true">{{ mb_strtoupper(mb_substr($p->email, 0, 1)) }}</span>

                    <div class="pesan-utama">
                        <div class="pesan-kepala">
                            <a class="pesan-email" href="mailto:{{ $p->email }}">{{ $p->email }}</a>
                            <span class="status-akun {{ $p->sudah_dibaca ? 'status-akun--netral' : 'status-akun--aktif' }}" data-status>
                                {{ $p->sudah_dibaca ? 'Sudah dibaca' : 'Baru' }}
                            </span>
                            <time class="pesan-waktu" datetime="{{ $p->created_at->toIso8601String() }}"
                                  title="{{ $p->created_at->locale('id')->translatedFormat('j F Y, H:i') }}">
                                {{ $p->created_at->locale('id')->diffForHumans() }}
                            </time>
                        </div>

                        <p class="pesan-isi">{{ $p->pertanyaan }}</p>

                        <div class="pesan-kaki">
                            @unless ($p->sudah_dibaca)
                                <button type="button" class="btn btn--garis btn--kecil" data-tandai
                                        data-url="{{ route('admin.pesan.dibaca', $p->id) }}">Tandai dibaca</button>
                            @endunless

                            <a href="mailto:{{ $p->email }}?subject={{ rawurlencode('Balasan SIPKOM') }}"
                               class="pesan-balas">
                                <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M4 6h16v12H4z"/><path d="m4 7 8 6 8-6"/></svg>
                                Balas lewat email
                            </a>
                        </div>
                    </div>
                </li>
            @endforeach
        </ul>

        <div class="pesan-kosong" data-pesan-kosong @if (! $daftar->isEmpty()) hidden @endif>
            <span class="pesan-kosong__ikon" aria-hidden="true">
                <svg viewBox="0 0 24 24"><path d="M4 6h16v12H4z"/><path d="m4 7 8 6 8-6"/></svg>
            </span>

            @if ($q !== '')
                <h2>Tidak ada pesan yang cocok</h2>
                <p>
                    @if ($filter === 'belum')
                        Tidak ada pesan belum dibaca yang cocok dengan “{{ $q }}”.
                    @else
                        Tidak ada hasil untuk “{{ $q }}”.
                    @endif
                    Coba kata kunci lain atau lihat semua pesan.
                </p>
                <a class="btn btn--garis btn--kecil"
                   href="{{ route('admin.pesan.index', $filter === 'belum' ? ['filter' => 'belum'] : []) }}">Hapus pencarian</a>
            @elseif ($filter === 'belum')
                <h2>Semua pesan sudah dibaca</h2>
                <p>Tidak ada pesan yang menunggu. Pesan baru akan muncul di sini.</p>
                <a class="btn btn--garis btn--kecil" href="{{ route('admin.pesan.index') }}">Lihat semua pesan</a>
            @else
                <h2>Belum ada pesan</h2>
                <p>Pesan dari formulir “Pesan ke admin” akan muncul di sini setelah pengunjung mengirimkannya.</p>
                <a class="btn btn--garis btn--kecil" href="{{ route('tentang') }}#pesan">Buka formulir pesan</a>
            @endif
        </div>

        @if ($daftar->hasPages())
            <div class="pesan-halaman" data-pesan-halaman>
                {{ $daftar->links() }}
            </div>
        @endif
    </div>
</section>
@endsection

@push('js')
    <script src="{{ aset('js/pesan-admin.js') }}"></script>
@endpush
