{{-- Data Kompensasi publik: hanya untuk dilihat. Tanpa form, tanpa tombol ubah/hapus. --}}
@extends('layouts.app')

@section('judul', 'Data Kompensasi')

@push('css')
    <link rel="stylesheet" href="{{ aset('css/kelola-akun.css') }}">
    <link rel="stylesheet" href="{{ aset('css/data-kompen.css') }}">
    <link rel="stylesheet" href="{{ aset('css/pratinjau.css') }}">
@endpush

@push('js')
    <script src="{{ aset('js/saring.js') }}"></script>
@endpush

@section('konten')
<section class="kelola-kepala">
    <div class="kontainer">
        @if ($adaPencarian)
            <a href="{{ route('beranda') }}#cek-jam" class="kembali">&lsaquo; Kembali ke Beranda</a>
        @endif

        <h1>Data Kompensasi</h1>
        <p>
            @if ($q !== '' || $kelasId)
                Hasil pencarian
                @if ($q !== '')<strong>&ldquo;{{ $q }}&rdquo;</strong>@endif
                @if ($kelasId) pada kelas <strong>{{ $daftarKelas[$kelasId] ?? '-' }}</strong>@endif
                {{ $periode ? '— periode '.ucfirst($periode->semester).' '.$periode->tahun_ajaran.'.' : '.' }}
            @else
                Daftar mahasiswa yang berkewajiban kompensasi
                {{ $periode ? 'pada periode '.ucfirst($periode->semester).' '.$periode->tahun_ajaran.'.' : '.' }}
            @endif
        </p>

        @if ($kartu)
            <div class="ringkas">
                <div class="ringkas__item"><span class="ringkas__angka">{{ $kartu['total'] }}</span><span class="ringkas__label">Mahasiswa berkompensasi</span></div>
                <div class="ringkas__item"><span class="ringkas__angka">{{ $kartu['selesai'] }}</span><span class="ringkas__label">Selesai</span></div>
                <div class="ringkas__item"><span class="ringkas__angka">{{ $kartu['belum'] }}</span><span class="ringkas__label">Belum selesai</span></div>
                <div class="ringkas__item"><span class="ringkas__angka">{{ $kartu['sisa'] }}</span><span class="ringkas__label">Total sisa jam</span></div>
            </div>
        @endif
    </div>
</section>

