{{-- Tentang SIPKOM: penjelasan sistem, pembuat, kontak, dan formulir pesan ke admin.
     Formulir konsultasi dipindahkan dari Beranda ke sini (catatan UAT 24 Nov). --}}
@extends('layouts.app')

@section('judul', 'Tentang SIPKOM')

@push('css')
    <link rel="stylesheet" href="{{ aset('css/beranda.css') }}">
    <link rel="stylesheet" href="{{ aset('css/tentang.css') }}">
    {{-- Latar hero desktop dimuat lebih awal agar teks hero tidak menunggu --}}
    <link rel="preload" as="image" href="{{ asset('images/hero-beranda.webp') }}" media="(min-width: 1280px)" fetchpriority="high">
@endpush

@section('konten')

{{-- ===== BAGIAN 1: Hero + kartu pembuat ===== --}}
<section class="hero-beranda hero-beranda--tentang">
    <div class="hero-beranda__isi">
        <div class="hero-beranda__teks">
            <div class="hero-beranda__kepala">
                <div class="hero-beranda__judul">
                    <h1>SIPKOM</h1>
                    <p class="hero-beranda__tagline">SISTEM PENGELOLAAN KOMPENSASI MAHASISWA</p>
                </div>
                <img src="{{ asset('images/logo-polbeng-full.webp') }}" alt="Politeknik Negeri Bengkalis" class="hero-beranda__polbeng" width="400" height="136">
            </div>

            <p class="hero-beranda__ket">
                Sistem Pengelolaan Kompensasi Mahasiswa (SIPKOM) Jurusan Teknik Informatika Politeknik
                Negeri Bengkalis dirancang untuk membantu pengelolaan data dan proses kompensasi mahasiswa
                secara lebih efektif, efisien, dan terintegrasi. Sebelumnya pencatatan dilakukan manual di
                kertas dengan verifikasi yang memakan waktu; kini administrasi lebih cepat, pengawasan
                lebih mudah, dan data lebih terkoordinasi.
            </p>

            <div class="hero-beranda__aksi">
                <a href="#pesan" class="btn btn--solid">Kirim Pesan ke Admin</a>
                <a href="#cara-kerja" class="hero-beranda__tombol-garis">Lihat Cara Kerja</a>
            </div>

            <img src="{{ asset('images/logo-sipkom-besar.webp') }}" alt="" class="hero-beranda__logo-besar" aria-hidden="true" width="600" height="535">
        </div>
    </div>

    <figure class="hero-beranda__foto">
        <img src="{{ asset('images/hero.webp') }}" alt="Mahasiswa di depan gedung Politeknik Negeri Bengkalis" width="1224" height="816" loading="lazy" decoding="async">
    </figure>

    @include('partials.kontak-hero')
</section>

{{-- ===== BAGIAN 2: Cara kerja singkat ===== --}}
<section class="bagian tentang-cara" id="cara-kerja">
    <div class="kontainer">
        <h2 class="judul">BAGAIMANA SIPKOM BEKERJA</h2>
        <p class="subjudul">Empat langkah dari data SIAKAD sampai form kompensasi selesai.</p>

        <ol class="tentang-langkah">
            <li class="tentang-langkah__item" data-muncul>
                <span class="tentang-langkah__nomor">1</span>
                <h3>Impor data</h3>
                <p>Dosen wali mengunggah PDF hasil SIAKAD. Sistem membaca jam alpa dan membuat akun mahasiswa otomatis.</p>
            </li>
            <li class="tentang-langkah__item" data-muncul>
                <span class="tentang-langkah__nomor">2</span>
                <h3>Ajukan lokasi</h3>
                <p>Mahasiswa melihat lokasi kompensasi yang dibuka pengawas, lalu mengajukan diri sesuai kuota yang tersedia.</p>
            </li>
            <li class="tentang-langkah__item" data-muncul>
                <span class="tentang-langkah__nomor">3</span>
                <h3>Catat realisasi</h3>
                <p>Pengawas menerima pengajuan dan mencatat jam kerja beserta bukti foto. Sisa jam langsung berkurang.</p>
            </li>
            <li class="tentang-langkah__item" data-muncul>
                <span class="tentang-langkah__nomor">4</span>
                <h3>Form kompensasi</h3>
                <p>Setelah sisa jam 0, mahasiswa dapat mengunduh form kompensasi dan dosen wali memantau melalui laporannya.</p>
            </li>
        </ol>
    </div>
