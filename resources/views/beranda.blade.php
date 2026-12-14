@extends('layouts.app')

@section('judul', 'Beranda')

@push('css')
    <link rel="stylesheet" href="{{ aset('css/beranda.css') }}">
@endpush

@section('konten')

{{-- ===== BAGIAN 1: Hero (memakai template desain klien) ===== --}}
<section class="hero-beranda">
    <div class="hero-beranda__isi">
        <div class="hero-beranda__teks">
            <div class="hero-beranda__kepala">
                <div class="hero-beranda__judul">
                    <h1>SIPKOM</h1>
                    <h2>SISTEM PENGELOLAAN KOMPENSASI MAHASISWA</h2>
                </div>
                <img src="{{ asset('images/logo-polbeng-full.png') }}" alt="Politeknik Negeri Bengkalis" class="hero-beranda__polbeng">
            </div>

            <p class="hero-beranda__ket">Sistem Pengelola Kompensasi Mahasiswa (SIPKOM) Jurusan Teknik Informatika Politeknik Negeri Bengkalis merupakan sebuah sistem informasi yang dirancang untuk membantu pengelolaan data dan proses kompensasi mahasiswa secara lebih efektif, efisien, dan terintegrasi.</p>

            <div class="hero-beranda__aksi">
                <a href="#cek-jam" class="btn btn--solid">Cek Jam Kompensasi</a>
                <a href="#lokasi-kompen" class="hero-beranda__tombol-garis">Lihat Lokasi</a>
            </div>

            <img src="{{ asset('images/logo-sipkom-besar.png') }}" alt="" class="hero-beranda__logo-besar" aria-hidden="true">
        </div>
    </div>

    {{-- Foto dan bar kontak untuk layar kecil; di desktop keduanya sudah ada di gambar template --}}
    <figure class="hero-beranda__foto">
        <img src="{{ asset('images/hero.png') }}" alt="Mahasiswa di depan gedung Politeknik Negeri Bengkalis">
    </figure>

    @include('partials.kontak-hero')
</section>

{{-- ===== BAGIAN 2: Statistik kompensasi (dari database, periode aktif) ===== --}}
<section class="bagian statistik" id="statistik">
    <div class="kontainer">
        <h2 class="judul">KOMPENSASI MAHASISWA</h2>
        <p class="subjudul">
            Perhitungan Jumlah Mahasiswa Kompensasi
            {{-- Label mengikuti periode aktif, sama dengan sumber angka statistik di bawah --}}
            <span class="periode">
                @if ($periode)
                    (Semester {{ $periode->label() }})
                @else
                    (Periode kompensasi belum diatur)
                @endif
            </span>
        </p>

        <div class="statistik__grid">
            <div class="kartu-stat">
                <span class="kartu-stat__ikon" aria-hidden="true">
                    <svg viewBox="0 0 24 24"><path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M23 21v-2a4 4 0 0 0-3-3.87"/><path d="M16 3.13a4 4 0 0 1 0 7.75"/></svg>
                </span>
                <div class="kartu-stat__teks">
                    <h3>Jumlah Mahasiswa Kompensasi</h3>
                    <p>Mahasiswa</p>
                </div>
                <span class="kartu-stat__angka kartu-stat__angka--putih" data-statistik="{{ $statistik['total'] }}">{{ $statistik['total'] }}</span>
            </div>
            <div class="kartu-stat">
                <span class="kartu-stat__ikon" aria-hidden="true">
                    <svg viewBox="0 0 24 24"><path d="M22 11.08V12a10 10 0 1 1-5.93-9.14"/><polyline points="22 4 12 14.01 9 11.01"/></svg>
                </span>
                <div class="kartu-stat__teks">
                    <h3>Jumlah Mahasiswa Selesai Kompensasi</h3>
                    <p>Mahasiswa</p>
                </div>
                <span class="kartu-stat__angka kartu-stat__angka--hijau" data-statistik="{{ $statistik['selesai'] }}">{{ $statistik['selesai'] }}</span>
            </div>
            <div class="kartu-stat">
                <span class="kartu-stat__ikon" aria-hidden="true">
                    <svg viewBox="0 0 24 24"><circle cx="12" cy="12" r="10"/><polyline points="12 6 12 12 16 14"/></svg>
                </span>
                <div class="kartu-stat__teks">
                    <h3>Jumlah Mahasiswa Belum Selesai Kompensasi</h3>
                    <p>Mahasiswa</p>
                </div>
                <span class="kartu-stat__angka kartu-stat__angka--merah" data-statistik="{{ $statistik['belum'] }}">{{ $statistik['belum'] }}</span>
            </div>
        </div>
    </div>
