@extends('layouts.app')

@section('judul', 'Lokasi Kompensasi')

@push('css')
    <link rel="stylesheet" href="{{ aset('css/kelola-akun.css') }}">
    <link rel="stylesheet" href="{{ aset('css/data-kompen.css') }}">
    <link rel="stylesheet" href="{{ aset('css/pengawas.css') }}">
@endpush

@section('konten')
    <section class="kelola-kepala">
        <div class="kontainer">
            <h1>Lokasi Kompensasi</h1>
            <p>Pilih ruang yang sedang dibuka pengawas, lalu ajukan kompensasi.</p>

            @if ($ring)
                <div class="ringkas">
                    <div class="ringkas__item">
                        <span class="ringkas__angka">{{ $ring['sisa'] }}</span>
                        <span class="ringkas__label">Sisa jam</span>
                    </div>
                    <div class="ringkas__item">
                        <span class="ringkas__angka">{{ $aktif->count() }}</span>
                        <span class="ringkas__label">Pengajuan aktif (maks 2)</span>
                    </div>
                    <div class="ringkas__item">
                        <span class="ringkas__angka">{{ $sesi->count() }}</span>
                        <span class="ringkas__label">Ruang dibuka</span>
                    </div>
                </div>
            @endif
        </div>
    </section>

    <section class="kontainer kelola pengawas">
        @if (session('sukses'))
            <div class="panel panel--pesan"><p class="pesan-sukses">{{ session('sukses') }}</p></div>
        @endif
        @if (session('galat'))
            <div class="panel panel--pesan"><p class="galat-umum">{{ session('galat') }}</p></div>
        @endif
        @if ($errors->any())
            <div class="panel panel--pesan">
                <p class="galat-umum">{{ $errors->first() }}</p>
            </div>
        @endif

        @if (!$mahasiswa)
            <div class="panel">
                <p class="kosong">Data mahasiswa untuk akun ini belum terdaftar. Hubungi admin.</p>
            </div>
        @elseif ($ring['sisa'] === 0)
            <div class="panel">
                <p class="kosong">Sisa jam kompensasi kamu 0. Form Kompensasi bisa diunduh di halaman Data Kompensasi Saya.</p>
            </div>
        @else
            {{-- Alur singkat: cukup satu kalimat agar tidak memakan ruang di HP --}}
            <p class="detail__teks">
                Pilih ruang yang dibuka, ajukan, lalu tunggu tanggapan pengawas (maksimal 3 hari).
            </p>

            @if ($terikat)
                <div class="panel panel--pesan">
                    <p class="galat-umum">
                        Kamu masih terikat di
                        <strong>{{ $terikat->ruang?->nama_ruang ?? 'satu ruang' }}</strong>.
                        Selesaikan kompensasi di sana dulu; setelah pengawas mencatat jam dan
                        menutupnya, kuota kamu bebas untuk ruang lain.
                    </p>
                </div>
            @endif

            {{-- ===== Pengajuan aktif ===== --}}
            @if ($aktif->isNotEmpty())
                <div class="panel panel--jarak">
                    <div class="panel__kepala">
                        <h2>Pengajuan aktif</h2>
                        <span class="sel-redup">Maksimal 2 pengajuan aktif</span>
                    </div>
                    <ul class="riwayat-mhs">
                        @foreach ($aktif as $p)
                            <li class="riwayat-mhs__item">
                                <div class="riwayat-mhs__info">
                                    <strong>{{ $p->ruang?->nama_ruang ?? '-' }}</strong>
                                    <span>Diajukan {{ $p->tanggal_rencana?->format('d/m/Y') }}{{ $p->sesi ? ' | sesi ' . $p->sesi->dibuka_pada->format('d/m/Y') : '' }}</span>
                                </div>
                                <span class="lencana-kompen lencana-kompen--{{ $p->status === 'diterima' ? 'selesai' : 'berjalan' }}">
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
                </div>
            @endif

            {{-- ===== Sesi terbuka ===== --}}
            <div class="panel panel--jarak">
                <div class="panel__kepala">
                    <h2>Ruang yang sedang dibuka</h2>
                    <span class="sel-redup">Kuota membatasi jumlah pengajuan</span>
                </div>

                @if ($sesi->isEmpty())
                    <p class="kosong">Belum ada ruang yang dibuka saat ini. Lihat daftar ruang di bawah, lalu coba lagi nanti.</p>
                @else
                    <div class="lokasi-grid">
                        @foreach ($sesi as $s)
                            @php
                                $penuh = $s->aktif_count >= $s->kuota;
                                $sudah = in_array($s->id, $sudahDiajukan, true);
                                $slot = max(0, (int) $s->kuota - (int) $s->aktif_count);
                            @endphp
                            <article class="kartu-lokasi">
                                <div class="kartu-lokasi__foto">
                                    @if ($s->ruang?->url_foto)
                                        <img src="{{ $s->ruang->url_foto }}" alt="" loading="lazy">
                                    @else
                                        <span class="kartu-lokasi__foto-kosong" aria-hidden="true">Ruang</span>
                                    @endif
                                    <span class="status-akun status-akun--{{ $penuh ? 'tutup' : 'dibuka' }}">
                                        {{ $penuh ? 'Penuh' : 'Tersedia' }}
                                    </span>
                                </div>

                                <div class="kartu-lokasi__isi">
                                    <h2>{{ $s->ruang?->nama_ruang ?? '-' }}</h2>
                                    <p class="kartu-lokasi__peran">
                                        Pengawas: {{ $s->ruang?->pengawas?->nama_pengawas ?? '-' }}
                                        @if ($s->ruang?->pengawasKedua)
                                            | Kedua: {{ $s->ruang->pengawasKedua->nama_pengawas }}
                                        @endif
                                    </p>

                                    <dl class="kartu-lokasi__meta">
                                        <div>
                                            <dt>Terisi</dt>
                                            <dd>{{ $s->aktif_count }} / {{ $s->kuota }}</dd>
                                        </div>
                                        <div>
                                            <dt>Sisa slot</dt>
                                            <dd>{{ $slot }}</dd>
                                        </div>
                                        <div>
                                            <dt>Dibuka</dt>
                                            <dd>{{ $s->dibuka_pada?->format('d/m/Y H:i') }}</dd>
                                        </div>
                                    </dl>

                                    @if ($s->ruang?->jenis_pekerjaan)
                                        <ul class="tag">
                                            @foreach ($s->ruang->jenis_pekerjaan as $tag)
                                                <li>{{ $tag }}</li>
                                            @endforeach
                                        </ul>
                                    @endif

                                    <p class="kartu-lokasi__deskripsi">{{ $s->ruang?->deskripsi ?: 'Belum ada deskripsi.' }}</p>

                                    @if ($sudah)
                                        <p class="kartu-lokasi__nonaktif">Kamu sudah mengajukan di sesi ini.</p>
                                    @elseif ($penuh)
                                        <p class="kartu-lokasi__nonaktif">Kuota pengajuan sesi ini sudah penuh.</p>
                                    @elseif ($terikat)
                                        <p class="kartu-lokasi__nonaktif">
                                            Kamu masih terikat di {{ $terikat->ruang?->nama_ruang ?? 'satu ruang' }}.
                                            Selesaikan dulu di sana.
                                        </p>
                                    @elseif ($aktif->count() >= 2)
                                        <p class="kartu-lokasi__nonaktif">Batalkan salah satu pengajuan aktif dulu.</p>
                                    @else
                                        <form method="POST" action="{{ route('mahasiswa.ajukan', $s->id) }}" class="form-ajuan">
                                            @csrf
                                            <div class="field">
                                                <label for="catatan-{{ $s->id }}">Catatan <small>(opsional)</small></label>
                                                <textarea id="catatan-{{ $s->id }}" name="catatan" rows="2" maxlength="500"
                                                          placeholder="Mis. bisa datang Senin pagi."></textarea>
                                            </div>
                                            <button type="submit" class="btn btn--solid btn--kecil">Ajukan</button>
                                        </form>
                                    @endif
                                </div>
                            </article>
                        @endforeach
                    </div>
                @endif
            </div>

            {{-- ===== Semua ruang terdaftar: supaya mahasiswa tahu pilihannya ===== --}}
            @if ($ruangAktif->isNotEmpty())
                <div class="panel panel--jarak">
                    <div class="panel__kepala">
                        <h2>Semua ruang kompensasi</h2>
                        <span class="sel-redup">Ruangan yang terdaftar di jurusan</span>
                    </div>

                    <div class="rel-bungkus">
                        <table class="rel rel--kartu">
                            <thead>
                                <tr>
                                    <th>Ruang</th>
                                    <th>Pengawas</th>
                                    <th>Kuota</th>
                                    <th>Status</th>
                                    <th>Keterangan</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach ($ruangAktif as $r)
                                    <tr>
                                        <td data-label="Ruang"><strong>{{ $r['ruang']->nama_ruang }}</strong></td>
                                        <td data-label="Pengawas">
                                            {{ $r['ruang']->pengawas?->nama_pengawas ?? '-' }}
                                            @if ($r['ruang']->pengawasKedua)
                                                <small class="sel-redup">Kedua: {{ $r['ruang']->pengawasKedua->nama_pengawas }}</small>
                                            @endif
                                        </td>
                                        <td data-label="Kuota">
                                            {{ $r['bisa'] ? $r['terpakai'] . ' / ' . $r['kuota'] : ($r['kuota'] ?: '-') }}
                                        </td>
                                        <td data-label="Status">
                                            @if ($r['bisa'])
                                                <span class="lencana-kompen lencana-kompen--berjalan">Tersedia</span>
                                            @elseif ($r['sesi'] !== null)
                                                <span class="lencana-kompen lencana-kompen--selesai">Penuh</span>
                                            @else
                                                <span class="lencana-kompen lencana-kompen--belum_mulai">Tutup</span>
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

                    <p class="detail__teks">
                        @if ($terikat)
                            Kuota kamu sedang terkunci di {{ $terikat->ruang?->nama_ruang ?? 'ruang yang sedang berjalan' }}.
                        @else
                            Daftar ini hanya informasi. Tombol Ajukan muncul pada kartu ruang yang sudah dibuka pengawas.
                        @endif
                    </p>
                </div>
            @endif
        @endif
    </section>
@endsection
