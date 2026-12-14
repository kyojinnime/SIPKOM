@extends('layouts.app')

@section('judul', 'Lokasi Kompensasi')
@section('deskripsi', 'Pilih ruang kompensasi yang sedang dibuka pengawas, ajukan, lalu pantau status pengajuanmu.')

@push('css')
    <link rel="stylesheet" href="{{ aset('css/kelola-akun.css') }}">
    <link rel="stylesheet" href="{{ aset('css/lokasi-kompensasi.css') }}">
    <link rel="stylesheet" href="{{ aset('css/lokasi-kompen.css') }}">
@endpush

@section('konten')
<section class="kelola-kepala">
    <div class="kontainer">
        <h1>Lokasi Kompensasi</h1>
        <p>Pilih ruang yang sedang dibuka pengawas, ajukan kompensasi, lalu tunggu tanggapan maksimal 3 hari.</p>

        @if ($ring)
            <div class="ringkas">
                <div class="ringkas__item">
                    <span class="ringkas__angka">{{ $ring['sisa'] }}</span>
                    <span class="ringkas__label">Sisa jam</span>
                </div>
                <div class="ringkas__item">
                    <span class="ringkas__angka">{{ $aktif->count() }}</span>
                    <span class="ringkas__label">Ajuan aktif (maks 2)</span>
                </div>
                <div class="ringkas__item">
                    <span class="ringkas__angka">{{ $sesi->count() }}</span>
                    <span class="ringkas__label">Ruang dibuka</span>
                </div>
            </div>

            @if ($ringkasanRuang['total'] > 0)
                @include('kompen.partials.meter', [
                    'persen' => (int) round($ringkasanRuang['tersedia'] / $ringkasanRuang['total'] * 100),
                    'teks' => $ringkasanRuang['tersedia'].' dari '.$ringkasanRuang['total'].' ruang siap diajukan',
                ])
            @endif
        @endif
    </div>
</section>

