{{-- Galeri Kompensasi publik: dokumentasi dari bukti unggahan pengawas. Satu kartu per pencatatan. --}}
@extends('layouts.app')

@section('judul', 'Galeri Kompensasi')
@section('deskripsi', 'Dokumentasi pelaksanaan kompensasi mahasiswa Jurusan Teknik Informatika Politeknik Negeri Bengkalis: bukti kegiatan yang sudah selesai dan divalidasi pengawas.')

@push('css')
    <link rel="stylesheet" href="{{ aset('css/kelola-akun.css') }}">
    <link rel="stylesheet" href="{{ aset('css/beranda.css') }}">
    <link rel="stylesheet" href="{{ aset('css/galeri-kompensasi.css') }}">
@endpush

@section('konten')
<section class="kelola-kepala">
    <div class="kontainer">
        <h1>Galeri Kompensasi</h1>
        <p>
            Jejak nyata pelaksanaan kompensasi mahasiswa. Setiap foto berasal dari bukti
            yang diunggah pengawas setelah kegiatan selesai dan divalidasi.
        </p>

        <div class="ringkas">
            <div class="ringkas__item">
                <span class="ringkas__angka">{{ $ringkasan['dokumentasi'] }}</span>
                <span class="ringkas__label">Dokumentasi tervalidasi</span>
            </div>
            <div class="ringkas__item">
                <span class="ringkas__angka">{{ $ringkasan['ruang'] }}</span>
                <span class="ringkas__label">Ruang terdokumentasi</span>
            </div>
            <div class="ringkas__item">
                <span class="ringkas__angka">{{ number_format($ringkasan['jam'], 0, ',', '.') }}</span>
                <span class="ringkas__label">Jam kompensasi</span>
            </div>
            <div class="ringkas__item">
                <span class="ringkas__angka">{{ $ringkasan['foto'] }}</span>
                <span class="ringkas__label">Foto bukti</span>
            </div>
        </div>
    </div>
</section>

