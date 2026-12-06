@extends('auth.layout')

@section('judul', 'Masuk')

@section('kiri')
    <img src="{{ asset('images/logo-polbeng-misi.png') }}" alt="Politeknik Negeri Bengkalis"
        class="kartu-login__logo">

    <h1 class="kartu-login__judul">Masuk ke SIPKOM</h1>
    <p class="kartu-login__subjudul">Silakan Login untuk mengakses sistem</p>

    {{-- data-kunci: sisa detik terkunci dari server, dipakai JS untuk hitung mundur --}}
    <form method="POST" action="{{ route('login.proses') }}" id="form-login" novalidate
        data-kunci="{{ (int) session('kunci_detik', 0) }}">
        @csrf

        {{-- Satu pesan galat (umum) di atas kolom --}}
        @if ($errors->any())
            <div class="galat-umum" role="alert" data-galat>{{ $errors->first() }}</div>
        @endif

        <label class="kolom__label" for="username">Username, Email, NIM, atau NIP</label>
        <div class="kolom">
            <span class="kolom__ikon" aria-hidden="true">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"
                    stroke-linejoin="round">
                    <circle cx="12" cy="8" r="4" />
                    <path d="M4 20c0-3.3 3.6-6 8-6s8 2.7 8 6" />
                </svg>
            </span>
            <input type="text" id="username" name="username" value="{{ old('username') }}"
                placeholder="Masukkan NIM, NIP, Email, atau Username" maxlength="50"
                autocomplete="username" autofocus required>
        </div>

        <label class="kolom__label" for="password">Password</label>
        <div class="kolom">
            <span class="kolom__ikon" aria-hidden="true">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"
                    stroke-linejoin="round">
                    <rect x="4" y="10" width="16" height="11" rx="2" />
                    <path d="M8 10V7a4 4 0 0 1 8 0v3" />
                    <circle cx="12" cy="15.5" r="1.2" />
                </svg>
            </span>
            <input type="password" id="password" name="password" placeholder="Masukkan Password"
                maxlength="100" autocomplete="current-password" required>

            {{-- Tombol mata: tampilkan / sembunyikan password --}}
            <button type="button" class="kolom__mata" data-mata aria-label="Tampilkan password"
                aria-pressed="false">
                <svg class="ikon-mata" viewBox="0 0 24 24" aria-hidden="true">
                    <path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z" />
                    <circle cx="12" cy="12" r="3" />
                </svg>
                <svg class="ikon-mata-coret" viewBox="0 0 24 24" aria-hidden="true">
                    <path
                        d="M17.94 17.94A10.07 10.07 0 0 1 12 20c-7 0-11-8-11-8a18.45 18.45 0 0 1 5.06-5.94M9.9 4.24A9.12 9.12 0 0 1 12 4c7 0 11 8 11 8a18.5 18.5 0 0 1-2.16 3.19m-6.72-1.07a3 3 0 1 1-4.24-4.24" />
                    <line x1="1" y1="1" x2="23" y2="23" />
                </svg>
            </button>
        </div>

        <div class="login__baris">
            <label class="ingat">
                <input type="checkbox" name="remember" value="1" @checked(old('remember'))>
                <span>Ingat saya</span>
            </label>

            <a href="{{ route('password.request') }}" class="login__lupa">Lupa password?</a>
        </div>

        <button type="submit" class="login__kirim" data-kirim>
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"
                stroke-linejoin="round" aria-hidden="true">
                <path d="M14 4h6v6" />
                <path d="M20 4L9 15" />
                <path d="M9 15v5" />
                <path d="M9 15H4" />
            </svg>
            <span>Submit</span>
        </button>
    </form>

    <a href="{{ route('beranda') }}" class="kembali">&lsaquo; Kembali ke Beranda</a>
@endsection

@push('js')
    <script src="{{ aset('js/login.js') }}"></script>
@endpush
