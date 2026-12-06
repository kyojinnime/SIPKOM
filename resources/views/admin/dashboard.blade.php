@extends('layouts.app')

@section('judul', 'Dashboard Admin')

@push('css')
    <link rel="stylesheet" href="{{ aset('css/kelola-akun.css') }}">
    <link rel="stylesheet" href="{{ aset('css/pengawas.css') }}">
@endpush

@section('konten')
    <section class="kelola-kepala">
        <div class="kontainer">
            <h1>Dashboard Admin</h1>
            <p>
                Ringkasan dan tindak lanjut
                {{ $periode ? 'periode ' . ucfirst($periode->semester) . ' ' . $periode->tahun_ajaran : '' }}.
            </p>
        </div>
    </section>

    <section class="kontainer kelola">
        @if ($periode === null)
            <div class="panel">
                <p class="kosong">Belum ada periode. Buat periode di menu Data Master, Periode.</p>
                <p class="kosong"><a href="{{ route('admin.periode.index') }}" class="btn btn--solid">Buat Periode</a></p>
            </div>
        @else
            <div class="kartu-dasbor">
                <article class="kartu-dasbor__item">
                    <span class="kartu-dasbor__label">Mahasiswa berkompensasi</span>
                    <strong class="kartu-dasbor__angka">{{ $hitung['total'] }}</strong>
                    <a href="{{ route('kompen.index', ['periode' => $periode->id]) }}" class="kartu-dasbor__tautan">Buka Data Kompensasi</a>
                </article>

                <article class="kartu-dasbor__item">
                    <span class="kartu-dasbor__label">Selesai</span>
                    <strong class="kartu-dasbor__angka">{{ $hitung['selesai'] }}</strong>
                    <a href="{{ route('kompen.index', ['periode' => $periode->id, 'status' => 'selesai']) }}" class="kartu-dasbor__tautan">Lihat yang selesai</a>
                </article>

                <article class="kartu-dasbor__item">
                    <span class="kartu-dasbor__label">Belum selesai</span>
                    <strong class="kartu-dasbor__angka">{{ $hitung['belum'] }}</strong>
                    <a href="{{ route('kompen.pemantauan', ['periode' => $periode->id]) }}" class="kartu-dasbor__tautan">Pantau mahasiswa</a>
                </article>

                <article class="kartu-dasbor__item">
                    <span class="kartu-dasbor__label">Total sisa jam</span>
                    <strong class="kartu-dasbor__angka">{{ $hitung['sisa'] }}</strong>
                    <a href="{{ route('kompen.pemantauan', ['periode' => $periode->id]) }}" class="kartu-dasbor__tautan">Lihat sisa per mahasiswa</a>
                </article>

                <article class="kartu-dasbor__item">
                    <span class="kartu-dasbor__label">Kelas tanpa dosen wali</span>
                    <strong class="kartu-dasbor__angka">{{ $jumlahKelasTanpa }}</strong>
                    <a href="{{ route('admin.kelas.index') }}" class="kartu-dasbor__tautan">Tentukan dosen wali</a>
                </article>

                <article class="kartu-dasbor__item {{ $pesanBaru > 0 ? 'kartu-dasbor__item--perhatian' : '' }}">
                    <span class="kartu-dasbor__label">Pesan belum dibaca</span>
                    <strong class="kartu-dasbor__angka">{{ $pesanBaru }}</strong>
                    <a href="{{ route('admin.pesan.index') }}" class="kartu-dasbor__tautan">Buka pesan masuk</a>
                </article>
            </div>

            <div class="panel panel--jarak">
                <div class="panel__kepala">
                    <h2>Mahasiswa {{ $ambang }} jam atau lebih</h2>
                    <a href="{{ route('kompen.index', ['periode' => $periode->id]) }}" class="btn btn--garis btn--kecil">Data Kompensasi</a>
                </div>

                @if ($mahasiswaBesar->isEmpty())
                    <p class="kosong">Tidak ada mahasiswa dengan jam kompensasi {{ $ambang }} atau lebih pada periode ini.</p>
                @else
                    <div class="rel-bungkus">
                        <table class="rel rel--kartu">
                            <thead>
                                <tr>
                                    <th>Nama</th>
                                    <th>NIM</th>
                                    <th>Kelas</th>
                                    <th>Jam Kompensasi</th>
                                    <th>Sisa</th>
                                    <th></th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach ($mahasiswaBesar as $b)
                                    <tr>
                                        <td data-label="Nama">{{ $b->mahasiswa?->nama_mahasiswa ?? '-' }}</td>
                                        <td data-label="NIM">{{ $b->mahasiswa?->nim ?? '-' }}</td>
                                        <td data-label="Kelas">{{ $b->mahasiswa?->kelas?->label ?? '-' }}</td>
                                        <td data-label="Jam Kompensasi">{{ (int) $b->jumlah_jam }} jam</td>
                                        <td data-label="Sisa">{{ (int) ($ring[$b->mahasiswa_id]['sisa'] ?? 0) }} jam</td>
                                        <td data-label="Aksi">
                                            <a href="{{ route('kompen.mahasiswa', $b->mahasiswa_id) }}" class="btn btn--garis btn--kecil">Detail</a>
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            </div>

            <div class="panel panel--jarak">
                <div class="panel__kepala">
                    <h2>Kelas tanpa dosen wali</h2>
                    <a href="{{ route('admin.kelas.index') }}" class="btn btn--garis btn--kecil">Kelola Kelas</a>
                </div>

                @if ($kelasTanpa->isEmpty())
                    <p class="kosong">Semua kelas sudah punya dosen wali pada periode ini.</p>
                @else
                    <div class="rel-bungkus">
                        <table class="rel rel--kartu">
                            <thead>
                                <tr>
                                    <th>Kelas</th>
                                    <th>Program Studi</th>
                                    <th>Mahasiswa</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach ($kelasTanpa as $k)
                                    <tr>
                                        <td data-label="Kelas">{{ $k->label }}</td>
                                        <td data-label="Program Studi">{{ $k->prodi?->nama_prodi ?? '-' }}</td>
                                        <td data-label="Mahasiswa">{{ $k->mahasiswa_count }} mahasiswa</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                    @if ($jumlahKelasTanpa > $kelasTanpa->count())
                        <p class="kosong">Menampilkan {{ $kelasTanpa->count() }} dari {{ $jumlahKelasTanpa }} kelas.</p>
                    @endif
                @endif
            </div>
        @endif
    </section>
@endsection
