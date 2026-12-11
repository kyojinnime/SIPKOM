@extends('layouts.app')

@section('judul', 'Dashboard Pengawas')

@push('css')
    <link rel="stylesheet" href="{{ aset('css/kelola-akun.css') }}">
    <link rel="stylesheet" href="{{ aset('css/data-kompen.css') }}">
    <link rel="stylesheet" href="{{ aset('css/pengawas.css') }}">
@endpush

@section('konten')
    <section class="kelola-kepala">
        <div class="kontainer">
            <h1>Dashboard Pengawas</h1>
            <p>Ringkasan ruang dan realisasi yang kamu awasi.</p>
        </div>
    </section>

    <section class="kontainer kelola pengawas">
        <div class="kartu-dasbor">
            <article class="kartu-dasbor__item">
                <span class="kartu-dasbor__label">{{ $labelRuang }}</span>
                <strong class="kartu-dasbor__angka">{{ $ruangDipegang }}</strong>
                <a href="{{ $urlLokasi }}" class="kartu-dasbor__tautan">{{ $labelLokasi }}</a>
            </article>

            <article class="kartu-dasbor__item">
                <span class="kartu-dasbor__label">Ruang sedang dibuka</span>
                <strong class="kartu-dasbor__angka">{{ $ruangDibuka }}</strong>
                @if ($ruangPenuh > 0)
                    <span class="kartu-dasbor__label">{{ $ruangPenuh }} penuh</span>
                @endif
                <a href="{{ $urlLokasi }}" class="kartu-dasbor__tautan">{{ $labelLokasi }}</a>
            </article>

            <article class="kartu-dasbor__item">
                <span class="kartu-dasbor__label">Mahasiswa berjalan</span>
                <strong class="kartu-dasbor__angka">{{ $mahasiswaBerjalan }}</strong>
                <span class="kartu-dasbor__label">
                    {{ $statusRingkas['belum_mulai'] }} belum mulai ·
                    {{ $statusRingkas['berjalan'] }} berjalan ·
                    {{ $statusRingkas['selesai'] }} selesai
                </span>
                <a href="{{ route('pengawas.pengawasan') }}" class="kartu-dasbor__tautan">Lihat data diawasi</a>
            </article>

            <article class="kartu-dasbor__item">
                <span class="kartu-dasbor__label">Jam dikreditkan {{ $bulan }}</span>
                <strong class="kartu-dasbor__angka">{{ $jamBulanIni }}</strong>
                <span class="kartu-dasbor__label">Total sisa {{ $totalSisa }} jam</span>
                {{-- Tombol laporan disembunyikan sementara; halaman tetap ada. --}}
                {{-- <a href="{{ route('pengawas.laporan') }}" class="kartu-dasbor__tautan">Buka laporan</a> --}}
            </article>

            <article class="kartu-dasbor__item">
                <span class="kartu-dasbor__label">Pengajuan menunggu</span>
                <strong class="kartu-dasbor__angka">{{ $pengajuanMenunggu }}</strong>
                <a href="{{ route('pengawas.pengajuan') }}" class="kartu-dasbor__tautan">Proses pengajuan</a>
            </article>
        </div>

        <div class="panel panel--jarak">
            <div class="panel__kepala">
                <h2>Realisasi terbaru</h2>
                <a href="{{ route('pengawas.pengawasan') }}" class="btn btn--garis btn--kecil">Catat Jam</a>
            </div>

            @if ($terbaru->isEmpty())
                <p class="kosong">Belum ada realisasi di ruang yang kamu pegang.</p>
            @else
                <div class="rel-bungkus">
                    <table class="rel">
                        <thead>
                            <tr>
                                <th>Tanggal</th>
                                <th>Mahasiswa</th>
                                <th>Ruang</th>
                                <th>Jam</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($terbaru as $k)
                                <tr>
                                    <td data-label="Tanggal">{{ $k->tgl_kompen?->locale('id')->translatedFormat('j M Y') }}</td>
                                    <td data-label="Mahasiswa">{{ $k->mahasiswa?->nama_mahasiswa ?? '-' }}</td>
                                    <td data-label="Ruang">{{ $k->ruang?->nama_ruang ?? '-' }}</td>
                                    <td data-label="Jam">{{ (int) $k->jumlah_jam_pelaksanaan }} jam</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </div>

        @if ($pengajuanMenungguTerbaru->isNotEmpty())
            <div class="panel panel--jarak">
                <div class="panel__kepala">
                    <h2>Pengajuan menunggu</h2>
                    <a href="{{ route('pengawas.pengajuan') }}" class="btn btn--garis btn--kecil">Lihat semua</a>
                </div>

                <div class="rel-bungkus">
                    <table class="rel">
                        <thead>
                            <tr>
                                <th>Mahasiswa</th>
                                <th>Ruang</th>
                                <th>Batas</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($pengajuanMenungguTerbaru as $p)
                                <tr>
                                    <td data-label="Mahasiswa">{{ $p->mahasiswa?->nama_mahasiswa ?? '-' }}</td>
                                    <td data-label="Ruang">{{ $p->ruang?->nama_ruang ?? '-' }}</td>
                                    <td data-label="Batas">{{ $p->batas_waktu?->locale('id')->translatedFormat('j M Y') ?? '-' }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </div>
        @endif
    </section>
@endsection
