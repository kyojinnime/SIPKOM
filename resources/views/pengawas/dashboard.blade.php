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
            <div class="dp-kepala">
                <div>
                    <h1>Dashboard Pengawas</h1>
                    <p>Ringkasan ruang dan realisasi yang kamu awasi.</p>
                </div>

                <span class="dp-bulan">
                    <span class="dp-bulan__label">Bulan berjalan</span>
                    <span class="dp-bulan__nilai">{{ $bulan }}</span>
                </span>
            </div>
        </div>
    </section>

    <section class="kontainer kelola pengawas dp">
        <div class="dp-atas">
            {{-- Ringkasan angka: satu panel, bukan lima kartu yang berdiri sendiri. --}}
            <section class="panel dp-panel" style="--i: 0" aria-labelledby="dp-status">
                <div class="panel__kepala">
                    <div>
                        <h2 id="dp-status">Status pengawasan</h2>
                        <p class="panel__ket">{{ $labelRuang }} dan mahasiswa yang kamu awasi.</p>
                    </div>
                    <a class="dp-tautan" href="{{ route('pengawas.pengawasan') }}">
                        Data diawasi
                        <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M5 12h14M13 6l6 6-6 6"/></svg>
                    </a>
                </div>

                <div class="dp-metrik">
                    <div class="dp-metrik__item">
                        <span class="dp-metrik__label">Ruang dibuka</span>
                        <strong class="dp-metrik__angka">{{ $ruangDibuka }}<small>/{{ $ruangDipegang }}</small></strong>
                        <span class="dp-metrik__ket">
                            @if ($ruangPenuh > 0)
                                {{ $ruangPenuh }} ruang penuh
                            @elseif ($ruangDibuka > 0)
                                Masih ada slot kosong
                            @else
                                Belum ada ruang dibuka
                            @endif
                        </span>
                        <a href="{{ $urlLokasi }}" class="dp-metrik__tautan">{{ $labelLokasi }}</a>
                    </div>

                    <div class="dp-metrik__item">
                        <span class="dp-metrik__label">Mahasiswa berkompensasi</span>
                        <strong class="dp-metrik__angka">{{ $mahasiswaBerjalan }}</strong>
                        <span class="dp-metrik__ket">
                            {{ $statusRingkas['belum_mulai'] }} belum ·
                            {{ $statusRingkas['berjalan'] }} berjalan ·
                            {{ $statusRingkas['selesai'] }} selesai
                        </span>
                        <a href="{{ route('pengawas.pengawasan') }}" class="dp-metrik__tautan">Lihat data diawasi</a>
                    </div>

                    <div class="dp-metrik__item">
                        <span class="dp-metrik__label">Jam dikreditkan</span>
                        <strong class="dp-metrik__angka">{{ $jamBulanIni }}</strong>
                        <span class="dp-metrik__ket">{{ $bulan }} · total sisa {{ $totalSisa }} jam</span>
                    </div>
                </div>

                @if ($totalWajib > 0)
                    <div class="dp-progres">
                        <div class="dp-progres__teks">
                            <span>{{ $totalTerlaksana }} dari {{ $totalWajib }} jam terlaksana</span>
                            <strong>{{ $persenJam }}% tuntas</strong>
                        </div>
                        <div class="dp-bilah" role="progressbar" aria-valuemin="0" aria-valuemax="100"
                             aria-valuenow="{{ $persenJam }}"
                             aria-label="Progres jam kompensasi mahasiswa di ruang yang kamu awasi">
                            <span class="dp-bilah__isi" style="--bagian: {{ $persenJam }}%"></span>
                        </div>
                    </div>
                @else
                    <p class="dp-kosong-inline">Belum ada kewajiban jam kompensasi untuk mahasiswa di ruangmu.</p>
                @endif
            </section>

            {{-- Antrean yang benar-benar perlu disentuh pengawas. --}}
            <section class="panel dp-panel" style="--i: 1" aria-labelledby="dp-tindak">
                <div class="panel__kepala">
                    <div>
                        <h2 id="dp-tindak">Perlu tindakan</h2>
                        <p class="panel__ket">Menunggu keputusanmu.</p>
                    </div>
                </div>

                <ul class="dp-tindak">
                    <li>
                        <a class="dp-tindak__item {{ $pengajuanMenunggu > 0 ? 'dp-tindak__item--perlu' : '' }}"
                           href="{{ route('pengawas.pengajuan') }}">
                            <span class="dp-tindak__ikon" aria-hidden="true">
                                <svg viewBox="0 0 24 24"><path d="M9 11l3 3 8-8"/><path d="M21 12v6a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V6a2 2 0 0 1 2-2h9"/></svg>
                            </span>
                            <span class="dp-tindak__teks">
                                <strong>Pengajuan kompensasi</strong>
                                <small>{{ $pengajuanMenunggu > 0 ? $pengajuanMenunggu . ' pengajuan menunggu keputusan' : 'Tidak ada pengajuan menunggu' }}</small>
                            </span>
                            <span class="dp-tindak__angka">{{ $pengajuanMenunggu }}</span>
                            <svg class="dp-tindak__panah" viewBox="0 0 24 24" aria-hidden="true"><path d="M9 18l6-6-6-6"/></svg>
                        </a>
                    </li>
                    <li>
                        <a class="dp-tindak__item {{ $ruangPenuh > 0 ? 'dp-tindak__item--perlu' : '' }}"
                           href="{{ $urlLokasi }}">
                            <span class="dp-tindak__ikon" aria-hidden="true">
                                <svg viewBox="0 0 24 24"><path d="M3 21h18M5 21V7l7-4 7 4v14M9 9h1M9 13h1M9 17h1M14 9h1M14 13h1M14 17h1"/></svg>
                            </span>
                            <span class="dp-tindak__teks">
                                <strong>Ruang penuh</strong>
                                <small>{{ $ruangPenuh > 0 ? $ruangPenuh . ' ruang sudah memenuhi kuota' : 'Semua ruang masih punya slot' }}</small>
                            </span>
                            <span class="dp-tindak__angka">{{ $ruangPenuh }}</span>
                            <svg class="dp-tindak__panah" viewBox="0 0 24 24" aria-hidden="true"><path d="M9 18l6-6-6-6"/></svg>
                        </a>
                    </li>
                </ul>

                <p class="dp-catatan">Proses pengajuan sebelum batas waktunya lewat.</p>
            </section>
        </div>

        {{-- Status per ruang: informasi yang tidak terbaca dari angka ringkasan. --}}
        <section class="panel dp-panel panel--jarak" style="--i: 2" aria-labelledby="dp-ruang">
            <div class="panel__kepala">
                <div>
                    <h2 id="dp-ruang">Ruang kompensasi</h2>
                    <p class="panel__ket">Status buka dan sisa slot saat ini.</p>
                </div>
                <a class="dp-tautan" href="{{ $urlLokasi }}">
                    {{ $labelLokasi }}
                    <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M5 12h14M13 6l6 6-6 6"/></svg>
                </a>
            </div>

            @if ($ruang->isEmpty())
                <p class="kosong">Belum ada ruang yang ditugaskan kepadamu.</p>
            @else
                <ul class="dp-ruang">
                    @foreach ($ruang as $r)
                        @php
                            $sesi = $r->sesiTerbuka;
                            $buka = $r->aktif && $r->status_tersedia;
                            $terisi = (int) ($sesi->aktif_count ?? 0);
                            $penuh = $buka && $sesi !== null && $sesi->kuota > 0 && $terisi >= $sesi->kuota;
                            $label = ! $r->aktif ? 'Nonaktif' : ($penuh ? 'Penuh' : ($buka ? 'Dibuka' : 'Ditutup'));
                            $warna = ! $r->aktif ? 'mati' : ($penuh ? 'penuh' : ($buka ? 'buka' : 'tutup'));
                        @endphp
                        <li class="dp-ruang__baris">
                            <span class="dp-ruang__nama">{{ $r->nama_ruang }}</span>
                            <span class="dp-lencana dp-lencana--{{ $warna }}">{{ $label }}</span>
                            <span class="dp-ruang__slot">{{ $buka && $sesi ? $terisi . ' / ' . $sesi->kuota . ' slot' : '—' }}</span>
                            <a class="dp-ruang__tautan" href="{{ $urlLokasi }}"
                               aria-label="Kelola {{ $r->nama_ruang }}">Kelola</a>
                        </li>
                    @endforeach
                </ul>
            @endif
        </section>

        <section class="panel panel--jarak" style="--i: 3" aria-labelledby="dp-realisasi">
            <div class="panel__kepala">
                <h2 id="dp-realisasi">Realisasi terbaru</h2>
                <a href="{{ route('pengawas.pengawasan') }}" class="btn btn--garis btn--kecil">Catat Jam</a>
            </div>

            @if ($terbaru->isEmpty())
                <p class="kosong">Belum ada realisasi di ruang yang kamu pegang.</p>
            @else
                <div class="rel-bungkus">
                    <table class="rel rel--kartu">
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
        </section>

        @if ($pengajuanMenungguTerbaru->isNotEmpty())
            <section class="panel panel--jarak" style="--i: 4" aria-labelledby="dp-menunggu">
                <div class="panel__kepala">
                    <h2 id="dp-menunggu">Pengajuan menunggu</h2>
                    <a href="{{ route('pengawas.pengajuan') }}" class="btn btn--garis btn--kecil">Proses pengajuan</a>
                </div>

                <div class="rel-bungkus">
                    <table class="rel rel--kartu">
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
                                    <td data-label="Batas">
                                        <span class="dp-batas">
                                            {{ $p->batas_waktu?->locale('id')->translatedFormat('j M Y') ?? '-' }}
                                            @if ($p->batas_waktu?->isPast())
                                                <span class="dp-lencana dp-lencana--penuh">Lewat batas</span>
                                            @endif
                                        </span>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </section>
        @endif
    </section>
@endsection
