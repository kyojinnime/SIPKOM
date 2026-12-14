{{-- Data Kompensasi periode lama: rekap PDF read-only, tidak mengubah kewajiban aktif. --}}
@extends('layouts.app')

@section('judul', 'Data Kompensasi - Rekap PDF')

@push('css')
    <link rel="stylesheet" href="{{ aset('css/kelola-akun.css') }}">
    <link rel="stylesheet" href="{{ aset('css/data-kompen.css') }}">
@endpush

@section('konten')

{{-- ===== Kepala: identitas periode + ringkasan rekap ===== --}}
<section class="kelola-kepala kelola-kepala--kompen">
    <div class="kontainer">
        <h1>Data Kompensasi</h1>
        <p>
            Rekap PDF <strong>{{ ucfirst($periode->semester) }} {{ $periode->tahun_ajaran }}</strong>.
            Data historis; total kewajiban aktif tidak berubah.
        </p>

        <div class="ringkas ringkas--kompen">
            <div class="ringkas__item">
                <span class="ringkas__angka">{{ $ringkas['mahasiswa'] }}</span>
                <span class="ringkas__label">Mahasiswa</span>
            </div>
            <div class="ringkas__item">
                <span class="ringkas__angka">{{ $ringkas['kelas'] }}</span>
                <span class="ringkas__label">Kelas</span>
            </div>
            <div class="ringkas__item">
                <span class="ringkas__angka">{{ $ringkas['jam'] }}</span>
                <span class="ringkas__label">Total jam PDF</span>
            </div>
            <div class="ringkas__item">
                <span class="ringkas__angka ringkas__angka--teks">
                    {{ $ringkas['terakhir']?->locale('id')->translatedFormat('j M Y, H:i') ?? '-' }}
                </span>
                <span class="ringkas__label">Import terakhir</span>
            </div>
        </div>
    </div>
</section>

