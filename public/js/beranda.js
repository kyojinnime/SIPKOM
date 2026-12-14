/* =====================================================================
   beranda.js - carousel Lokasi Kompensasi dan angka statistik
   Pencarian jam tidak lagi di sini: formulir cek jam mengirim GET ke
   halaman Data Kompensasi publik.
   ===================================================================== */

(function () {
    'use strict';

    // ===== BAGIAN: Carousel Lokasi Kompensasi =====
    document.querySelectorAll('[data-carousel]').forEach(function (carousel) {
        var jalur = carousel.querySelector('[data-carousel-jalur]');
        var kiri = carousel.querySelector('[data-carousel-prev]');
        var kanan = carousel.querySelector('[data-carousel-next]');
        var progres = carousel.nextElementSibling && carousel.nextElementSibling.hasAttribute('data-carousel-progres')
            ? carousel.nextElementSibling
            : null;
        var progresIsi = progres ? progres.querySelector('span') : null;
        if (!jalur) { return; }

        /** Menggeser thumb indikator sesuai posisi dan lebar kartu yang terlihat. */
        function perbaruiProgres(perluGeser) {
            if (!progres) { return; }
            progres.hidden = !perluGeser;
            if (!perluGeser || !progresIsi) { return; }

            var lebar = Math.min(1, jalur.clientWidth / jalur.scrollWidth);
            if (!lebar) { return; }
            var maks = jalur.scrollWidth - jalur.clientWidth;
            var rasio = maks > 0 ? jalur.scrollLeft / maks : 0;
            progresIsi.style.width = (lebar * 100) + '%';
            progresIsi.style.transform = 'translateX(' + (rasio * (100 / lebar - 100)) + '%)';
        }

        /** Menggeser jalur sejauh 80% lebar tampilan; arah -1 kiri, 1 kanan. */
        function geser(arah) {
            jalur.scrollBy({ left: arah * jalur.clientWidth * 0.8, behavior: 'smooth' });
        }

        if (kiri) { kiri.addEventListener('click', function () { geser(-1); }); }
        if (kanan) { kanan.addEventListener('click', function () { geser(1); }); }

        /** Panah disembunyikan bila semua kartu muat; ujung kiri/kanan tidak bisa digeser. */
        function perbaruiPanah() {
            var perluGeser = jalur.scrollWidth > jalur.clientWidth + 4;
            var mentokKiri = jalur.scrollLeft <= 2;
            var mentokKanan = jalur.scrollLeft >= jalur.scrollWidth - jalur.clientWidth - 2;
            if (kiri) { kiri.hidden = !perluGeser; kiri.disabled = !perluGeser || mentokKiri; }
            if (kanan) { kanan.hidden = !perluGeser; kanan.disabled = !perluGeser || mentokKanan; }
            perbaruiProgres(perluGeser);
        }

        jalur.addEventListener('scroll', perbaruiPanah, { passive: true });
        window.addEventListener('resize', perbaruiPanah);
        perbaruiPanah();
    });

    // ===== BAGIAN: Angka statistik naik saat terlihat =====
    // Nama atribut sengaja berbeda dari [data-hitung] milik popup password,
    // agar skrip ini tidak menghapus isi hitung mundur di modal keamanan akun.
    var angka = Array.prototype.slice.call(document.querySelectorAll('[data-statistik]'));
    if (!angka.length) { return; }

    var kurangiGerak = window.matchMedia
        ? window.matchMedia('(prefers-reduced-motion: reduce)').matches
        : false;

    /** Tanpa animasi atau tanpa IntersectionObserver, langsung tampilkan angka akhir. */
    if (kurangiGerak || !('IntersectionObserver' in window)) {
        angka.forEach(function (el) { el.textContent = el.getAttribute('data-statistik'); });
        return;
    }

    function hitung(el) {
        var target = parseInt(el.getAttribute('data-statistik'), 10) || 0;
        var mulai = null;
        var durasi = 900;
        // Angka baru direset saat bagian ini terlihat, jadi tidak berkedip 0 di luar layar
        el.textContent = '0';

        function langkah(waktu) {
            if (mulai === null) { mulai = waktu; }
            var t = Math.min(1, (waktu - mulai) / durasi);
            // Melambat di akhir; angka tidak pernah melewati nilai akhir
            var halus = 1 - Math.pow(1 - t, 3);
            el.textContent = Math.round(target * halus);
            if (t < 1) {
                window.requestAnimationFrame(langkah);
            } else {
                el.textContent = target;
            }
        }

        window.requestAnimationFrame(langkah);
    }

    var pengamat = new IntersectionObserver(function (entries) {
        entries.forEach(function (entry) {
            if (!entry.isIntersecting) { return; }
            pengamat.unobserve(entry.target);
            hitung(entry.target);
        });
    }, { threshold: 0.4 });

    angka.forEach(function (el) { pengamat.observe(el); });
})();
