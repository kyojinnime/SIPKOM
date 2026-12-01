{{-- Tentang SIPKOM: penjelasan sistem, pembuat, kontak, dan formulir pesan ke admin.
     Formulir konsultasi dipindahkan dari Beranda ke sini (catatan UAT 24 Nov). --}}
@extends('layouts.app')

@section('judul', 'Tentang SIPKOM')

@push('css')
    <link rel="stylesheet" href="{{ asset('css/beranda.css') }}">
    <link rel="stylesheet" href="{{ asset('css/tentang.css') }}">
@endpush

@section('konten')

{{-- ===== BAGIAN 1: Hero + kartu pembuat ===== --}}
<section class="hero-beranda hero-beranda--tentang">
    <div class="hero-beranda__isi">
        <div class="hero-beranda__teks">
            <div class="hero-beranda__kepala">
                <div class="hero-beranda__judul">
                    <h1>SIPKOM</h1>
                    <h2>SISTEM PENGELOLAAN KOMPENSASI MAHASISWA</h2>
                </div>
                <img src="{{ asset('images/logo-polbeng-full.png') }}" alt="Politeknik Negeri Bengkalis" class="hero-beranda__polbeng">
            </div>

            <p class="hero-beranda__ket">
                Sistem Pengelola Kompensasi Mahasiswa (SIPKOM) Jurusan Teknik Informatika Politeknik
                Negeri Bengkalis dirancang untuk membantu pengelolaan data dan proses kompensasi mahasiswa
                secara lebih efektif, efisien, dan terintegrasi. Sebelumnya pencatatan dilakukan manual di
                kertas dengan verifikasi yang memakan waktu; kini administrasi lebih cepat, pengawasan
                lebih mudah, dan data lebih terkoordinasi.
            </p>
            <img src="{{ asset('images/logo-sipkom-besar.png') }}" alt="" class="hero-beranda__logo" aria-hidden="true">
        </div>
    </div>

    <figure class="hero-beranda__foto">
        <img src="{{ asset('images/hero.png') }}" alt="Mahasiswa di depan gedung Politeknik Negeri Bengkalis">
    </figure>

    @include('partials.kontak-hero')
</section>

{{-- ===== BAGIAN 2: Kredit pembuat ===== --}}
<section class="bagian tentang-kredit">
    <div class="kontainer">
        <div class="tentang-kredit__isi">
            <span class="tentang-kredit__awal" aria-hidden="true">AF</span>
            <div class="tentang-kredit__info">
                <span class="tentang-kredit__label">Dibuat oleh</span>
                <strong class="tentang-kredit__nama">Adelia Fitriyani</strong>
                <span class="tentang-kredit__peran">Rekayasa Perangkat Lunak </span>
            </div>
            <span class="tentang-kredit__tahun">Politeknik Negeri Bengkalis &middot; {{ date('Y') }}</span>
        </div>
    </div>
</section>

{{-- ===== BAGIAN 4: Cara kerja singkat ===== --}}
<section class="bagian tentang-cara">
    <div class="kontainer">
        <h2 class="judul">BAGAIMANA SIPKOM BEKERJA</h2>
        <p class="subjudul">Empat langkah dari data SIAKAD sampai form kompensasi selesai.</p>

        <ol class="tentang-langkah">
            <li class="tentang-langkah__item">
                <span class="tentang-langkah__nomor">1</span>
                <h3>Impor data</h3>
                <p>Dosen wali mengunggah PDF hasil SIAKAD. Sistem membaca jam alpa dan membuat akun mahasiswa otomatis.</p>
            </li>
            <li class="tentang-langkah__item">
                <span class="tentang-langkah__nomor">2</span>
                <h3>Ajukan lokasi</h3>
                <p>Mahasiswa melihat lokasi kompensasi yang dibuka pengawas, lalu mengajukan diri sesuai kuota yang tersedia.</p>
            </li>
            <li class="tentang-langkah__item">
                <span class="tentang-langkah__nomor">3</span>
                <h3>Catat realisasi</h3>
                <p>Pengawas menerima pengajuan dan mencatat jam kerja beserta bukti foto. Sisa jam langsung berkurang.</p>
            </li>
            <li class="tentang-langkah__item">
                <span class="tentang-langkah__nomor">4</span>
                <h3>Form kompensasi</h3>
                <p>Setelah sisa jam nol, mahasiswa dapat mengunduh form kompensasi dan dosen wali memantau dari laporannya.</p>
            </li>
        </ol>
    </div>
