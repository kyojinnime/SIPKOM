@extends('auth.layout')

@section('judul', 'Lupa Password')

@section('kiri')
    @include('auth.partials.logo')

    <h1 class="kartu-login__judul">Lupa password</h1>
    <p class="kartu-login__subjudul">
        Masukkan email atau NIM. Admin, pengawas, dan dosen wali akan menerima tautan atur password baru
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

        <label class="kolom__label" for="email">Email atau NIM</label>
        <div class="kolom">
            <span class="kolom__ikon" aria-hidden="true">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"
                    stroke-linejoin="round">
                    <rect x="3" y="5" width="18" height="14" rx="2" />
                    <path d="M3 7l9 6 9-6" />
                </svg>
            </span>
            <input type="text" id="email" name="email" value="{{ old('email') }}"
                placeholder="Masukkan email atau NIM" maxlength="50" autocomplete="username"
                autocapitalize="none" autocorrect="off" spellcheck="false" autofocus required>
        </div>

        <button type="submit" class="login__kirim" data-kirim>
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"
                stroke-linejoin="round" aria-hidden="true">
                <path d="M22 2 11 13" />
                <path d="M22 2l-7 20-4-9-9-4 20-7z" />
            </svg>
            <span>Kirim tautan reset</span>
        </button>
    </form>

    {{-- Mahasiswa tidak memakai email: petunjuk manual lewat dosen wali atau admin --}}
    <p class="login__catatan">
        Mahasiswa: reset password dilakukan oleh dosen wali atau admin. Hubungi mereka secara langsung.
    </p>

    <a href="{{ route('login') }}" class="kembali">&lsaquo; Kembali ke halaman masuk</a>
@endsection

@push('js')
    <script src="{{ aset('js/login-lupa.js') }}"></script>
@endpush
