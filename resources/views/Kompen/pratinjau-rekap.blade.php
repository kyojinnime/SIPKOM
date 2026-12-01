@extends('layouts.app')

@section('judul', 'Pratinjau Rekap Sisa Kompensasi')

@push('css')
    <link rel="stylesheet" href="{{ asset('css/kelola-akun.css') }}">
    <link rel="stylesheet" href="{{ asset('css/pratinjau.css') }}">
@endpush

@section('konten')
<section class="kelola-kepala">
    <div class="kontainer">
        <a href="{{ route('kompen.index', array_filter(['periode' => $periode->id, 'kelas' => $kelasId, 'dosen' => $dosenId])) }}" class="kembali">&lsaquo; Kembali ke Data Kompensasi</a>
        <h1>Pratinjau Rekap Sisa</h1>
        <p>Periksa isi rekap di bawah. Berkas Excel diunduh dengan isi yang sama.</p>
    </div>
</section>

<section class="kontainer kelola">
    <div class="panel panel--pratinjau">
        <div class="panel__bar">
            <span class="sel-redup">{{ count($baris) }} mahasiswa, total sisa {{ array_sum(array_column($baris, 'sisa')) }} jam</span>
            @include('partials.tombol-unduh', [
                'url' => route('kompen.rekap', array_filter(['periode' => $periode->id, 'kelas' => $kelasId, 'dosen' => $dosenId])),
                'judul' => 'Unduh Excel',
                'kelas' => 'btn--solid',
            ])
        </div>

        <div class="pratinjau-dokumen">
            @include('kompen.partials.kop', ['kop' => $kop])

            <div class="pratinjau-judul">
                <strong>REKAP JUMLAH SISA KOMPENSASI MAHASISWA</strong>
                <span>SEMESTER {{ mb_strtoupper($periode->semester) }} {{ $periode->tahun_ajaran }}</span>
                <span>{{ $kop['jurusan'] ?? 'JURUSAN TEKNIK INFORMATIKA' }}</span>
                <span>{{ $kop['institusi'] ?? 'POLITEKNIK NEGERI BENGKALIS' }}</span>
            </div>

            @if ($keterangan)
                <p class="pratinjau-keterangan">{{ $keterangan }}</p>
            @endif

            <div class="pratinjau-gulir">
                <table class="pratinjau-tabel">
                    <thead>
                        <tr>
                            <th>NO</th><th>NIM</th><th>NAMA</th><th>PRODI</th><th>KELAS</th>
                            <th>NAMA DOSEN WALI</th><th>JUMLAH SISA KOMPENSASI</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($baris as $i => $b)
                            <tr>
                                <td class="tengah">{{ $i + 1 }}</td>
                                <td class="tengah">{{ $b['nim'] }}</td>
                                <td>{{ $b['nama'] }}</td>
                                <td class="tengah">{{ $b['prodi'] }}</td>
                                <td class="tengah">{{ $b['kelas'] }}</td>
                                <td>{{ $b['dosen'] }}</td>
                                <td class="tengah">{{ $b['sisa'] }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</section>
@endsection