</section>

{{-- ===== BAGIAN 3: Cek jam kompensasi, hasil muncul di halaman Data Kompensasi ===== --}}
<section class="cek" id="cek-jam">
    <div class="cek__isi kontainer">
        <h2>CEK JUMLAH JAM KOMPENSASIMU</h2>
        <p>Segera cek jumlah jam kompensasimu, dan laksanakan kompensasi pada laboratorium / ruangan yang tersedia.</p>

        {{-- Mengirim GET ke halaman Data Kompensasi; hasil pencarian tampil di sana --}}
        <form action="{{ route('publik.data') }}" method="GET" class="cek__form" role="search">
            @if ($daftarKelas->isNotEmpty())
                <label class="sr-only" for="kelas">Kelas</label>
                <select id="kelas" name="kelas">
                    <option value="">Semua Kelas</option>
                    @foreach ($daftarKelas as $id => $nama)
                        <option value="{{ $id }}" @selected($kelasTerpilih === (int) $id)>{{ $nama }}</option>
                    @endforeach
                </select>
            @endif

            <label class="sr-only" for="q">NIM atau nama mahasiswa</label>
            <input type="search" id="q" name="q" value="{{ $q }}" maxlength="50"
                   placeholder="Masukkan NIM atau Nama Mahasiswa" autocomplete="off">

            <button type="submit" class="cek__tombol">
                <svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="11" cy="11" r="7"/><path d="m20 20-3.5-3.5"/></svg>
                <span>Cari</span>
            </button>
        </form>
    </div>
</section>

