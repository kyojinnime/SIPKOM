@extends('auth.layout')

@section('judul', 'Lupa Password')

@section('kiri')
    <img src="{{ asset('images/logo-polbeng-misi.png') }}" alt="Politeknik Negeri Bengkalis"
        class="kartu-login__logo">

    <h1 class="kartu-login__judul">Lupa Password</h1>
    <p class="kartu-login__subjudul">
        Masukkan email. Admin, pengawas, dan dosen wali akan menerima tautan atur password baru
        melalui email terdaftar.
    </p>

    <form method="POST" action="{{ route('password.email') }}" novalidate>
        @csrf

        @if (session('status'))
            <div class="pesan-info" role="status">{{ session('status') }}</div>
        @endif

        @if ($errors->any())
            <div class="galat-umum" role="alert">{{ $errors->first() }}</div>
        @endif

        <label class="kolom__label" for="email">Email</label>
        <div class="kolom">
            <span class="kolom__ikon" aria-hidden="true">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"
                    stroke-linejoin="round">
                    <rect x="3" y="5" width="18" height="14" rx="2" />
                    <path d="M3 7l9 6 9-6" />
                </svg>
            </span>
            <input type="text" id="email" name="email" value="{{ old('email') }}"
                placeholder="Masukkan email atau NIM" maxlength="50" autocomplete="username" autofocus required>
        </div>

        <button type="submit" class="login__kirim" data-kirim>
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"
                stroke-linejoin="round" aria-hidden="true">
                <path d="M14 4h6v6" />
                <path d="M20 4L9 15" />
                <path d="M9 15v5" />
                <path d="M9 15H4" />
            </svg>
            <span>Kirim Tautan Reset</span>
        </button>
    </form>

    {{-- Mahasiswa tidak memakai email: petunjuk manual lewat dosen wali atau admin --}}
    <p class="login__catatan">
        Mahasiswa: reset password dilakukan oleh dosen wali atau admin. Hubungi mereka secara langsung.
    </p>

    <a href="{{ route('login') }}" class="kembali">&lsaquo; Kembali ke halaman masuk</a>
@endsection

@push('js')
    <script src="{{ asset('js/login-lupa.js') }}"></script>
@endpush
