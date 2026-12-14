{{-- Import Data Kompensasi, langkah 1 dari 3: unggah PDF. Untuk dosen wali dan admin. --}}
@extends('layouts.app')

@section('judul', 'Import Data Kompensasi')

@push('css')
    {{-- kelola-akun.css: kepala hijau, panel, kolom isian, kotak galat. kompen-import.css: khusus import --}}
    <link rel="stylesheet" href="{{ aset('css/kelola-akun.css') }}">
    <link rel="stylesheet" href="{{ aset('css/kompen-import.css') }}">
@endpush

@section('konten')

{{-- ===== Kepala halaman ===== --}}
<section class="kelola-kepala">
    <div class="kontainer">
        <h1>Import Data Kompensasi</h1>
        <p>Unggah PDF Laporan Evaluasi Perkuliahan dari SIAKAD. Sistem membaca jam alpa tiap mahasiswa, lalu Anda memeriksanya sebelum disimpan.</p>
    </div>
</section>

<section class="kelola">
    <div class="kontainer">
        <div class="panel impor">

            @include('kompen.import._langkah', ['aktif' => 1])

            <div class="impor__isi">

                @if ($pesanBlokir)
                    {{-- Form tidak boleh tampil: tampilkan alasannya --}}
                    <p class="galat-umum" role="alert">{{ $pesanBlokir }}</p>
                    <a href="{{ route('kompen.index') }}" class="btn btn--garis">Kembali</a>
                @else
                    {{-- Petunjuk singkat; isinya berbeda untuk admin dan dosen wali --}}
                    <div class="info-password">
                        Periode dibaca otomatis dari kode semester di file. Pilih periode secara manual hanya bila kode itu tidak terbaca atau belum ada di Data Master.
                        @if ($admin)
                            <strong>Import aktif</strong> mengubah total kewajiban periode aktif. <strong>Rekap periode lama</strong> hanya menyimpan riwayat PDF dan tidak mengubah total aktif; kode semester dipakai untuk mencocokkan periode bila terbaca, tanggal cetak boleh tidak terbaca.
                        @else
                            Impor memakai periode yang sedang aktif; file untuk periode lain ditolak.
                        @endif
                        Hanya kolom Alpa (A) yang dibaca. Sakit dan Izin diabaikan.
                    </div>

                    <form method="POST" action="{{ route('kompen.import.pratinjau') }}" enctype="multipart/form-data"
                          data-form-impor novalidate>
                        @csrf

                        {{-- Jenis import: aktif mengubah total, rekap hanya riwayat --}}
                        @if ($admin)
                            <div class="field {{ $errors->has('mode') ? 'field--galat' : '' }}">
                                <label for="mode">Jenis import</label>
                                <select id="mode" name="mode">
                                    <option value="aktif" @selected(old('mode', 'aktif') === 'aktif')>Import aktif — mengubah total kewajiban periode aktif</option>
                                    <option value="rekap" @selected(old('mode') === 'rekap')>Rekap periode lama — hanya riwayat, total aktif tidak berubah</option>
                                </select>
                                <small>Pilih rekap untuk PDF periode lama. Bila kode semester terbaca, sistem mencocokkannya dengan periode pilihan; tanggal cetak boleh tidak terbaca.</small>
                                <span class="galat" data-galat="mode" role="alert">@error('mode'){{ $message }}@enderror</span>
                            </div>
                        @endif

                        {{-- Pilihan periode: kosong = dibaca otomatis dari kode semester di file --}}
                        <div class="field {{ $errors->has('periode_id') ? 'field--galat' : '' }}">
                            <label for="periode_id">Periode</label>
                            <select id="periode_id" name="periode_id">
                                <option value="">Otomatis dari file</option>
                                @foreach ($daftarPeriode as $p)
                                    <option value="{{ $p->id }}" @selected((string) $periodeDipilih === (string) $p->id)>
                                        {{ ucfirst($p->semester) }} {{ $p->tahun_ajaran }}{{ $p->aktif ? ' (aktif)' : '' }}
                                    </option>
                                @endforeach
                            </select>
                            <span class="galat" data-galat="periode_id" role="alert">@error('periode_id'){{ $message }}@enderror</span>
                        </div>

                        {{-- Area unggah: input file transparan menutupi seluruh kotak, jadi klik dan seret-lepas bekerja tanpa skrip --}}
                        <div class="field {{ $errors->has('berkas') ? 'field--galat' : '' }}">
                            <label for="berkas">File PDF <span class="wajib">*</span></label>

                            <div class="unggah" data-zona>
                                <svg class="unggah__ikon" viewBox="0 0 24 24" aria-hidden="true">
                                    <path d="M14 3H7a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h10a2 2 0 0 0 2-2V8z"/>
                                    <path d="M14 3v5h5M12 17v-6m0 0-2.5 2.5M12 11l2.5 2.5"/>
                                </svg>
                                <span class="unggah__judul" data-nama-berkas>Pilih file atau seret ke sini</span>
                                <span class="unggah__info" data-info-berkas>PDF, maksimal {{ $maksMb }} MB</span>
                                <input type="file" id="berkas" name="berkas" accept=".pdf,application/pdf"
                                       data-maks-mb="{{ $maksMb }}">
                            </div>

                            <span class="galat" data-galat="berkas" role="alert">@error('berkas'){{ $message }}@enderror</span>
                        </div>

                        <div class="impor__aksi">
                            <a href="{{ route('kompen.index') }}" class="btn btn--garis">Batal</a>
                            <button type="submit" class="btn btn--solid" data-kirim>Baca File</button>
                        </div>
                    </form>

                    @if ($admin && $rekapTerakhir->isNotEmpty())
                        <h2 class="detail__judul">Rekap terakhir</h2>
                        <div class="rel-bungkus">
                            <table class="rel rel--kartu">
                                <thead>
                                    <tr><th>Periode</th><th>Kelas</th><th>Berkas</th><th>Dicetak</th><th>Baris</th><th>Diimpor</th><th></th></tr>
                                </thead>
                                <tbody>
                                    @foreach ($rekapTerakhir as $r)
                                        <tr>
                                            <td data-label="Periode">{{ $r->periode?->label() ?? '-' }}</td>
                                            <td data-label="Kelas">{{ $r->kelas?->nama_kelas ?? '-' }} ({{ $r->kelas?->angkatan ?? '-' }})</td>
                                            <td data-label="Berkas">{{ $r->nama_berkas }}</td>
                                            <td data-label="Dicetak">{{ $r->dicetak_pada?->format('d/m/Y') ?? 'tidak tercatat' }}</td>
                                            <td data-label="Baris">{{ $r->ringkasan['disimpan'] ?? '-' }}</td>
                                            <td data-label="Diimpor">{{ $r->created_at?->format('d/m/Y H:i') ?? '-' }}</td>
                                            <td data-label="Aksi">
                                                <a href="{{ route('kompen.index', ['periode' => $r->periode_id, 'tampilan' => 'rekap', 'import' => $r->id]) }}"
                                                   class="btn btn--garis btn--kecil">Lihat</a>
                                            </td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                    @endif
                @endif
            </div>
        </div>
    </div>
</section>

@endsection

@push('js')
    <script src="{{ aset('js/kompen-import.js') }}"></script>
@endpush