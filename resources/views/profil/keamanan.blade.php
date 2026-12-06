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

        <div @class(['field', 'field--penuh', 'field--galat' => $errors->has('password_lama')])>
            <label for="password_lama">Password Saat Ini</label>
            <input type="password" id="password_lama" name="password_lama"
                   autocomplete="current-password" maxlength="100" required
                   @error('password_lama') aria-invalid="true" aria-describedby="galat-password-lama" @enderror>
            @error('password_lama') <span class="galat" id="galat-password-lama" role="alert">{{ $message }}</span> @enderror
        </div>

        <div @class(['field', 'field--galat' => $errors->has('password_baru')])>
            <label for="password_baru">Password Baru</label>
            <input type="password" id="password_baru" name="password_baru"
                   autocomplete="new-password" maxlength="100" required
                   aria-describedby="petunjuk-password{{ $errors->has('password_baru') ? ' galat-password-baru' : '' }}"
                   @error('password_baru') aria-invalid="true" @enderror>
            @error('password_baru') <span class="galat" id="galat-password-baru" role="alert">{{ $message }}</span> @enderror
        </div>

        <div @class(['field', 'field--galat' => $errors->has('password_baru_confirmation')])>
            <label for="password_baru_confirmation">Konfirmasi Password Baru</label>
            <input type="password" id="password_baru_confirmation" name="password_baru_confirmation"
                   autocomplete="new-password" maxlength="100" required
                   @error('password_baru_confirmation') aria-invalid="true" aria-describedby="galat-password-baru-confirmation" @enderror>
            @error('password_baru_confirmation') <span class="galat" id="galat-password-baru-confirmation" role="alert">{{ $message }}</span> @enderror
        </div>

        <p class="profil-petunjuk field--penuh" id="petunjuk-password">Gunakan minimal 8 karakter dan hindari password yang mudah ditebak.</p>

        <div class="profil-kartu__kaki field--penuh">
            <button type="submit" class="btn btn--solid">Perbarui Password</button>
        </div>
    </form>
</section>
