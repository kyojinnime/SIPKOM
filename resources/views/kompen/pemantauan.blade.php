@extends('layouts.app')

@section('judul', 'Pemantauan Mahasiswa')

@push('css')
    <link rel="stylesheet" href="{{ aset('css/kelola-akun.css') }}">
    <link rel="stylesheet" href="{{ aset('css/data-kompen.css') }}">
    <link rel="stylesheet" href="{{ aset('css/pemantauan.css') }}">
@endpush

@section('konten')
    @if (!empty($pesanBlokir))
        {{-- Halaman tidak bisa menampilkan data: tampilkan alasannya, bukan daftar kosong. --}}
        <section class="kelola-kepala">
            <div class="kontainer">
                <h1>Pemantauan Mahasiswa</h1>
                <p>Pantau progres dan pengajuan kompensasi mahasiswa perwalian.</p>
            </div>
        </section>
        <section class="kontainer kelola">
            <div class="panel">
                <p class="galat-umum" role="alert">{{ $pesanBlokir }}</p>
                <a href="{{ route('beranda') }}" class="btn btn--garis">Ke Beranda</a>
            </div>
        </section>
    @else
        @php
            // Status pills: label pendek dan jumlahnya mengikuti hasil pencarian.
            $pil = ['semua' => 'Semua', 'belum_mulai' => 'Belum Mulai', 'berjalan' => 'Berjalan', 'selesai' => 'Selesai'];
            $jumlahCari = $hitungStatus->sum();
        @endphp

        {{-- ===== Kepala: ringkasan ===== --}}
        <section class="kelola-kepala">
            <div class="kontainer">
                <span class="mode-halaman">Monitoring per periode</span>
                <h1>Pemantauan Mahasiswa</h1>
                <p>
                    @if ($admin)
                        Ringkasan progres seluruh mahasiswa
                    @else
                        Progres dan pengajuan mahasiswa perwalian Anda
                    @endif
                    pada {{ $periode->label() }}.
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

                @include('kompen.partials.meter', [
                    'persen' => $hitung['total'] > 0 ? (int) round($hitung['selesai'] / $hitung['total'] * 100) : 0,
                    'teks' => $hitung['selesai'].' dari '.$hitung['total'].' mahasiswa sudah selesai',
                ])
            </div>
        </section>

        <section class="kontainer kelola pemantauan">
            @error('pemantauan')
                <div class="galat-umum" role="alert">{{ $message }}</div>
            @enderror

            {{-- ===== Pengajuan aktif yang perlu dipantau ===== --}}
            <div class="panel" id="pm-pengajuan">
                <div class="panel__kepala">
                    <div class="panel__identitas">
                        <h2>{{ $admin ? 'Pengajuan aktif seluruh mahasiswa' : 'Pengajuan aktif mahasiswa perwalian' }}</h2>
                        <span class="sel-redup">
                            {{ $admin ? 'Seluruh kelas pada periode terpilih' : 'Kelas yang ditugaskan kepada Anda' }}
                        </span>
                    </div>
                    @if ($hitung['menunggu'] > 0)
                        @if ($admin)
                            <a href="{{ route('pengawas.pengajuan') }}" class="lencana-kompen lencana-kompen--berjalan">
                                {{ $hitung['menunggu'] }} menunggu tanggapan
                            </a>
                        @else
                            <span class="lencana-kompen lencana-kompen--berjalan">
                                {{ $hitung['menunggu'] }} menunggu tanggapan
                            </span>
                        @endif
                    @else
                        <span class="lencana-kompen lencana-kompen--tidak_ada">Tidak ada yang menunggu</span>
                    @endif
                </div>

                @if ($pengajuanTerbaru->isEmpty())
                    <div class="kosong-panel kosong-panel--ringkas">
                        <span class="kosong-panel__ikon" aria-hidden="true">
                            <svg viewBox="0 0 24 24"><path d="M4 5h16v14a1 1 0 0 1-1 1H5a1 1 0 0 1-1-1V5Z"/><path d="m8 9h8M8 13h5"/></svg>
                        </span>
                        <div class="kosong-panel__teks">
                            <strong>Belum ada pengajuan aktif</strong>
                            <span>
                                {{ $admin
                                    ? 'Pengajuan mahasiswa pada periode ini akan muncul di sini.'
                                    : 'Pengajuan dari mahasiswa perwalian Anda akan muncul di sini.' }}
                            </span>
                        </div>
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
                                            <span class="lencana-kompen lencana-kompen--{{ $p->status === \App\Models\PengajuanKompen::DITERIMA ? 'selesai' : 'berjalan' }}">
                                                {{ $p->label_status }}
                                            </span>
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                    <p class="panel__catatan">Menampilkan {{ $pengajuanTerbaru->count() }} pengajuan aktif terbaru.</p>
                @endif
            </div>

            {{-- ===== Filter ===== --}}
            <form method="GET" action="{{ route('kompen.pemantauan') }}" class="panel panel--saring" data-form-saring>
                {{-- Ukuran halaman ikut terkirim agar filter tidak mengembalikannya ke bawaan --}}
                <input type="hidden" name="per_page" value="{{ $perHalaman }}">
                {{-- Status aktif ikut terkirim agar tidak hilang saat periode diganti --}}
                @if ($status !== 'semua')
                    <input type="hidden" name="status" value="{{ $status }}">
                @endif

                <div class="panel__identitas panel__identitas--saring">
                    <h2>Saring data mahasiswa</h2>
                    <span class="sel-redup">Periode dan pencarian berlaku untuk daftar mahasiswa di bawah.</span>
                </div>

                <div class="filter-pengawas">
                    <div class="field">
                        <label for="pm-periode">Periode</label>
                        <select id="pm-periode" name="periode" data-otomatis>
                            @foreach ($daftarPeriode as $p)
                                <option value="{{ $p->id }}" @selected($periodeId === $p->id)>
                                    {{ ucfirst($p->semester) }} {{ $p->tahun_ajaran }}{{ $p->aktif ? ' (aktif)' : '' }}
                                </option>
                            @endforeach
                        </select>
                    </div>
                    <div class="field field--cari">
                        <label for="pm-cari">Cari</label>
                        <input type="search" id="pm-cari" name="q" value="{{ $q }}" placeholder="Nama atau NIM">
                    </div>
                    <div class="filter-pengawas__aksi">
                        <button type="submit" class="btn btn--solid btn--kecil">Terapkan</button>
                        <a href="{{ route('kompen.pemantauan') }}" class="btn btn--garis btn--kecil">Reset</a>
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

                {{-- Tab status: sekali klik, jumlahnya mengikuti pencarian, tanpa JavaScript --}}
                <div class="tab" role="group" aria-label="Filter status">
                    @foreach ($pil as $kode => $nama)
                        @php
                            $jumlah = $kode === 'semua' ? $jumlahCari : ($hitungStatus[$kode] ?? 0);
                            $tautanTab = request()->fullUrlWithQuery([
                                'status' => $kode === 'semua' ? null : $kode,
                                'page' => null,
                            ]).'#pm-daftar';
                            // fullUrlWithQuery menyisakan "?" saat semua parameter dibuang.
                            $tautanTab = str_replace('?#', '#', $tautanTab);
                        @endphp
                        <a href="{{ $tautanTab }}"
                           class="tab__btn {{ $status === $kode ? 'tab__btn--aktif' : '' }}"
                           @if ($status === $kode) aria-current="true" @endif>
                            {{ $nama }} <span class="tab__jumlah">{{ $jumlah }}</span>
                        </a>
                    @endforeach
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
                    <div class="kompen-tabel kompen-tabel--pemantauan" id="daftar">
                        <div class="daftar-kepala">
                            <span>No</span>
                            <span>Nama Mahasiswa</span>
                            <span>Kelas</span>
                            <span>Progres</span>
                            <span>Status</span>
                            <span></span>
                        </div>

                        <ul class="daftar daftar--kompen daftar--pemantauan">
                            @foreach ($daftar as $m)
                                <li class="baris">
                                    <span class="nomor">{{ $daftar->firstItem() + $loop->index }}</span>

                                    <div class="identitas">
                                        <span class="avatar" aria-hidden="true">{{ $m['inisial'] }}</span>
                                        <div class="identitas__teks">
                                            <a href="{{ route('kompen.mahasiswa', $m['mahasiswa_id']) }}"
                                               class="identitas__nama identitas__tautan"
                                               title="{{ $m['nama'] }}">{{ $m['nama'] }}</a>
                                            <span class="identitas__email">{{ $m['nim'] }}</span>
                                            @if ($m['pengajuan'] > 0)
                                                <span class="penanda-pengajuan">
                                                    {{ $m['pengajuan'] }} pengajuan aktif
                                                    @if ($m['pengajuan_menunggu'] > 0)
                                                        , {{ $m['pengajuan_menunggu'] }} menunggu
                                                    @endif
                                                </span>
                                            @endif
                                        </div>
                                    </div>

                                    {{-- Lencana setelah identitas agar di HP tetap sebaris dengan nama --}}
                                    <span class="lencana-kompen lencana-kompen--{{ $m['status'] }}">{{ $m['label'] }}</span>

                                    <div class="meta kol-kelas">
                                        <span class="lbl">Kelas</span>
                                        <strong>{{ $m['kelas'] }}</strong>
                                    </div>

                                    <div class="kol-progres">
                                        <span class="lbl">Progres</span>
                                        @if (in_array($m['status'], ['dibatalkan', 'tidak_ada'], true))
                                            <span class="progres__kosong">-</span>
                                        @else
                                            <div class="progres" role="progressbar" aria-valuemin="0" aria-valuemax="100"
                                                 aria-valuenow="{{ $m['persen'] }}" aria-label="Progres {{ $m['nama'] }}">
                                                <span class="progres__isi {{ $m['status'] === 'selesai' ? 'progres__isi--selesai' : '' }}"
                                                      style="width: {{ $m['persen'] }}%"></span>
                                            </div>
                                            <small>{{ $m['terlaksana'] }} dari {{ $m['wajib'] }} jam, sisa {{ $m['sisa'] }} jam</small>
                                        @endif
                                    </div>

                                    <div class="tindakan">
                                        <a href="{{ route('kompen.mahasiswa', $m['mahasiswa_id']) }}" class="aksi-ikon"
                                           aria-label="Detail progres {{ $m['nama'] }}" title="Detail progres">
                                            <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M2 12s3.6-7 10-7 10 7 10 7-3.6 7-10 7-10-7-10-7z"/><circle cx="12" cy="12" r="3"/></svg>
                                        </a>
                                    </div>
                                </li>
                            @endforeach
                        </ul>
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
    @endif
@endsection

@push('js')
    {{-- Periode langsung diterapkan saat diganti; pencarian tetap lewat tombol/Enter. --}}
    <script src="{{ aset('js/saring.js') }}"></script>
@endpush
