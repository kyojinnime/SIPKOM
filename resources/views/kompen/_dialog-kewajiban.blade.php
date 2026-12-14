{{-- Popup tambah dan hapus kewajiban manual. Hanya dimuat di halaman Data Kompen. --}}

<dialog class="modal" id="modal-tambah-kewajiban"
        aria-labelledby="tambah-kewajiban-judul"
        data-url="{{ route('kompen.kewajiban.simpan') }}"
        data-periode="{{ $periode?->id ?? $daftarPeriode->firstWhere('aktif', true)?->id ?? $daftarPeriode->first()?->id }}">
    <form class="modal__isi" novalidate>
        <div class="modal__kepala">
            <div>
                <h2 id="tambah-kewajiban-judul">Tambah Data Kompensasi</h2>
                <p>Untuk mahasiswa yang belum punya kewajiban pada periode tertentu.</p>
            </div>
            <button type="button" class="modal__tutup" data-tutup aria-label="Tutup">
                <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M6 6l12 12M18 6L6 18"/></svg>
            </button>
        </div>

        <div class="modal__badan">
            <p class="galat-umum" data-galat-umum role="alert" hidden></p>

            <div class="field">
                <label for="tambah-mahasiswa">Nama Mahasiswa</label>
                <select id="tambah-mahasiswa" name="mahasiswa_id" required>
                    <option value="">Mahasiswa baru (belum terdaftar)...</option>
                    @foreach ($daftarMahasiswa as $m)
                        <option value="{{ $m->id }}">
                            {{ $m->nama_mahasiswa }} ({{ $m->nim }}) - {{ $m->kelas?->label ?? '-' }}
                        </option>
                    @endforeach
                </select>
                <small>Pilih mahasiswa yang sudah terdaftar, atau isi data mahasiswa baru di bawah.</small>
                <span class="galat" data-galat="mahasiswa_id" role="alert"></span>
            </div>

            {{-- Data mahasiswa baru: hanya dipakai bila pilihan mahasiswa dibiarkan kosong --}}
            <div class="field-grid" data-baru hidden>
                <div class="field">
                    <label for="tambah-nim">NIM mahasiswa baru</label>
                    <input type="text" id="tambah-nim" name="nim" inputmode="numeric" maxlength="20"
                           placeholder="Mis. 6304240099" autocomplete="off">
                    <span class="galat" data-galat="nim" role="alert"></span>
                </div>
                <div class="field">
                    <label for="tambah-nama">Nama mahasiswa baru</label>
                    <input type="text" id="tambah-nama" name="nama_mahasiswa" maxlength="100"
                           placeholder="Nama lengkap" autocomplete="off">
                    <span class="galat" data-galat="nama_mahasiswa" role="alert"></span>
                </div>
                <div class="field">
                    <label for="tambah-kelas">Kelas</label>
                    <select id="tambah-kelas" name="kelas_id">
                        <option value="">Pilih kelas...</option>
                        @foreach ($daftarKelasKewajiban ?? [] as $id => $nama)
                            <option value="{{ $id }}">{{ $nama }}</option>
                        @endforeach
                    </select>
                    <span class="galat" data-galat="kelas_id" role="alert"></span>
                </div>
            </div>

            <div class="field">
                <label for="tambah-periode">Periode</label>
                <select id="tambah-periode" name="periode_id" required>
                    @foreach ($daftarPeriode as $p)
                        <option value="{{ $p->id }}">{{ ucfirst($p->semester) }} {{ $p->tahun_ajaran }}{{ $p->aktif ? ' (aktif)' : '' }}</option>
                    @endforeach
                </select>
                <span class="galat" data-galat="periode_id" role="alert"></span>
            </div>

            <div class="field">
                <label for="tambah-jam">Jam Kompensasi</label>
                <input type="number" id="tambah-jam" name="jumlah_jam" min="1" max="999" step="1" inputmode="numeric" required>
                <span class="galat" data-galat="jumlah_jam" role="alert"></span>
            </div>

            <div class="field">
                <label for="tambah-keterangan">Keterangan <small>(opsional)</small></label>
                <input type="text" id="tambah-keterangan" name="keterangan" maxlength="100" placeholder="Mis. SP II">
                <small>Catatan kewajiban, mis. SP I atau SP II. Tampil di daftar Data Kompensasi dan detail mahasiswa.</small>
                <span class="galat" data-galat="keterangan" role="alert"></span>
            </div>
        </div>

        <div class="modal__kaki">
            <button type="button" class="btn btn--garis" data-tutup>Batal</button>
            <button type="submit" class="btn btn--solid" data-kirim>Simpan</button>
        </div>
    </form>
</dialog>

<dialog class="modal modal--konfirmasi" id="modal-hapus-kewajiban"
        aria-labelledby="hapus-kewajiban-judul"
        data-url="{{ route('kompen.kewajiban.hapus', '__ID__') }}">
    <form class="modal__isi" novalidate>
        <div class="modal__badan">
            <p class="galat-umum" data-galat-umum role="alert" hidden></p>
            <p id="hapus-kewajiban-judul" data-sub></p>
            <p class="batal-info">Kewajiban dihapus permanen. Bila sudah ada realisasi, sistem akan menolak; gunakan Batalkan agar riwayat tetap tersimpan.</p>
        </div>

        <div class="modal__kaki">
            <button type="button" class="btn btn--garis" data-tutup>Batal</button>
            <button type="submit" class="btn btn--bahaya" data-kirim>Hapus</button>
        </div>
    </form>
</dialog>

{{-- Konfirmasi hapus massal dari pilihan (centang) di daftar --}}
<dialog class="modal modal--konfirmasi" id="modal-hapus-terpilih"
        aria-labelledby="hapus-terpilih-judul"
        data-url="{{ route('kompen.kewajiban.hapus.banyak') }}">
    <form class="modal__isi" novalidate>
        <div class="modal__badan">
            <p class="galat-umum" data-galat-umum role="alert" hidden></p>
            <p id="hapus-terpilih-judul" data-sub></p>
            <p class="batal-info">Kewajiban dihapus permanen. Baris yang sudah punya realisasi dilewati; gunakan Batalkan agar riwayat tetap tersimpan.</p>
        </div>

        <div class="modal__kaki">
            <button type="button" class="btn btn--garis" data-tutup>Batal</button>
            <button type="submit" class="btn btn--bahaya" data-kirim>Hapus Terpilih</button>
        </div>
    </form>
</dialog>
