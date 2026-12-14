/* =====================================================================
   galeri.js - geser foto per kartu + pratinjau (lightbox) + saringan ruang
   Dipakai Beranda dan halaman Galeri Kompensasi.
   ===================================================================== */

(function () {
    'use strict';

    /* -----------------------------------------------------------------
       1. Geser foto di dalam satu kartu
       ----------------------------------------------------------------- */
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

        // Klik foto: buka pratinjau di halaman yang sama, bukan tab baru.
        // Tanpa JavaScript, tautan tetap membuka berkas aslinya.
        jalur.querySelectorAll('[data-galeri-buka]').forEach(function (tautan, i) {
            tautan.addEventListener('click', function (e) {
                if (e.metaKey || e.ctrlKey || e.shiftKey || e.altKey) { return; }
                // Browser tanpa <dialog> tetap memakai tautan biasa (buka tab baru).
                if (typeof HTMLDialogElement === 'undefined' || !HTMLDialogElement.prototype.showModal) { return; }
                e.preventDefault();

                var semua = Array.prototype.map.call(panel, function (p) { return p.href; });
                var alt = Array.prototype.map.call(panel, function (p) {
                    var img = p.querySelector('img');
                    return img ? img.alt : '';
                });
                var judul = kartu.parentElement.querySelector('.kartu-galeri__isi h3');

                bukaPratinjau(semua, alt, i, judul ? judul.textContent.trim() : '', tautan);
            });
        });

        // Tombol "Buka pratinjau" di kartu unggulan: buka foto pertama.
        var bukaCaption = kartu.parentElement.querySelector('[data-galeri-buka-caption]');
        if (bukaCaption) {
            bukaCaption.addEventListener('click', function (e) {
                if (e.metaKey || e.ctrlKey || e.shiftKey || e.altKey) { return; }
                if (typeof HTMLDialogElement === 'undefined' || !HTMLDialogElement.prototype.showModal) { return; }
                e.preventDefault();

                var semua = Array.prototype.map.call(panel, function (p) { return p.href; });
                var alt = Array.prototype.map.call(panel, function (p) {
                    var img = p.querySelector('img');
                    return img ? img.alt : '';
                });
                var judul = kartu.parentElement.querySelector('.kartu-galeri__isi h3');

                bukaPratinjau(semua, alt, 0, judul ? judul.textContent.trim() : '', bukaCaption);
            });
        }

        perbarui();
    });

    /* -----------------------------------------------------------------
       2. Pratinjau foto (dialog native: fokus terkunci dan Esc otomatis)
       ----------------------------------------------------------------- */
    var dialog = null;
    var gambar = null;
    var hitungLb = null;
    var judulLb = null;
    var navKiri = null;
    var navKanan = null;
    var daftarFoto = [];
    var daftarAlt = [];
    var indeksLb = 0;
    var pemicu = null;

    function buatDialog() {
        if (dialog) { return; }

        dialog = document.createElement('dialog');
        dialog.className = 'galeri-lb';
        dialog.setAttribute('aria-label', 'Pratinjau foto dokumentasi');
        dialog.innerHTML =
            '<div class="galeri-lb__isi">' +
                '<button type="button" class="galeri-lb__tutup" data-lb-tutup aria-label="Tutup pratinjau">&times;</button>' +
                '<button type="button" class="galeri-lb__nav galeri-lb__nav--kiri" data-lb-prev aria-label="Foto sebelumnya">&lsaquo;</button>' +
                '<div class="galeri-lb__bingkai"><img class="galeri-lb__gambar" data-lb-gambar alt=""></div>' +
                '<button type="button" class="galeri-lb__nav galeri-lb__nav--kanan" data-lb-next aria-label="Foto berikutnya">&rsaquo;</button>' +
                '<p class="galeri-lb__ket"><span data-lb-hitung></span><span data-lb-judul></span></p>' +
            '</div>';

        document.body.appendChild(dialog);

        gambar = dialog.querySelector('[data-lb-gambar]');
        hitungLb = dialog.querySelector('[data-lb-hitung]');
        judulLb = dialog.querySelector('[data-lb-judul]');
        navKiri = dialog.querySelector('[data-lb-prev]');
        navKanan = dialog.querySelector('[data-lb-next]');

        dialog.querySelector('[data-lb-tutup]').addEventListener('click', function () { dialog.close(); });
        navKiri.addEventListener('click', function () { tampilkan(indeksLb - 1); });
        navKanan.addEventListener('click', function () { tampilkan(indeksLb + 1); });

        // Klik latar gelap menutup pratinjau
        dialog.addEventListener('click', function (e) {
            if (e.target === dialog) { dialog.close(); }
        });

        // Panah keyboard saat dialog terbuka
        dialog.addEventListener('keydown', function (e) {
            if (e.key === 'ArrowLeft') { e.preventDefault(); tampilkan(indeksLb - 1); }
            if (e.key === 'ArrowRight') { e.preventDefault(); tampilkan(indeksLb + 1); }
        });

        // Geser dengan jari
        var mulaiX = null;
        gambar.addEventListener('touchstart', function (e) {
            mulaiX = e.changedTouches[0].clientX;
        }, { passive: true });
        gambar.addEventListener('touchend', function (e) {
            if (mulaiX === null) { return; }
            var geserX = e.changedTouches[0].clientX - mulaiX;
            mulaiX = null;
            if (Math.abs(geserX) < 40) { return; }
            tampilkan(indeksLb + (geserX < 0 ? 1 : -1));
        }, { passive: true });

        dialog.addEventListener('close', function () {
            document.body.style.overflow = '';
            if (pemicu) { pemicu.focus(); }
        });
    }

    function tampilkan(i) {
        if (!daftarFoto.length) { return; }
        indeksLb = Math.max(0, Math.min(i, daftarFoto.length - 1));

        gambar.src = daftarFoto[indeksLb];
        gambar.alt = daftarAlt[indeksLb] || '';
        hitungLb.textContent = 'Foto ' + (indeksLb + 1) + ' dari ' + daftarFoto.length;

        var sendiri = daftarFoto.length < 2;
        navKiri.disabled = sendiri || indeksLb === 0;
        navKanan.disabled = sendiri || indeksLb === daftarFoto.length - 1;
    }

    function bukaPratinjau(foto, alt, i, judul, asal) {
        if (!foto.length) { return; }
        buatDialog();

        daftarFoto = foto;
        daftarAlt = alt;
        pemicu = asal;
        judulLb.textContent = judul;

        tampilkan(i);
        document.body.style.overflow = 'hidden';
        dialog.showModal();
        dialog.querySelector('[data-lb-tutup]').focus();
    }

    /* -----------------------------------------------------------------
       3. Dropdown ruang: langsung terapkan saat pilihan berubah
       ----------------------------------------------------------------- */
    document.querySelectorAll('[data-galeri-saring]').forEach(function (pilih) {
        pilih.addEventListener('change', function () {
            if (pilih.form) {
                if (pilih.form.requestSubmit) { pilih.form.requestSubmit(); }
                else { pilih.form.submit(); }
            }
        });
    });
})();