</section>

{{-- ===== BAGIAN 3: Kontak dan formulir pesan ke admin ===== --}}
<section class="konsultasi konsultasi--tentang" id="pesan">
    <div class="konsultasi__isi kontainer">
        <div class="konsultasi__teks">
            <h2>Ada pertanyaan?<br>Kirim pesan ke admin<br>Kami siap membantu</h2>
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
                    <a href="tel:{{ preg_replace('/\s+/', '', config('sipkom.kontak.telepon')) }}" class="kontak__tautan">{{ config('sipkom.kontak.telepon') }}</a>
                </li>
                <li>
                    <svg class="kontak__ikon" viewBox="0 0 24 24" aria-hidden="true"><path d="M4 4h16a2 2 0 0 1 2 2v12a2 2 0 0 1-2 2H4a2 2 0 0 1-2-2V6a2 2 0 0 1 2-2z"/><polyline points="22,6 12,13 2,6"/></svg>
                    <a href="mailto:{{ config('sipkom.kontak.email') }}" class="kontak__tautan">{{ config('sipkom.kontak.email') }}</a>
                </li>
            </ul>

            <div class="tentang-signature">
                <span class="tentang-signature__inisial" aria-hidden="true">AF</span>
                <div>
                    <span class="tentang-signature__label">Dirancang &amp; dikembangkan oleh</span>
                    <strong>Adelia Fitriyani</strong>
                    <span class="tentang-signature__meta">Rekayasa Perangkat Lunak &middot; {{ date('Y') }}</span>
                </div>
            </div>
        </div>

        <div class="konsultasi__form">
            <h3>Pesan ke admin</h3>

            @php
                // old() bisa berisi array bila permintaan dibuat manual; jangan sampai
                // view gagal saat menampilkan kembali isian yang tidak valid.
                $emailLama = is_string(old('email')) ? old('email') : '';
                $pertanyaanLama = is_string(old('pertanyaan')) ? old('pertanyaan') : '';
            @endphp

            {{-- Pesan berhasil setelah kirim --}}
            @if (session('sukses'))
                <p class="notif notif--sukses" role="status">{{ session('sukses') }}</p>
            @endif

            <form action="{{ route('konsultasi.kirim') }}" method="POST" novalidate>
                @csrf
                <label class="sr-only" for="email">Email</label>
                <input type="email" id="email" name="email" value="{{ $emailLama }}"
                       placeholder="Masukkan email Anda di sini..." maxlength="100"
                       autocomplete="email" inputmode="email" required
                       @error('email') aria-invalid="true" aria-describedby="email-galat" @enderror>
                @error('email') <span class="galat" id="email-galat" role="alert">{{ $message }}</span> @enderror

                <label class="sr-only" for="pertanyaan">Pertanyaan</label>
                <textarea id="pertanyaan" name="pertanyaan" rows="4" maxlength="1000"
                          placeholder="Tulis pertanyaan Anda..." required
                          @error('pertanyaan') aria-invalid="true" aria-describedby="pertanyaan-galat" @enderror>{{ $pertanyaanLama }}</textarea>
                @error('pertanyaan') <span class="galat" id="pertanyaan-galat" role="alert">{{ $message }}</span> @enderror
                <span class="konsultasi__hitung" data-hitung-pertanyaan aria-hidden="true">{{ mb_strlen($pertanyaanLama) }}/1000</span>

                <button type="submit" class="btn btn--solid btn--penuh" data-kirim>Kirim</button>
            </form>
        </div>
    </div>
</section>

@endsection

@push('js')
    <script src="{{ aset('js/tentang.js') }}"></script>
@endpush
