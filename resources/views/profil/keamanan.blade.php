<section class="profil-kartu">
    <h2 class="profil-kartu__judul">Ganti Password Akun</h2>
    <p class="profil-kartu__keterangan">Ubah password akunmu. Minimal 8 karakter dan berbeda dari password saat ini.</p>

    @if (session('pesan'))
        <div class="profil-alert" role="status">{{ session('pesan') }}</div>
    @endif

    @if ($errors->has('password_lama') || $errors->has('password_baru'))
        <div class="galat-umum" role="alert">{{ $errors->first() }}</div>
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
                   autocomplete="new-password" maxlength="100" required>
            @error('password_baru') <span class="galat">{{ $message }}</span> @enderror
        </div>

        <div class="field">
            <label for="password_baru_confirmation">Konfirmasi Password Baru</label>
            <input type="password" id="password_baru_confirmation" name="password_baru_confirmation"
                   autocomplete="new-password" maxlength="100" required>
        </div>

        <div class="field field--penuh profil-kartu__kaki">
            <button type="submit" class="btn btn--solid">Update</button>
        </div>
    </form>
</section>
