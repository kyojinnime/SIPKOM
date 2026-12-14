/* =====================================================================
   pengajuan.js - halaman Pengajuan Kompensasi (pengawas & admin)
   Isi: filter sesi mengikuti ruang, dan konfirmasi sebelum menerima.
   ===================================================================== */

(function () {
    'use strict';

    var halaman = document.querySelector('.pengajuan-admin');
    if (!halaman) { return; }

    // ===== BAGIAN: Pilihan sesi mengikuti ruang yang dipilih =====
    // Tanpa ini, pengguna bisa memilih sesi ruang lain lalu melihat daftar kosong.
    var ruang = document.getElementById('p-ruang');
    var sesi = document.getElementById('p-sesi');

    if (ruang && sesi) {
        var pilihanSesi = Array.prototype.slice.call(sesi.options).filter(function (o) { return o.value; });

        function saringSesi() {
            var idRuang = ruang.value;
            var terpilihTersembunyi = false;

            pilihanSesi.forEach(function (o) {
                var cocok = !idRuang || o.getAttribute('data-ruang') === idRuang;
                o.hidden = !cocok;
                o.disabled = !cocok;
                if (!cocok && o.selected) { terpilihTersembunyi = true; }
            });

            if (terpilihTersembunyi) { sesi.value = ''; }
        }

        ruang.addEventListener('change', saringSesi);
        saringSesi();
    }

    // ===== BAGIAN: Konfirmasi sebelum menerima pengajuan =====
    // Menolak sudah dua langkah (buka "Tolak" lalu Kirim), menerima hanya satu klik.
    // Tanpa dukungan <dialog>, form tetap dikirim seperti biasa.
    if (typeof HTMLDialogElement === 'undefined') { return; }

    function konfirmasi(judul, teksOk) {
        var d = document.createElement('dialog');
        d.className = 'modal modal--konfirmasi';
        d.innerHTML =
            '<div class="konf">' +
            '<div class="konf__ikon konf__ikon--info">' +
            '<svg viewBox="0 0 24 24" aria-hidden="true">' +
            '<circle cx="12" cy="12" r="9"/><path d="M12 8v4"/><path d="M12 16h.01"/>' +
            '</svg></div>' +
            '<h2></h2><p></p>' +
            '<div class="konf__aksi">' +
            '<button type="button" class="btn btn--garis" data-batal>Batal</button>' +
            '<button type="button" class="btn btn--solid" data-ok></button>' +
            '</div></div>';
        document.body.appendChild(d);

        var elJudul = d.querySelector('h2');
        elJudul.id = 'konfirmasi-pengajuan';
        d.setAttribute('aria-labelledby', elJudul.id);
        elJudul.textContent = 'Konfirmasi';
        d.querySelector('p').textContent = judul || 'Lanjutkan?';
        d.querySelector('[data-ok]').textContent = teksOk || 'Ya, lanjutkan';

        return new Promise(function (selesai) {
            d.querySelector('[data-batal]').addEventListener('click', function () { d.close('tidak'); });
            d.querySelector('[data-ok]').addEventListener('click', function () { d.close('ya'); });
            d.addEventListener('click', function (e) { if (e.target === d) { d.close('tidak'); } });
            d.addEventListener('close', function () {
                var hasil = d.returnValue === 'ya';
                d.remove();
                selesai(hasil);
            });
            d.showModal();
        });
    }

    document.querySelectorAll('form[data-konfirmasi]').forEach(function (form) {
        form.addEventListener('submit', function (e) {
            if (form.dataset.disetujui === '1') { return; }

            e.preventDefault();

            // Klik ganda tidak boleh membuka dua popup bertumpuk.
            if (document.querySelector('dialog.modal--konfirmasi[open]')) { return; }

            konfirmasi(form.getAttribute('data-konfirmasi'), form.getAttribute('data-konfirmasi-ok'))
                .then(function (ya) {
                    if (!ya) { return; }

                    form.dataset.disetujui = '1';
                    var tombol = form.querySelector('button[type="submit"]');
                    if (tombol) {
                        tombol.disabled = true;
                        tombol.textContent = 'Memproses...';
                    }
                    form.submit();
                });
        });
    });
})();
