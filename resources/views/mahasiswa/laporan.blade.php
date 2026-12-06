@extends('layouts.app')

@section('judul', 'Laporan Kompensasi Saya')

@push('css')
    <link rel="stylesheet" href="{{ aset('css/kelola-akun.css') }}">
    <link rel="stylesheet" href="{{ aset('css/data-kompen.css') }}">
    <link rel="stylesheet" href="{{ aset('css/pengawas.css') }}">
@endpush

@section('konten')
    <section class="kelola-kepala">
        <div class="kontainer">
            <h1>Laporan Kompensasi</h1>
            <p>Riwayat kompensasi kamu di semua ruang. Unduhan memakai Form Kompensasi resmi.</p>

            @if ($mahasiswa)
                <div class="ringkas">
                    <div class="ringkas__item">
                        <span class="ringkas__angka">{{ $ring['wajib'] }}</span>
                        <span class="ringkas__label">Jam Kompensasi</span>
                    </div>
                    <div class="ringkas__item">
                        <span class="ringkas__angka">{{ $ring['terlaksana'] }}</span>
                        <span class="ringkas__label">Jam terlaksana</span>
                    </div>
                    <div class="ringkas__item">
                        <span class="ringkas__angka">{{ $ring['sisa'] }}</span>
                        <span class="ringkas__label">Sisa jam</span>
                    </div>
                </div>
            @endif
        </div>
    </section>

    <section class="kontainer kelola pengawas">
        @if (!$mahasiswa)
            <div class="panel">
                <p class="kosong">Data mahasiswa untuk akun ini belum terdaftar. Hubungi admin atau dosen wali.</p>
            </div>
        @else
            {{-- ===== Filter laporan ===== --}}
            <form method="GET" action="{{ route('mahasiswa.laporan') }}" class="panel filter-pengawas">
                <div class="field">
                    <label for="l-periode">Periode</label>
                    <select id="l-periode" name="periode">
                        <option value="">Semua periode</option>
                        @foreach ($daftarPeriode as $p)
                            <option value="{{ $p->id }}" @selected($periodeId === $p->id)>
                                {{ ucfirst($p->semester) }} {{ $p->tahun_ajaran }}
                            </option>
                        @endforeach
                    </select>
                </div>
                <div class="field">
                    <label for="l-dari">Dari tanggal</label>
                    <input type="date" id="l-dari" name="dari" value="{{ $dari }}">
                </div>
                <div class="field">
                    <label for="l-sampai">Sampai tanggal</label>
                    <input type="date" id="l-sampai" name="sampai" value="{{ $sampai }}">
                </div>
                <div class="filter-pengawas__aksi">
                    <button type="submit" class="btn btn--solid btn--kecil">Terapkan</button>
                    <a href="{{ route('mahasiswa.laporan') }}" class="btn btn--garis btn--kecil">Reset</a>
                </div>
            </form>

            {{-- ===== Unduhan ===== --}}
            <div class="panel panel--jarak">
                <div class="panel__kepala">
                    <h2>Riwayat realisasi</h2>
                    {{-- Unduhan memakai Form Kompensasi yang sama dengan halaman Data Kompensasi Saya;
                         laporan PDF lama tidak dipakai lagi, tautannya disimpan sebagai komentar.
                         Form baru tersedia setelah semua jam selesai. --}}
                    @if ($ring['status'] === 'selesai')
                        <a href="{{ route('mahasiswa.form.pratinjau') }}"
                           class="btn btn--solid btn--kecil">Form Kompensasi</a>
                    @else
                        <button type="button" class="btn btn--solid btn--kecil" disabled
                                title="Form Kompensasi tersedia setelah semua jam kompensasi selesai">
                            Form Kompensasi
                        </button>
                    @endif
                    {{-- <a href="{{ route('mahasiswa.laporan.pratinjau', request()->query()) }}"
                       class="btn btn--solid btn--kecil">Pratinjau &amp; Unduh PDF</a> --}}
                </div>

                <p class="detail__teks">
                    {{ $baris->count() }} catatan, total {{ $totalJam }} jam pada filter ini.
                </p>

                @if ($baris->isEmpty())
                    <p class="kosong">Belum ada realisasi pada filter ini.</p>
                @else
                    {{-- Rekap per ruang: mahasiswa bisa kompen di beberapa ruang sekaligus --}}
                    <div class="rel-bungkus">
                        <table class="rel">
                            <thead>
                                <tr>
                                    <th>Ruang</th>
                                    <th>Jumlah catatan</th>
                                    <th>Total jam</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach ($perRuang as $r)
                                    <tr>
                                        <td data-label="Ruang">{{ $r['ruang'] }}</td>
                                        <td data-label="Jumlah catatan">{{ $r['jumlah'] }}</td>
                                        <td data-label="Total jam">{{ $r['jam'] }} jam</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>

                    <div class="rel-bungkus">
                        <table class="rel rel--kartu">
                            <thead>
                                <tr>
                                    <th>Tanggal</th>
                                    <th>Ruang</th>
                                    <th>Kegiatan</th>
                                    <th>Jam mulai</th>
                                    <th>Jam selesai</th>
                                    <th>Jam kredit</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach ($baris as $k)
                                    <tr>
                                        <td data-label="Tanggal">{{ $k->tgl_kompen?->format('d/m/Y') ?? '-' }}</td>
                                        <td data-label="Ruang">{{ $k->ruang?->nama_ruang ?? '-' }}</td>
                                        <td data-label="Kegiatan">{{ $k->kegiatan ?: '-' }}</td>
                                        <td data-label="Jam mulai">{{ $k->jam_mulai ? substr($k->jam_mulai, 0, 5) : '-' }}</td>
                                        <td data-label="Jam selesai">{{ $k->jam_selesai ? substr($k->jam_selesai, 0, 5) : '-' }}</td>
                                        <td data-label="Jam kredit">{{ (int) $k->jumlah_jam_pelaksanaan }} jam</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            </div>
        @endif
    </section>
@endsection
