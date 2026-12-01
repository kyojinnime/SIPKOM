/* =====================================================================
   galeri.js - menggeser foto di dalam satu kartu galeri
   Dipakai Beranda dan halaman Galeri Kompensasi.
   Satu kartu bisa berisi beberapa foto; yang terlihat satu per satu.
   ===================================================================== */

(function () {
    'use strict';

    document.querySelectorAll('[data-galeri-jalur]').forEach(function (jalur) {
        var kartu = jalur.closest('.kartu-galeri__foto');
        if (!kartu) { return; }

        var panel = jalur.querySelectorAll('.kartu-galeri__panel');
        var panahKiri = kartu.querySelector('[data-galeri-prev]');
        var panahKanan = kartu.querySelector('[data-galeri-next]');
        var hitung = kartu.querySelector('[data-galeri-hitung]');

        /** Indeks foto yang sedang terlihat, dihitung dari posisi geser. */
        function indeksSekarang() {
            if (!jalur.clientWidth) { return 0; }
            return Math.round(jalur.scrollLeft / jalur.clientWidth);
        }

        /** Perbarui penghitung "2/3" dan tombol mana yang perlu disembunyikan. */
        function perbarui() {
            var i = indeksSekarang();

            if (hitung) {
                hitung.textContent = (i + 1) + '/' + panel.length;
            }

            // Panah kiri mati di foto pertama, kanan mati di foto terakhir
            if (panahKiri) { panahKiri.disabled = i <= 0; }
            if (panahKanan) { panahKanan.disabled = i >= panel.length - 1; }
        }

        function geser(arah) {
            jalur.scrollBy({ left: arah * jalur.clientWidth, behavior: 'smooth' });
        }

        if (panahKiri) {
            panahKiri.addEventListener('click', function () { geser(-1); });
        }
        if (panahKanan) {
            panahKanan.addEventListener('click', function () { geser(1); });
        }

        // Geser dengan jari/scroll tetap memperbarui penghitung
        jalur.addEventListener('scroll', perbarui, { passive: true });
        window.addEventListener('resize', perbarui);

        // Panah keyboard saat fokus ada di jalur foto
        jalur.addEventListener('keydown', function (e) {
            if (e.key === 'ArrowLeft') { e.preventDefault(); geser(-1); }
            if (e.key === 'ArrowRight') { e.preventDefault(); geser(1); }
        });

        perbarui();
    });
})();