<section class="kelola">
    <div class="kontainer">
        <div class="panel">
            @if (! $kartu)
                <p class="kosong">{{ $pesan }}</p>
            @else
                {{-- Penyaring: hanya kelas dan pencarian, karena kedua hal ini tidak mengubah data --}}
                <form method="GET" action="{{ route('publik.data') }}" class="saring" data-form-saring>
                    {{-- Ukuran halaman ikut terbawa saat filter berubah --}}
                    <input type="hidden" name="per_page" value="{{ $perHalaman }}">

                    <label class="pilih">
                        <span class="sr-only">Kelas</span>
                        <select name="kelas" data-otomatis>
                            <option value="">Pilih Kelas</option>
                            @foreach ($daftarKelas as $id => $nama)
                                <option value="{{ $id }}" @selected($kelasId === $id)>{{ $nama }}</option>
                            @endforeach
                        </select>
                    </label>

                    <label class="cari">
                        <span class="sr-only">Cari NIM atau nama mahasiswa</span>
                        <svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="11" cy="11" r="7"/><path d="m20 20-3.5-3.5"/></svg>
                        <input type="search" name="q" value="{{ $q }}" maxlength="50" placeholder="Masukkan NIM atau Nama Mahasiswa" autocomplete="off">
                    </label>

                    <button type="submit" class="btn btn--solid btn--kecil">Cari</button>

                    @if ($adaPencarian)
                        <a href="{{ route('publik.data', $perHalaman === min($ukuranHalaman) ? [] : ['per_page' => $perHalaman]) }}" class="saring__reset">Reset filter</a>
                    @endif
                </form>

                @error('form')
                    <p class="galat-umum" role="alert">{{ $message }}</p>
                @enderror

                @if ($daftar->isEmpty())
                    <p class="kosong kosong--cari">{{ $pesan ?? 'Tidak ada mahasiswa yang cocok dengan filter ini.' }}</p>
                @else
                    <div class="kompen-tabel kompen-tabel--publik">
                        <div class="daftar-kepala" aria-hidden="true">
                            <span>No</span><span>Nama Mahasiswa</span><span>Kelas</span><span>Jam Kompensasi</span><span>Progres</span><span>Status</span><span>Form</span>
                        </div>

                        <ul class="daftar daftar--kompen">
                            @foreach ($daftar as $i)
                                <li class="baris">
                                    <span class="nomor">{{ ($halaman - 1) * $perHalaman + $loop->index + 1 }}</span>

                                    {{-- Identitas: nama dan NIM disamarkan, tanpa tautan ke detail --}}
                                    <div class="identitas">
                                        <span class="avatar" aria-hidden="true">{{ mb_strtoupper(mb_substr($i['nama'], 0, 1)) }}</span>
                                        <div class="identitas__teks">
                                            <span class="identitas__nama">{{ $i['nama'] }}</span>
                                            <span class="identitas__email">{{ $i['nim'] }}</span>
                                        </div>
                                    </div>

                                    <div class="meta kol-kelas">
                                        <span class="lbl">Kelas</span>
                                        <strong>{{ $i['kelas'] }}</strong>
                                    </div>

                                    <div class="kol-jam">
                                        <span class="lbl">Jam Kompensasi</span>
                                        <strong>{{ $i['wajib'] }} jam</strong>
                                    </div>

                                    @php $persen = $i['wajib'] > 0 ? min(100, (int) round($i['terlaksana'] / $i['wajib'] * 100)) : 0; @endphp
                                    <div class="kol-progres">
                                        <div class="progres" role="progressbar" aria-valuemin="0" aria-valuemax="100"
                                             aria-valuenow="{{ $persen }}" aria-label="Progres kompensasi {{ $i['nama'] }}">
                                            <span class="progres__isi {{ $i['status'] === 'selesai' ? 'progres__isi--selesai' : '' }}"
                                                  style="width: {{ $persen }}%"></span>
                                        </div>
                                        <small>{{ $i['terlaksana'] }} dari {{ $i['wajib'] }} jam, sisa {{ $i['sisa'] }}</small>
                                    </div>

                                    <span class="lencana-kompen lencana-kompen--{{ $i['status'] }}">{{ $i['label'] }}</span>

                                    {{-- Form penyelesaian: hanya bila sisa jam mahasiswa ini 0 --}}
                                    <div class="tindakan tindakan--form">
                                        @if ($i['selesai'])
                                            @include('partials.tombol-unduh', [
                                                'url' => route('publik.form.pratinjau', $i['id']),
                                                'judul' => 'Pratinjau & unduh Form Pelaksanaan Kompensasi',
                                                'kelas' => 'btn--solid',
                                                'ikon' => 'dokumen',
                                                'teks' => 'Form',
                                            ])
                                        @else
                                            <span class="form-mati">Belum selesai</span>
                                        @endif
                                    </div>
                                </li>
                            @endforeach
                        </ul>
                    </div>

                    {{-- Kaki daftar: jumlah yang tampil dan pilihan ukuran halaman --}}
                    @php
                        $mulai = ($halaman - 1) * $perHalaman + 1;
                        $akhir = min($total, $halaman * $perHalaman);
                    @endphp
                    <div class="daftar-kaki">
                        <span class="daftar-kaki__info">Menampilkan {{ $mulai }}–{{ $akhir }} dari {{ $total }} mahasiswa</span>

                        <form method="GET" action="{{ route('publik.data') }}" class="halaman__ukuran" data-form-saring>
                            {{-- Filter yang sedang aktif tetap terpakai saat ukuran halaman diganti --}}
                            @foreach (request()->query() as $nama => $nilai)
                                @if ($nama !== 'page' && $nama !== 'per_page' && is_scalar($nilai))
                                    <input type="hidden" name="{{ $nama }}" value="{{ $nilai }}">
                                @endif
                            @endforeach

                            <label for="per-halaman">Baris per halaman</label>
                            <select id="per-halaman" name="per_page" data-otomatis>
                                @foreach ($ukuranHalaman as $n)
                                    <option value="{{ $n }}" @selected($perHalaman === $n)>{{ number_format($n, 0, ',', '.') }}</option>
                                @endforeach
                            </select>
                        </form>
                    </div>

                    {{-- Navigasi halaman: tautan biasa, tidak butuh JavaScript --}}
                    @if ($total > $perHalaman)
                        @php $terakhir = (int) ceil($total / $perHalaman); @endphp
                        <nav class="halaman" aria-label="Halaman daftar">
                            @if ($halaman <= 1)
                                <span class="halaman__tombol halaman__tombol--mati">&lsaquo; Sebelumnya</span>
                            @else
                                <a class="halaman__tombol" href="{{ request()->fullUrlWithQuery(['page' => $halaman - 1]) }}">&lsaquo; Sebelumnya</a>
                            @endif

                            <span class="halaman__info">Halaman {{ $halaman }} dari {{ $terakhir }}</span>

                            @if ($halaman >= $terakhir)
                                <span class="halaman__tombol halaman__tombol--mati">Berikutnya &rsaquo;</span>
                            @else
                                <a class="halaman__tombol" href="{{ request()->fullUrlWithQuery(['page' => $halaman + 1]) }}">Berikutnya &rsaquo;</a>
                            @endif
                        </nav>
                    @endif
                @endif
            @endif
        </div>
    </div>
</section>
@endsection
