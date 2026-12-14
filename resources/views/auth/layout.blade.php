<!DOCTYPE html>
<html lang="id">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <meta name="theme-color" content="#1f6b4a">
    <meta name="color-scheme" content="light">
    <title>@yield('judul', 'Masuk') - SIPKOM</title>

    <link rel="preload" as="image" href="{{ asset('images/logo-polbeng-misi.webp') }}" type="image/webp"
        fetchpriority="high">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="{{ aset('css/app.css') }}">
    <link rel="stylesheet" href="{{ aset('css/login.css') }}">
</head>

<body class="login">

    {{-- Ornamen gelombang emas di dasar layar, mengikuti mockup --}}
    <svg class="login__ornamen" viewBox="0 0 1440 220" preserveAspectRatio="none" aria-hidden="true">
        <path d="M0 150 C 260 70, 520 60, 780 120 C 1040 180, 1240 130, 1440 60 L1440 220 L0 220 Z" fill="#d9b45a" opacity=".18" />
        <path d="M0 190 C 300 120, 560 110, 830 165 C 1100 220, 1290 175, 1440 115 L1440 220 L0 220 Z" fill="#e8cf8a" opacity=".22" />
    </svg>

    <main class="login__kartu">

        {{-- Kolom kiri: form halaman --}}
        <section class="login__kiri">
            @yield('kiri')
        </section>

        {{-- Kolom kanan: branding SIPKOM dan ilustrasi --}}
        <aside class="login__kanan">
            @include('auth.partials.panel-kanan')
        </aside>

    </main>

    @stack('js')

</body>

</html>
