/* =====================================================================
   login.js - halaman masuk
   Isi: tombol mata, hitung mundur kunci, cegah kirim ganda
   ===================================================================== */

(function () {
    'use strict';

    var form = document.getElementById('form-login');
    if (!form) { return; }

    var tombolKirim = form.querySelector('[data-kirim]');
    var inputPassword = document.getElementById('password');
    var tombolMata = form.querySelector('[data-mata]');

    // ===== BAGIAN: Tombol mata =====
    /** Menukar tampilan password antara titik-titik dan teks, sambil memperbarui label aksesibilitas. */
    tombolMata.addEventListener('click', function () {
        var terlihat = inputPassword.type === 'text';
        inputPassword.type = terlihat ? 'password' : 'text';
        tombolMata.setAttribute('aria-pressed', terlihat ? 'false' : 'true');
        tombolMata.setAttribute('aria-label', terlihat ? 'Tampilkan password' : 'Sembunyikan password');
        inputPassword.focus();
    });

    // ===== BAGIAN: Hitung mundur saat login dikunci =====
    var sisa = parseInt(form.getAttribute('data-kunci'), 10) || 0;
    var teksTombol = tombolKirim.querySelector('span') || tombolKirim;

    /** Menampilkan sisa detik di tombol; saat habis tombol aktif lagi dan pesan galat dihapus. */
    function jalankanHitungMundur() {
        if (sisa <= 0) { return; }
        var galat = form.querySelector('[data-galat]');
        tombolKirim.disabled = true;

        var timer = setInterval(function () {
            sisa--;
            if (sisa <= 0) {
                clearInterval(timer);
                tombolKirim.disabled = false;
                teksTombol.textContent = 'Submit';
                if (galat) { galat.remove(); }
                inputPassword.focus();
                return;
            }
            teksTombol.textContent = 'Coba lagi dalam ' + sisa + ' detik';
        }, 1000);

        teksTombol.textContent = 'Coba lagi dalam ' + sisa + ' detik';
    }
    jalankanHitungMundur();

    // ===== BAGIAN: Cegah kirim ganda =====
    form.addEventListener('submit', function () {
        // Dijalankan setelah pengiriman dimulai; tombol aktif lagi bila halaman dipulihkan lewat tombol Back
        setTimeout(function () {
            tombolKirim.disabled = true;
            teksTombol.textContent = 'Memproses...';
        }, 0);
    });
    window.addEventListener('pageshow', function (e) {
        if (e.persisted && sisa <= 0) {
            tombolKirim.disabled = false;
            teksTombol.textContent = 'Submit';
        }
    });
})();
