@extends('layouts.app')

@section('judul', 'Data Kompensasi Saya')

@push('css')
    <link rel="stylesheet" href="{{ aset('css/kelola-akun.css') }}">
    <link rel="stylesheet" href="{{ aset('css/data-kompen.css') }}">
    <link rel="stylesheet" href="{{ aset('css/pengawas.css') }}">
    <link rel="stylesheet" href="{{ aset('css/pratinjau.css') }}">
@endpush

@section('konten')
    <section class="kelola-kepala">
        <div class="kontainer">
            <h1>Data Kompensasi Saya</h1>
            <p>Jam Kompensasi, jam terlaksana, sisa, dan riwayat kompensasi kamu.</p>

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
                    <div class="ringkas__item">
                        <span class="ringkas__angka ringkas__angka--teks">{{ $ring['label'] }}</span>
                        <span class="ringkas__label">Status</span>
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
            <div class="panel detail">
                <div class="detail__bar">
                    <div>
                        <h2>{{ $mahasiswa->nama_mahasiswa }}</h2>
                        <p class="detail__teks">NIM {{ $mahasiswa->nim }} | {{ $mahasiswa->kelas?->label ?? 'Kelas tidak tercatat' }}</p>
                    </div>
                </div>

                {{-- ===== Progres ===== --}}
                @if (in_array($ring['status'], ['dibatalkan', 'tidak_ada'], true))
                    <p class="kosong kosong--cari">
                        {{ $ring['status'] === 'dibatalkan'
                            ? 'Semua kewajiban kompensasi kamu sudah dibatalkan.'
                            : 'Kamu belum punya kewajiban kompensasi.' }}
                    </p>
                @else
                    <div class="progres progres--besar" role="progressbar" aria-valuemin="0" aria-valuemax="100"
                         aria-valuenow="{{ $persen }}" aria-label="Progres kompensasi">
                        <span class="progres__isi {{ $ring['status'] === 'selesai' ? 'progres__isi--selesai' : '' }}"
                              style="width: {{ $persen }}%"></span>
                    </div>
                    <p class="detail__teks">{{ $ring['terlaksana'] }} dari {{ $ring['wajib'] }} jam terlaksana
                        ({{ $persen }}%), sisa {{ $ring['sisa'] }} jam.</p>
                @endif

                @if (session('galat'))
                    <p class="galat-umum">{{ session('galat') }}</p>
                @endif

                {{-- ===== Pengajuan dan form ===== --}}
                <div class="detail__bar detail__judul">
                    <h2>Pengajuan kompensasi</h2>
                    @if ($ring['sisa'] > 0)
                        <a href="{{ route('mahasiswa.lokasi') }}" class="btn btn--garis btn--kecil">Ajukan ke ruang</a>
                    @elseif ($ring['status'] === 'selesai')
                        <a href="{{ route('mahasiswa.form.pratinjau') }}" class="btn btn--solid btn--kecil">Form Kompensasi</a>
                    @endif
                </div>

                @if ($riwayatPengajuan->isEmpty())
                    <p class="kosong kosong--cari">Belum ada pengajuan.</p>
                @else
                    <ul class="riwayat-mhs">
                        @foreach ($riwayatPengajuan as $p)
                            <li class="riwayat-mhs__item">
                                <div class="riwayat-mhs__info">
                                    <strong>{{ $p->ruang?->nama_ruang ?? '-' }}</strong>
                                    <span>Diajukan {{ $p->tanggal_rencana?->format('d/m/Y') }}
                                        @if ($p->alasan_tolak) | {{ $p->alasan_tolak }} @endif
                                    </span>
                                </div>
                                <span class="lencana-kompen lencana-kompen--{{ in_array($p->status, ['diterima', 'selesai'], true) ? 'selesai' : ($p->status === 'menunggu' ? 'berjalan' : 'dibatalkan') }}">
                                    {{ $p->label_status }}
                                </span>
                                @if ($p->status === 'menunggu')
                                    <form method="POST" action="{{ route('mahasiswa.batal', $p->id) }}" class="riwayat-mhs__aksi">
                                        @csrf
                                        @method('PATCH')
                                        <button type="submit" class="btn btn--garis btn--kecil">Batalkan</button>
                                    </form>
                                @endif
                            </li>
                        @endforeach
                    </ul>
                @endif

                {{-- ===== Jam Kompensasi per periode ===== --}}
                <h2 class="detail__judul">Jam Kompensasi per periode</h2>

                @if ($kewajiban->isEmpty())
                    <p class="kosong kosong--cari">Belum ada jam kompensasi.</p>
                @else
                    <div class="tab" data-tab-grup>
                        @foreach ($kewajiban as $i => $k)
                            <button type="button" class="tab__btn {{ $i === 0 ? 'tab__btn--aktif' : '' }}"
                                    data-tab-btn="periode-{{ $i }}">
                                {{ $k['periode'] }}
                            </button>
                        @endforeach
                    </div>

                    @foreach ($kewajiban as $i => $k)
                        <div class="tab-panel" data-tab-panel="periode-{{ $i }}" @if ($i !== 0) hidden @endif>
                            <div class="rel-bungkus">
                                <table class="rel">
                                    <thead>
                                        <tr>
                                            <th>Periode</th>
                                            <th>Jam Kompensasi</th>
                                            <th>Terlaksana</th>
                                            <th>Sisa</th>
                                            <th>Status</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <tr>
                                            <td data-label="Periode">{{ $k['periode'] }}</td>
                                            <td data-label="Jam Kompensasi">{{ $k['jam'] }} jam</td>
                                            <td data-label="Terlaksana">{{ $k['terlaksana'] }} jam</td>
                                            <td data-label="Sisa">{{ $k['sisa'] }} jam</td>
                                            <td data-label="Status">
                                                @if ($k['batal'])
                                                    <span class="lencana-kompen lencana-kompen--dibatalkan">Dibatalkan</span>
                                                    @if ($k['alasan'])
                                                        <small class="sel-redup">{{ $k['alasan'] }}</small>
                                                    @endif
                                                @elseif ($k['sisa'] === 0)
                                                    <span class="lencana-kompen lencana-kompen--selesai">Selesai</span>
                                                @elseif ($k['terlaksana'] === 0)
                                                    <span class="lencana-kompen lencana-kompen--belum_mulai">Belum Mulai</span>
                                                @else
                                                    <span class="lencana-kompen lencana-kompen--berjalan">Berjalan</span>
                                                @endif
                                            </td>
                                        </tr>
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    @endforeach
                @endif

                {{-- ===== Riwayat realisasi ===== --}}
                <h2 class="detail__judul">Riwayat realisasi</h2>

                @if ($riwayat->isEmpty())
                    <p class="kosong kosong--cari">Belum ada realisasi kompensasi.</p>
                @else
                    <ul class="riwayat-mhs">
                        @foreach ($riwayat as $r)
                            <li class="riwayat-mhs__item">
                                <div class="riwayat-mhs__info">
                                    <strong>{{ $r['ruang'] }}</strong>
                                    <span>{{ $r['tanggal'] }}{{ $r['mulai'] ? ' | ' . $r['mulai'] . ' - ' . $r['selesai'] : '' }}</span>
                                    @if ($r['kegiatan'])
                                        <small>{{ $r['kegiatan'] }}</small>
                                    @endif
                                </div>
                                <span class="riwayat-mhs__jam">{{ $r['jam'] }} jam</span>

                                @if ($r['bukti']->isNotEmpty())
                                    <div class="bukti-mini riwayat-mhs__bukti">
                                        @foreach ($r['bukti'] as $b)
                                            <a href="{{ route('pengawas.bukti', $b->id) }}" target="_blank"
                                               rel="noopener" title="{{ $b->nama_asli }}">
                                                <img src="{{ route('pengawas.bukti', $b->id) }}" alt="Bukti" loading="lazy">
                                            </a>
                                        @endforeach
                                    </div>
                                @endif
                            </li>
                        @endforeach
                    </ul>
                @endif
            </div>
        @endif
    </section>
@endsection

@push('js')
    <script src="{{ aset('js/pengawas.js') }}"></script>
@endpush
