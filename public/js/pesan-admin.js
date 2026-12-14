/* =====================================================================
   pesan-admin.js - kotak masuk pesan konsultasi
   Tandai satu / semua pesan dibaca tanpa memuat ulang halaman.
   ===================================================================== */

(function () {
    'use strict';

    var meta = document.querySelector('meta[name="csrf-token"]');
    var csrf = meta ? meta.content : '';

    var daftar = document.querySelector('[data-pesan-daftar]');
    var filter = daftar ? daftar.getAttribute('data-filter') : 'semua';
    var kosong = document.querySelector('[data-pesan-kosong]');
    var halaman = document.querySelector('[data-pesan-halaman]');
    var pengumuman = document.querySelector('[data-pesan-pengumuman]');
    var tombolSemua = document.querySelector('[data-dibaca-semua]');
    var kurangiGerak = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;

    /** Kirim permintaan JSON; selalu menghasilkan {ok, status, body}. */
    function kirim(method, url) {
        return fetch(url, {
            method: method,
            cache: 'no-store',
            credentials: 'same-origin',
            headers: { 'Accept': 'application/json', 'X-CSRF-TOKEN': csrf },
            body: method === 'POST' || method === 'PATCH' ? new FormData() : undefined
        })
            .then(function (res) {
                // Balasan HTML (mis. halaman login karena sesi habis) bukan bukti berhasil.
                return res.json().then(function (body) {
                    return { ok: res.ok, status: res.status, body: body };
                }, function () {
                    return { ok: false, status: res.status, body: {} };
                });
            })
            .catch(function () { return { ok: false, status: 0, body: {} }; });
    }

    function toast(pesan) {
        if (window.SIPKOM && window.SIPKOM.toast) { window.SIPKOM.toast(pesan); }
    }

    /** Keadaan tombol saat permintaan berjalan. */
    function muat(tombol, aktif) {
        if (!tombol) { return; }
        tombol.disabled = aktif;
        tombol.classList.toggle('btn--memuat', aktif);
        tombol.setAttribute('aria-busy', aktif ? 'true' : 'false');
    }

    /** Satu sumber angka: tab, lencana menu, badge lonceng, dan pengumuman layar. */
    function perbaruiJumlah(jumlahBaru, jumlahNotif) {
        document.querySelectorAll('[data-pesan-baru]').forEach(function (el) {
            el.textContent = String(jumlahBaru);
        });

        document.querySelectorAll('[data-pesan-menu]').forEach(function (el) {
            el.textContent = String(jumlahBaru);
            el.hidden = jumlahBaru <= 0;
        });

        if (typeof jumlahNotif === 'number') {
            document.querySelectorAll('[data-lonceng-badge]').forEach(function (b) {
                b.textContent = jumlahNotif > 99 ? '99+' : String(jumlahNotif);
                b.hidden = jumlahNotif <= 0;
            });
            document.querySelectorAll('[data-lonceng-tombol]').forEach(function (t) {
                t.setAttribute('aria-label', 'Notifikasi' + (jumlahNotif > 0 ? ', ' + jumlahNotif + ' belum dibaca' : ''));
            });
        }

        if (pengumuman) {
            pengumuman.textContent = jumlahBaru > 0
                ? jumlahBaru + ' pesan belum dibaca.'
                : 'Semua pesan sudah dibaca.';
        }
    }

    /** Ubah tampilan satu baris menjadi sudah dibaca. */
    function tandaiVisual(baris) {
        if (!baris) { return; }
        baris.classList.remove('pesan-baris--baru');

        var status = baris.querySelector('[data-status]');
        if (status) {
            status.textContent = 'Sudah dibaca';
            status.classList.remove('status-akun--aktif');
            status.classList.add('status-akun--netral');
        }

        var tombol = baris.querySelector('[data-tandai]');
        if (tombol) { tombol.remove(); }
    }

    /** Tampilkan keadaan kosong dan pindahkan fokus ke sana. */
    function tampilkanKosong() {
        if (daftar) { daftar.hidden = true; }
        if (halaman) { halaman.hidden = true; }
        if (kosong) {
            kosong.hidden = false;
            kosong.setAttribute('tabindex', '-1');
            kosong.focus();
        }
    }

    // ----- Tandai satu pesan -----
    document.addEventListener('click', function (e) {
        var tombol = e.target.closest('[data-tandai]');
        if (!tombol) { return; }

        var baris = tombol.closest('[data-baris-pesan]');
        muat(tombol, true);

        kirim('PATCH', tombol.getAttribute('data-url')).then(function (h) {
            if (!h.ok) {
                muat(tombol, false);
                toast(h.body.message || 'Gagal menandai pesan. Coba lagi.');
                return;
            }

            var jumlahBaru = typeof h.body.jumlahBaru === 'number' ? h.body.jumlahBaru : 0;
            tandaiVisual(baris);
            perbaruiJumlah(jumlahBaru, h.body.jumlahNotif);

            if (jumlahBaru <= 0 && tombolSemua) {
                tombolSemua.remove();
                tombolSemua = null;
            }

            toast(h.body.pesan || 'Pesan ditandai sudah dibaca.');

            if (!baris) { return; }

            // Di filter "semua", baris tetap tampil sebagai riwayat.
            if (filter !== 'belum') {
                baris.setAttribute('tabindex', '-1');
                baris.focus();
                return;
            }

            // Di filter "belum dibaca", baris tidak lagi memenuhi filter: keluarkan.
            var berikut = baris.nextElementSibling || baris.previousElementSibling;
            baris.classList.add('pesan-baris--keluar');

            window.setTimeout(function () {
                baris.remove();

                var masihAda = daftar && daftar.querySelector('[data-baris-pesan]');
                if (!masihAda) {
                    if (jumlahBaru > 0) {
                        // Sisa pesan belum dibaca ada di halaman berikutnya.
                        window.location.reload();
                        return;
                    }
                    tampilkanKosong();
                } else if (berikut) {
                    berikut.setAttribute('tabindex', '-1');
                    berikut.focus();
                }
            }, kurangiGerak ? 0 : 180);
        });
    });

    // ----- Tandai semua -----
    if (tombolSemua) {
        tombolSemua.addEventListener('click', function () {
            muat(tombolSemua, true);

            kirim('POST', tombolSemua.getAttribute('data-url')).then(function (h) {
                if (!h.ok) {
                    muat(tombolSemua, false);
                    toast(h.body.message || 'Gagal menandai pesan. Coba lagi.');
                    return;
                }

                var jumlahBaru = typeof h.body.jumlahBaru === 'number' ? h.body.jumlahBaru : 0;
                document.querySelectorAll('[data-baris-pesan]').forEach(tandaiVisual);
                perbaruiJumlah(jumlahBaru, h.body.jumlahNotif);

                if (tombolSemua) {
                    tombolSemua.remove();
                    tombolSemua = null;
                }

                if (filter === 'belum') {
                    if (jumlahBaru > 0) {
                        // Pesan baru masuk saat proses berjalan; muat ulang agar daftar benar.
                        window.location.reload();
                        return;
                    }
                    tampilkanKosong();
                } else {
                    var pertama = document.querySelector('[data-baris-pesan]');
                    if (pertama) {
                        pertama.setAttribute('tabindex', '-1');
                        pertama.focus();
                    }
                }

                toast(h.body.pesan || 'Semua pesan ditandai sudah dibaca.');
            });
        });
    }
})();
