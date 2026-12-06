{{-- Pratinjau Excel pemantauan: tabel HTML dengan baris yang sama dengan berkas .xlsx. --}}
@extends('layouts.app')

@section('judul', 'Pratinjau Pemantauan')

@push('css')
    <link rel="stylesheet" href="{{ aset('css/kelola-akun.css') }}">
    <link rel="stylesheet" href="{{ aset('css/pratinjau.css') }}">
@endpush

@section('konten')
<section class="kelola-kepala">
    <div class="kontainer">
        <a href="{{ route('kompen.pemantauan', request()->query()) }}" class="kembali">&lsaquo; Kembali ke Pemantauan</a>
        <h1>Pratinjau Pemantauan Mahasiswa</h1>
        <p>Periksa isi pemantauan di bawah. Berkas Excel diunduh dengan isi yang sama.</p>
    </div>
</section>

<section class="kontainer kelola">
    <div class="panel panel--pratinjau">
        <div class="panel__bar">
            <span class="sel-redup">{{ count($baris) }} mahasiswa</span>
            @include('partials.tombol-unduh', [
                'url' => $unduhUrl,
                'judul' => 'Unduh Excel',
                'kelas' => 'btn--solid',
            ])
        </div>

        <div class="pratinjau-dokumen">
            @include('kompen.partials.kop', ['kop' => $kop])

            <div class="pratinjau-judul">
                <strong>PEMANTAUAN KOMPENSASI MAHASISWA</strong>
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
                            <th>NO</th><th>NIM</th><th>NAMA</th><th>KELAS</th><th>JAM KOMPENSASI</th>
                            <th>TERLAKSANA</th><th>SISA</th><th>STATUS</th><th>PENGAJUAN AKTIF</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($baris as $i => $b)
                            <tr>
                                <td class="tengah">{{ $i + 1 }}</td>
                                <td class="tengah">{{ $b['nim'] }}</td>
                                <td>{{ $b['nama'] }}</td>
                                <td class="tengah">{{ $b['kelas'] }}</td>
                                <td class="tengah">{{ $b['wajib'] }}</td>
                                <td class="tengah">{{ $b['terlaksana'] }}</td>
                                <td class="tengah">{{ $b['sisa'] }}</td>
                                <td class="tengah">{{ $b['status'] }}</td>
                                <td>{{ $b['pengajuan'] }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</section>
@endsection
