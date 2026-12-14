/* =====================================================================
   kompen-pratinjau.js - halaman Pratinjau Import
   Isi: filter baris (Semua / Peringatan / Ditolak), tanpa request ke server
   ===================================================================== */

(function () {
    'use strict';

    var tombol = document.querySelectorAll('[data-filter]');
    if (!tombol.length) { return; }   // tidak ada baris untuk difilter

    // Status baris yang ditampilkan untuk tiap filter
    var peta = {
        semua: ['hijau', 'kuning', 'merah'],
        peringatan: ['kuning'],
        ditolak: ['merah']
    };

    /** Menampilkan hanya baris yang sesuai filter, lalu mengatur pesan "kosong" tiap blok. */
    function terapkan(nama) {
        var boleh = peta[nama] || peta.semua;

        // Tampilan tombol pil
        tombol.forEach(function (t) {
            var aktif = t.getAttribute('data-filter') === nama;
            t.classList.toggle('tab__btn--aktif', aktif);
            t.setAttribute('aria-selected', aktif ? 'true' : 'false');
        });

        // Tiap blok kelas: sembunyikan baris yang tidak cocok dan hitung yang tersisa
        document.querySelectorAll('[data-blok]').forEach(function (blok) {
            var tampil = 0;
            var baris = blok.querySelectorAll('[data-status]');
            baris.forEach(function (b) {
                var cocok = boleh.indexOf(b.getAttribute('data-status')) !== -1;
                b.hidden = !cocok;
                if (cocok) { tampil++; }
            });

            // Pesan "tidak ada baris" hanya bila blok punya baris tetapi semuanya tersaring
            var kosong = blok.querySelector('[data-kosong-filter]');
            if (kosong) { kosong.hidden = !(baris.length > 0 && tampil === 0); }
            var bungkus = blok.querySelector('.pt-bungkus');
            if (bungkus) { bungkus.hidden = baris.length > 0 && tampil === 0; }
        });
    }

    tombol.forEach(function (t) {
        t.addEventListener('click', function () { terapkan(t.getAttribute('data-filter')); });
    });
})();


