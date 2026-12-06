@extends('layouts.app')

@section('judul', 'Pratinjau Laporan Kompensasi')

@push('css')
    <link rel="stylesheet" href="{{ aset('css/kelola-akun.css') }}">
    <link rel="stylesheet" href="{{ aset('css/pratinjau.css') }}">
@endpush

@section('konten')
<section class="kelola-kepala">
    <div class="kontainer">
        <a href="{{ route('kompen.index', array_filter(['periode' => $periode->id, 'kelas' => $kelasId, 'dosen' => $dosenId])) }}" class="kembali">&lsaquo; Kembali ke Data Kompensasi</a>
        <h1>Pratinjau Laporan Kompensasi</h1>
        <p>Periksa isi laporan di bawah. Berkas PDF diunduh dengan isi yang sama.</p>
    </div>
</section>

<section class="kontainer kelola">
    <div class="panel panel--pratinjau">
        <div class="panel__bar">
            <span class="sel-redup">{{ count($baris) }} mahasiswa, sisa {{ array_sum(array_column($baris, 'sisa')) }} jam (akumulasi lintas periode)</span>
            @include('partials.tombol-unduh', [
                'url' => route('kompen.laporan.perwalian', array_filter(['periode' => $periode->id, 'kelas' => $kelasId, 'dosen' => $dosenId])),
                'judul' => 'Unduh PDF',
                'kelas' => 'btn--solid',
            ])
        </div>

        <div class="pratinjau-dokumen">
            @include('kompen.partials.kop', ['kop' => $kop])

            <div class="pratinjau-judul">
                <strong>LAPORAN KOMPENSASI MAHASISWA</strong>
                <span>SEMESTER {{ mb_strtoupper($periode->semester) }} {{ $periode->tahun_ajaran }}</span>
                <span>{{ $kop['jurusan'] ?? 'JURUSAN TEKNIK INFORMATIKA' }}</span>
                <span>{{ $kop['institusi'] ?? 'POLITEKNIK NEGERI BENGKALIS' }}</span>
            </div>

            <p class="pratinjau-keterangan">{{ $keterangan }}</p>

            <div class="pratinjau-gulir">
                <table class="pratinjau-tabel pratinjau-tabel--laporan">
                    <thead>
                        <tr>
                            <th>NO</th><th>NIM</th><th>NAMA</th><th>PRODI</th><th>KELAS</th>
                            <th>DOSEN WALI</th><th>JAM KOMPENSASI</th><th>TERLAKSANA</th><th>SISA</th><th>STATUS</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($baris as $i => $b)
                            <tr>
                                <td class="tengah">{{ $i + 1 }}</td>
                                <td class="tengah">{{ $b['nim'] }}</td>
                                <td>{{ $b['nama'] }}</td>
                                <td>{{ $b['prodi'] }}</td>
                                <td class="tengah">{{ $b['kelas'] }}</td>
                                <td>{{ $b['dosen'] }}</td>
                                <td class="tengah">{{ $b['wajib'] }}</td>
                                <td class="tengah">{{ $b['terlaksana'] }}</td>
                                <td class="tengah">{{ $b['sisa'] }}</td>
                                <td class="tengah">{{ $b['label'] }}</td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="10" class="tengah">Belum ada mahasiswa berkompensasi pada pilihan ini.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</section>
@endsection
