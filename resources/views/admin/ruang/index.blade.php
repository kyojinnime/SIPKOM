@extends('layouts.app')
@section('judul', 'Kelola Ruang Kompensasi')

@push('css')
    {{-- Urutan wajib: kelola-akun.css dulu, master-data.css setelahnya --}}
    <link rel="stylesheet" href="{{ aset('css/kelola-akun.css') }}">
    <link rel="stylesheet" href="{{ aset('css/admin/master-data.css') }}">
@endpush

@section('konten')
{{-- ===== BAGIAN: Kepala halaman dan ringkasan ===== --}}
<section class="kelola-kepala kelola--ruang">
    <div class="kontainer">
        <h1>Kelola Ruang</h1>
        <p>Daftarkan ruang atau lab kompensasi, lengkapi foto dan detailnya, lalu tentukan pengawasnya. Pengawas membuka ruang dan mengatur kuota sesi.</p>
        <div class="ringkas">
            <div class="ringkas__item">
                <span class="ringkas__angka" data-ringkas="total">{{ $ruang->count() }}</span>
                <span class="ringkas__label">Total Ruang</span>
            </div>
            <div class="ringkas__item">
                <span class="ringkas__angka" data-ringkas="dibuka">{{ $dibuka }}</span>
                <span class="ringkas__label">Sedang Dibuka</span>
            </div>
            <div class="ringkas__item">
                <span class="ringkas__angka" data-ringkas="tanpa-kuota">{{ $tanpaKuota }}</span>
                <span class="ringkas__label">Tanpa Kuota</span>
            </div>
        </div>
    </div>
</section>

{{-- ===== BAGIAN: Pencarian, tombol tambah, dan daftar ===== --}}
<section class="kontainer kelola kelola--ruang">
    <div class="panel">
        <div class="panel__bar">
            <div class="panel__alat">
                {{-- Tab status: menyaring ruang yang sedang dibuka, tertutup, atau nonaktif --}}
                <div class="tab" role="tablist" aria-label="Status ruang">
                    <button type="button" class="tab__btn tab__btn--aktif" role="tab" aria-selected="true" data-tab="semua">
                        Semua <span class="tab__jumlah" data-tab-jumlah="semua">{{ $ruang->count() }}</span>
                    </button>
                    <button type="button" class="tab__btn" role="tab" aria-selected="false" data-tab="buka" tabindex="-1">
                        Dibuka <span class="tab__jumlah" data-tab-jumlah="buka">{{ $dibuka }}</span>
                    </button>
                    <button type="button" class="tab__btn" role="tab" aria-selected="false" data-tab="tutup" tabindex="-1">
                        Tutup <span class="tab__jumlah" data-tab-jumlah="tutup">{{ $ruang->count() - $dibuka - $nonaktif }}</span>
                    </button>
                    <button type="button" class="tab__btn" role="tab" aria-selected="false" data-tab="nonaktif" tabindex="-1">
                        Nonaktif <span class="tab__jumlah" data-tab-jumlah="nonaktif">{{ $nonaktif }}</span>
                    </button>
                </div>
                <label class="cari">
                    <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"/></svg>
                    <input type="search" placeholder="Cari ruang, pengawas..." data-cari-input aria-label="Cari ruang, pengawas, atau jenis pekerjaan">
                </label>
            </div>
            <div class="panel__aksi">
                <a href="{{ route('admin.ruang.operasional') }}" class="btn btn--garis btn--tambah">
                    <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M3 21h18M5 21V7l7-4 7 4v14M9 21v-6h6v6"/></svg>
                    Operasional
                </a>
                <button type="button" class="btn btn--solid btn--tambah" data-tambah>
                    <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 5v14m-7-7h14"/></svg>
                    Tambah Ruang
                </button>
            </div>
        </div>

        <ul class="daftar daftar--master daftar--ruang" data-daftar="ruang" data-url="{{ route('admin.ruang.index') }}"
            aria-label="Daftar ruang kompensasi">
            @foreach($ruang as $item)
                @include('admin.ruang._baris', ['item' => $item, 'nomor' => $loop->iteration])
            @endforeach
            <li class="kosong" data-kosong-awal @if($ruang->isNotEmpty()) hidden @endif>Belum ada ruang.</li>
        </ul>
        <div class="kosong kosong--cari" data-kosong-cari hidden>Tidak ada ruang yang cocok dengan pencarian atau filter.</div>
    </div>
</section>

