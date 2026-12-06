@extends('layouts.app')

@section('judul', 'Data Kompensasi Diawasi')

@push('css')
    <link rel="stylesheet" href="{{ aset('css/kelola-akun.css') }}">
    <link rel="stylesheet" href="{{ aset('css/data-kompen.css') }}">
    <link rel="stylesheet" href="{{ aset('css/pengawas.css') }}">
@endpush

@section('konten')
    {{-- ===== Kepala: ringkasan ===== --}}
    <section class="kelola-kepala">
        <div class="kontainer">
            <span class="mode-halaman">Operasional ruang</span>
            <h1>Pengawasan Ruang</h1>
            <p>Mahasiswa yang pengajuannya diterima di ruang yang dipegang, atau seluruh ruang untuk admin.</p>
            <div class="ringkas">
                <div class="ringkas__item">
                    <span class="ringkas__angka">{{ $totalMahasiswa }}</span>
                    <span class="ringkas__label">Mahasiswa diterima</span>
                </div>
                <div class="ringkas__item">
                    <span class="ringkas__angka">{{ $totalJam }}</span>
                    <span class="ringkas__label">Jam dicatat</span>
                </div>
                <div class="ringkas__item">
                    <span class="ringkas__angka">{{ $daftarRuang->where('status_tersedia', true)->count() }}</span>
                    <span class="ringkas__label">Ruang dibuka</span>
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

        {{-- ===== Filter ===== --}}
        <form method="GET" action="{{ route('pengawas.pengawasan') }}" class="panel filter-pengawas">
            <div class="field">
                <label for="f-ruang">Ruang</label>
                <select id="f-ruang" name="ruang">
                    <option value="">Semua ruang</option>
                    @foreach ($daftarRuang as $r)
                        <option value="{{ $r->id }}" @selected($ruangId === $r->id)>{{ $r->nama_ruang }}</option>
                    @endforeach
                </select>
            </div>
            <div class="field">
                <label for="f-periode">Periode</label>
                <select id="f-periode" name="periode">
                    <option value="">Semua periode</option>
                    @foreach ($daftarPeriode as $p)
                        <option value="{{ $p->id }}" @selected($periodeId === $p->id)>
                            {{ ucfirst($p->semester) }} {{ $p->tahun_ajaran }}
                        </option>
                    @endforeach
                </select>
            </div>
            <div class="field">
                <label for="f-status">Status</label>
                <select id="f-status" name="status">
                    <option value="semua" @selected($status === 'semua')>Semua status</option>
                    <option value="belum_mulai" @selected($status === 'belum_mulai')>Belum Mulai</option>
                    <option value="berjalan" @selected($status === 'berjalan')>Berjalan</option>
                    <option value="selesai" @selected($status === 'selesai')>Selesai</option>
                </select>
            </div>
            <div class="field field--cari">
                <label for="f-cari">Cari</label>
                <input type="search" id="f-cari" name="q" value="{{ $q }}" placeholder="Nama atau NIM">
            </div>
            <div class="filter-pengawas__aksi">
                <button type="submit" class="btn btn--solid btn--kecil">Terapkan</button>
                <a href="{{ route('pengawas.pengawasan') }}" class="btn btn--garis btn--kecil">Reset</a>
            </div>
        </form>

        {{-- ===== Daftar mahasiswa ===== --}}
        <div class="panel">
            <div class="panel__kepala">
                <h2>Mahasiswa diterima di ruang</h2>
                <button type="button" class="btn btn--solid btn--kecil" data-catat-buka>Catat Jam</button>
            </div>

            {{-- Data lama: realisasi sebelum fitur pengajuan ada (tanpa pengajuan) --}}
            @if ($jumlahLama > 0)
                <p class="detail__teks">
                    {{ $tampilLama ? 'Data lama ikut ditampilkan.' : $jumlahLama . ' mahasiswa hanya punya catatan lama tanpa pengajuan.' }}
                    <a href="{{ route('pengawas.pengawasan', array_merge(request()->except(['lama', 'page']), $tampilLama ? [] : ['lama' => 1])) }}">
                        {{ $tampilLama ? 'Sembunyikan data lama' : 'Tampilkan data lama' }}
                    </a>
                </p>
            @endif

            @if ($daftar->isEmpty())
                <p class="kosong">
                    Belum ada mahasiswa dengan pengajuan diterima di ruangmu.
                </p>
            @else
                <div class="rel-bungkus">
                    <table class="rel rel--kartu">
                        <thead>
                            <tr>
                                <th>Mahasiswa</th>
                                <th>Kelas</th>
                                <th>Ruang</th>
                                <th>Diterima</th>
                                <th>Jam di ruang</th>
                                <th>Terlaksana</th>
                                <th>Sisa total</th>
                                <th>Status</th>
                                <th>Aksi</th>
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
                                    <td data-label="Ruang">{{ $m['ruang'] ?? '-' }}</td>
                                    <td data-label="Diterima">
                                        @if ($m['lama'])
                                            <span class="lencana-kompen lencana-kompen--belum_mulai">Data lama</span>
                                        @else
                                            {{ $m['diterima']?->format('d/m/Y') ?? '-' }}
                                        @endif
                                    </td>
                                    <td data-label="Jam di ruang">{{ $m['jam_ruang'] }} jam</td>
                                    <td data-label="Terlaksana">{{ $m['terlaksana'] }} / {{ $m['wajib'] }} jam</td>
                                    <td data-label="Sisa total">{{ $m['sisa'] }} jam</td>
                                    <td data-label="Status">
                                        <span class="lencana-kompen lencana-kompen--{{ $m['status'] }}">{{ $m['label'] }}</span>
                                    </td>
                                    <td data-label="Aksi">
                                        @if (!$m['lama'] && !empty($m['pengajuan_id']))
                                            <button type="button" class="btn btn--solid btn--kecil"
                                                    data-selesaikan
                                                    data-url="{{ route('pengawas.pengajuan.selesaikan', $m['pengajuan_id']) }}"
                                                    data-pengajuan="{{ $m['pengajuan_id'] }}"
                                                    data-mahasiswa="{{ $m['mahasiswa_id'] }}"
                                                    data-ruang="{{ $m['ruang_id'] }}"
                                                    data-nama="{{ $m['nama'] }}"
                                                    data-info="{{ $m['nim'] }} | {{ $m['kelas'] }} | {{ $m['ruang'] }} | sisa {{ $m['sisa'] }} jam"
                                                    data-sisa="{{ $m['sisa'] }}">Selesaikan</button>
                                        @else
                                            <span class="sel-redup">-</span>
                                        @endif
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>

                {{ $daftar->links() }}
            @endif
        </div>

        {{-- ===== Realisasi terbaru: sumber ubah dan hapus ===== --}}
        <div class="panel panel--jarak">
            <div class="panel__kepala">
                <h2>Riwayat Realisasi Ruang</h2>
                <span class="sel-redup">25 catatan terakhir</span>
            </div>

            @if ($realisasi->isEmpty())
                <p class="kosong">Belum ada realisasi.</p>
            @else
                <div class="rel-bungkus">
                    <table class="rel rel--kartu">
                        <thead>
                            <tr>
                                <th>Tanggal</th>
                                <th>Mahasiswa</th>
                                <th>Ruang</th>
                                <th>Jam</th>
                                <th>Deskripsi Kegiatan</th>
                                <th>Bukti</th>
                                <th>Aksi</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($realisasi as $r)
                                <tr>
                                    <td data-label="Tanggal">{{ $r['tanggal'] ?? '-' }}</td>
                                    <td data-label="Mahasiswa">
                                        <strong>{{ $r['nama'] }}</strong>
                                        <small class="sel-redup">{{ $r['nim'] }}</small>
                                    </td>
                                    <td data-label="Ruang">{{ $r['ruang'] }}</td>
                                    <td data-label="Jam">{{ $r['jam'] }} jam</td>
                                    <td data-label="Deskripsi Kegiatan">{{ $r['kegiatan'] ?: '-' }}</td>
                                    <td data-label="Bukti">
                                        <div class="bukti-mini">
                                            @foreach ($r['bukti'] as $b)
                                                <a href="{{ route('pengawas.bukti', $b->id) }}" target="_blank"
                                                   rel="noopener" title="{{ $b->nama_asli }}">
                                                    <img src="{{ route('pengawas.bukti', $b->id) }}" alt="Bukti" loading="lazy">
                                                </a>
                                            @endforeach
                                        </div>
                                    </td>
                                    <td data-label="Aksi">
                                        @if ($r['lama'])
                                            <span class="sel-redup">Catatan lama</span>
                                        @else
                                            <div class="tindakan">
                                                <button type="button" class="btn btn--garis btn--kecil" data-ubah-realisasi
                                                        data-kelompok="{{ $r['kelompok'] }}"
                                                        data-mahasiswa="{{ $r['mahasiswa_id'] }}"
                                                        data-pengajuan="{{ $r['pengajuan_id'] ?? '' }}"
                                                        data-nama="{{ $r['nama'] }}"
                                                        data-ruang="{{ $r['ruang_id'] }}"
                                                        data-tanggal="{{ $r['tanggal_iso'] }}"
                                                        data-jam="{{ $r['jam'] }}"
                                                        data-mulai="{{ $r['mulai'] }}"
                                                        data-selesai="{{ $r['selesai'] }}"
                                                        data-kegiatan="{{ $r['kegiatan'] }}"
                                                        data-bukti="{{ $r['bukti']->map(fn ($b) => ['id' => $b->id, 'url' => route('pengawas.bukti', $b->id)])->toJson() }}"
                                                        data-url="{{ route('pengawas.realisasi.ubah', $r['kelompok']) }}">Ubah</button>
                                                <button type="button" class="btn btn--bahaya btn--kecil" data-hapus-realisasi
                                                        data-nama="{{ $r['nama'] }}"
                                                        data-jam="{{ $r['jam'] }}"
                                                        data-url="{{ route('pengawas.realisasi.hapus', $r['kelompok']) }}">Hapus</button>
                                            </div>
                                        @endif
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </div>
    </section>

    {{-- ===== Popup Catat Jam ===== --}}
    <dialog class="modal modal--lebar" data-dialog-catat aria-labelledby="judul-catat">
        <form class="modal__isi" data-form-catat action="{{ $urlCatat }}" method="POST" enctype="multipart/form-data" novalidate>
            @csrf
            <input type="hidden" name="catat_jam" value="1" data-catat-flag>
            <div class="modal__kepala">
                <div>
                    <h2 id="judul-catat">Catat Jam Kompensasi</h2>
                    <p data-catat-sub>Cari mahasiswa, isi jam, lalu unggah 1 sampai 4 foto bukti.</p>
                </div>
                <button type="button" class="modal__tutup" data-tutup aria-label="Tutup">
                    <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M18 6 6 18M6 6l12 12"/></svg>
                </button>
            </div>

            <div class="modal__badan">
                <div class="galat-umum" data-galat-umum hidden></div>

                <div class="field">
                    <div data-bagian-cari>
                        <label for="catat-cari">Cari mahasiswa <span class="wajib">*</span></label>
                        <input type="search" id="catat-cari" data-cari-mahasiswa autocomplete="off"
                               placeholder="Nama atau NIM, minimal 3 karakter" data-url="{{ $urlCari }}">
                        <ul class="cari-hasil" data-cari-hasil hidden></ul>
                    </div>
                    <div class="cari-terpilih" data-terpilih hidden>
                        <strong data-terpilih-nama></strong>
                        <span data-terpilih-info></span>
                    </div>
                    <input type="hidden" name="mahasiswa_id" data-mahasiswa-id>
                    <input type="hidden" name="pengajuan_id" data-pengajuan-id>
                    <span class="galat" data-galat="pengajuan_id"></span>
                    <span class="galat" data-galat="mahasiswa_id"></span>
                </div>

                <div class="field" data-bagian-tanpa-catat hidden>
                    <label class="cek-selesai">
                        <input type="checkbox" data-tanpa-catat>
                        <span>Tidak ada jam baru yang perlu dicatat</span>
                    </label>
                    <small>Pengajuan akan ditutup tanpa menambah realisasi baru.</small>
                </div>

                <div data-bagian-realisasi>
                <div class="field-grid">
                    <div class="field">
                        <label for="catat-ruang">Ruang <span class="wajib">*</span></label>
                        <select id="catat-ruang" name="ruang_id">
                            @foreach ($daftarRuang as $r)
                                <option value="{{ $r->id }}" @selected($ruangId === $r->id)>{{ $r->nama_ruang }}</option>
                            @endforeach
                        </select>
                        <span class="galat" data-galat="ruang_id"></span>
                    </div>

                    <div class="field">
                        <label for="catat-tanggal">Tanggal <span class="wajib">*</span></label>
                        <input type="date" id="catat-tanggal" name="tanggal" max="{{ now()->toDateString() }}"
                               value="{{ now()->toDateString() }}">
                        <span class="galat" data-galat="tanggal"></span>
                    </div>

                    <div class="field">
                        <label for="catat-jam">Realisasi Jam Kompensasi <span class="wajib">*</span></label>
                        <input type="number" id="catat-jam" name="jam_kredit" min="1" step="1" inputmode="numeric">
                        <small>Sisa mahasiswa: <span data-sisa>-</span> jam</small>
                        <span class="galat" data-galat="jam_kredit"></span>
                    </div>

                    <div class="field">
                        <label for="catat-mulai">Jam mulai <small>(opsional)</small></label>
                        <input type="time" id="catat-mulai" name="jam_mulai">
                        <span class="galat" data-galat="jam_mulai"></span>
                    </div>

                    <div class="field">
                        <label for="catat-selesai">Jam selesai <small>(opsional)</small></label>
                        <input type="time" id="catat-selesai" name="jam_selesai">
                        <span class="galat" data-galat="jam_selesai"></span>
                    </div>
                </div>

                <div class="field">
                    <label for="catat-kegiatan">Deskripsi Kegiatan Kompensasi</label>
                    <textarea id="catat-kegiatan" name="kegiatan" rows="2" maxlength="255"
                              placeholder="Pekerjaan yang dikerjakan mahasiswa."></textarea>
                    <span class="galat" data-galat="kegiatan"></span>
                </div>

                <div class="field">
                    <label for="catat-bukti">Foto bukti <span class="wajib">*</span></label>
                    <input type="file" id="catat-bukti" name="bukti[]" accept="image/jpeg,image/png" multiple
                           data-bukti-input>
                    <small>Wajib 1 sampai 4 foto JPG/PNG, maksimal 3 MB per foto.</small>
                    <span class="galat" data-galat="bukti"></span>
                </div>
                </div>
            </div>

            <div class="modal__kaki">
                <button type="button" class="btn btn--garis" data-tutup>Batal</button>
                <button type="submit" class="btn btn--solid" data-simpan>Simpan</button>
            </div>
        </form>
    </dialog>

    {{-- ===== Popup Ubah Realisasi ===== --}}
    <dialog class="modal modal--lebar" data-dialog-ubah aria-labelledby="judul-ubah">
        <form class="modal__isi" data-form-ubah method="POST" enctype="multipart/form-data" novalidate>
            @csrf
            <div class="modal__kepala">
                <div>
                    <h2 id="judul-ubah">Ubah Realisasi</h2>
                    <p data-ubah-sub></p>
                </div>
                <button type="button" class="modal__tutup" data-tutup aria-label="Tutup">
                    <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M18 6 6 18M6 6l12 12"/></svg>
                </button>
            </div>

            <div class="modal__badan">
                <div class="galat-umum" data-galat-umum hidden></div>
                <input type="hidden" name="mahasiswa_id" data-ubah-mahasiswa>
                <input type="hidden" name="ruang_id" data-ubah-ruang>
                <input type="hidden" name="pengajuan_id" data-ubah-pengajuan>

                <div class="field-grid">
                    <div class="field">
                        <label for="ubah-tanggal">Tanggal <span class="wajib">*</span></label>
                        <input type="date" id="ubah-tanggal" name="tanggal" max="{{ now()->toDateString() }}">
                        <span class="galat" data-galat="tanggal"></span>
                    </div>
                    <div class="field">
                        <label for="ubah-jam">Realisasi Jam Kompensasi <span class="wajib">*</span></label>
                        <input type="number" id="ubah-jam" name="jam_kredit" min="1" step="1" inputmode="numeric">
                        <span class="galat" data-galat="jam_kredit"></span>
                    </div>
                    <div class="field">
                        <label for="ubah-mulai">Jam mulai</label>
                        <input type="time" id="ubah-mulai" name="jam_mulai">
                        <span class="galat" data-galat="jam_mulai"></span>
                    </div>
                    <div class="field">
                        <label for="ubah-selesai">Jam selesai</label>
                        <input type="time" id="ubah-selesai" name="jam_selesai">
                        <span class="galat" data-galat="jam_selesai"></span>
                    </div>
                </div>

                <div class="field">
                    <label for="ubah-kegiatan">Deskripsi Kegiatan Kompensasi</label>
                    <textarea id="ubah-kegiatan" name="kegiatan" rows="2" maxlength="255"></textarea>
                    <span class="galat" data-galat="kegiatan"></span>
                </div>

                <div class="field">
                    <label>Bukti lama</label>
                    <div class="bukti-lama" data-bukti-lama></div>
                    <small>Centang foto yang ingin dihapus. Total bukti setelah perubahan harus tetap 1 sampai 4 foto.</small>
                    <span class="galat" data-galat="bukti"></span>
                </div>

                <div class="field">
                    <label for="ubah-bukti">Tambah foto <small>(opsional)</small></label>
                    <input type="file" id="ubah-bukti" name="bukti[]" accept="image/jpeg,image/png" multiple>
                    <span class="galat" data-galat="bukti"></span>
                </div>
            </div>

            <div class="modal__kaki">
                <button type="button" class="btn btn--garis" data-tutup>Batal</button>
                <button type="submit" class="btn btn--solid" data-simpan>Simpan</button>
            </div>
        </form>
    </dialog>
@endsection

@push('js')
    <script src="{{ aset('js/pengawas.js') }}"></script>
@endpush
