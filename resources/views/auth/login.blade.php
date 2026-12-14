@extends('auth.layout')

@section('judul', 'Masuk')

@section('kiri')
    @include('auth.partials.logo')

    <h1 class="kartu-login__judul">Masuk ke SIPKOM</h1>
    <p class="kartu-login__subjudul">Silakan masuk untuk mengakses sistem</p>

    {{-- data-kunci: sisa detik terkunci dari server, dipakai JS untuk hitung mundur --}}
    <form method="POST" action="{{ route('login.proses') }}" id="form-login" novalidate
        data-kunci="{{ (int) session('kunci_detik', 0) }}">
        @csrf

        {{-- Pesan sukses dari alur reset password --}}
        @if (session('status'))
            <div class="pesan-info" role="status">{{ session('status') }}</div>
        @endif

        {{-- Satu pesan galat (umum) di atas kolom --}}
        @if ($errors->any())
            <div class="galat-umum" id="galat-login" role="alert" data-galat>
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"
                    stroke-linejoin="round" aria-hidden="true">
                    <circle cx="12" cy="12" r="9" />
                    <path d="M12 7v6" />
                    <path d="M12 16.5h.01" />
                </svg>
                <span>{{ $errors->first() }}</span>
            </div>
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
                placeholder="Masukkan username, email, NIM, atau NIP" maxlength="50"
                autocomplete="username" autocapitalize="none" autocorrect="off" spellcheck="false"
                enterkeyhint="next" autofocus required
                @if ($errors->any()) aria-invalid="true" aria-describedby="galat-login" @endif>
        </div>

        <div class="kolom__label-baris">
            <label class="kolom__label" for="password">Password</label>
            <span class="kolom__caps" data-caps role="status" hidden>Caps Lock aktif</span>
        </div>
        <div class="kolom">
            <span class="kolom__ikon" aria-hidden="true">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"
                    stroke-linejoin="round">
                    <rect x="4" y="10" width="16" height="11" rx="2" />
                    <path d="M8 10V7a4 4 0 0 1 8 0v3" />
                    <circle cx="12" cy="15.5" r="1.2" />
                </svg>
            </span>
            <input type="password" id="password" name="password" placeholder="Masukkan password"
                maxlength="100" autocomplete="current-password" enterkeyhint="go" required
                @if ($errors->any()) aria-invalid="true" aria-describedby="galat-login" @endif>

            {{-- Tombol mata: tampilkan / sembunyikan password --}}
            <button type="button" class="kolom__mata" data-mata aria-label="Tampilkan password"
                title="Tampilkan password" aria-pressed="false">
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
                <path d="M15 3h4a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2h-4" />
                <path d="M10 17l5-5-5-5" />
                <path d="M15 12H3" />
            </svg>
            <span>Masuk</span>
        </button>
    </form>

    <a href="{{ route('beranda') }}" class="kembali">&lsaquo; Kembali ke Beranda</a>
@endsection

@push('js')
    <script src="{{ aset('js/login.js') }}"></script>
@endpush
