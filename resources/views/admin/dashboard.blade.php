@extends('layouts.app')

@section('judul', 'Dashboard Admin')

@push('css')
    <link rel="stylesheet" href="{{ aset('css/kelola-akun.css') }}">
    <link rel="stylesheet" href="{{ aset('css/admin/dashboard.css') }}">
@endpush

@section('konten')
    <section class="kelola-kepala dasbor-kepala">
        <div class="kontainer">
            <div class="dasbor-kepala__baris">
                <div>
                    <h1>Dashboard Admin</h1>
                    <p>
                        Ringkasan dan tindak lanjut
                        {{ $periode ? 'periode ' . ucfirst($periode->semester) . ' ' . $periode->tahun_ajaran : 'kompensasi mahasiswa' }}.
                    </p>
                </div>

                @if ($periode)
                    <span class="dasbor-periode">
                        <span class="dasbor-periode__label">Periode aktif</span>
                        <span class="dasbor-periode__nilai">{{ ucfirst($periode->semester) }} {{ $periode->tahun_ajaran }}</span>
                    </span>
                @endif
            </div>
        </div>
    </section>

    <section class="kontainer kelola dasbor">
        @if ($periode === null)
            <div class="panel dasbor-panel dasbor-panel--kosong">
                <span class="dasbor-kosong__ikon" aria-hidden="true">
                    <svg viewBox="0 0 24 24"><path d="M8 7V3m8 4V3M4 11h16M5 5h14a1 1 0 0 1 1 1v14a1 1 0 0 1-1 1H5a1 1 0 0 1-1-1V6a1 1 0 0 1 1-1Z"/></svg>
                </span>
                <h2>Belum ada periode aktif</h2>
                <p>Buat periode baru atau aktifkan salah satu periode agar ringkasan kompensasi bisa dihitung.</p>
                <a href="{{ route('admin.periode.index') }}" class="btn btn--solid">Kelola Periode</a>
            </div>
        @else
            <div class="dasbor-ringkasan">
                {{-- Status utama: satu panel, bukan empat kartu angka yang berdiri sendiri --}}
                <section class="dasbor-panel dasbor-status" aria-labelledby="judul-status">
                    <div class="dasbor-panel__kepala">
                        <div>
                            <h2 id="judul-status">Status kompensasi</h2>
                            <p>{{ ucfirst($periode->semester) }} {{ $periode->tahun_ajaran }}</p>
                        </div>
                        <a class="dasbor-tautan" href="{{ route('kompen.index', ['periode' => $periode->id]) }}">
                            Buka data
                            <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M5 12h14M13 6l6 6-6 6"/></svg>
                        </a>
                    </div>

                    <div class="dasbor-metrik">
                        <div class="dasbor-metrik__item">
                            <span class="dasbor-metrik__label">Mahasiswa</span>
                            <strong class="dasbor-metrik__angka">{{ $hitung['total'] }}</strong>
                            <a href="{{ route('kompen.index', ['periode' => $periode->id]) }}">Buka data</a>
                        </div>
                        <div class="dasbor-metrik__item dasbor-metrik__item--selesai">
                            <span class="dasbor-metrik__label">Selesai</span>
                            <strong class="dasbor-metrik__angka">{{ $hitung['selesai'] }}</strong>
                            <a href="{{ route('kompen.index', ['periode' => $periode->id, 'status' => 'selesai']) }}">Lihat yang selesai</a>
                        </div>
                        <div class="dasbor-metrik__item dasbor-metrik__item--belum">
                            <span class="dasbor-metrik__label">Belum selesai</span>
                            <strong class="dasbor-metrik__angka">{{ $hitung['belum'] }}</strong>
                            <a href="{{ route('kompen.pemantauan', ['periode' => $periode->id]) }}">Pantau mahasiswa</a>
                        </div>
                    </div>

                    @if ($hitung['total'] > 0)
                        <div class="dasbor-bilah" role="progressbar" aria-valuemin="0" aria-valuemax="100"
                             aria-valuenow="{{ $persen }}" aria-label="{{ $persen }} persen mahasiswa sudah selesai">
                            <span class="dasbor-bilah__selesai" style="--bagian: {{ $persen }}%"></span>
                        </div>
                        <div class="dasbor-legenda">
                            <span><i class="dasbor-titik dasbor-titik--selesai" aria-hidden="true"></i>{{ $hitung['selesai'] }} selesai</span>
                            <span><i class="dasbor-titik dasbor-titik--belum" aria-hidden="true"></i>{{ $hitung['belum'] }} belum selesai</span>
                            <strong>{{ $persen }}% tuntas</strong>
                        </div>
                    @else
                        <p class="dasbor-kosong-inline">Belum ada mahasiswa berkompensasi pada periode ini.</p>
                    @endif

                    <div class="dasbor-status__kaki">
                        <span>Total sisa <strong>{{ $hitung['sisa'] }} jam</strong></span>
                        <a href="{{ route('kompen.pemantauan', ['periode' => $periode->id]) }}">Lihat sisa per mahasiswa</a>
                    </div>
                </section>

                {{-- Antrean tindak lanjut: dua hal yang benar-benar perlu disentuh admin --}}
                <section class="dasbor-panel dasbor-tindak" aria-labelledby="judul-tindak">
                    <div class="dasbor-panel__kepala">
                        <div>
                            <h2 id="judul-tindak">Perlu tindakan</h2>
                            <p>Menunggu keputusan admin.</p>
                        </div>
                    </div>

                    <ul class="dasbor-tindak__daftar">
                        <li>
                            <a class="dasbor-tindak__item {{ $jumlahKelasTanpa > 0 ? 'dasbor-tindak__item--perlu' : '' }}"
                               href="{{ route('admin.kelas.index') }}">
                                <span class="dasbor-tindak__ikon" aria-hidden="true">
                                    <svg viewBox="0 0 24 24"><path d="M3 21h18M5 21V7l7-4 7 4v14M9 9h1M9 13h1M9 17h1M14 9h1M14 13h1M14 17h1"/></svg>
                                </span>
                                <span class="dasbor-tindak__teks">
                                    <strong>Kelas tanpa dosen wali</strong>
                                    <small>{{ $jumlahKelasTanpa > 0 ? $jumlahKelasTanpa . ' kelas menunggu dosen wali' : 'Semua kelas sudah punya dosen wali' }}</small>
                                </span>
                                <span class="dasbor-tindak__angka">{{ $jumlahKelasTanpa }}</span>
                                <svg class="dasbor-tindak__panah" viewBox="0 0 24 24" aria-hidden="true"><path d="M9 18l6-6-6-6"/></svg>
                            </a>
                        </li>
                        <li>
                            <a class="dasbor-tindak__item {{ $pesanBaru > 0 ? 'dasbor-tindak__item--perlu' : '' }}"
                               href="{{ route('admin.pesan.index') }}">
                                <span class="dasbor-tindak__ikon" aria-hidden="true">
                                    <svg viewBox="0 0 24 24"><path d="M4 6h16a1 1 0 0 1 1 1v10a1 1 0 0 1-1 1H4a1 1 0 0 1-1-1V7a1 1 0 0 1 1-1Z"/><path d="m3 7 9 6 9-6"/></svg>
                                </span>
                                <span class="dasbor-tindak__teks">
                                    <strong>Pesan belum dibaca</strong>
                                    <small>{{ $pesanBaru > 0 ? $pesanBaru . ' pesan dari formulir konsultasi' : 'Tidak ada pesan baru' }}</small>
                                </span>
                                <span class="dasbor-tindak__angka">{{ $pesanBaru }}</span>
                                <svg class="dasbor-tindak__panah" viewBox="0 0 24 24" aria-hidden="true"><path d="M9 18l6-6-6-6"/></svg>
                            </a>
                        </li>
                    </ul>

                    <p class="dasbor-tindak__catatan">
                        Angka diambil dari data periode aktif saat halaman ini dibuka.
                    </p>
                </section>
            </div>

            {{-- Mahasiswa dengan kewajiban besar: tampilkan progres, bukan hanya angka jam --}}
            <section class="dasbor-panel dasbor-seksi" aria-labelledby="judul-besar">
                <div class="dasbor-panel__kepala">
                    <div>
                        <h2 id="judul-besar">Mahasiswa {{ $ambang }} jam atau lebih</h2>
                        <p>Perlu perhatian agar sisa jam tidak menumpuk.</p>
                    </div>
                    <a class="btn btn--garis btn--kecil" href="{{ route('kompen.index', ['periode' => $periode->id]) }}">Data Kompensasi</a>
                </div>

                @if ($mahasiswaBesar->isEmpty())
                    <div class="dasbor-kosong">
                        <span class="dasbor-kosong__ikon" aria-hidden="true">
                            <svg viewBox="0 0 24 24"><path d="M21 12a9 9 0 1 1-18 0 9 9 0 0 1 18 0Z"/><path d="m8.5 12 2.5 2.5 4.5-5"/></svg>
                        </span>
                        <p>Tidak ada mahasiswa dengan jam kompensasi {{ $ambang }} atau lebih pada periode ini.</p>
                    </div>
                @else
                    <ul class="dasbor-mhs">
                        @foreach ($mahasiswaBesar as $b)
                            @php
                                $r = $ring[$b->mahasiswa_id] ?? null;
                                $nama = $b->mahasiswa?->nama_mahasiswa ?? '-';
                                $persenMhs = $r && $r['wajib'] > 0
                                    ? min(100, (int) round($r['terlaksana'] / $r['wajib'] * 100))
                                    : 0;
                            @endphp
                            <li class="dasbor-mhs__baris">
                                <span class="dasbor-mhs__avatar" aria-hidden="true">{{ mb_strtoupper(mb_substr($nama, 0, 1)) }}</span>

                                <span class="dasbor-mhs__identitas">
                                    <strong>{{ $nama }}</strong>
                                    <small>{{ $b->mahasiswa?->nim ?? '-' }} · {{ $b->mahasiswa?->kelas?->label ?? '-' }}</small>
                                </span>

                                <span class="dasbor-mhs__progres">
                                    <span class="dasbor-mhs__progres-teks">
                                        <span>{{ (int) ($r['terlaksana'] ?? 0) }} / {{ (int) ($r['wajib'] ?? 0) }} jam</span>
                                        <strong>sisa {{ (int) ($r['sisa'] ?? 0) }} jam</strong>
                                    </span>
                                    <span class="dasbor-mhs__jalur" role="img"
                                          aria-label="{{ $persenMhs }} persen jam terlaksana">
                                        <span style="width: {{ $persenMhs }}%"></span>
                                    </span>
                                </span>

                                <span class="dasbor-lencana">Periode ini {{ (int) $b->jumlah_jam }} jam</span>

                                <a class="dasbor-tautan dasbor-tautan--kecil"
                                   href="{{ route('kompen.mahasiswa', $b->mahasiswa_id) }}">
                                    Detail
                                    <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M5 12h14M13 6l6 6-6 6"/></svg>
                                </a>
                            </li>
                        @endforeach
                    </ul>

                    @if ($jumlahBesar > $mahasiswaBesar->count())
                        <p class="dasbor-catatan">Menampilkan {{ $mahasiswaBesar->count() }} dari {{ $jumlahBesar }} mahasiswa.</p>
                    @endif
                @endif
            </section>

            {{-- Kelas yang belum punya dosen wali: daftar ringkas, bukan tabel lebar --}}
            <section class="dasbor-panel dasbor-seksi" aria-labelledby="judul-kelas">
                <div class="dasbor-panel__kepala">
                    <div>
                        <h2 id="judul-kelas">Kelas tanpa dosen wali</h2>
                        <p>Kelas aktif pada periode ini yang belum punya pendamping.</p>
                    </div>
                    <a class="btn btn--garis btn--kecil" href="{{ route('admin.kelas.index') }}">Kelola Kelas</a>
                </div>

                @if ($kelasTanpa->isEmpty())
                    <div class="dasbor-kosong">
                        <span class="dasbor-kosong__ikon" aria-hidden="true">
                            <svg viewBox="0 0 24 24"><path d="M21 12a9 9 0 1 1-18 0 9 9 0 0 1 18 0Z"/><path d="m8.5 12 2.5 2.5 4.5-5"/></svg>
                        </span>
                        <p>Semua kelas aktif sudah punya dosen wali pada periode ini.</p>
                    </div>
                @else
                    <ul class="dasbor-kelas">
                        @foreach ($kelasTanpa as $k)
                            <li class="dasbor-kelas__baris">
                                <span class="dasbor-kelas__kode" aria-hidden="true">{{ $k->semester }}{{ $k->nama_kelas }}</span>
                                <span class="dasbor-kelas__identitas">
                                    <strong>{{ $k->prodi?->nama_prodi ?? '-' }}</strong>
                                    <small>{{ $k->mahasiswa_count }} mahasiswa terdaftar</small>
                                </span>
                                <span class="dasbor-kelas__status">Belum ada wali</span>
                            </li>
                        @endforeach
                    </ul>

                    @if ($jumlahKelasTanpa > $kelasTanpa->count())
                        <p class="dasbor-catatan">Menampilkan {{ $kelasTanpa->count() }} dari {{ $jumlahKelasTanpa }} kelas.</p>
                    @endif
                @endif
            </section>
        @endif
    </section>
@endsection