{{-- ===== BAGIAN: Dialog tambah / ubah ===== --}}
<dialog class="modal modal--lebar" data-dialog="ruang" aria-labelledby="judul-dialog-ruang">
    <form class="modal__isi" data-form novalidate enctype="multipart/form-data">
        @csrf
        <div class="modal__kepala">
            <div>
                <h2 id="judul-dialog-ruang" data-judul>Tambah Ruang</h2>
                <p data-subjudul>Ruang baru berstatus Tutup sampai pengawas membukanya.</p>
            </div>
            <button type="button" class="modal__tutup" data-tutup aria-label="Tutup">
                <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M18 6 6 18M6 6l12 12"/></svg>
            </button>
        </div>

        <div class="modal__badan">
            <div class="galat-umum" data-galat-umum hidden></div>

            <div class="field">
                <label for="nama_ruang">Nama Ruang <span class="wajib" aria-hidden="true">*</span></label>
                <input type="text" id="nama_ruang" name="nama_ruang" maxlength="100" autocomplete="off" placeholder="Contoh: Lab Jaringan">
                <span class="galat" data-galat="nama_ruang" role="alert"></span>
            </div>

            <div class="field">
                <label for="pengawas_id">Pengawas Utama <span class="wajib" aria-hidden="true">*</span></label>
                <select id="pengawas_id" name="pengawas_id">
                    <option value="">Pilih pengawas</option>
                    @foreach($pengawas as $p)
                        <option value="{{ $p->id }}">{{ $p->nama_pengawas }}{{ $p->user?->is_active ? '' : ' (nonaktif)' }}</option>
                    @endforeach
                </select>
                <span class="galat" data-galat="pengawas_id" role="alert"></span>
            </div>

            <div class="field">
                <label for="pengawas_kedua_id">Pengawas Kedua <small>(opsional)</small></label>
                <select id="pengawas_kedua_id" name="pengawas_kedua_id">
                    <option value="">Tidak ada pengawas kedua</option>
                    @foreach($pengawas as $p)
                        <option value="{{ $p->id }}">{{ $p->nama_pengawas }}{{ $p->user?->is_active ? '' : ' (nonaktif)' }}</option>
                    @endforeach
                </select>
                <small>Pengganti sementara saat pengawas utama berhalangan.</small>
                <span class="galat" data-galat="pengawas_kedua_id" role="alert"></span>
            </div>

            <div class="field">
                <label for="foto">Foto Ruang <small>(opsional)</small></label>
                <div class="foto-ruang">
                    <div class="foto-ruang__pratinjau">
                        <img data-foto-preview alt="" hidden>
                        <span data-foto-kosong>Belum ada foto</span>
                    </div>
                    <div class="foto-ruang__pilih">
                        <input type="file" id="foto" name="foto" accept="image/jpeg,image/png">
                        <small>JPG atau PNG, maksimal 3 MB (6000 x 6000 piksel). Pilih berkas baru untuk mengganti foto lama.</small>
                        <label class="cek-hapus" data-hapus-foto-bungkus hidden>
                            <input type="checkbox" name="hapus_foto" value="1" data-hapus-foto>
                            Hapus foto saat ini
                        </label>
                    </div>
                </div>
                <span class="galat" data-galat="foto" role="alert"></span>
            </div>

            <p class="info-password">Detail di bawah ini opsional.</p>

            <div class="field">
                <label for="jenis_pekerjaan">Jenis Pekerjaan <small>(opsional, pisahkan dengan koma, maksimal 10)</small></label>
                <input type="text" id="jenis_pekerjaan" name="jenis_pekerjaan" autocomplete="off" placeholder="Contoh: Instal OS, Perawatan Jaringan">
                <span class="galat" data-galat="jenis_pekerjaan" role="alert"></span>
            </div>

            <div class="field">
                <label for="deskripsi">Deskripsi <small>(opsional)</small></label>
                <textarea id="deskripsi" name="deskripsi" rows="3" maxlength="1000" placeholder="Tugas dan catatan untuk mahasiswa kompensasi."></textarea>
                <span class="galat" data-galat="deskripsi" role="alert"></span>
            </div>

            <div class="field">
                <label for="kuota">Kuota Bawaan <small>(opsional)</small></label>
                <input type="number" id="kuota" name="kuota" min="1" max="10000" inputmode="numeric">
                <small>Kosongkan bila pengawas akan mengatur kuota saat membuka sesi. Sesi yang sedang berjalan tidak berubah.</small>
                <span class="galat" data-galat="kuota" role="alert"></span>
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
    <script src="{{ aset('js/admin/master-data.js') }}"></script>
    <script src="{{ aset('js/admin/ruang.js') }}"></script>
@endpush