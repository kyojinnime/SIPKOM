@extends('layouts.app')

@section('judul', 'Profil Saya')

@push('css')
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
    <section class="profil-kepala-halaman">
        <div class="kontainer">
            <nav class="profil-remah" aria-label="Remah roti">
                <a href="{{ url('/') }}">Beranda</a>
                <span aria-hidden="true">/</span>
                <span aria-current="page">Profil Saya</span>
            </nav>
            <h1 class="profil-kepala-halaman__judul">{{ $judulPeran }}</h1>
            <p class="profil-kepala-halaman__ket">Kelola data pribadi dan keamanan akunmu di satu tempat.</p>
        </div>
    </section>

    <section class="profil-halaman">
        <div class="kontainer profil-tata-letak">
            {{-- Ringkasan identitas dan menu --}}
            <aside class="profil-ringkas">
                <div class="profil-identitas">
                    <div class="profil-identitas__foto" data-profil-avatar data-kelas-foto="profil-identitas__gambar">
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

                    <h2 class="profil-identitas__nama" data-profil-nama>{{ $user->name }}</h2>
                    <span class="profil-identitas__badge">{{ $labelPeran }}</span>

                    @if ($user->role === 'pengawas' && $ruangNama->isNotEmpty())
                        <p class="profil-identitas__lab">
                            <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 21s7-5.1 7-11a7 7 0 1 0-14 0c0 5.9 7 11 7 11Z"/><circle cx="12" cy="10" r="2.5"/></svg>
                            <span>{{ $ruangNama->implode(' & ') }}</span>
                        </p>
                    @endif

                    <p class="profil-identitas__petunjuk">JPG atau PNG, maksimal 2 MB.</p>
                    <span class="galat" role="alert" data-foto-galat></span>

                    {{-- Disembunyikan sampai foto pertama diunggah (JS menampilkannya). --}}
                    <button type="button" class="profil-identitas__hapus"
                            data-url="{{ route('profil.foto.hapus') }}" data-hapus-foto
                            @unless ($user->foto) hidden @endunless>Hapus foto</button>
                </div>

                <nav class="profil-menu" aria-label="Menu profil">
                    <a href="{{ route('profil') }}"
                       class="profil-menu__item {{ $tab === 'data' ? 'profil-menu__item--aktif' : '' }}"
                       @if ($tab === 'data') aria-current="page" @endif>
                        <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"/><circle cx="12" cy="7" r="4"/></svg>
                        <span>Profil &amp; Data</span>
                    </a>
                    <a href="{{ route('profil.keamanan') }}"
                       class="profil-menu__item {{ $tab === 'keamanan' ? 'profil-menu__item--aktif' : '' }}"
                       @if ($tab === 'keamanan') aria-current="page" @endif>
                        <svg viewBox="0 0 24 24" aria-hidden="true"><rect x="4" y="10" width="16" height="10" rx="2"/><path d="M8 10V7a4 4 0 0 1 8 0v3"/></svg>
                        <span>Ganti Password</span>
                    </a>
                </nav>
            </aside>

            {{-- Isi tab --}}
            <div class="profil-panel">
                @if ($tab === 'keamanan')
                    @include('profil.keamanan')
                @else
                    @include('profil.data')
                @endif
            </div>
        </div>
    </section>
@endsection