<section class="galeri-isi">
    <div class="kontainer">
        <div class="galeri-alat">
            <p class="galeri-alat__ket">
                <strong>{{ $galeri->total() }}</strong> dokumentasi{{ $ruangTerpilih ? ' di ruang ini' : '' }}
            </p>

            {{-- Sedikit ruang dan nama pendek: chip. Selain itu: dropdown agar panel tidak memanjang. --}}
            @if ($ruang->isNotEmpty())
                @php
                    $ruangCocok = $ruang->contains(fn ($r) => (int) $r->id === (int) $ruangTerpilih);
                    $chipCukup = $ruang->count() <= 4
                        && $ruang->max(fn ($r) => mb_strlen($r->nama_ruang)) <= 30
                        && $ruang->sum(fn ($r) => mb_strlen($r->nama_ruang)) <= 80;
                @endphp

                @if ($chipCukup)
                    <div class="galeri-filter" role="group" aria-label="Saring dokumentasi berdasarkan ruang">
                        <a href="{{ route('publik.galeri') }}"
                           class="galeri-chip {{ $ruangCocok ? '' : 'is-aktif' }}"
                           @if (!$ruangCocok) aria-current="page" @endif>
                            Semua
                        </a>
                        @foreach ($ruang as $r)
                            <a href="{{ route('publik.galeri', ['ruang' => $r->id]) }}"
                               class="galeri-chip {{ (int) $ruangTerpilih === (int) $r->id ? 'is-aktif' : '' }}"
                               aria-label="{{ $r->nama_ruang }}, {{ $r->jumlah }} dokumentasi"
                               @if ((int) $ruangTerpilih === (int) $r->id) aria-current="page" @endif>
                                {{ $r->nama_ruang }}
                                <span class="galeri-chip__jumlah" aria-hidden="true">{{ $r->jumlah }}</span>
                            </a>
                        @endforeach
                    </div>
                @else
                    <form method="GET" action="{{ route('publik.galeri') }}" class="galeri-saring">
                        <label for="galeri-ruang" class="sr-only">Saring berdasarkan ruang</label>
                        <select name="ruang" id="galeri-ruang" class="galeri-saring__pilih" data-galeri-saring>
                            <option value="">Semua ruang</option>
                            @foreach ($ruang as $r)
                                <option value="{{ $r->id }}" @selected((int) $ruangTerpilih === (int) $r->id)>
                                    {{ $r->nama_ruang }} ({{ $r->jumlah }})
                                </option>
                            @endforeach
                        </select>
                        <button type="submit" class="btn btn--solid btn--kecil galeri-saring__tombol">Terapkan</button>
                    </form>
                @endif
            @endif
        </div>

        @if ($galeri->isEmpty())
            <div class="galeri-kosong">
                <span class="galeri-kosong__ikon" aria-hidden="true">
                    <svg viewBox="0 0 24 24">
                        <rect x="3" y="5" width="18" height="14" rx="2"/>
                        <circle cx="8.5" cy="10" r="1.5"/>
                        <path d="m21 15-4.5-4.5L9 18"/>
                    </svg>
                </span>
                <h2>
                    @if ($ruangTerpilih)
                        Belum ada dokumentasi di ruang ini
                    @elseif ($galeri->currentPage() > 1)
                        Halaman ini tidak berisi dokumentasi
                    @else
                        Belum ada dokumentasi kompensasi
                    @endif
                </h2>
                <p>
                    @if ($ruangTerpilih)
                        Pilih ruang lain atau tampilkan semua dokumentasi yang sudah tervalidasi.
                    @elseif ($galeri->currentPage() > 1)
                        Halaman yang diminta melewati jumlah dokumentasi yang tersedia.
                    @else
                        Dokumentasi akan muncul di sini setelah pengawas mencatat realisasi dan buktinya tervalidasi.
                    @endif
                </p>
                @if ($ruangTerpilih)
                    <a href="{{ route('publik.galeri') }}" class="btn btn--solid btn--kecil">Tampilkan semua ruang</a>
                @elseif ($galeri->currentPage() > 1)
                    <a href="{{ route('publik.galeri') }}" class="btn btn--solid btn--kecil">Kembali ke halaman pertama</a>
                @endif
            </div>
        @else
            @php
                // Dua pencatatan: tampilkan berdampingan agar tidak ada kartu yatim.
                // Lebih dari dua: satu pencatatan terbaru menjadi panggung, sisanya grid.
                $items = $galeri->getCollection();
                $dua = $items->count() === 2;
                $panggung = $items->count() > 2 ? $items->first() : null;
                $sisa = $panggung ? $items->slice(1) : $items;
            @endphp

            <div class="galeri-koleksi">
                <div class="galeri-judul">
                    <h2>Arsip dokumentasi</h2>
                    <p>Klik foto untuk memperbesar</p>
                </div>

                @if ($panggung)
                    <div class="galeri-panggung">
                        @include('partials.kartu-galeri', ['g' => $panggung, 'prioritas' => true, 'unggulan' => true, 'aksi' => true, 'i' => 0])
                    </div>
                @endif

                <div class="galeri-grid {{ $dua ? 'galeri-grid--dua' : '' }}">
                    @foreach ($sisa as $g)
                        @include('partials.kartu-galeri', [
                            'g' => $g,
                            'prioritas' => ! $panggung,
                            'unggulan' => false,
                            'aksi' => true,
                            'i' => $loop->index + ($panggung ? 1 : 0),
                        ])
                    @endforeach
                </div>

                {{-- Navigasi halaman galeri --}}
                <div class="galeri-halaman">
                    {{ $galeri->links() }}
                </div>
            </div>
        @endif
    </div>
</section>
@endsection

@push('js')
    <script src="{{ aset('js/galeri.js') }}"></script>
@endpush
