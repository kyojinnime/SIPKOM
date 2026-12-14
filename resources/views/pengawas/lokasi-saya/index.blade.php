@extends('layouts.app')

@section('judul', $admin ? 'Operasional Ruang' : 'Lokasi Kompensasi Saya')

@push('css')
    <link rel="stylesheet" href="{{ aset('css/kelola-akun.css') }}">
    <link rel="stylesheet" href="{{ aset('css/data-kompen.css') }}">
    <link rel="stylesheet" href="{{ aset('css/pengawas.css') }}">
    <link rel="stylesheet" href="{{ aset('css/pratinjau.css') }}">
@endpush

@section('konten')
    <section class="kelola-kepala">
        <div class="kontainer">
            <h1>{{ $admin ? 'Operasional Ruang' : 'Lokasi Kompensasi Saya' }}</h1>
            <p>{{ $admin ? 'Kelola operasional seluruh ruang: jenis pekerjaan, deskripsi, kuota, dan status buka.' : 'Kelola ruang yang kamu awasi: jenis pekerjaan, deskripsi, kuota, dan status buka.' }}</p>
            <div class="ringkas">
                <div class="ringkas__item">
                    <span class="ringkas__angka">{{ $ruang->count() }}</span>
                    <span class="ringkas__label">Ruang Dipegang</span>
                </div>
                <div class="ringkas__item">
                    <span class="ringkas__angka">{{ $ruang->where('aktif', true)->where('status_tersedia', true)->count() }}</span>
                    <span class="ringkas__label">Sedang Dibuka</span>
                </div>
            </div>
        </div>
    </section>

    <section class="kontainer kelola pengawas">
        @if ($ruang->isEmpty())
            <div class="panel">
                <p class="kosong">{{ $admin ? 'Belum ada ruang.' : 'Belum ada ruang yang ditugaskan kepadamu. Hubungi admin.' }}</p>
            </div>
        @else
            <div class="lokasi-grid">
                @foreach ($ruang as $item)
                    @include('pengawas.lokasi-saya._kartu', ['item' => $item, 'pengawas' => $pengawas])
                @endforeach
            </div>
        @endif

        {{-- Riwayat sesi: bukti apa yang pernah dibuka dan sumber unduhan PDF per sesi --}}
        @include('pengawas.lokasi-saya._riwayat')
    </section>

    {{-- ===== Dialog ubah isi ruang ===== --}}
    <dialog class="modal" data-dialog-lokasi aria-labelledby="judul-dialog-lokasi">
        <form class="modal__isi" data-form-lokasi novalidate enctype="multipart/form-data">
            @csrf
            <div class="modal__kepala">
                <div>
                    <h2 id="judul-dialog-lokasi">Ubah Ruang</h2>
                    <p>Ruang nonaktif tidak bisa diubah.</p>
                </div>
                <button type="button" class="modal__tutup" data-tutup aria-label="Tutup">
                    <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M18 6 6 18M6 6l12 12"/></svg>
                </button>
            </div>

            <div class="modal__badan">
                <div class="galat-umum" data-galat-umum hidden></div>

                <div class="field">
                    <label for="lokasi-pekerjaan">Jenis Pekerjaan <small>(pisahkan dengan koma, maksimal 10)</small></label>
                    <input type="text" id="lokasi-pekerjaan" name="jenis_pekerjaan" autocomplete="off"
                           placeholder="Contoh: Instal OS, Perawatan Jaringan">
                    <span class="galat" data-galat="jenis_pekerjaan"></span>
                </div>

                <div class="field">
                    <label for="lokasi-deskripsi">Deskripsi</label>
                    <textarea id="lokasi-deskripsi" name="deskripsi" rows="3" maxlength="1000"
                              placeholder="Tugas dan catatan untuk mahasiswa kompensasi."></textarea>
                    <span class="galat" data-galat="deskripsi"></span>
                </div>

                <div class="field">
                    <label for="lokasi-kuota">Kuota <span class="wajib" aria-hidden="true">*</span></label>
                    <input type="number" id="lokasi-kuota" name="kuota" min="1" max="10000" inputmode="numeric">
                    <small>Batas jumlah pengajuan aktif di ruang ini.</small>
                    <span class="galat" data-galat="kuota"></span>
                </div>

                <div class="field">
                    <label for="lokasi-foto">Foto Ruang <small>(opsional)</small></label>
                    <input type="file" id="lokasi-foto" name="foto" accept="image/jpeg,image/png">
                    <small>JPG atau PNG, maksimal 3 MB (6000 x 6000 piksel). Foto lama diganti bila memilih berkas baru.</small>
                    <span class="galat" data-galat="foto"></span>
                </div>
            </div>

            <div class="modal__kaki">
                <button type="button" class="btn btn--garis" data-tutup>Batal</button>
                <button type="submit" class="btn btn--solid" data-simpan>Simpan</button>
            </div>
        </form>
    </dialog>

    {{-- ===== Dialog buka sesi: kuota berlaku untuk sesi ini ===== --}}
    <dialog class="modal" data-dialog-buka aria-labelledby="judul-dialog-buka">
        <form class="modal__isi" data-form-buka novalidate>
            @csrf
            <div class="modal__kepala">
                <div>
                    <h2 id="judul-dialog-buka">Buka Sesi Ruang</h2>
                    <p data-buka-sub></p>
                </div>
                <button type="button" class="modal__tutup" data-tutup aria-label="Tutup">
                    <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M18 6 6 18M6 6l12 12"/></svg>
                </button>
            </div>

            <div class="modal__badan">
                <div class="galat-umum" data-galat-umum hidden></div>

                <div class="field">
                    <label for="buka-kuota">Kuota pengajuan sesi ini <span class="wajib">*</span></label>
                    <input type="number" id="buka-kuota" name="kuota" min="1" max="10000" inputmode="numeric" required>
                    <small>Kuota membatasi jumlah pengajuan. Pengawas tetap bisa menerima lebih sedikit.</small>
                    <span class="galat" data-galat="kuota"></span>
                </div>
            </div>

            <div class="modal__kaki">
                <button type="button" class="btn btn--garis" data-tutup>Batal</button>
                <button type="submit" class="btn btn--solid" data-buka-simpan>Buka Sesi</button>
            </div>
        </form>
    </dialog>
@endsection

@push('js')
    <script src="{{ aset('js/pengawas.js') }}"></script>
@endpush
