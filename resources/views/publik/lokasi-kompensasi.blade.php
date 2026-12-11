{{-- Lokasi Kompensasi publik: daftar ruang dan ketersediaannya. Hanya informasi. --}}
@extends('layouts.app')

@section('judul', 'Lokasi Kompensasi')

@push('css')
    <link rel="stylesheet" href="{{ aset('css/kelola-akun.css') }}">
    <link rel="stylesheet" href="{{ aset('css/data-kompen.css') }}">
    <link rel="stylesheet" href="{{ aset('css/pengawas.css') }}">
@endpush

@section('konten')
<section class="kelola-kepala">
    <div class="kontainer">
        <h1>Lokasi Kompensasi</h1>
        <p>
            Ruang kompensasi yang tersedia di Jurusan Teknik Informatika.
            @guest
                Untuk mengajukan kompensasi, silakan login sebagai mahasiswa.
            @else
                @if (auth()->user()->role === 'mahasiswa')
                    Untuk mengajukan kompensasi, buka menu Ajukan Kompensasi.
                @else
                    Halaman ini hanya untuk melihat. Pengajuan dilakukan oleh mahasiswa.
                @endif
            @endguest
        </p>
    </div>
</section>

<section class="kontainer kelola pengawas">
    <div class="panel">
        @if ($ruang->isEmpty())
            <p class="kosong">Belum ada ruang kompensasi yang terdaftar.</p>
        @else
            <div class="lokasi-grid">
                @foreach ($ruang as $r)
                    <article class="kartu-lokasi">
                        <div class="kartu-lokasi__foto">
                            @if ($r['ruang']->url_foto)
                                <img src="{{ $r['ruang']->url_foto }}" alt="" loading="lazy">
                            @else
                                <span class="kartu-lokasi__foto-kosong" aria-hidden="true">Ruang</span>
                            @endif
                            <span class="status-akun status-akun--{{ $r['tersedia'] ? 'dibuka' : 'tutup' }}">
                                {{ $r['label_status'] }}
                            </span>
                        </div>

                        <div class="kartu-lokasi__isi">
                            <h2>{{ $r['ruang']->nama_ruang }}</h2>
                            <p class="kartu-lokasi__peran">
                                Pengawas: {{ $r['ruang']->pengawas?->nama_pengawas ?? '-' }}
                                @if ($r['ruang']->pengawasKedua)
                                    | Kedua: {{ $r['ruang']->pengawasKedua->nama_pengawas }}
                                @endif
                            </p>

                            <dl class="kartu-lokasi__meta">
                                <div>
                                    <dt>Terisi</dt>
                                    <dd>{{ $r['terpakai'] }} / {{ $r['kuota'] ?: '-' }}</dd>
                                </div>
                                <div>
                                    <dt>Sisa slot</dt>
                                    <dd>{{ max(0, $r['kuota'] - $r['terpakai']) }}</dd>
                                </div>
                            </dl>

                            @if ($r['ruang']->jenis_pekerjaan)
                                <ul class="tag">
                                    @foreach ((array) $r['ruang']->jenis_pekerjaan as $tag)
                                        <li>{{ $tag }}</li>
                                    @endforeach
                                </ul>
                            @endif

                            <p class="kartu-lokasi__deskripsi">{{ $r['ruang']->deskripsi ?: 'Belum ada deskripsi.' }}</p>

                            {{-- Ajukan hanya untuk mahasiswa; peran lain hanya melihat --}}
                            @guest
                                <a href="{{ route('login') }}" class="btn btn--garis btn--kecil">Login untuk mengajukan</a>
                            @else
                                @if (auth()->user()->role === 'mahasiswa')
                                    <a href="{{ route('mahasiswa.lokasi') }}" class="btn btn--solid btn--kecil">Ajukan Kompensasi</a>
                                @endif
                            @endguest
                        </div>
                    </article>
                @endforeach
            </div>
        @endif
    </div>
</section>
@endsection