<section class="kelola">
    <div class="kontainer">
        <div class="panel">

            <div class="detail__bar detail__judul">
                <div>
                    <h2>Rekap PDF</h2>
                    <p class="detail__teks">Satu baris per mahasiswa, memakai snapshot import terbaru.</p>
                </div>
                <div class="tindakan">
                    @if ($adaLedger)
                        <a href="{{ route('kompen.index', ['periode' => $periode->id]) }}" class="btn btn--garis btn--kecil">Kewajiban Aktif</a>
                    @endif
                    @if ($admin)
                        <a href="{{ route('kompen.import') }}" class="btn btn--solid btn--kecil">Import PDF</a>
                    @endif
                </div>
            </div>

            <p class="info-password">
                <strong>Rekap PDF bukan kewajiban aktif.</strong>
                Angka di bawah adalah total dari laporan PDF SIAKAD. Rekap tidak menambah atau mengurangi
                total kewajiban yang sedang berjalan, dan tidak bisa diedit dari halaman ini.
            </p>

            @if ($sumber)
                <p class="info-password">
                    Sumber: <strong>{{ $sumber->nama_berkas }}</strong>
                    — {{ $sumber->kelas?->labelPada($periode) ?? 'tanpa kelas' }}
                    (diimpor {{ $sumber->created_at?->format('d/m/Y H:i') ?? '-' }}).
                    <a href="{{ route('kompen.index', ['periode' => $periode->id, 'tampilan' => 'rekap']) }}" class="saring__reset">Tampilkan semua rekap</a>
                </p>
            @endif

            {{-- Filter: periode, kelas historis, pencarian --}}
            <form method="GET" action="{{ route('kompen.index') }}" class="saring" data-form-saring>
                <input type="hidden" name="tampilan" value="rekap">
                <input type="hidden" name="per_page" value="{{ $perHalaman }}">

                <label class="pilih">
                    <span class="sr-only">Periode</span>
                    <select name="periode" data-otomatis>
                        @foreach ($daftarPeriode as $p)
                            <option value="{{ $p->id }}" @selected($p->id === $periode->id)>
                                {{ ucfirst($p->semester) }} {{ $p->tahun_ajaran }}{{ $p->aktif ? ' (aktif)' : '' }}
                            </option>
                        @endforeach
                    </select>
                </label>

                <label class="pilih">
                    <span class="sr-only">Kelas</span>
                    <select name="kelas" data-otomatis>
                        <option value="">Semua kelas</option>
                        @foreach ($daftarKelas as $id => $nama)
                            <option value="{{ $id }}" @selected($kelasId === (int) $id)>{{ $nama }}</option>
                        @endforeach
                    </select>
                </label>

                <label class="cari">
                    <span class="sr-only">Cari nama atau NIM</span>
                    <svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="11" cy="11" r="7"/><path d="m20 20-3.5-3.5"/></svg>
                    <input type="search" name="q" value="{{ $q }}" maxlength="50" placeholder="Cari nama atau NIM" autocomplete="off">
                </label>

                <button type="submit" class="btn btn--solid btn--kecil saring__cari">Cari</button>

                @if ($adaFilter)
                    <a href="{{ route('kompen.index', ['periode' => $periode->id, 'tampilan' => 'rekap']) }}" class="saring__reset">Reset filter</a>
                @endif
            </form>

            {{-- Daftar rekap --}}
            @if ($daftar->isEmpty())
                <p class="kosong kosong--cari">
                    Tidak ada mahasiswa rekap yang cocok dengan filter ini.
                    <a href="{{ route('kompen.index', ['periode' => $periode->id, 'tampilan' => 'rekap']) }}" class="saring__reset">Reset filter</a>
                </p>
            @else
                <div class="rel-bungkus" id="daftar">
                    <table class="rel rel--kartu">
                        <thead>
                            <tr>
                                <th>Mahasiswa</th>
                                <th>Kelas</th>
                                <th>Total PDF</th>
                                <th>Tanggal cetak</th>
                                <th>Diimpor</th>
                                <th></th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($daftar as $s)
                                @php
                                    $kodeKelas = $s->kelas
                                        ? $s->kelas->semesterPada($periode).$s->kelas->nama_kelas
                                        : '-';
                                @endphp
                                <tr>
                                    <td data-label="Mahasiswa">
                                        <strong>{{ $s->mahasiswa?->nama_mahasiswa ?? '-' }}</strong>
                                        <small class="rekap-sub">{{ $s->mahasiswa?->nim ?? '-' }}</small>
                                    </td>
                                    <td data-label="Kelas">
                                        <strong>{{ $kodeKelas }}</strong>
                                        @if ($s->kelas?->prodi?->nama_prodi)
                                            <small class="rekap-sub">{{ $s->kelas->prodi->nama_prodi }}</small>
                                        @endif
                                    </td>
                                    <td data-label="Total PDF"><strong>{{ $s->pdf_total }} jam</strong></td>
                                    <td data-label="Tanggal cetak">{{ $s->dicetak_pada?->format('d/m/Y') ?? 'tidak tercatat' }}</td>
                                    <td data-label="Diimpor">
                                        {{ $s->import?->created_at?->format('d/m/Y H:i') ?? $s->created_at?->format('d/m/Y H:i') ?? '-' }}
                                    </td>
                                    <td data-label="Aksi">
                                        <a href="{{ route('kompen.mahasiswa', $s->mahasiswa_id) }}" class="btn btn--garis btn--kecil">Detail</a>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>

                <div class="daftar-kaki">
                    <span class="daftar-kaki__info">Menampilkan {{ $daftar->firstItem() }}–{{ $daftar->lastItem() }} dari {{ $daftar->total() }} mahasiswa</span>
                    @include('partials.ukuran-halaman')
                </div>

                @if ($daftar->hasPages())
                    <nav class="halaman" aria-label="Halaman rekap">
                        @if ($daftar->onFirstPage())
                            <span class="halaman__tombol halaman__tombol--mati">&lsaquo; Sebelumnya</span>
                        @else
                            <a class="halaman__tombol" href="{{ $daftar->previousPageUrl() }}#daftar">&lsaquo; Sebelumnya</a>
                        @endif

                        <span class="halaman__info">Halaman {{ $daftar->currentPage() }} dari {{ $daftar->lastPage() }}</span>

                        @if ($daftar->hasMorePages())
                            <a class="halaman__tombol" href="{{ $daftar->nextPageUrl() }}#daftar">Berikutnya &rsaquo;</a>
                        @else
                            <span class="halaman__tombol halaman__tombol--mati">Berikutnya &rsaquo;</span>
                        @endif
                    </nav>
                @endif
            @endif

        </div>
    </div>
</section>

@endsection

@push('js')
    <script src="{{ aset('js/data-kompen.js') }}"></script>
@endpush
