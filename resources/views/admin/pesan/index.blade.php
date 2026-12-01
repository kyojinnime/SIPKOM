@extends('layouts.app')

@section('judul', 'Pesan Masuk')

@push('css')
    <link rel="stylesheet" href="{{ asset('css/kelola-akun.css') }}">
    <link rel="stylesheet" href="{{ asset('css/pesan-admin.css') }}">
@endpush

@section('konten')
<section class="kelola-kepala">
    <div class="kontainer">
        <h1>Pesan Masuk</h1>
        <p>Pesan dari formulir "Pesan ke admin" di halaman Tentang SIPKOM. Balas lewat email yang dicantumkan pengirim.</p>
        <div class="ringkas">
            <div class="ringkas__item">
                <span class="ringkas__angka" data-pesan-baru>{{ $jumlahBaru }}</span>
                <span class="ringkas__label">Belum dibaca</span>
            </div>
            <div class="ringkas__item">
                <span class="ringkas__angka">{{ $jumlahSemua }}</span>
                <span class="ringkas__label">Total pesan</span>
            </div>
        </div>
    </div>
</section>

<section class="kontainer kelola">
    <div class="panel">
        <div class="panel__bar">
            <div class="tab" role="group" aria-label="Filter pesan">
                <a href="{{ route('admin.pesan.index') }}" class="tab__btn {{ $filter === 'semua' ? 'tab__btn--aktif' : '' }}"
                   @if ($filter === 'semua') aria-current="true" @endif>Semua</a>
                <a href="{{ route('admin.pesan.index', ['filter' => 'belum']) }}" class="tab__btn {{ $filter === 'belum' ? 'tab__btn--aktif' : '' }}"
                   @if ($filter === 'belum') aria-current="true" @endif>
                    Belum dibaca <span class="tab__jumlah" data-pesan-baru>{{ $jumlahBaru }}</span>
                </a>
            </div>

            @if ($jumlahBaru > 0)
                <button type="button" class="btn btn--garis btn--kecil" data-dibaca-semua
                        data-url="{{ route('admin.pesan.dibaca_semua') }}">Tandai semua dibaca</button>
            @endif
        </div>

        @if ($daftar->isEmpty())
            <p class="kosong">{{ $filter === 'belum' ? 'Tidak ada pesan yang belum dibaca.' : 'Belum ada pesan masuk.' }}</p>
        @else
            <ul class="pesan-daftar">
                @foreach ($daftar as $p)
                    <li class="pesan-baris {{ $p->sudah_dibaca ? '' : 'pesan-baris--baru' }}" data-baris-pesan data-id="{{ $p->id }}">
                        <div class="pesan-kepala">
                            <span class="pesan-titik" aria-hidden="true"></span>
                            <a class="pesan-email" href="mailto:{{ $p->email }}">{{ $p->email }}</a>
                            <time class="pesan-waktu" datetime="{{ $p->created_at->toIso8601String() }}"
                                  title="{{ $p->created_at->locale('id')->translatedFormat('j F Y, H:i') }}">
                                {{ $p->created_at->locale('id')->diffForHumans() }}
                            </time>
                        </div>

                        <p class="pesan-isi">{{ $p->pertanyaan }}</p>

                        <div class="pesan-kaki">
                            <span class="status-akun {{ $p->sudah_dibaca ? 'status-akun--netral' : 'status-akun--aktif' }}" data-status>
                                {{ $p->sudah_dibaca ? 'Sudah dibaca' : 'Baru' }}
                            </span>

                            @unless ($p->sudah_dibaca)
                                <button type="button" class="btn btn--garis btn--kecil" data-tandai
                                        data-url="{{ route('admin.pesan.dibaca', $p->id) }}">Tandai dibaca</button>
                            @endunless

                            <a href="mailto:{{ $p->email }}?subject={{ rawurlencode('Balasan SIPKOM') }}" class="pesan-balas">Balas lewat email</a>
                        </div>
                    </li>
                @endforeach
            </ul>

            @if ($daftar->hasPages())
                {{ $daftar->links() }}
            @endif
        @endif
    </div>
</section>
@endsection

@push('js')
    <script src="{{ asset('js/pesan-admin.js') }}?v={{ filemtime(public_path('js/pesan-admin.js')) }}"></script>
@endpush
