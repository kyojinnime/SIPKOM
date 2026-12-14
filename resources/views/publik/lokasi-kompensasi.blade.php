{{-- Lokasi Kompensasi publik: daftar ruang dan ketersediaannya. Hanya informasi. --}}
@extends('layouts.app')

@section('judul', 'Lokasi Kompensasi')
@section('deskripsi', 'Informasi ruang dan pengawas kompensasi yang tersedia di Jurusan Teknik Informatika Politeknik Negeri Bengkalis, lengkap dengan sisa slot terbaru.')

@push('css')
    <link rel="stylesheet" href="{{ aset('css/kelola-akun.css') }}">
    <link rel="stylesheet" href="{{ aset('css/lokasi-kompensasi.css') }}">
@endpush

@section('konten')
<section class="kelola-kepala">
    <div class="kontainer">
        <h1>Lokasi Kompensasi</h1>
        <p>
            @guest
                Temukan ruang yang sedang dibuka pengawas di Jurusan Teknik Informatika.
                Masuk sebagai mahasiswa untuk mengajukan kompensasi.
            @else
                Halaman ini hanya untuk melihat. Pengajuan dilakukan oleh mahasiswa.
            @endguest
        </p>

        <div class="ringkas">
            <div class="ringkas__item">
                <span class="ringkas__angka">{{ $ringkasan['tersedia'] }}</span>
                <span class="ringkas__label">Tersedia</span>
            </div>
            <div class="ringkas__item">
                <span class="ringkas__angka">{{ $ringkasan['penuh'] }}</span>
                <span class="ringkas__label">Penuh</span>
            </div>
            <div class="ringkas__item">
                <span class="ringkas__angka">{{ $ringkasan['tutup'] }}</span>
                <span class="ringkas__label">Tutup</span>
            </div>
            <div class="ringkas__item">
                <span class="ringkas__angka">{{ $ringkasan['slot'] }}</span>
                <span class="ringkas__label">Slot tersisa</span>
            </div>
        </div>

        @if ($ringkasan['total'] > 0)
            @include('kompen.partials.meter', [
                'persen' => (int) round($ringkasan['tersedia'] / $ringkasan['total'] * 100),
                'teks' => $ringkasan['tersedia'].' dari '.$ringkasan['total'].' ruang sedang dibuka',
            ])
        @endif
    </div>
</section>

