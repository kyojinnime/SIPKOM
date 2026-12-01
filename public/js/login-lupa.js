/* =====================================================================
   login-lupa.js - halaman lupa password dan atur password baru
   Isi: tombol mata, cegah kirim ganda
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
            tombol.setAttribute('aria-label', terlihat ? 'Tampilkan password' : 'Sembunyikan password');
            input.focus();
        });
    });

    // ===== BAGIAN: Cegah kirim ganda =====
    document.querySelectorAll('form').forEach(function (form) {
        var tombol = form.querySelector('[data-kirim]');
        if (!tombol) { return; }

        var teks = tombol.querySelector('span') || tombol;

        form.addEventListener('submit', function () {
            setTimeout(function () {
                tombol.disabled = true;
                teks.textContent = 'Memproses...';
            }, 0);
        });

        window.addEventListener('pageshow', function (e) {
            if (e.persisted) {
                tombol.disabled = false;
                teks.textContent = tombol.dataset.teksAsli || 'Kirim Tautan Reset';
            }
        });

        // Simpan teks awal untuk dipulihkan saat halaman kembali dari cache
        tombol.dataset.teksAsli = teks.textContent.trim();
    });
})();
