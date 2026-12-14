/* =====================================================================
   login-lupa.js - halaman lupa password dan atur password baru
   Isi: tombol mata, state memproses, cegah kirim ganda
   ===================================================================== */

(function () {
    'use strict';

    // ===== BAGIAN: Tombol mata (boleh lebih dari satu kolom) =====
    document.querySelectorAll('[data-mata]').forEach(function (tombol) {
        var kolom = tombol.closest('.kolom');
        var input = kolom ? kolom.querySelector('input') : null;
        if (!input) { return; }

        tombol.addEventListener('click', function () {
            var terlihat = input.type === 'text';
            input.type = terlihat ? 'password' : 'text';
            tombol.setAttribute('aria-pressed', terlihat ? 'false' : 'true');
            var label = terlihat ? 'Tampilkan password' : 'Sembunyikan password';
            tombol.setAttribute('aria-label', label);
            tombol.setAttribute('title', label);
            input.focus();
        });
    });

    // ===== BAGIAN: Cegah kirim ganda =====
    document.querySelectorAll('form').forEach(function (form) {
        var tombol = form.querySelector('[data-kirim]');
        if (!tombol) { return; }

        var teks = tombol.querySelector('span') || tombol;
        var sedangKirim = false;

        // Simpan teks awal untuk dipulihkan saat halaman kembali dari cache.
        tombol.dataset.teksAsli = teks.textContent.trim();

        form.addEventListener('submit', function (e) {
            if (sedangKirim) {
                e.preventDefault();
                return;
            }

            sedangKirim = true;
            tombol.classList.add('is-loading');
            tombol.setAttribute('aria-busy', 'true');
            teks.textContent = 'Memproses...';

            setTimeout(function () {
                tombol.disabled = true;
            }, 0);
        });

        window.addEventListener('pageshow', function (e) {
            if (!e.persisted) { return; }
            sedangKirim = false;
            tombol.classList.remove('is-loading');
            tombol.removeAttribute('aria-busy');
            tombol.disabled = false;
            teks.textContent = tombol.dataset.teksAsli || 'Masuk';
        });
    });
})();
