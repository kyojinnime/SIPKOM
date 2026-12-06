@extends('layouts.app')

@section('judul', 'Profil Saya')

@push('css')
    <link rel="stylesheet" href="{{ aset('css/kelola-akun.css') }}">
    <link rel="stylesheet" href="{{ aset('css/profil.css') }}">
@endpush

@push('js')
    <script src="{{ aset('js/profil.js') }}"></script>
@endpush

@php
    $judulPeran = match ($user->role) {
        'dosen_wali' => 'Profil Dosen Wali',
        'pengawas'   => 'Profil Pengawas Lapangan & Ruang',
        'admin'      => 'Profil Admin',
        default      => 'Profil Mahasiswa',
    };
    $labelPeran = match ($user->role) {
        'dosen_wali' => 'Dosen Wali',
        'pengawas'   => 'Pengawas Lapangan',
        'admin'      => 'Admin',
        default      => 'Mahasiswa',
    };
@endphp

@section('konten')
    <section class="profil-hero">
        <div class="kontainer profil-hero__isi">
            {{-- Kartu identitas --}}
            <aside class="profil-identitas">
                <div class="profil-identitas__foto">
                    @if ($user->url_foto)
                        <img src="{{ $user->url_foto }}" alt="Foto profil" class="profil-identitas__gambar">
                    @else
                        <span class="profil-identitas__inisial" aria-hidden="true">{{ mb_strtoupper(mb_substr($user->name, 0, 1)) }}</span>
                    @endif

                    <label class="profil-identitas__kamera" title="Ganti foto">
                        <span class="sr-only">Ganti foto</span>
                        <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M4 7h3l2-2h6l2 2h3v12H4z"/><circle cx="12" cy="13" r="3"/></svg>
                        <input type="file" id="input-foto" class="profil-identitas__input"
                               accept="image/jpeg,image/png"
                               data-url="{{ route('profil.foto') }}">
                    </label>
                </div>

                <h2 class="profil-identitas__nama">{{ $user->name }}</h2>
                <span class="profil-identitas__badge">{{ $labelPeran }}</span>

                @if ($user->role === 'pengawas' && $ruangNama->isNotEmpty())
                    <p class="profil-identitas__lab">{{ $ruangNama->implode(' & ') }}</p>
                @endif

                <p class="profil-identitas__petunjuk">JPG atau PNG, maksimal 2 MB.</p>
                <span class="galat" data-foto-galat></span>

                @if ($user->foto)
                    <button type="button" class="profil-identitas__hapus"
                            data-url="{{ route('profil.foto.hapus') }}" data-hapus-foto>Hapus foto</button>
                @endif
            </aside>

            {{-- Menu --}}
            <nav class="profil-menu" aria-label="Menu profil">
                <span class="profil-menu__label">Profil Saya</span>
                <a href="{{ route('profil') }}"
                   class="profil-menu__item {{ $tab === 'data' ? 'profil-menu__item--aktif' : '' }}"
                   @if ($tab === 'data') aria-current="page" @endif>Profil &amp; Data</a>
                <a href="{{ route('profil.keamanan') }}"
                   class="profil-menu__item {{ $tab === 'keamanan' ? 'profil-menu__item--aktif' : '' }}"
                   @if ($tab === 'keamanan') aria-current="page" @endif>Ganti Password</a>
            </nav>

            {{-- Panel --}}
            <div class="profil-panel">
                <h1 class="profil-panel__judul">{{ $judulPeran }}</h1>
                <p class="profil-panel__remah">Profil Saya</p>

                @if ($tab === 'keamanan')
                    @include('profil.keamanan')
                @else
                    @include('profil.data')
                @endif
            </div>
        </div>
    </section>
@endsection
