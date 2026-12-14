/* =====================================================================
   log.js - rincian perubahan pada halaman Log Aktivitas.
   Tanpa JavaScript, rincian tetap tampil lewat <noscript> di halaman.
   ===================================================================== */
(function () {
    'use strict';

    var tabel = document.querySelector('[data-log-tabel]');
    if (!tabel) { return; }

    tabel.addEventListener('click', function (e) {
        var tombol = e.target.closest('[data-log-toggle]');
        if (!tombol || !tabel.contains(tombol)) { return; }

        var detail = document.getElementById(tombol.getAttribute('aria-controls'));
        if (!detail) { return; }

        var buka = tombol.getAttribute('aria-expanded') === 'true';
        tombol.setAttribute('aria-expanded', buka ? 'false' : 'true');
        detail.classList.toggle('is-buka', !buka);

        // Baris induk ikut ditandai agar tetap terlihat saat rincian terbuka.
        var induk = detail.previousElementSibling;
        if (induk) { induk.classList.toggle('is-buka', !buka); }
    });
})();