</section>

{{-- ===== BAGIAN 5: Kontak dan formulir pesan ke admin ===== --}}
<section class="konsultasi" id="pesan">
    <div class="konsultasi__isi kontainer">
        <div class="konsultasi__teks">
            <h2>Ada pertanyaan..?<br>Kirim pesan ke admin<br>Kami siap membantu</h2>
            <p class="tentang-konsultasi__ket">
                Pesan Anda masuk ke kotak masuk admin SIPKOM beserta notifikasi, lalu dibalas lewat email.
            </p>

            <h3 class="kontak__judul">Kontak</h3>
            <ul class="kontak">
                <li>
                    <svg class="kontak__ikon" viewBox="0 0 24 24" aria-hidden="true"><path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"/><circle cx="12" cy="7" r="4"/></svg>
                    {{ config('sipkom.kontak.nama') }}
                </li>
                <li>
                    <svg class="kontak__ikon" viewBox="0 0 24 24" aria-hidden="true"><path d="M22 16.92v3a2 2 0 0 1-2.18 2 19.79 19.79 0 0 1-8.63-3.07 19.5 19.5 0 0 1-6-6 19.79 19.79 0 0 1-3.07-8.67A2 2 0 0 1 4.11 2h3a2 2 0 0 1 2 1.72 12.84 12.84 0 0 0 .7 2.81 2 2 0 0 1-.45 2.11L8.09 9.91a16 16 0 0 0 6 6l1.27-1.27a2 2 0 0 1 2.11-.45 12.84 12.84 0 0 0 2.81.7A2 2 0 0 1 22 16.92z"/></svg>
                    {{ config('sipkom.kontak.telepon') }}
                </li>
                <li>
                    <svg class="kontak__ikon" viewBox="0 0 24 24" aria-hidden="true"><path d="M4 4h16a2 2 0 0 1 2 2v12a2 2 0 0 1-2 2H4a2 2 0 0 1-2-2V6a2 2 0 0 1 2-2z"/><polyline points="22,6 12,13 2,6"/></svg>
                    {{ config('sipkom.kontak.email') }}
                </li>
            </ul>

            <h3 class="kontak__judul">Social Media</h3>
            <ul class="kontak">
                <li>
                    <svg class="kontak__ikon" viewBox="0 0 24 24" aria-hidden="true"><rect x="2" y="2" width="20" height="20" rx="5" ry="5"/><path d="M16 11.37A4 4 0 1 1 12.63 8 4 4 0 0 1 16 11.37z"/><line x1="17.5" y1="6.5" x2="17.51" y2="6.5"/></svg>
                    {{ config('sipkom.kontak.instagram') }}
                </li>
            </ul>
        </div>

        <div class="konsultasi__form">
            <h3>Pesan ke admin</h3>

            {{-- Pesan berhasil setelah kirim --}}
            @if (session('sukses'))
                <p class="notif notif--sukses">{{ session('sukses') }}</p>
            @endif

            <form action="{{ route('konsultasi.kirim') }}" method="POST" novalidate>
                @csrf
                <label class="sr-only" for="email">Email</label>
                <input type="email" id="email" name="email" value="{{ old('email') }}" placeholder="Masukkan email anda disini...">
                @error('email') <span class="galat">{{ $message }}</span> @enderror

                <label class="sr-only" for="pertanyaan">Pertanyaan</label>
                <textarea id="pertanyaan" name="pertanyaan" rows="4" maxlength="1000" placeholder="Tulis pertanyaan Anda...">{{ old('pertanyaan') }}</textarea>
                @error('pertanyaan') <span class="galat">{{ $message }}</span> @enderror

                <button type="submit" class="btn btn--solid btn--penuh">Kirim</button>
            </form>
        </div>
    </div>
</section>

@endsection
