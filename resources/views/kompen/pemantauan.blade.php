@extends('layouts.app')

@section('judul', 'Pemantauan Mahasiswa')

@push('css')
    <link rel="stylesheet" href="{{ aset('css/kelola-akun.css') }}">
    <link rel="stylesheet" href="{{ aset('css/data-kompen.css') }}">
    <link rel="stylesheet" href="{{ aset('css/pemantauan.css') }}">
@endpush

@section('konten')
    {{-- ===== Kepala: ringkasan ===== --}}
    <section class="kelola-kepala">
        <div class="kontainer">
            <span class="mode-halaman">Monitoring per periode</span>
            <h1>Pemantauan Mahasiswa</h1>
            <p>
                @if ($admin)
                    Ringkasan progres seluruh mahasiswa pada periode terpilih.
                @else
                    Progres dan pengajuan mahasiswa perwalian Anda.
                @endif
            </p>
            <div class="ringkas">
                <div class="ringkas__item">
                    <span class="ringkas__angka">{{ $hitung['total'] }}</span>
                    <span class="ringkas__label">Mahasiswa</span>
                </div>
                <div class="ringkas__item">
                    <span class="ringkas__angka">{{ $hitung['selesai'] }}</span>
                    <span class="ringkas__label">Selesai</span>
                </div>
                <div class="ringkas__item">
                    <span class="ringkas__angka">{{ $hitung['berjalan'] }}</span>
                    <span class="ringkas__label">Berjalan</span>
                </div>
                <div class="ringkas__item">
                    <span class="ringkas__angka">{{ $hitung['belum'] }}</span>
                    <span class="ringkas__label">Belum mulai</span>
                </div>
                <div class="ringkas__item">
                    <span class="ringkas__angka">{{ $hitung['sisa'] }}</span>
                    <span class="ringkas__label">Total sisa jam</span>
                </div>
            </div>
        </div>
    </section>

    <section class="kontainer kelola pemantauan">

        @error('pemantauan')
            <div class="galat-umum" role="alert">{{ $message }}</div>
        @enderror

        {{-- ===== Pengajuan aktif yang perlu dipantau ===== --}}
        <div class="panel">
            <div class="panel__kepala">
                <div class="panel__identitas">
                    <h2>{{ $admin ? 'Pengajuan aktif seluruh mahasiswa' : 'Pengajuan aktif mahasiswa perwalian' }}</h2>
                    <span class="sel-redup">
                        {{ $admin ? 'Seluruh kelas pada periode terpilih' : 'Kelas yang ditugaskan kepada Anda' }}
                    </span>
                </div>
                @if ($hitung['menunggu'] > 0)
                    <a href="#pm-daftar" class="lencana-kompen lencana-kompen--berjalan">
                        {{ $hitung['menunggu'] }} menunggu tanggapan
                    </a>
                @else
                    <span class="lencana-kompen lencana-kompen--tidak_ada">Tidak ada yang menunggu</span>
                @endif
            </div>

            @if ($pengajuanTerbaru->isEmpty())
                <div class="kosong-panel">
                    <span class="kosong-panel__ikon" aria-hidden="true">
                        <svg viewBox="0 0 24 24"><path d="M4 5h16v14a1 1 0 0 1-1 1H5a1 1 0 0 1-1-1V5Z"/><path d="m8 9h8M8 13h5"/></svg>
                    </span>
                    <strong>Belum ada pengajuan aktif</strong>
                    <span>
                        {{ $admin
                            ? 'Pengajuan mahasiswa pada periode ini akan muncul di sini.'
                            : 'Pengajuan dari mahasiswa perwalian Anda akan muncul di sini.' }}
                    </span>
                </div>
            @else
                <div class="rel-bungkus">
                    <table class="rel rel--kartu">
                        <thead>
                            <tr>
                                <th>Mahasiswa</th>
                                <th>Ruang</th>
                                <th>Diajukan</th>
                                <th>Batas</th>
                                <th>Status</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($pengajuanTerbaru as $p)
                                <tr>
                                    <td data-label="Mahasiswa">
                                        <strong>{{ $p->mahasiswa?->nama_mahasiswa ?? '-' }}</strong>
                                        <small class="sel-redup">{{ $p->mahasiswa?->nim }}</small>
                                    </td>
                                    <td data-label="Ruang">{{ $p->ruang?->nama_ruang ?? '-' }}</td>
                                    <td data-label="Diajukan">{{ $p->tanggal_rencana?->format('d/m/Y') ?? '-' }}</td>
                                    <td data-label="Batas">{{ $p->batas_waktu?->format('d/m/Y H:i') ?? '-' }}</td>
                                    <td data-label="Status">
                                        <span class="lencana-kompen lencana-kompen--{{ $p->status === 'diterima' ? 'selesai' : 'berjalan' }}">
                                            {{ $p->label_status }}
                                        </span>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </div>

        {{-- ===== Filter ===== --}}
        <form method="GET" action="{{ route('kompen.pemantauan') }}" class="panel panel--saring">
            {{-- Ukuran halaman ikut terkirim agar filter tidak mengembalikannya ke bawaan --}}
            <input type="hidden" name="per_page" value="{{ $perHalaman }}">
            <div class="panel__identitas panel__identitas--saring">
                <h2>Saring data mahasiswa</h2>
                <span class="sel-redup">Filter di bawah juga berlaku untuk unduhan Excel.</span>
            </div>

            <div class="filter-pengawas">
                <div class="field">
                    <label for="pm-periode">Periode</label>
                    <select id="pm-periode" name="periode">
                        @foreach ($daftarPeriode as $p)
                            <option value="{{ $p->id }}" @selected($periodeId === $p->id)>
                                {{ ucfirst($p->semester) }} {{ $p->tahun_ajaran }}{{ $p->aktif ? ' (aktif)' : '' }}
                            </option>
                        @endforeach
                    </select>
                </div>
                <div class="field">
                    <label for="pm-status">Status</label>
                    <select id="pm-status" name="status">
                        <option value="semua" @selected($status === 'semua')>Semua status</option>
                        <option value="belum_mulai" @selected($status === 'belum_mulai')>Belum Mulai</option>
                        <option value="berjalan" @selected($status === 'berjalan')>Berjalan</option>
                        <option value="selesai" @selected($status === 'selesai')>Selesai</option>
                    </select>
                </div>
                <div class="field field--cari">
                    <label for="pm-cari">Cari</label>
                    <input type="search" id="pm-cari" name="q" value="{{ $q }}" placeholder="Nama atau NIM">
                </div>
                <div class="filter-pengawas__aksi">
                    <button type="submit" class="btn btn--solid btn--kecil">Terapkan</button>
                    <a href="{{ route('kompen.pemantauan') }}" class="btn btn--garis btn--kecil">Reset</a>
                    {{-- Pratinjau Excel mengikuti filter yang sedang aktif --}}
                    <a href="{{ route('kompen.pemantauan.pratinjau', array_filter([
                            'periode' => $periodeId,
                            'status'  => $status !== 'semua' ? $status : null,
                            'q'       => $q !== '' ? $q : null,
                        ])) }}" class="btn btn--garis btn--kecil">Pratinjau &amp; Unduh Excel</a>
                </div>
            </div>
        </form>

        {{-- ===== Daftar mahasiswa ===== --}}
        <div class="panel" id="pm-daftar">
            <div class="panel__kepala">
                <div class="panel__identitas">
                    <h2>Progres mahasiswa</h2>
                    <span class="sel-redup">{{ $totalTampil }} mahasiswa pada filter ini</span>
                </div>
            </div>

            @if ($daftar->isEmpty())
                <div class="kosong-panel">
                    <span class="kosong-panel__ikon" aria-hidden="true">
                        <svg viewBox="0 0 24 24"><circle cx="9" cy="8" r="3.2"/><path d="M3.5 19c.6-3 2.8-4.6 5.5-4.6S14.4 16 15 19"/><circle cx="17" cy="9" r="2.6"/><path d="M13.8 18.4c.5-2.6 2.3-4 4.6-4 1.6 0 3 .8 3.8 2.2"/></svg>
                    </span>
                    <strong>Tidak ada mahasiswa pada filter ini</strong>
                    <span>Coba pilih periode lain atau tekan <b>Reset</b> untuk menampilkan semua mahasiswa.</span>
                </div>
            @else
                <div class="rel-bungkus" id="daftar">
                    <table class="rel rel--kartu">
                        <thead>
                            <tr>
                                <th>Mahasiswa</th>
                                <th>Kelas</th>
                                <th>Progres</th>
                                <th>Sisa</th>
                                <th>Pengajuan</th>
                                <th>Status</th>
                                <th></th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($daftar as $m)
                                <tr>
                                    <td data-label="Mahasiswa">
                                        <strong>{{ $m['nama'] }}</strong>
                                        <small class="sel-redup">{{ $m['nim'] }}</small>
                                    </td>
                                    <td data-label="Kelas">{{ $m['kelas'] }}</td>
                                    <td data-label="Progres">
                                        <div class="progres" role="progressbar" aria-valuemin="0" aria-valuemax="100"
                                             aria-valuenow="{{ $m['persen'] }}" aria-label="Progres {{ $m['nama'] }}">
                                            <span class="progres__isi {{ $m['status'] === 'selesai' ? 'progres__isi--selesai' : '' }}"
                                                  style="width: {{ $m['persen'] }}%"></span>
                                        </div>
                                        <small>{{ $m['terlaksana'] }} dari {{ $m['wajib'] }} jam</small>
                                    </td>
                                    <td data-label="Sisa">{{ $m['sisa'] }} jam</td>
                                    <td data-label="Pengajuan">
                                        @if ($m['pengajuan'] > 0)
                                            {{ $m['pengajuan'] }} aktif
                                            @if ($m['pengajuan_menunggu'] > 0)
                                                <small class="sel-redup">{{ $m['pengajuan_menunggu'] }} menunggu</small>
                                            @endif
                                        @else
                                            -
                                        @endif
                                    </td>
                                    <td data-label="Status">
                                        <span class="lencana-kompen lencana-kompen--{{ $m['status'] }}">{{ $m['label'] }}</span>
                                    </td>
                                    <td data-label="Detail">
                                        <a href="{{ route('kompen.mahasiswa', $m['mahasiswa_id']) }}"
                                           class="btn btn--garis btn--kecil">Detail</a>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>

                {{-- Kaki daftar: jumlah yang tampil dan ukuran halaman, sama seperti Data Kompensasi --}}
                <div class="daftar-kaki">
                    <span class="daftar-kaki__info">Menampilkan {{ $daftar->firstItem() }}–{{ $daftar->lastItem() }} dari {{ $daftar->total() }} mahasiswa</span>
                    @include('partials.ukuran-halaman')
                </div>

                {{ $daftar->links() }}
            @endif
        </div>
    </section>
@endsection
