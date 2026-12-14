/* =====================================================================
   login.js - halaman masuk
   Isi: tombol mata, peringatan Caps Lock, hitung mundur kunci,
   fokus otomatis, dan cegah kirim ganda
   ===================================================================== */

(function () {
    'use strict';

    var form = document.getElementById('form-login');
    if (!form) { return; }

    var tombolKirim = form.querySelector('[data-kirim]');
    var inputUsername = document.getElementById('username');
    var inputPassword = document.getElementById('password');
    var tombolMata = form.querySelector('[data-mata]');
    var teksTombol = tombolKirim.querySelector('span') || tombolKirim;
    var peringatanCaps = form.querySelector('[data-caps]');
    var sisa = parseInt(form.getAttribute('data-kunci'), 10) || 0;
    var sedangKirim = false;

    // ===== BAGIAN: Tombol mata =====
    /** Menukar tampilan password antara titik-titik dan teks, sambil memperbarui label aksesibilitas. */
    if (tombolMata && inputPassword) {
        tombolMata.addEventListener('click', function () {
            var terlihat = inputPassword.type === 'text';
            inputPassword.type = terlihat ? 'password' : 'text';
            tombolMata.setAttribute('aria-pressed', terlihat ? 'false' : 'true');
            tombolMata.setAttribute('aria-label', terlihat ? 'Tampilkan password' : 'Sembunyikan password');
            tombolMata.setAttribute('title', terlihat ? 'Tampilkan password' : 'Sembunyikan password');
            inputPassword.focus();
        });
    }

    // ===== BAGIAN: Peringatan Caps Lock =====
    /** Caps Lock tidak punya event sendiri; statusnya dibaca saat tombol ditekan. */
    function periksaCaps(e) {
        if (!peringatanCaps || !e.getModifierState) { return; }
        peringatanCaps.hidden = !e.getModifierState('CapsLock');
    }
    if (peringatanCaps && inputPassword) {
        inputPassword.addEventListener('keydown', periksaCaps);
        inputPassword.addEventListener('keyup', periksaCaps);
        inputPassword.addEventListener('blur', function () { peringatanCaps.hidden = true; });
    }

    // Username yang sudah terisi (mis. dari percobaan sebelumnya) langsung lanjut ke password.
    if (inputUsername && inputPassword && inputUsername.value.trim() !== '' && inputPassword.value === '') {
        inputPassword.focus({ preventScroll: true });
    }

    // ===== BAGIAN: Hitung mundur saat login dikunci =====
    /** Menampilkan sisa detik di tombol; saat habis tombol aktif lagi dan pesan galat dihapus. */
    function jalankanHitungMundur() {
        if (sisa <= 0) { return; }
        var galat = form.querySelector('[data-galat]');
        tombolKirim.disabled = true;

        function tampilkanSisa() {
            teksTombol.textContent = 'Coba lagi dalam ' + sisa + ' detik';
        }

        var timer = setInterval(function () {
            sisa--;
            if (sisa <= 0) {
                clearInterval(timer);
                tombolKirim.disabled = false;
                teksTombol.textContent = 'Masuk';
                if (galat) { galat.remove(); }
                if (inputPassword) { inputPassword.focus(); }
                return;
            }
            tampilkanSisa();
        }, 1000);

        tampilkanSisa();
    }
    jalankanHitungMundur();

    // ===== BAGIAN: Cegah kirim ganda =====
    form.addEventListener('submit', function (e) {
        // Selama hitung mundur berjalan, Enter tidak boleh mengirim form diam-diam.
        if (sisa > 0 || sedangKirim) {
            e.preventDefault();
            return;
        }

        sedangKirim = true;
        tombolKirim.classList.add('is-loading');
        tombolKirim.setAttribute('aria-busy', 'true');
        teksTombol.textContent = 'Memproses...';

        // Nonaktifkan setelah pengiriman dimulai agar tombol tetap menjadi submitter yang sah.
        setTimeout(function () {
            tombolKirim.disabled = true;
        }, 0);
    });

    // Saat halaman dipulihkan dari cache Back, jangan tinggalkan tombol dalam keadaan memproses.
    window.addEventListener('pageshow', function (e) {
        if (!e.persisted) { return; }
        sedangKirim = false;
        tombolKirim.classList.remove('is-loading');
        tombolKirim.removeAttribute('aria-busy');
        if (sisa <= 0) {
            tombolKirim.disabled = false;
            teksTombol.textContent = 'Masuk';
        }
    });
})();
