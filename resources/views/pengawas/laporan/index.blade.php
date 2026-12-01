@extends('layouts.app')

@section('judul', 'Laporan per Ruang')

@push('css')
    <link rel="stylesheet" href="{{ asset('css/kelola-akun.css') }}">
    <link rel="stylesheet" href="{{ asset('css/data-kompen.css') }}">
    <link rel="stylesheet" href="{{ asset('css/pengawas.css') }}">
    <link rel="stylesheet" href="{{ asset('css/pratinjau.css') }}">
@endpush

@section('konten')
    <section class="kelola-kepala">
        <div class="kontainer">
            <h1>Laporan per Ruang</h1>
            <p>Pilih ruang, periode, dan status lalu unduh laporan PDF.</p>
        </div>
    </section>

    <section class="kontainer kelola pengawas">
        <form method="GET" action="{{ route('pengawas.laporan.pratinjau') }}" class="panel filter-pengawas filter-pengawas--laporan">
            @if (session('galat'))
                <div class="galat-umum" style="width: 100%">{{ session('galat') }}</div>
            @endif

            <div class="field">
                <label for="l-ruang">Ruang <span class="wajib">*</span></label>
                <select id="l-ruang" name="ruang" required>
                    <option value="">Pilih ruang</option>
                    @foreach ($daftarRuang as $r)
                        <option value="{{ $r->id }}" @selected($ruangId === $r->id)>{{ $r->nama_ruang }}</option>
                    @endforeach
                </select>
            </div>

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
                <label for="l-status">Status</label>
                <select id="l-status" name="status">
                    <option value="semua" @selected($status === 'semua')>Semua status</option>
                    <option value="selesai" @selected($status === 'selesai')>Selesai</option>
                </select>
            </div>

            <div class="filter-pengawas__aksi">
                {{-- Pratinjau dulu; berkas PDF diunduh dari halaman itu dengan filter yang sama --}}
                <button type="submit" class="btn btn--solid btn--kecil">Pratinjau &amp; Unduh PDF</button>
            </div>
        </form>

        @if ($ruangId === 0)
            <div class="panel panel--jarak">
                <p class="kosong">
                    Belum ada ruang dipilih. Pilih ruang lalu tekan <strong>Pratinjau &amp; Unduh PDF</strong>.
                    Laporan memuat NIM, nama, kelas, jenis tugas, tanggal, jam kredit, dan status,
                    lengkap dengan kolom tanda tangan pengawas.
                </p>
            </div>
        @endif

        {{-- Laporan per sesi: satu berkas untuk satu kali buka kompen --}}
        <div class="panel panel--jarak">
            <div class="panel__kepala">
                <h2>Laporan per sesi buka kompensasi</h2>
                <span class="sel-redup">25 sesi terakhir</span>
            </div>

            @if ($riwayatSesi->isEmpty())
                <p class="kosong">
                    Belum ada sesi. Buka ruang di
                    <a href="{{ route('pengawas.lokasi') }}">Ruang Saya</a>, lalu laporan sesi bisa diunduh di sini.
                </p>
            @else
                <div class="rel-bungkus">
                    <table class="rel rel--kartu">
                        <thead>
                            <tr>
                                <th>Ruang</th>
                                <th>Dibuka</th>
                                <th>Ditutup</th>
                                <th>Kuota</th>
                                <th>Laporan</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($riwayatSesi as $s)
                                <tr>
                                    <td data-label="Ruang"><strong>{{ $s->ruang?->nama_ruang ?? '-' }}</strong></td>
                                    <td data-label="Dibuka">{{ $s->dibuka_pada?->format('d/m/Y H:i') ?? '-' }}</td>
                                    <td data-label="Ditutup">
                                        {{ $s->ditutup_pada?->format('d/m/Y H:i') ?? 'Masih terbuka' }}
                                    </td>
                                    <td data-label="Kuota">{{ (int) $s->kuota }}</td>
                                    <td data-label="Laporan">
                                        @include('partials.tombol-unduh', [
                                            'url' => route('pengawas.laporan.sesi.pratinjau', $s->id),
                                            'judul' => 'Pratinjau & unduh laporan sesi',
                                            'kelas' => 'btn--garis',
                                        ])
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </div>
    </section>
@endsection
