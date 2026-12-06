{{-- Panel kanan halaman login: judul SIPKOM, deskripsi, ilustrasi, dan kartu info. --}}
@php
    // Ilustrasi 3D buatan desainer; bila berkasnya belum ada, pakai logo SIPKOM agar panel tidak kosong.
    $ilustrasi = file_exists(public_path('images/login-ilustrasi.png'))
        ? 'images/login-ilustrasi.png'
        : 'images/logo-sipkom-besar.png';
@endphp

<div class="login__panel">
    <h2 class="login__merek">SIPKOM</h2>
    <p class="login__tagline">Sistem Pengelolaan Kompensasi Mahasiswa</p>

    <p class="login__deskripsi">
        Sistem Pengelola Kompensasi Mahasiswa (SIPKOM) Jurusan Teknik Informatika Politeknik Negeri
        Bengkalis dirancang untuk membantu pengelolaan data dan proses kompensasi mahasiswa secara lebih
        efektif, efisien, dan terintegrasi.
    </p>

    <img src="{{ asset($ilustrasi) }}" alt="" class="login__ilustrasi"
        @if (str_contains($ilustrasi, 'logo-sipkom-besar')) data-cadangan="1" @endif>

    <div class="login__info">
        <span class="login__info-ikon" aria-hidden="true">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"
                stroke-linejoin="round">
                <path d="M12 2l7 3v6c0 5-3 9-7 11-4-2-7-6-7-11V5l7-3z" />
                <path d="M9 11l2 2 4-4" />
            </svg>
        </span>
        <p class="login__info-teks">
            Sistem terintegrasi yang mendukung pengelolaan kompensasi mahasiswa Jurusan Teknik Informatika Politeknik Negeri Bengkalis.
        </p>
    </div>
</div>