{{-- ===== BAGIAN 4: Lokasi kompen (di atas galeri, sesuai catatan UAT) ===== --}}
<section class="bagian lokasi" id="lokasi-kompen">
    <div class="kontainer">
        <div class="lokasi__kepala">
            <div>
                <h2 class="judul judul--kiri">LOKASI KOMPENSASI</h2>
                <p class="lokasi__ket">Pilih ruang yang sedang dibuka pengawas, lalu ajukan kompensasi.</p>
            </div>
            <a href="{{ auth()->check() && auth()->user()->role === 'mahasiswa' ? route('mahasiswa.lokasi') : route('publik.lokasi') }}" class="btn btn--solid btn--kecil">Lihat Semua</a>
        </div>

        @if ($lokasi->isEmpty())
            <p class="pesan-kosong">Belum ada lokasi kompensasi yang terdaftar.</p>
        @else
            <div class="carousel" data-carousel>
                <button type="button" class="carousel__panah carousel__panah--kiri" data-carousel-prev aria-label="Geser ke kiri">&lsaquo;</button>

                <div class="carousel__jalur" data-carousel-jalur>
                    @foreach ($lokasi as $r)
                        @php
                            $sesi = $r->sesiTerbuka;
                            $dipakai = $sesi ? $sesi->pengajuanAktif->count() : 0;
                            $kuota = $sesi?->kuota;
                            $penuh = $kuota !== null && $kuota > 0 && $dipakai >= $kuota;
                            $siap = $r->status_tersedia && $sesi !== null && !$penuh;
                        @endphp
                        <article class="kartu-lokasi {{ $r->url_foto ? '' : 'kartu-lokasi--tanpa-foto' }}">
                            @if ($r->url_foto)
                                <img src="{{ $r->url_foto }}" alt="" class="kartu-lokasi__foto" loading="lazy" width="400" height="300">
                            @endif

                            <div class="kartu-lokasi__lapisan">
                                <span class="status {{ $siap ? 'status--ada' : 'status--penuh' }}">
                                    {{ $siap ? 'Tersedia' : ($penuh ? 'Penuh' : 'Tutup') }}
                                </span>

                                <div class="kartu-lokasi__bawah">
                                    <h3>{{ $r->nama_ruang }}</h3>

                                    @if ($r->deskripsi)
                                        <p class="kartu-lokasi__deskripsi">{{ $r->deskripsi }}</p>
                                    @endif

                                    @if (!empty($r->jenis_pekerjaan))
                                        <ul>
                                            @foreach (array_slice((array) $r->jenis_pekerjaan, 0, 3) as $kerja)
                                                <li>{{ $kerja }}</li>
                                            @endforeach
                                        </ul>
                                    @endif

                                    <p class="kartu-lokasi__meta">
                                        @if ($r->pengawas)
                                            <span>Pengawas: {{ $r->pengawas->nama_pengawas }}</span>
                                        @endif
                                        @if ($kuota !== null && $kuota > 0)
                                            <span>Kuota: {{ $dipakai }}/{{ $kuota }} mahasiswa</span>
                                        @elseif ($sesi === null)
                                            <span>Belum dibuka pengawas</span>
                                        @endif
                                    </p>

                                    {{-- Tombol mengikuti peran: tamu diarahkan login, mahasiswa ke halaman pengajuan,
                                         peran lain hanya melihat. Ruang yang belum siap tidak bisa diajukan. --}}
                                    @if (! $siap)
                                        <button type="button" class="btn btn--kecil" disabled>Belum tersedia</button>
                                    @else
                                        @guest
                                            <a href="{{ route('login') }}" class="btn btn--solid btn--kecil">Login untuk mengajukan</a>
                                        @endguest
                                        @auth
                                            @if (auth()->user()->role === 'mahasiswa')
                                                <a href="{{ route('mahasiswa.lokasi') }}" class="btn btn--solid btn--kecil">Lokasi Kompensasi</a>
                                            @else
                                                <span class="kartu-lokasi__catatan">Pengajuan dilakukan mahasiswa</span>
                                            @endif
                                        @endauth
                                    @endif
                                </div>
                            </div>
                        </article>
                    @endforeach
                </div>

                <button type="button" class="carousel__panah carousel__panah--kanan" data-carousel-next aria-label="Geser ke kanan">&rsaquo;</button>
            </div>

            {{-- Indikator posisi carousel; hanya tampil bila kartu perlu digeser --}}
            <div class="carousel__progres" data-carousel-progres aria-hidden="true" hidden><span></span></div>
        @endif
    </div>
</section>

{{-- ===== BAGIAN 5: Galeri kompensasi (cuplikan; halaman lengkap ada di menu) ===== --}}
<section class="bagian galeri" id="galeri">
    <div class="kontainer">
        <h2 class="judul">GALERI KOMPENSASI</h2>
        <p class="subjudul">Dokumentasi pelaksanaan kompensasi yang diunggah pengawas.</p>

        @if ($galeri->isEmpty())
            <p class="pesan-kosong">Belum ada dokumentasi kompensasi.</p>
        @else
            <div class="galeri__grid galeri__grid--beranda">
                @foreach ($galeri as $g)
                    @include('partials.kartu-galeri', ['g' => $g])
                @endforeach
            </div>

            {{-- Halaman Galeri Kompensasi berisi seluruh pencatatan, bukan hanya enam terbaru --}}
            <div class="galeri__kaki">
                <a href="{{ route('publik.galeri') }}" class="btn btn--solid btn--kecil">Lihat Semua Galeri</a>
            </div>
        @endif
    </div>
</section>

{{-- ===== BAGIAN 6: Ajakan ke halaman Tentang SIPKOM ===== --}}
<section class="bagian ajakan">
    <div class="kontainer ajakan__isi">
        <div class="ajakan__teks">
            <h2>Butuh konsultasi atau punya pertanyaan?</h2>
            <p>Baca penjelasan sistem dan kirim pesan langsung ke admin SIPKOM.</p>
        </div>
        <a href="{{ route('tentang') }}#pesan" class="btn btn--solid">
            <span>Tentang SIPKOM</span>
            <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M5 12h14"/><path d="m13 6 6 6-6 6"/></svg>
        </a>
    </div>
</section>

@endsection

@push('js')
    <script src="{{ aset('js/beranda.js') }}"></script>
    <script src="{{ aset('js/galeri.js') }}"></script>
@endpush
