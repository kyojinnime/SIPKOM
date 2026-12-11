<section class="profil-kartu">
    <header class="profil-kartu__kepala">
        <h2 class="profil-kartu__judul">Data Profil</h2>
        <p class="profil-kartu__keterangan">Lengkapi data dirimu agar informasi akun tetap akurat.</p>
    </header>

    <form id="form-profil" data-url="{{ route('profil.perbarui') }}" novalidate>
        @csrf
        @method('PUT')

        <div class="galat-umum" data-galat-umum role="alert" hidden></div>

        <section class="profil-bagian">
            <h3 class="profil-bagian__judul">Identitas</h3>

            @if ($user->role === 'mahasiswa')
                <dl class="profil-statis">
                    <div>
                        <dt>Nama</dt>
                        <dd>{{ $user->name }}</dd>
                    </div>
                    <div>
                        <dt>NIM</dt>
                        <dd>{{ $profil?->nim ?? '-' }}</dd>
                    </div>
                    <div>
                        <dt>Kelas</dt>
                        <dd>{{ $profil?->kelas?->label ?? '-' }}</dd>
                    </div>
                    <div>
                        <dt>Program Studi</dt>
                        <dd>{{ $profil?->kelas?->prodi?->nama_prodi ?? '-' }}</dd>
                    </div>
                </dl>
            @else
                <div class="profil-form-grid">
                    <div class="field{{ $user->role === 'admin' ? ' field--penuh' : '' }}">
                        <label for="nama">Nama Lengkap</label>
                        <input type="text" id="nama" name="nama" maxlength="100"
                               value="{{ old('nama', $user->name) }}" autocomplete="name">
                        <span class="galat" role="alert" data-galat="nama"></span>
                    </div>

                    @if (in_array($user->role, ['dosen_wali', 'pengawas'], true))
                        <div class="field">
                            <label for="nip">NIP/NIK</label>
                            <input type="text" id="nip" value="{{ $profil?->nip ?: '-' }}" readonly>
                            <small>NIP/NIK dikunci. Hubungi admin bila perlu diubah.</small>
                        </div>

                        <div class="field">
                            <label for="tempat_lahir">Tempat Lahir</label>
                            <input type="text" id="tempat_lahir" name="tempat_lahir" maxlength="100"
                                   value="{{ old('tempat_lahir', $user->tempat_lahir) }}">
                            <span class="galat" role="alert" data-galat="tempat_lahir"></span>
                        </div>

                        <div class="field">
                            <label for="tanggal_lahir">Tanggal Lahir</label>
                            <input type="date" id="tanggal_lahir" name="tanggal_lahir"
                                   value="{{ old('tanggal_lahir', $user->tanggal_lahir?->format('Y-m-d')) }}">
                            <span class="galat" role="alert" data-galat="tanggal_lahir"></span>
                        </div>

                        <div class="field">
                            <label for="jenis_kelamin">Jenis Kelamin</label>
                            <select id="jenis_kelamin" name="jenis_kelamin">
                                <option value="">Belum diisi</option>
                                <option value="Laki-laki" @selected(old('jenis_kelamin', $user->jenis_kelamin) === 'Laki-laki')>Laki-laki</option>
                                <option value="Perempuan" @selected(old('jenis_kelamin', $user->jenis_kelamin) === 'Perempuan')>Perempuan</option>
                            </select>
                            <span class="galat" role="alert" data-galat="jenis_kelamin"></span>
                        </div>
                    @endif
                </div>
            @endif
        </section>

        <section class="profil-bagian">
            <h3 class="profil-bagian__judul">Kontak</h3>

            <div class="profil-form-grid">
                <div class="field">
                    <label for="telepon">No Handphone/WhatsApp</label>
                    <input type="tel" id="telepon" name="telepon" maxlength="20"
                           value="{{ old('telepon', $user->telepon) }}" autocomplete="tel" placeholder="Opsional">
                    <span class="galat" role="alert" data-galat="telepon"></span>
                </div>

                <div class="field">
                    <label for="email">Email</label>
                    <input type="email" id="email" name="email" maxlength="50"
                           value="{{ old('email', $user->email) }}" autocomplete="email"
                           @if ($user->role === 'mahasiswa') placeholder="Opsional" @endif>
                    <span class="galat" role="alert" data-galat="email"></span>
                </div>

                {{-- Email adalah jalur reset password; konfirmasi password hanya
                     diminta bila email diubah (JS menampilkan kolom ini). --}}
                <div class="field field--penuh" id="field-sandi-email" hidden>
                    <label for="password_lama">Password Saat Ini</label>
                    <input type="password" id="password_lama" name="password_lama" maxlength="100"
                           autocomplete="current-password" placeholder="Wajib diisi bila email diubah">
                    <small>Isi password akunmu untuk mengonfirmasi perubahan email.</small>
                    <span class="galat" role="alert" data-galat="password_lama"></span>
                </div>

                @if (in_array($user->role, ['dosen_wali', 'pengawas'], true))
                    <div class="field field--penuh">
                        <label for="alamat">Alamat Lengkap</label>
                        <textarea id="alamat" name="alamat" rows="3" maxlength="255"
                                  autocomplete="street-address">{{ old('alamat', $user->alamat) }}</textarea>
                        <span class="galat" role="alert" data-galat="alamat"></span>
                    </div>
                @endif
            </div>
        </section>

        <div class="profil-kartu__kaki">
            <button type="submit" class="btn btn--solid" data-simpan>Simpan Profil</button>
        </div>
    </form>
</section>