/* ===== BAGIAN: Pilihan baris + kunci tombol Simpan agar tidak terkirim dua kali ===== */
(function () {
    'use strict';

    var form = document.querySelector('[data-form-simpan]');
    var tombol = form ? form.querySelector('[data-simpan]') : null;
    if (!tombol) { return; }

    var kotak = form.querySelectorAll('[data-pilih-baris]');
    var info = form.querySelector('[data-pilih-info]');
    var angkaSiap = document.querySelector('[data-ringkas-siap]');
    var angkaJam = document.querySelector('[data-ringkas-jam]');
    var angkaLewat = document.querySelector('[data-ringkas-dilewati]');

    /** Ada penurunan jam (nolkan) yang dicentang? */
    function adaNolkan() {
        return Array.prototype.some.call(form.querySelectorAll('input[name="nolkan[]"]'), function (k) {
            return k.checked;
        });
    }

    /** Hitung baris/jam terpilih, redupkan baris dilewati, dan perbarui tombol. */
    function hitung() {
        if (!kotak.length) { return; }

        var terpilih = 0;
        var jam = 0;

        form.querySelectorAll('[data-blok]').forEach(function (blok) {
            var isi = blok.querySelectorAll('[data-pilih-baris]');
            var pilih = blok.querySelectorAll('[data-pilih-baris]:checked');
            var hitungEl = blok.querySelector('[data-hitung-blok]');
            if (hitungEl) { hitungEl.textContent = pilih.length + ' dari ' + isi.length + ' dipilih'; }

            var tombolBlok = blok.querySelector('[data-pilih-blok]');
            if (tombolBlok) {
                tombolBlok.textContent = isi.length > 0 && pilih.length === isi.length
                    ? 'Kosongkan kelas' : 'Pilih semua kelas';
            }

            isi.forEach(function (k) {
                var baris = k.closest('[data-status]');
                if (!baris) { return; }
                var lewat = !k.checked;
                baris.classList.toggle('pt__baris--dilewati', lewat);
                var label = baris.querySelector('[data-dilewati-label]');
                if (label) { label.hidden = !lewat; }
            });
        });

        kotak.forEach(function (k) {
            if (!k.checked) { return; }
            terpilih++;
            var baris = k.closest('[data-status]');
            jam += parseInt(baris ? baris.getAttribute('data-jam') : '0', 10) || 0;
        });

        var lewat = kotak.length - terpilih;

        if (info) {
            var teksInfo = terpilih + ' dari ' + kotak.length + ' baris akan disimpan';
            if (form.getAttribute('data-mode') === 'rekap') {
                if (lewat > 0) { teksInfo += ', ' + lewat + ' baris dilewati.'; }
            } else {
                teksInfo += ' (' + jam + ' jam)' + (lewat > 0 ? ', ' + lewat + ' baris dilewati.' : '.');
            }
            info.textContent = teksInfo;
        }
        if (angkaSiap) { angkaSiap.textContent = terpilih; }
        if (angkaJam) { angkaJam.textContent = jam; }
        if (angkaLewat) { angkaLewat.textContent = lewat; }

        tombol.disabled = terpilih === 0 && !adaNolkan();
        var awalan = form.getAttribute('data-mode') === 'rekap' ? 'Simpan Rekap ' : 'Simpan ';
        tombol.textContent = terpilih === 0
            ? (adaNolkan() ? 'Simpan Perubahan Jam' : 'Tidak Ada Baris Dipilih')
            : awalan + terpilih + ' Baris';
    }

    kotak.forEach(function (k) { k.addEventListener('change', hitung); });
    form.querySelectorAll('input[name="nolkan[]"]').forEach(function (k) { k.addEventListener('change', hitung); });

    var semua = form.querySelector('[data-pilih-semua]');
    var kosong = form.querySelector('[data-pilih-kosong]');
    if (semua) {
        semua.addEventListener('click', function () {
            kotak.forEach(function (k) { k.checked = true; });
            hitung();
        });
    }
    if (kosong) {
        kosong.addEventListener('click', function () {
            kotak.forEach(function (k) { k.checked = false; });
            hitung();
        });
    }

    // Tombol per kelas: pilih semua bila belum semua terpilih, kosongkan bila sudah semua.
    form.querySelectorAll('[data-pilih-blok]').forEach(function (btn) {
        btn.addEventListener('click', function () {
            var blok = btn.closest('[data-blok]');
            var isi = blok ? blok.querySelectorAll('[data-pilih-baris]') : [];
            var semuaTerpilih = isi.length > 0 && Array.prototype.every.call(isi, function (k) {
                return k.checked;
            });
            isi.forEach(function (k) { k.checked = !semuaTerpilih; });
            hitung();
        });
    });

    form.addEventListener('submit', function (e) {
        // Klik kedua atau tombol memang nonaktif: jangan kirim
        if (tombol.disabled) { e.preventDefault(); return; }

        // Penurunan kewajiban hanya diterapkan setelah pengimpor menyetujui.
        var adaTurun = Array.prototype.some.call(kotak, function (k) {
            if (!k.checked) { return false; }
            var baris = k.closest('[data-status]');
            return baris && baris.getAttribute('data-turun') === '1';
        });
        if (adaTurun && !window.confirm(
            'Ada penurunan kewajiban karena total PDF lebih kecil dari sisa SIPKOM. ' +
            'Pastikan kompensasi yang belum tercatat sudah diperiksa. Terapkan penurunan?'
        )) {
            e.preventDefault();
            return;
        }
        var inputKonfirmasi = form.querySelector('[data-konfirmasi-turun]');
        if (inputKonfirmasi && adaTurun) { inputKonfirmasi.value = '1'; }

        tombol.disabled = true;
        tombol.textContent = 'Menyimpan...';
    });

    // Tombol Kembali di browser (halaman dari cache): hitung ulang dan buka kunci
    window.addEventListener('pageshow', function () {
        if (kotak.length) {
            hitung();
        } else {
            tombol.disabled = tombol.hasAttribute('data-mati');
            tombol.textContent = tombol.getAttribute('data-label-tetap') || 'Simpan Data';
        }
    });

    hitung();
})();