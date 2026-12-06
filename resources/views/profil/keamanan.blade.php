<section class="profil-kartu">
    <header class="profil-kartu__kepala">
        <h2 class="profil-kartu__judul">Ganti Password</h2>
        <p class="profil-kartu__keterangan">Perbarui password akunmu. Minimal 8 karakter dan berbeda dari password saat ini.</p>
    </header>

    @if (session('pesan'))
        <div class="profil-alert" role="status">{{ session('pesan') }}</div>
    @endif

    <form method="POST" action="{{ route('akun.password') }}" class="profil-form-grid">
        @csrf
        @method('PUT')

        <div class="field field--penuh">
            <label for="password_lama">Password Saat Ini</label>
            <input type="password" id="password_lama" name="password_lama"
                   autocomplete="current-password" maxlength="100" required>
            @error('password_lama') <span class="galat">{{ $message }}</span> @enderror
        </div>

        <div class="field">
            <label for="password_baru">Password Baru</label>
            <input type="password" id="password_baru" name="password_baru"
                   autocomplete="new-password" maxlength="100" required aria-describedby="petunjuk-password">
            @error('password_baru') <span class="galat">{{ $message }}</span> @enderror
        </div>

        <div class="field">
            <label for="password_baru_confirmation">Konfirmasi Password Baru</label>
            <input type="password" id="password_baru_confirmation" name="password_baru_confirmation"
                   autocomplete="new-password" maxlength="100" required>
            @error('password_baru_confirmation') <span class="galat">{{ $message }}</span> @enderror
        </div>

        <p class="profil-petunjuk field--penuh" id="petunjuk-password">Gunakan minimal 8 karakter dan hindari password yang mudah ditebak.</p>

        <div class="profil-kartu__kaki field--penuh">
            <button type="submit" class="btn btn--solid">Perbarui Password</button>
        </div>
    </form>
</section>
