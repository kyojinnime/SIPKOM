<!DOCTYPE html>
<html lang="id">

<head>
    <meta charset="UTF-8">
    {{-- viewport wajib agar tampilan menyesuaikan lebar layar smartphone --}}
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="description" content="@yield('deskripsi', 'SIPKOM - Sistem Pengelolaan Kompensasi Mahasiswa Jurusan Teknik Informatika Politeknik Negeri Bengkalis.')">
    <title>@yield('judul', 'SIPKOM') - Sistem Pengelolaan Kompensasi Mahasiswa</title>

    {{-- Font Poppins; bila offline, browser memakai font sans-serif bawaan --}}
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;500;600;700&display=swap" rel="stylesheet">

    {{-- CSS dasar (variabel warna, header, footer, tombol) lalu CSS khusus halaman --}}
    <link rel="stylesheet" href="{{ aset('css/app.css') }}">
        {{-- Gaya popup keamanan akun: hanya untuk akun yang masih memakai password awal --}}
    @auth
        <link rel="stylesheet" href="{{ aset('css/ganti-password.css') }}">
    @endauth
    {{-- Lonceng notifikasi di header: hanya untuk akun yang sudah login --}}
    @auth
        <link rel="stylesheet" href="{{ aset('css/notifikasi.css') }}">
    @endauth
    @stack('css')
</head>

<body>
    @include('partials.header')

    <main>
        @yield('konten')
    </main>

    @include('partials.footer')

    {{-- Pesan kecil (toast) untuk fitur yang butuh login --}}
    <div class="toast" id="toast" role="status" aria-live="polite"></div>
        {{-- Popup peringatan dan ganti password --}}
    @auth
        @include('partials.ganti-password')
    @endauth

    <script src="{{ aset('js/app.js') }}"></script>
    {{-- [BARU] dropdown akun; dimuat di semua halaman karena header ada di semua halaman --}}
    <script src="{{ aset('js/akun-menu.js') }}"></script>
    @auth
        <script src="{{ aset('js/ganti-password.js') }}"></script>
    @endauth
    {{-- Lonceng notifikasi: dimuat sesudah app.js agar SIPKOM.toast tersedia --}}
    @auth
        <script src="{{ aset('js/notifikasi.js') }}"></script>
    @endauth
    @stack('js')
</body>

</html>
