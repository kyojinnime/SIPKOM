@extends('layouts.app')

@section('judul', 'Pengajuan Kompensasi')

@push('css')
    <link rel="stylesheet" href="{{ aset('css/kelola-akun.css') }}">
    <link rel="stylesheet" href="{{ aset('css/data-kompen.css') }}">
    <link rel="stylesheet" href="{{ aset('css/pengawas.css') }}">
@endpush

@section('konten')
    <section class="kelola-kepala pengajuan-hero">
        <div class="kontainer">
            <span class="mode-halaman">Operasional pengajuan</span>
            <h1>Pengajuan Kompensasi</h1>
            <p>Terima atau tolak pengajuan mahasiswa di ruang yang dipegang, atau seluruh ruang untuk admin.
                Pengajuan yang diterima bisa dilanjutkan ke pencatatan jam dan penyelesaian.</p>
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

    <section class="kontainer kelola pengawas pengajuan-admin">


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
                    @foreach ($daftarSesi->sortByDesc('dibuka_pada') as $s)
                        <option value="{{ $s->id }}" data-ruang="{{ $s->ruang_id }}" @selected($sesiId === $s->id)>
                            {{ $s->ruang?->nama_ruang }} - {{ $s->dibuka_pada?->format('d/m/Y H:i') }}
                        </option>
                    @endforeach
                </select>
            </div>
            <div class="field field--cari">
                <label for="p-cari">Cari</label>
                <input type="search" id="p-cari" name="q" value="{{ $q }}" maxlength="50" placeholder="Nama atau NIM">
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
                <nav class="tab" aria-label="Filter status pengajuan">
                    @foreach (['menunggu' => 'Menunggu', 'diterima' => 'Diterima', 'selesai' => 'Selesai', 'ditolak' => 'Ditolak', 'dibatalkan' => 'Dibatalkan', 'kedaluwarsa' => 'Kedaluwarsa'] as $kode => $label)
                        <a class="tab__btn {{ $status === $kode ? 'tab__btn--aktif' : '' }}"
                           @if ($status === $kode) aria-current="page" @endif
                           href="{{ route('pengawas.pengajuan', array_merge(request()->except(['status', 'page']), ['status' => $kode])) }}">
                            {{ $label }}
                            <span class="tab__jumlah {{ $kode === 'menunggu' && ($hitung[$kode] ?? 0) > 0 ? 'tab__jumlah--menunggu' : '' }}">{{ $hitung[$kode] ?? 0 }}</span>
                        </a>
                    @endforeach
                </nav>
            </div>

            @if ($daftar->isEmpty())
                <div class="kosong kosong--pengajuan">
                    <span class="kosong__ikon" aria-hidden="true">
                        <svg viewBox="0 0 24 24"><path d="M4 5h16v14H4z"/><path d="M4 13h4l2 2h4l2-2h4"/></svg>
                    </span>
                    <p>
                        @if ($total === 0)
                            Belum ada pengajuan pada filter ini. Pengajuan baru muncul setelah mahasiswa mengajukan di
                            <strong>Lokasi Kompensasi</strong> mereka dan ruang sedang dibuka di
                            <a href="{{ route('pengawas.lokasi') }}">Ruang Saya</a>.
                        @else
                            Tidak ada pengajuan berstatus <strong>{{ ucfirst($status) }}</strong> saat ini.
                            Ada {{ $total }} pengajuan pada filter ruang, sesi, dan pencarian ini.
                        @endif
                    </p>
                </div>
            @else
                <div class="rel-bungkus">
                    <table class="rel rel--kartu">
                        <thead>
                            <tr>
                                <th scope="col">Mahasiswa</th>
                                <th scope="col">Ruang / Sesi</th>
                                <th scope="col">Diajukan</th>
                                <th scope="col">Batas</th>
                                <th scope="col">Catatan</th>
                                <th scope="col">Status</th>
                                <th scope="col">Aksi</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($daftar as $p)
                                <tr class="baris-masuk" style="--i: {{ min($loop->index, 8) }}">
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
                                        <span class="lencana-kompen lencana-kompen--{{ in_array($p->status, ['diterima', 'selesai'], true) ? 'selesai' : ($p->status === 'menunggu' ? 'berjalan' : 'dibatalkan') }}">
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
                                                    <form method="POST" action="{{ route('pengawas.pengajuan.terima', $p->id) }}"
                                                          data-konfirmasi="Terima pengajuan {{ $p->mahasiswa?->nama_mahasiswa ?? 'mahasiswa' }} di {{ $p->ruang?->nama_ruang ?? 'ruang ini' }}?"
                                                          data-konfirmasi-ok="Ya, terima">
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
                                            @elseif ($p->status === 'diterima')
                                                <div class="tindakan tindakan--tumpuk">
                                                    <span class="sel-redup">Diterima {{ $p->diproses_pada?->format('d/m/Y H:i') ?? '-' }}</span>
                                                    <a class="btn btn--garis btn--kecil"
                                                       href="{{ route('pengawas.pengawasan', ['ruang' => $p->ruang_id, 'q' => $p->mahasiswa?->nim]) }}"
                                                       title="Buka pengawasan untuk mencatat jam dan menyelesaikan">
                                                        Catat &amp; selesaikan
                                                    </a>
                                                </div>
                                            @elseif ($p->status === 'selesai')
                                                <span class="sel-redup">Selesai {{ $p->selesai_pada?->format('d/m/Y H:i') ?? '-' }}</span>
                                            @else
                                                <span class="sel-redup">Diproses {{ $p->diproses_pada?->format('d/m/Y H:i') ?? '-' }}</span>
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

@push('js')
    <script src="{{ aset('js/pengajuan.js') }}"></script>
@endpush
