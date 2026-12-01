/* =====================================================================
   app.js - skrip dasar semua halaman: menu hamburger dan toast
   ===================================================================== */

(function () {
    'use strict';

    // ===== BAGIAN: Menu hamburger (layar kecil) =====
    var tombol = document.getElementById('menuToggle');
    var panel = document.getElementById('menuPanel');

    if (tombol && panel) {
        tombol.addEventListener('click', function () {
            // Buka/tutup panel lalu perbarui atribut aksesibilitas
            var buka = panel.classList.toggle('header__panel--buka');
            tombol.setAttribute('aria-expanded', buka ? 'true' : 'false');
        });
    }

    // ===== BAGIAN: Toast =====
    var toast = document.getElementById('toast');
    var timer = null;

    // Sediakan toast bersama sebelum handler halaman lain menggunakannya.
    window.SIPKOM = window.SIPKOM || {};
    window.SIPKOM.toast = function (pesan, lama) {
        if (!toast) { return; }
        toast.textContent = pesan;
        toast.classList.add('toast--tampil');
        clearTimeout(timer);
        timer = setTimeout(function () { toast.classList.remove('toast--tampil'); }, typeof lama === 'number' ? lama : 2500);
    };

    /** Menampilkan pesan fitur yang memerlukan login. */
    function tampilkanToast(pesan) {
        window.SIPKOM.toast(pesan);
    }

    // Elemen bertanda data-butuh-login (menu abu-abu, Ajukan Kompen, Lihat Semua)
    document.querySelectorAll('[data-butuh-login]').forEach(function (el) {
        el.addEventListener('click', function () {
            tampilkanToast('Silakan login terlebih dahulu untuk membuka fitur ini.');
        });
        // Dukungan keyboard untuk menu abu-abu (span)
        el.addEventListener('keydown', function (e) {
            if (e.key === 'Enter' || e.key === ' ') {
                e.preventDefault();
                tampilkanToast('Silakan login terlebih dahulu untuk membuka fitur ini.');
            }
        });
    });

    // ===== BAGIAN: Dropdown Navigasi (bisa lebih dari satu) =====
    // Setiap tombol hanya mengontrol menu miliknya. Klik di luar menutup semua.
    var navDropdowns = Array.prototype.slice.call(document.querySelectorAll('[data-nav-dropdown]'));

    /** Tutup semua dropdown navigasi kecuali yang dikecualikan. */
    function tutupSemuaNav(kecuali) {
        navDropdowns.forEach(function (item) {
            if (item === kecuali) { return; }
            var menu = item.querySelector('[data-nav-dropdown-menu]');
            var tombol = item.querySelector('[data-nav-dropdown-tombol]');
            if (menu) { menu.setAttribute('hidden', ''); }
            if (tombol) { tombol.setAttribute('aria-expanded', 'false'); }
        });
    }

    navDropdowns.forEach(function (item) {
        var tombol = item.querySelector('[data-nav-dropdown-tombol]');
        var menu = item.querySelector('[data-nav-dropdown-menu]');
        if (!tombol || !menu) { return; }

        tombol.addEventListener('click', function (e) {
            e.stopPropagation();
            var buka = menu.hasAttribute('hidden');

            tutupSemuaNav(item);

            // Dropdown akun di kanan header ditutup agar tidak bertumpuk (akun-menu.js)
            var akunMenu = document.querySelector('[data-akun-menu]');
            if (akunMenu && !akunMenu.hasAttribute('hidden')) {
                akunMenu.setAttribute('hidden', '');
                var akunTombol = document.querySelector('[data-akun-tombol]');
                if (akunTombol) { akunTombol.setAttribute('aria-expanded', 'false'); }
            }

            if (buka) {
                menu.removeAttribute('hidden');
                tombol.setAttribute('aria-expanded', 'true');
            } else {
                menu.setAttribute('hidden', '');
                tombol.setAttribute('aria-expanded', 'false');
            }
        });
    });

    // Klik di luar semua dropdown: tutup semuanya
    document.addEventListener('click', function (e) {
        var diDalam = navDropdowns.some(function (item) { return item.contains(e.target); });
        if (!diDalam) { tutupSemuaNav(null); }
    });
})();