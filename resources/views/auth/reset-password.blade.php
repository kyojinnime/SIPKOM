@extends('auth.layout')

@section('judul', 'Atur Password Baru')

@section('kiri')
    @include('auth.partials.logo')

    <h1 class="kartu-login__judul">Atur password baru</h1>
    <p class="kartu-login__subjudul">Masukkan password baru untuk akun SIPKOM Anda.</p>

    <form method="POST" action="{{ route('password.store') }}" novalidate>
        @csrf
        <input type="hidden" name="token" value="{{ $token }}">
        <input type="hidden" name="email" value="{{ $email }}">

        @if ($errors->any())
            <div class="galat-umum" role="alert">{{ $errors->first() }}</div>
        @endif

        <label class="kolom__label" for="password">Password baru</label>
        <div class="kolom">
            <span class="kolom__ikon" aria-hidden="true">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"
                    stroke-linejoin="round">
                    <rect x="4" y="10" width="16" height="11" rx="2" />
                    <path d="M8 10V7a4 4 0 0 1 8 0v3" />
                    <circle cx="12" cy="15.5" r="1.2" />
                </svg>
            </span>
            <input type="password" id="password" name="password" placeholder="Minimal 8 karakter"
                maxlength="100" autocomplete="new-password" required>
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

        <label class="kolom__label" for="password_confirmation">Ulangi password baru</label>
        <div class="kolom">
            <span class="kolom__ikon" aria-hidden="true">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"
                    stroke-linejoin="round">
                    <rect x="4" y="10" width="16" height="11" rx="2" />
                    <path d="M8 10V7a4 4 0 0 1 8 0v3" />
                    <circle cx="12" cy="15.5" r="1.2" />
                </svg>
            </span>
            <input type="password" id="password_confirmation" name="password_confirmation"
                placeholder="Ulangi password baru" maxlength="100" autocomplete="new-password" required>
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

        <button type="submit" class="login__kirim" data-kirim>
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"
                stroke-linejoin="round" aria-hidden="true">
                <path d="M15 3h4a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2h-4" />
                <path d="M10 17l5-5-5-5" />
                <path d="M15 12H3" />
            </svg>
            <span>Simpan password</span>
        </button>
    </form>

    <a href="{{ route('login') }}" class="kembali">&lsaquo; Kembali ke halaman masuk</a>
@endsection

@push('js')
    <script src="{{ aset('js/login-lupa.js') }}"></script>
@endpush
