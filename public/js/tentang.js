/* =====================================================================
   tentang.js - halaman Tentang SIPKOM
   Animasi langkah saat masuk layar, hitung karakter, dan fokus galat form.
   ===================================================================== */

(function () {
    'use strict';

    var kurangiGerak = window.matchMedia
        ? window.matchMedia('(prefers-reduced-motion: reduce)').matches
        : false;

    // ===== Langkah kerja muncul berurutan saat masuk layar =====
    var langkah = Array.prototype.slice.call(
        document.querySelectorAll('.tentang-langkah__item[data-muncul]')
    );

    if (langkah.length && 'IntersectionObserver' in window && !kurangiGerak) {
        var pengamat = new IntersectionObserver(function (entries) {
            entries.forEach(function (entry) {
                if (!entry.isIntersecting) { return; }

                var el = entry.target;
                var saudara = Array.prototype.filter.call(el.parentElement.children, function (anak) {
                    return anak.hasAttribute('data-muncul');
                });

                el.style.animationDelay = (Math.min(saudara.indexOf(el), 4) * 70) + 'ms';
                el.classList.add('terlihat');
                pengamat.unobserve(el);
            });
        }, { threshold: 0.2, rootMargin: '0px 0px -6% 0px' });

        langkah.forEach(function (el) { pengamat.observe(el); });
    }

    // ===== Hitung karakter pertanyaan =====
    var pertanyaan = document.getElementById('pertanyaan');
    var hitung = document.querySelector('[data-hitung-pertanyaan]');

    if (pertanyaan && hitung) {
        var perbaruiHitung = function () {
            hitung.textContent = pertanyaan.value.length + '/1000';
        };

        pertanyaan.addEventListener('input', perbaruiHitung);
        perbaruiHitung();
    }

    // ===== Form: fokus ke galat dan cegah kirim ganda =====
    var form = document.querySelector('.konsultasi__form form');

    if (form) {
        if (form.querySelector('.galat')) {
            var bagian = document.getElementById('pesan');

            // Setelah validasi gagal, pengguna langsung dibawa ke form yang bermasalah.
            if (bagian) {
                bagian.scrollIntoView({
                    block: 'start',
                    behavior: kurangiGerak ? 'auto' : 'smooth',
                });
            }

            var invalid = form.querySelector('[aria-invalid="true"]');
            if (invalid) { invalid.focus({ preventScroll: true }); }
        }

        form.addEventListener('submit', function () {
            var tombol = form.querySelector('[data-kirim]');
            if (!tombol || tombol.disabled) { return; }

            tombol.disabled = true;
            tombol.setAttribute('aria-busy', 'true');
            tombol.textContent = 'Mengirim...';
        });
    }
})();
