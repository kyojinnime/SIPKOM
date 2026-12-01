/* =====================================================================
   pesan-admin.js - kotak masuk pesan konsultasi
   Tandai satu / semua pesan dibaca tanpa memuat ulang halaman.
   ===================================================================== */

(function () {
    'use strict';

    var meta = document.querySelector('meta[name="csrf-token"]');
    var csrf = meta ? meta.content : '';

    /** Kirim permintaan JSON; selalu menghasilkan {ok, status, body}. */
    function kirim(method, url) {
        return fetch(url, {
            method: method,
            headers: { 'Accept': 'application/json', 'X-CSRF-TOKEN': csrf },
            body: method === 'POST' || method === 'PATCH' ? new FormData() : undefined
        })
            .then(function (res) {
                return res.json().catch(function () { return {}; })
                    .then(function (body) { return { ok: res.ok, status: res.status, body: body }; });
            })
            .catch(function () { return { ok: false, status: 0, body: {} }; });
    }

    function toast(pesan) {
        if (window.SIPKOM && window.SIPKOM.toast) { window.SIPKOM.toast(pesan); }
    }

    /** Perbarui semua angka "Belum dibaca" di halaman. */
    function perbaruiAngka(jumlah) {
        document.querySelectorAll('[data-pesan-baru]').forEach(function (el) {
            el.textContent = jumlah;
        });
    }

    // ----- Tandai satu pesan -----
    document.addEventListener('click', function (e) {
        var tombol = e.target.closest('[data-tandai]');
        if (!tombol) { return; }

        var baris = tombol.closest('[data-baris-pesan]');
        tombol.disabled = true;

        kirim('PATCH', tombol.getAttribute('data-url')).then(function (h) {
            tombol.disabled = false;

            if (!h.ok) {
                toast(h.body.message || 'Gagal menandai pesan. Coba lagi.');
                return;
            }

            // Tampilan baris berubah tanpa reload
            if (baris) {
                baris.classList.remove('pesan-baris--baru');
                var status = baris.querySelector('[data-status]');
                if (status) {
                    status.textContent = 'Sudah dibaca';
                    status.classList.remove('status-akun--aktif');
                    status.classList.add('status-akun--netral');
                }
                tombol.remove();
            }

            perbaruiAngka(h.body.jumlahBaru ?? 0);
            toast(h.body.pesan || 'Pesan ditandai sudah dibaca.');
        });
    });

    // ----- Tandai semua -----
    var semua = document.querySelector('[data-dibaca-semua]');
    if (semua) {
        semua.addEventListener('click', function () {
            semua.disabled = true;

            kirim('POST', semua.getAttribute('data-url')).then(function (h) {
                semua.disabled = false;

                if (!h.ok) {
                    toast(h.body.message || 'Gagal menandai pesan. Coba lagi.');
                    return;
                }

                // Sederhanakan: muat ulang supaya filter dan daftar ikut benar
                window.location.reload();
            });
        });
    }
})();
