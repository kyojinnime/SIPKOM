@extends('layouts.app')

@section('judul', 'Pengajuan Kompensasi')

@push('css')
    <link rel="stylesheet" href="{{ asset('css/kelola-akun.css') }}">
    <link rel="stylesheet" href="{{ asset('css/data-kompen.css') }}">
    <link rel="stylesheet" href="{{ asset('css/pengawas.css') }}">
@endpush

@section('konten')
    <section class="kelola-kepala">
        <div class="kontainer">
            @if (auth()->user()->role === 'admin')
                <span class="mode-halaman">Mode lihat</span>
            @endif
            <h1>Pengajuan Kompensasi</h1>
            <p>
                @if (auth()->user()->role === 'admin')
                    Pantau pengajuan mahasiswa dari seluruh ruang. Admin hanya dapat melihat.
                @else
                    Terima atau tolak pengajuan mahasiswa di ruang yang kamu pegang.
                @endif
            </p>
            <div class="ringkas">
                <div class="ringkas__item">
                    <span class="ringkas__angka">{{ $hitung['menunggu'] ?? 0 }}</span>
                    <span class="ringkas__label">Menunggu</span>
                </div>
                <div class="ringkas__item">
                    <span class="ringkas__angka">{{ $hitung['diterima'] ?? 0 }}</span>
                    <span class="ringkas__label">Diterima</span>
                </div>
                <div class="ringkas__item">
                    <span class="ringkas__angka">{{ $total }}</span>
                    <span class="ringkas__label">Total sesuai filter</span>
                </div>
            </div>
        </div>
    </section>

    <section class="kontainer kelola pengawas">


        @if (session('sukses'))
            <div class="panel panel--pesan"><p class="pesan-sukses">{{ session('sukses') }}</p></div>
        @endif
        @if ($errors->any())
            <div class="panel panel--pesan"><p class="galat-umum">{{ $errors->first() }}</p></div>
        @endif

        <form method="GET" action="{{ route('pengawas.pengajuan') }}" class="panel filter-pengawas">
            <div class="field">
                <label for="p-ruang">Ruang</label>
                <select id="p-ruang" name="ruang">
                    <option value="">Semua ruang</option>
                    @foreach ($daftarRuang as $r)
                        <option value="{{ $r->id }}" @selected($ruangId === $r->id)>{{ $r->nama_ruang }}</option>
                    @endforeach
                </select>
            </div>
            <div class="field">
                <label for="p-sesi">Sesi</label>
                <select id="p-sesi" name="sesi">
                    <option value="">Semua sesi</option>
                    @foreach ($daftarSesi as $s)
                        <option value="{{ $s->id }}" @selected($sesiId === $s->id)>
                            {{ $s->ruang?->nama_ruang }} - {{ $s->dibuka_pada?->format('d/m/Y H:i') }}
                        </option>
                    @endforeach
                </select>
            </div>
            <div class="field field--cari">
                <label for="p-cari">Cari</label>
                <input type="search" id="p-cari" name="q" value="{{ $q }}" placeholder="Nama atau NIM">
            </div>
            <input type="hidden" name="status" value="{{ $status }}">
            <div class="filter-pengawas__aksi">
                <button type="submit" class="btn btn--solid btn--kecil">Terapkan</button>
                <a href="{{ route('pengawas.pengajuan') }}" class="btn btn--garis btn--kecil">Reset</a>
            </div>
        </form>

        <div class="panel">
            <div class="panel__kepala">
                <h2>Daftar pengajuan</h2>
                <div class="tab">
                    @foreach (['menunggu' => 'Menunggu', 'diterima' => 'Diterima', 'ditolak' => 'Ditolak', 'dibatalkan' => 'Dibatalkan', 'kedaluwarsa' => 'Kedaluwarsa'] as $kode => $label)
                        <a class="tab__btn {{ $status === $kode ? 'tab__btn--aktif' : '' }}"
                           href="{{ route('pengawas.pengajuan', array_merge(request()->except(['status', 'page']), ['status' => $kode])) }}">
                            {{ $label }}
                            <span class="tab__jumlah">{{ $hitung[$kode] ?? 0 }}</span>
                        </a>
                    @endforeach
                </div>
            </div>

            @if ($daftar->isEmpty())
                <p class="kosong">
                    Tidak ada pengajuan dengan filter ini.
                    @if ($hitung->isEmpty())
                        @if (auth()->user()->role === 'admin')
                            Pengajuan baru muncul setelah mahasiswa mengajukan di
                            <strong>Lokasi Kompensasi</strong> mereka dan pengawas ruang membuka sesi.
                        @else
                            Pengajuan baru muncul setelah mahasiswa mengajukan di
                            <strong>Lokasi Kompensasi</strong> mereka, dan mahasiswa hanya bisa
                            mengajukan bila ruangmu sedang dibuka di
                            <a href="{{ route('pengawas.lokasi') }}">Ruang Saya</a>.
                        @endif
                    @endif
                </p>
            @else
                <div class="rel-bungkus">
                    <table class="rel rel--kartu">
                        <thead>
                            <tr>
                                <th>Mahasiswa</th>
                                <th>Ruang / Sesi</th>
                                <th>Diajukan</th>
                                <th>Batas</th>
                                <th>Catatan</th>
                                <th>Status</th>
                                <th>Aksi</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($daftar as $p)
                                <tr>
                                    <td data-label="Mahasiswa">
                                        <strong>{{ $p->mahasiswa?->nama_mahasiswa ?? '-' }}</strong>
                                        <small class="sel-redup">{{ $p->mahasiswa?->nim }} | {{ $p->mahasiswa?->kelas?->label ?? '-' }}</small>
                                    </td>
                                    <td data-label="Ruang / Sesi">
                                        {{ $p->ruang?->nama_ruang ?? '-' }}
                                        <small class="sel-redup">{{ $p->sesi?->dibuka_pada?->format('d/m/Y H:i') }}</small>
                                    </td>
                                    <td data-label="Diajukan">{{ $p->tanggal_rencana?->format('d/m/Y') }}</td>
                                    <td data-label="Batas">{{ $p->batas_waktu?->format('d/m/Y H:i') }}</td>
                                    <td data-label="Catatan">{{ $p->catatan ?: '-' }}</td>
                                    <td data-label="Status">
                                        <span class="lencana-kompen lencana-kompen--{{ $p->status === 'diterima' ? 'selesai' : ($p->status === 'menunggu' ? 'berjalan' : 'dibatalkan') }}">
                                            {{ $p->label_status }}
                                        </span>
                                        @if ($p->alasan_tolak)
                                            <small class="sel-redup">{{ $p->alasan_tolak }}</small>
                                        @endif
                                    </td>
                                    <td data-label="Aksi">
                                        @can('proses', $p)
                                            @if ($p->status === 'menunggu')
                                                <div class="tindakan tindakan--tumpuk">
                                                    <form method="POST" action="{{ route('pengawas.pengajuan.terima', $p->id) }}">
                                                        @csrf
                                                        @method('PATCH')
                                                        <button type="submit" class="btn btn--solid btn--kecil">Terima</button>
                                                    </form>

                                                    <details class="tolak">
                                                        <summary class="btn btn--garis btn--kecil">Tolak</summary>
                                                        <form method="POST" action="{{ route('pengawas.pengajuan.tolak', $p->id) }}" class="tolak__form">
                                                            @csrf
                                                            @method('PATCH')
                                                            <input type="text" name="alasan" maxlength="255" placeholder="Alasan (opsional)">
                                                            <button type="submit" class="btn btn--bahaya btn--kecil">Kirim</button>
                                                        </form>
                                                    </details>
                                                </div>
                                            @else
                                                <span class="sel-redup">{{ $p->diproses_pada?->format('d/m/Y H:i') ?? '-' }}</span>
                                            @endif
                                        @else
                                            <span class="sel-redup">
                                                {{ $p->status === 'menunggu' ? 'Menunggu pengawas' : ($p->diproses_pada?->format('d/m/Y H:i') ?? '-') }}
                                            </span>
                                        @endcan
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>

                {{ $daftar->links() }}
            @endif
        </div>
    </section>
@endsection