<section class="lokasi-isi">
    <div class="kontainer">
        @if (session('sukses'))
            <div class="aksi-pesan aksi-pesan--sukses" role="status">{{ session('sukses') }}</div>
        @endif
        @if (session('galat'))
            <div class="aksi-pesan aksi-pesan--galat" role="alert">{{ session('galat') }}</div>
        @endif
        @if ($errors->any())
            <div class="aksi-pesan aksi-pesan--galat" role="alert">{{ $errors->first() }}</div>
        @endif

        @if (!$mahasiswa)
            <div class="aksi-panel">
                <div class="lokasi-kosong">
                    <span class="lokasi-kosong__ikon" aria-hidden="true">
                        <svg viewBox="0 0 24 24"><path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"/><circle cx="12" cy="7" r="4"/><path d="M8 11h8"/></svg>
                    </span>
                    <h2>Data mahasiswa belum terdaftar</h2>
                    <p>Data mahasiswa untuk akun ini belum terdaftar. Hubungi admin.</p>
                </div>
            </div>
        @elseif ($ring['sisa'] === 0)
            <div class="aksi-panel">
                <div class="lokasi-kosong">
                    <span class="lokasi-kosong__ikon" aria-hidden="true">
                        <svg viewBox="0 0 24 24"><path d="M22 11.08V12a10 10 0 1 1-5.93-9.14"/><polyline points="22 4 12 14.01 9 11.01"/></svg>
                    </span>
                    <h2>Kompensasi sudah selesai</h2>
                    <p>Sisa jam kompensasi kamu 0. Form Kompensasi bisa diunduh di halaman Data Kompensasi Saya.</p>
                    <a href="{{ route('kompen-saya') }}" class="btn btn--solid btn--kecil">Buka Kompensasi Saya</a>
                </div>
            </div>
        @else
            @if ($terikat)
                <div class="aksi-pesan aksi-pesan--galat" role="alert">
                    Kamu masih terikat di <strong>{{ $terikat->ruang?->nama_ruang ?? 'satu ruang' }}</strong>.
                    Selesaikan kompensasi di sana dulu; setelah pengawas mencatat jam dan
                    menutupnya, kuota kamu bebas untuk ruang lain.
                </div>
            @endif

            @if ($aktif->isNotEmpty())
                <section class="aksi-panel" aria-labelledby="judul-ajuan">
                    <div class="aksi-panel__kepala">
                        <div>
                            <h2 id="judul-ajuan">Pengajuan aktif</h2>
                            <p class="aksi-panel__ket">Maksimal 2 pengajuan aktif. Batalkan yang masih menunggu bila ingin menggantinya.</p>
                        </div>
                        <span class="aksi-badge">{{ $aktif->count() }} / 2</span>
                    </div>

                    <ul class="aksi-ajuan">
                        @foreach ($aktif as $p)
                            <li class="aksi-ajuan__item">
                                <span class="aksi-ajuan__ikon" aria-hidden="true">
                                    <svg viewBox="0 0 24 24"><path d="M3 21h18"/><path d="M5 21V7l7-4 7 4v14"/><path d="M9 9h.01M9 13h.01M9 17h.01M15 9h.01M15 13h.01M15 17h.01"/></svg>
                                </span>
                                <div class="aksi-ajuan__info">
                                    <strong>{{ $p->ruang?->nama_ruang ?? '-' }}</strong>
                                    <p>
                                        Diajukan {{ $p->tanggal_rencana?->format('d/m/Y') }}
                                        @if ($p->sesi?->dibuka_pada)
                                            · sesi {{ $p->sesi->dibuka_pada->format('d/m/Y') }}
                                        @endif
                                        @if ($p->status === 'menunggu' && $p->batas_waktu)
                                            · batas tanggapan {{ $p->batas_waktu->format('d/m/Y H:i') }}
                                        @endif
                                    </p>
                                    @if ($p->catatan)
                                        <p class="aksi-ajuan__catatan">“{{ $p->catatan }}”</p>
                                    @endif
                                </div>
                                <span class="aksi-status aksi-status--{{ $p->status === 'diterima' ? 'diterima' : 'menunggu' }}">
                                    {{ $p->label_status }}
                                </span>
                                @if ($p->status === 'menunggu')
                                    <form method="POST" action="{{ route('mahasiswa.batal', $p->id) }}"
                                          class="aksi-ajuan__aksi" data-konfirmasi="Batalkan pengajuan ini?">
                                        @csrf
                                        @method('PATCH')
                                        <button type="submit" class="btn btn--garis btn--kecil">Batalkan</button>
                                    </form>
                                @endif
                            </li>
                        @endforeach
                    </ul>
                </section>
            @endif

            <section class="aksi-panel" aria-labelledby="judul-ruang">
                <div class="aksi-panel__kepala">
                    <div>
                        <h2 id="judul-ruang">Ruang yang sedang dibuka</h2>
                        <p class="aksi-panel__ket">Kuota membatasi jumlah pengajuan pada tiap sesi.</p>
                    </div>
                    <span class="aksi-badge">{{ $sesi->count() }} ruang</span>
                </div>

                @if ($sesi->isEmpty())
                    <div class="lokasi-kosong">
                        <span class="lokasi-kosong__ikon" aria-hidden="true">
                            <svg viewBox="0 0 24 24"><path d="M3 21h18"/><path d="M5 21V7l7-4 7 4v14"/><path d="M9 9h.01M9 13h.01M9 17h.01M15 9h.01M15 13h.01M15 17h.01"/></svg>
                        </span>
                        <h2>{{ $ruangAktif->isEmpty() ? 'Belum ada ruang kompensasi' : 'Belum ada ruang yang dibuka' }}</h2>
                        <p>
                            {{ $ruangAktif->isEmpty()
                                ? 'Ruang akan tampil di sini setelah admin menambahkannya.'
                                : 'Pengawas belum membuka sesi. Lihat daftar semua ruang di bawah, lalu coba lagi nanti.' }}
                        </p>
                    </div>
                @else
                    <div class="lokasi-grid">
                        @foreach ($sesi as $s)
                            @php
                                $penuh = (int) $s->aktif_count >= (int) $s->kuota;
                                $sudah = in_array($s->id, $sudahDiajukan, true);
                                $slot = max(0, (int) $s->kuota - (int) $s->aktif_count);
                            @endphp
                            <article class="lokasi-kartu {{ $penuh ? 'lokasi-kartu--penuh' : '' }} {{ $s->ruang?->foto ? '' : 'lokasi-kartu--tanpa-foto' }}"
                                     id="sesi-{{ $s->id }}">
                                <div class="lokasi-kartu__media">
                                    @if ($s->ruang?->foto)
                                        <img src="{{ route('publik.lokasi.foto', ['ruang' => $s->ruang->id, 'v' => $s->ruang->updated_at?->timestamp ?? $s->ruang->id]) }}"
                                             alt="Foto ruang {{ $s->ruang->nama_ruang }}"
                                             width="640" height="400" loading="lazy" decoding="async">
                                    @else
                                        <span class="lokasi-kartu__media-kosong" aria-hidden="true">
                                            <svg viewBox="0 0 24 24"><path d="M3 21h18"/><path d="M5 21V7l7-4 7 4v14"/><path d="M9 9h.01M9 13h.01M9 17h.01M15 9h.01M15 13h.01M15 17h.01"/></svg>
                                        </span>
                                    @endif

                                    <span class="lokasi-kartu__status lokasi-kartu__status--{{ $penuh ? 'penuh' : 'tersedia' }}">
                                        <span aria-hidden="true"></span>{{ $penuh ? 'Penuh' : 'Tersedia' }}
                                    </span>
                                </div>

                                <div class="lokasi-kartu__isi">
                                    <div class="lokasi-kartu__kepala">
                                        <h2>{{ $s->ruang?->nama_ruang ?? '-' }}</h2>
                                        <p class="lokasi-kartu__pengawas">
                                            <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"/><circle cx="12" cy="7" r="4"/></svg>
                                            <span>{{ $s->ruang?->pengawas?->nama_pengawas ?? 'Pengawas belum ditentukan' }}</span>
                                            @if ($s->ruang?->pengawasKedua)
                                                <span class="lokasi-kartu__pengawas-kedua" title="Pengawas kedua">&amp; {{ $s->ruang->pengawasKedua->nama_pengawas }}</span>
                                            @endif
                                        </p>
                                    </div>

                                    @if ($s->ruang?->deskripsi)
                                        <p class="lokasi-kartu__deskripsi">{{ $s->ruang->deskripsi }}</p>
                                    @endif

                                    @if (!empty($s->ruang?->jenis_pekerjaan))
                                        <ul class="lokasi-tag" aria-label="Jenis pekerjaan">
                                            @foreach ((array) $s->ruang->jenis_pekerjaan as $tag)
                                                <li>{{ $tag }}</li>
                                            @endforeach
                                        </ul>
                                    @endif

                                    <div class="lokasi-kartu__ketersediaan">
                                        <div class="lokasi-kartu__meter-teks">
                                            <span>{{ $s->aktif_count }} / {{ $s->kuota }} slot terisi</span>
                                            <strong>{{ $slot }} tersisa</strong>
                                        </div>
                                        <progress class="lokasi-kartu__progress" value="{{ $s->aktif_count }}"
                                                  max="{{ max(1, (int) $s->kuota) }}"
                                                  aria-label="Slot terisi di {{ $s->ruang?->nama_ruang }}">
                                            {{ $s->aktif_count }} dari {{ $s->kuota }}
                                        </progress>
                                        <p class="lokasi-kartu__dibuka">Dibuka {{ $s->dibuka_pada?->format('d/m/Y H:i') }}</p>
                                    </div>

                                    @if ($sudah)
                                        <div class="lokasi-kartu__kaki">
                                            <p class="lokasi-kartu__nonaktif">Kamu sudah mengajukan di sesi ini.</p>
                                        </div>
                                    @elseif ($penuh)
                                        <div class="lokasi-kartu__kaki">
                                            <p class="lokasi-kartu__nonaktif">Kuota pengajuan sesi ini sudah penuh.</p>
                                        </div>
                                    @elseif ($terikat)
                                        <div class="lokasi-kartu__kaki">
                                            <p class="lokasi-kartu__nonaktif">
                                                Kamu masih terikat di {{ $terikat->ruang?->nama_ruang ?? 'satu ruang' }}.
                                                Selesaikan dulu di sana.
                                            </p>
                                        </div>
                                    @elseif ($aktif->count() >= 2)
                                        <div class="lokasi-kartu__kaki">
                                            <p class="lokasi-kartu__nonaktif">Batalkan salah satu pengajuan aktif dulu.</p>
                                        </div>
                                    @else
                                        <div class="lokasi-kartu__kaki aksi-kartu__kaki">
                                            <form method="POST" action="{{ route('mahasiswa.ajukan', $s->id) }}" class="form-ajuan aksi-form">
                                                @csrf
                                                <div class="aksi-field">
                                                    <label for="catatan-{{ $s->id }}">Catatan <small>(opsional)</small></label>
                                                    <textarea id="catatan-{{ $s->id }}" name="catatan" rows="2" maxlength="500"
                                                              placeholder="Mis. bisa datang Senin pagi.">{{ is_string(old('catatan')) ? old('catatan') : '' }}</textarea>
                                                </div>
                                                <button type="submit" class="btn btn--solid btn--kecil btn--penuh">Ajukan</button>
                                            </form>
                                        </div>
                                    @endif
                                </div>
                            </article>
                        @endforeach
                    </div>
                @endif
            </section>

            @if ($ruangAktif->isNotEmpty())
                <details class="aksi-semua">
                    <summary>
                        <span class="aksi-semua__judul">
                            <strong>Semua ruang kompensasi</strong>
                            <small>{{ $ringkasanRuang['total'] }} ruang · {{ $ringkasanRuang['tersedia'] }} tersedia · {{ $ringkasanRuang['penuh'] }} penuh · {{ $ringkasanRuang['tutup'] }} tutup</small>
                        </span>
                        <span class="aksi-semua__petunjuk">Lihat daftar</span>
                    </summary>

                    <div class="aksi-semua__isi">
                        <div class="aksi-tabel-bungkus">
                            <table class="aksi-tabel">
                                <caption class="sr-only">Daftar semua ruang kompensasi dan statusnya</caption>
                                <thead>
                                    <tr>
                                        <th scope="col">Ruang</th>
                                        <th scope="col">Pengawas</th>
                                        <th scope="col">Kuota</th>
                                        <th scope="col">Status</th>
                                        <th scope="col">Keterangan</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @foreach ($ruangAktif as $r)
                                        <tr>
                                            <td data-label="Ruang"><strong>{{ $r['ruang']->nama_ruang }}</strong></td>
                                            <td data-label="Pengawas">
                                                {{ $r['ruang']->pengawas?->nama_pengawas ?? '-' }}
                                                @if ($r['ruang']->pengawasKedua)
                                                    <small class="aksi-redup">Kedua: {{ $r['ruang']->pengawasKedua->nama_pengawas }}</small>
                                                @endif
                                            </td>
                                            <td data-label="Kuota">
                                                {{ $r['status'] === 'tutup' ? '—' : $r['terpakai'].' / '.$r['kuota'] }}
                                            </td>
                                            <td data-label="Status">
                                                @if ($r['status'] === 'tersedia')
                                                    <span class="aksi-status aksi-status--tersedia">Tersedia</span>
                                                @elseif ($r['status'] === 'penuh')
                                                    <span class="aksi-status aksi-status--penuh">Penuh</span>
                                                @else
                                                    <span class="aksi-status aksi-status--tutup">Tutup</span>
                                                @endif
                                            </td>
                                            <td data-label="Keterangan">
                                                @if ($terikat)
                                                    Selesaikan dulu di {{ $terikat->ruang?->nama_ruang ?? 'ruang yang sedang berjalan' }}.
                                                @else
                                                    {{ $r['alasan'] ?: 'Bisa diajukan sekarang.' }}
                                                @endif
                                            </td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>

                        <p class="aksi-catatan">
                            @if ($terikat)
                                Kuota kamu sedang terkunci di {{ $terikat->ruang?->nama_ruang ?? 'ruang yang sedang berjalan' }}.
                            @else
                                Daftar ini hanya informasi. Tombol Ajukan muncul pada kartu ruang yang sudah dibuka pengawas.
                            @endif
                        </p>
                    </div>
                </details>
            @endif
        @endif
    </div>
</section>
@endsection

@push('js')
    <script src="{{ aset('js/lokasi-kompen.js') }}"></script>
@endpush