<section class="lokasi-isi">
    <div class="kontainer">
        @if ($ruang->isEmpty())
            <div class="lokasi-kosong lokasi-kosong--panel">
                <span class="lokasi-kosong__ikon" aria-hidden="true">
                    <svg viewBox="0 0 24 24"><path d="M3 21h18"/><path d="M5 21V7l7-4 7 4v14"/><path d="M9 9h.01M9 13h.01M9 17h.01M15 9h.01M15 13h.01M15 17h.01"/></svg>
                </span>
                <h2>Belum ada ruang kompensasi</h2>
                <p>Ruang akan tampil di sini setelah admin menambahkannya dan pengawas membuka sesi.</p>
                <a href="{{ route('publik.data') }}" class="btn btn--solid btn--kecil">Lihat Data Kompensasi</a>
            </div>
        @else
            <div class="lokasi-alat" data-lokasi-alat hidden>
                <label class="lokasi-cari">
                    <span class="sr-only">Cari ruang, pengawas, atau jenis pekerjaan</span>
                    <svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="11" cy="11" r="7"/><path d="m20 20-3.5-3.5"/></svg>
                    <input type="search" data-lokasi-cari maxlength="50" autocomplete="off"
                           placeholder="Cari ruang atau pengawas...">
                </label>

                <div class="lokasi-filter" role="group" aria-label="Saring ruang berdasarkan status">
                    <button type="button" class="lokasi-filter__tombol is-aktif" data-lokasi-filter="semua" aria-pressed="true">
                        Semua <span>{{ $ringkasan['total'] }}</span>
                    </button>
                    <button type="button" class="lokasi-filter__tombol" data-lokasi-filter="tersedia" aria-pressed="false">
                        Tersedia <span>{{ $ringkasan['tersedia'] }}</span>
                    </button>
                    <button type="button" class="lokasi-filter__tombol" data-lokasi-filter="penuh" aria-pressed="false">
                        Penuh <span>{{ $ringkasan['penuh'] }}</span>
                    </button>
                    <button type="button" class="lokasi-filter__tombol" data-lokasi-filter="tutup" aria-pressed="false">
                        Tutup <span>{{ $ringkasan['tutup'] }}</span>
                    </button>
                </div>
            </div>

            <p class="lokasi-hasil" data-lokasi-hasil aria-live="polite" hidden></p>

            <div class="lokasi-grid" data-lokasi-grid>
                @foreach ($ruang as $r)
                    <article class="lokasi-kartu lokasi-kartu--{{ $r['status'] }} {{ $r['foto_kartu'] ? '' : 'lokasi-kartu--tanpa-foto' }}"
                             data-lokasi-kartu
                             data-status="{{ $r['status'] }}"
                             data-cari="{{ $r['cari'] }}">
                        <div class="lokasi-kartu__media">
                            @if ($r['foto_kartu'])
                                <img src="{{ $r['foto_kartu'] }}"
                                     alt="Foto ruang {{ $r['ruang']->nama_ruang }}"
                                     width="640" height="400" loading="lazy" decoding="async">
                            @else
                                <span class="lokasi-kartu__media-kosong" aria-hidden="true">
                                    <svg viewBox="0 0 24 24"><path d="M3 21h18"/><path d="M5 21V7l7-4 7 4v14"/><path d="M9 9h.01M9 13h.01M9 17h.01M15 9h.01M15 13h.01M15 17h.01"/></svg>
                                </span>
                            @endif

                            <span class="lokasi-kartu__status lokasi-kartu__status--{{ $r['status'] }}">
                                <span aria-hidden="true"></span>{{ $r['label_status'] }}
                            </span>
                        </div>

                        <div class="lokasi-kartu__isi">
                            <div class="lokasi-kartu__kepala">
                                <h2>{{ $r['ruang']->nama_ruang }}</h2>
                                <p class="lokasi-kartu__pengawas">
                                    <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"/><circle cx="12" cy="7" r="4"/></svg>
                                    <span>{{ $r['ruang']->pengawas?->nama_pengawas ?? 'Pengawas belum ditentukan' }}</span>
                                    @if ($r['ruang']->pengawasKedua)
                                        <span class="lokasi-kartu__pengawas-kedua" title="Pengawas kedua">&amp; {{ $r['ruang']->pengawasKedua->nama_pengawas }}</span>
                                    @endif
                                </p>
                            </div>

                            @if ($r['ruang']->deskripsi)
                                <p class="lokasi-kartu__deskripsi">{{ $r['ruang']->deskripsi }}</p>
                            @endif

                            @if (!empty($r['ruang']->jenis_pekerjaan))
                                <ul class="lokasi-tag" aria-label="Jenis pekerjaan">
                                    @foreach ((array) $r['ruang']->jenis_pekerjaan as $tag)
                                        <li>{{ $tag }}</li>
                                    @endforeach
                                </ul>
                            @endif

                            <div class="lokasi-kartu__ketersediaan">
                                @if ($r['status'] !== 'tutup')
                                    <div class="lokasi-kartu__meter-teks">
                                        <span>{{ $r['terpakai'] }} / {{ $r['kuota'] }} slot terisi</span>
                                        <strong>{{ $r['sisa'] }} tersisa</strong>
                                    </div>
                                    <progress class="lokasi-kartu__progress" value="{{ $r['terpakai'] }}"
                                              max="{{ max(1, $r['kuota']) }}"
                                              aria-label="Slot terisi di {{ $r['ruang']->nama_ruang }}">
                                        {{ $r['terpakai'] }} dari {{ $r['kuota'] }}
                                    </progress>
                                    @if ($r['status'] === 'tersedia')
                                        <p class="lokasi-kartu__dibuka">
                                            Dibuka {{ $r['ruang']->sesiTerbuka?->dibuka_pada?->format('d/m/Y H:i') }}
                                        </p>
                                    @else
                                        <p class="lokasi-kartu__alasan">{{ $r['alasan'] }}</p>
                                    @endif
                                @else
                                    <p class="lokasi-kartu__alasan">{{ $r['alasan'] }}</p>
                                @endif
                            </div>

                            @if ($r['status'] === 'tersedia')
                                <div class="lokasi-kartu__kaki">
                                    @guest
                                        <a href="{{ route('login') }}" class="btn btn--solid btn--kecil btn--penuh">Login untuk mengajukan</a>
                                    @else
                                        <span class="lokasi-kartu__nonaktif">Pengajuan dilakukan mahasiswa</span>
                                    @endguest
                                </div>
                            @endif
                        </div>
                    </article>
                @endforeach
            </div>

            <div class="lokasi-kosong" data-lokasi-kosong hidden>
                <span class="lokasi-kosong__ikon" aria-hidden="true">
                    <svg viewBox="0 0 24 24"><circle cx="11" cy="11" r="7"/><path d="m20 20-3.5-3.5"/><path d="M8 11h6"/></svg>
                </span>
                <h2>Ruang tidak ditemukan</h2>
                <p>Coba kata kunci lain atau tampilkan semua ruang yang tersedia.</p>
                <button type="button" class="btn btn--solid btn--kecil" data-lokasi-reset>Tampilkan semua ruang</button>
            </div>
        @endif
    </div>
</section>
@endsection

@push('js')
    <script src="{{ aset('js/lokasi-kompensasi.js') }}"></script>
@endpush
