/* =====================================================================
   pengawas.js - area pengawas (Sprint 3)
   Isi: popup ubah isi ruang, buka/tutup ruang dengan konfirmasi.
   Memakai window.SIPKOM.master bila tersedia (master-data.js tidak dimuat
   di halaman pengawas, jadi helper kecil ditulis di sini).
   ===================================================================== */

(function () {
    'use strict';

    var halaman = document.querySelector('.pengawas');
    if (!halaman) { return; }

    var csrf = (document.querySelector('meta[name="csrf-token"]') || {}).content || '';

    /** Toast lewat app.js. */
    function toast(pesan) {
        if (window.SIPKOM && window.SIPKOM.toast) { window.SIPKOM.toast(pesan, 3500); }
    }

    /** Popup konfirmasi sederhana (tanpa library admin). Hasil: Promise<boolean>. */
    var nomorKonfirmasi = 0;

    function konfirmasi({ judul, pesan, teksOk, bahaya }) {
        var id = 'konf-' + (++nomorKonfirmasi);
        var ikon = bahaya
            ? '<path d="M12 3 2.5 20h19L12 3Z"/><path d="M12 9v4M12 17h.01"/>'
            : '<circle cx="12" cy="12" r="9"/><path d="M12 11v5M12 8h.01"/>';

        var d = document.createElement('dialog');
        d.className = 'modal modal--konfirmasi';
        d.setAttribute('aria-labelledby', id + '-judul');
        d.setAttribute('aria-describedby', id + '-pesan');
        d.innerHTML =
            '<div class="konf">' +
            '<div class="konf__ikon ' + (bahaya ? 'konf__ikon--bahaya' : 'konf__ikon--info') + '">' +
            '<svg viewBox="0 0 24 24" aria-hidden="true">' + ikon + '</svg>' +
            '</div>' +
            '<h2 id="' + id + '-judul"></h2><p id="' + id + '-pesan"></p>' +
            '<div class="konf__aksi">' +
            '<button type="button" class="btn btn--garis" data-batal>Batal</button>' +
            '<button type="button" class="btn ' + (bahaya ? 'btn--bahaya' : 'btn--solid') + '" data-ok></button>' +
            '</div></div>';
        document.body.appendChild(d);

        d.querySelector('h2').textContent = judul || 'Yakin?';
        d.querySelector('p').textContent = pesan || '';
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

            // Aksi berbahaya fokus ke Batal agar tidak tertekan tanpa sengaja.
            d.querySelector(bahaya ? '[data-batal]' : '[data-ok]').focus();
        });
    }

    // ===== BAGIAN: Popup ubah isi ruang =====
    var dialog = document.querySelector('[data-dialog-lokasi]');
    var form = dialog ? dialog.querySelector('[data-form-lokasi]') : null;
    var urlUbah = '';

    /** Kosongkan galat per kolom dan galat umum. */
    function bersihGalat() {
        form.querySelectorAll('[data-galat]').forEach(function (s) { s.textContent = ''; });
        form.querySelectorAll('.field--galat').forEach(function (f) { f.classList.remove('field--galat'); });
        var umum = form.querySelector('[data-galat-umum]');
        if (umum) { umum.textContent = ''; umum.hidden = true; }
    }

    /** Tampilkan galat 422 per kolom. Kunci bersarang (jenis_pekerjaan.0) dipetakan ke kolom induknya. */
    function tampilGalat(errors) {
        var sisa = [];
        Object.keys(errors || {}).forEach(function (k) {
            var kolom = k.split('.')[0];
            var span = form.querySelector('[data-galat="' + kolom + '"]');
            if (span) {
                if (!span.textContent) { span.textContent = errors[k][0]; }
                var field = span.closest('.field');
                if (field) { field.classList.add('field--galat'); }
            } else {
                sisa.push(errors[k][0]);
            }
        });
        var umum = form.querySelector('[data-galat-umum]');
        if (umum && sisa.length) { umum.textContent = sisa.join(' '); umum.hidden = false; }
    }

    /** Buka popup ubah dengan data ruang yang dipilih. */
    function bukaUbah(tombol) {
        bersihGalat();
        form.reset();

        // Tag disimpan sebagai JSON di data-pekerjaan agar tag yang memuat koma tidak terpecah
        var tag = [];
        try { tag = JSON.parse(tombol.dataset.pekerjaan || '[]') || []; } catch (err) { tag = []; }

        form.querySelector('[name="jenis_pekerjaan"]').value = tag.join(', ');
        form.querySelector('[name="deskripsi"]').value = tombol.dataset.deskripsi || '';
        form.querySelector('[name="kuota"]').value = tombol.dataset.kuota || '';
        urlUbah = tombol.dataset.url;

        if (!dialog.open) { dialog.showModal(); }
        form.querySelector('[name="kuota"]').focus();
    }

    // Satu pendengar klik di halaman: tombol ubah dan status muncul dari kartu mana pun
    halaman.addEventListener('click', function (e) {
        var ubah = e.target.closest('[data-ubah]');
        if (ubah) { bukaUbah(ubah); return; }

        var status = e.target.closest('[data-status]');
        if (status) { ubahStatus(status); }
    });

    // Tutup popup lewat tombol Batal atau klik latar
    if (dialog) {
        dialog.addEventListener('click', function (e) {
            if (e.target.closest('[data-tutup]') || e.target === dialog) { dialog.close(); }
        });
    }

    /** Kirim ubah isi ruang (multipart karena bisa berisi foto). */
    if (form) {
        form.addEventListener('submit', async function (e) {
            e.preventDefault();
            bersihGalat();

            var data = new FormData(form);

            // PHP tidak mem-parse body multipart pada PUT, jadi form ini dikirim sebagai POST
            // dengan _method=PUT. Tanpa ini _token dan kolom lain tidak terbaca (419/422).
            data.append('_method', 'PUT');

            // Tag dipisah koma di antarmuka, dikirim sebagai larik. Larik kosong tetap dikirim
            // agar server tahu tag memang dihapus semua.
            var mentah = (form.querySelector('[name="jenis_pekerjaan"]').value || '');
            var tag = mentah.split(',').map(function (s) { return s.trim(); }).filter(Boolean);
            data.delete('jenis_pekerjaan');
            if (tag.length === 0) {
                data.append('jenis_pekerjaan', '');
            } else {
                tag.forEach(function (t, i) { data.append('jenis_pekerjaan[' + i + ']', t); });
            }

            var tombol = form.querySelector('[data-simpan]');
            tombol.disabled = true;
            tombol.textContent = 'Menyimpan...';

            try {
                var res = await fetch(urlUbah, {
                    method: 'POST',
                    body: data,
                    headers: {
                        'Accept': 'application/json',
                        'X-CSRF-TOKEN': csrf,
                        'X-Requested-With': 'XMLHttpRequest'
                    }
                });
                var json = await res.json().catch(function () { return {}; });

                if (res.status === 422) { tampilGalat(json.errors); return; }
                if (res.status === 409 || res.status === 403) {
                    var umum = form.querySelector('[data-galat-umum]');
                    umum.textContent = json.message || 'Aksi ditolak.';
                    umum.hidden = false;
                    return;
                }
                if (!res.ok) {
                    var kotak = form.querySelector('[data-galat-umum]');
                    kotak.textContent = json.message || 'Terjadi kesalahan. Coba lagi.';
                    kotak.hidden = false;
                    return;
                }

                sessionStorage.setItem('sipkom.toast', json.pesan || 'Ruang diperbarui.');
                window.location.reload();
            } catch (err) {
                var gagal = form.querySelector('[data-galat-umum]');
                gagal.textContent = 'Tidak dapat terhubung ke server.';
                gagal.hidden = false;
            } finally {
                tombol.disabled = false;
                tombol.textContent = 'Simpan';
            }
        });
    }

    // ===== Popup buka sesi: isi kuota sesi =====
    var dialogBuka = document.querySelector('[data-dialog-buka]');
    var formBuka = dialogBuka ? dialogBuka.querySelector('[data-form-buka]') : null;
    var urlBuka = '';

    if (dialogBuka && formBuka) {
        document.querySelectorAll('[data-buka]').forEach(function (tombol) {
            tombol.addEventListener('click', function () {
                bersihForm(formBuka);
                urlBuka = tombol.dataset.url;
                dialogBuka.querySelector('[data-buka-sub]').textContent = tombol.dataset.nama || '';
                formBuka.querySelector('[name="kuota"]').value = tombol.dataset.kuota || '';
                dialogBuka.showModal();
                formBuka.querySelector('[name="kuota"]').focus();
            });
        });

        dialogBuka.querySelectorAll('[data-tutup]').forEach(function (b) {
            b.addEventListener('click', function () { dialogBuka.close(); });
        });
        dialogBuka.addEventListener('click', function (e) {
            if (e.target === dialogBuka) { dialogBuka.close(); }
        });

        formBuka.addEventListener('submit', async function (e) {
            e.preventDefault();
            bersihForm(formBuka);

            var kuota = parseInt(formBuka.querySelector('[name="kuota"]').value || '0', 10);
            if (!kuota || kuota < 1) {
                tampilGalatForm(formBuka, { kuota: ['Kuota minimal 1.'] });
                return;
            }

            var tombol = formBuka.querySelector('[data-buka-simpan]');
            tombol.disabled = true;
            tombol.textContent = 'Membuka...';

            try {
                var res = await fetch(urlBuka, {
                    method: 'PATCH',
                    headers: {
                        'Accept': 'application/json',
                        'X-CSRF-TOKEN': csrf,
                        'Content-Type': 'application/json',
                        'X-Requested-With': 'XMLHttpRequest'
                    },
                    body: JSON.stringify({ tersedia: true, kuota: kuota })
                });
                var json = await res.json().catch(function () { return {}; });

                if (res.status === 422) { tampilGalatForm(formBuka, json.errors); return; }
                if (!res.ok) {
                    var umum = formBuka.querySelector('[data-galat-umum]');
                    umum.textContent = json.message || 'Gagal membuka sesi.';
                    umum.hidden = false;
                    return;
                }

                sessionStorage.setItem('sipkom.toast', json.pesan || 'Sesi dibuka.');
                window.location.reload();
            } catch (err) {
                var gagal = formBuka.querySelector('[data-galat-umum]');
                gagal.textContent = 'Tidak dapat terhubung ke server.';
                gagal.hidden = false;
            } finally {
                tombol.disabled = false;
                tombol.textContent = 'Buka Sesi';
            }
        });
    }

    /** Buka atau tutup ruang dengan konfirmasi. */
    async function ubahStatus(tombol) {
        var buka = tombol.dataset.tersedia === '1';

        var lanjut = await konfirmasi({
            judul: buka ? 'Buka ruang ini?' : 'Tutup ruang ini?',
            pesan: buka
                ? 'Mahasiswa bisa mengajukan kompensasi ke ruang ini setelah dibuka.'
                : 'Pengajuan yang masih menunggu akan ditolak otomatis (Sprint 4).',
            teksOk: buka ? 'Ya, buka' : 'Ya, tutup',
            bahaya: !buka,
        });
        if (!lanjut) { return; }

        tombol.disabled = true;
        try {
            var res = await fetch(tombol.dataset.url, {
                method: 'PATCH',
                headers: {
                    'Accept': 'application/json',
                    'X-CSRF-TOKEN': csrf,
                    'Content-Type': 'application/json',
                    'X-Requested-With': 'XMLHttpRequest'
                },
                body: JSON.stringify({ tersedia: buka })
            });
            var json = await res.json().catch(function () { return {}; });

            if (!res.ok) {
                toast(json.message || 'Gagal mengubah status ruang.');
                return;
            }

            sessionStorage.setItem('sipkom.toast', json.pesan || 'Status ruang diperbarui.');
            window.location.reload();
        } catch (err) {
            toast('Tidak dapat terhubung ke server.');
        } finally {
            tombol.disabled = false;
        }
    }

    // =====================================================================
    // BAGIAN: Data diawasi (catat, ubah, hapus realisasi)
    // =====================================================================

    /** Kosongkan semua galat pada satu form. */
    function bersihForm(form) {
        form.querySelectorAll('[data-galat]').forEach(function (s) { s.textContent = ''; });
        form.querySelectorAll('.field--galat').forEach(function (f) { f.classList.remove('field--galat'); });
        var umum = form.querySelector('[data-galat-umum]');
        if (umum) { umum.textContent = ''; umum.hidden = true; }
    }

    /** Tampilkan galat 422 per kolom ke form mana pun. */
    function tampilGalatForm(form, errors) {
        var sisa = [];
        Object.keys(errors || {}).forEach(function (k) {
            var kolom = k.split('.')[0];
            var span = form.querySelector('[data-galat="' + kolom + '"]');
            if (span) {
                if (!span.textContent) { span.textContent = errors[k][0]; }
                var field = span.closest('.field');
                if (field) { field.classList.add('field--galat'); }
            } else {
                sisa.push(errors[k][0]);
            }
        });
        var umum = form.querySelector('[data-galat-umum]');
        if (umum && sisa.length) { umum.textContent = sisa.join(' '); umum.hidden = false; }
    }

    /** Kirim form multipart dan tangani balasan JSON standar. */
    async function kirimForm(form, method, url) {
        bersihForm(form);
        var data = new FormData(form);
        if (method !== 'POST') { data.append('_method', method); }

        var tombol = form.querySelector('[data-simpan]');
        var teks = tombol ? tombol.textContent : '';
        form.setAttribute('aria-busy', 'true');
        if (tombol) { tombol.disabled = true; tombol.textContent = 'Menyimpan...'; }

        try {
            var res = await fetch(url, {
                method: 'POST',
                body: data,
                headers: {
                    'Accept': 'application/json',
                    'X-CSRF-TOKEN': csrf,
                    'X-Requested-With': 'XMLHttpRequest'
                }
            });
            var json = await res.json().catch(function () { return {}; });

            if (res.status === 422) { tampilGalatForm(form, json.errors); return false; }
            if (!res.ok) {
                var umum = form.querySelector('[data-galat-umum]');
                if (umum) { umum.textContent = json.message || 'Terjadi kesalahan. Coba lagi.'; umum.hidden = false; }
                return false;
            }

            sessionStorage.setItem('sipkom.toast', json.pesan || 'Tersimpan.');
            window.location.reload();
            return true;
        } catch (err) {
            var gagal = form.querySelector('[data-galat-umum]');
            if (gagal) { gagal.textContent = 'Tidak dapat terhubung ke server.'; gagal.hidden = false; }
            return false;
        } finally {
            form.removeAttribute('aria-busy');
            if (tombol) { tombol.disabled = false; tombol.textContent = teks; }
        }
    }

    // ===== Popup Catat Jam / Selesaikan =====
    var dialogCatat = document.querySelector('[data-dialog-catat]');

    if (dialogCatat) {
        var formCatat = dialogCatat.querySelector('[data-form-catat]');
        var urlCatat = formCatat.getAttribute('action');
        var inputCari = formCatat.querySelector('[data-cari-mahasiswa]');
        var hasilCari = formCatat.querySelector('[data-cari-hasil]');
        var inputId = formCatat.querySelector('[data-mahasiswa-id]');
        var inputPengajuan = formCatat.querySelector('[data-pengajuan-id]');
        var pilihRuang = formCatat.querySelector('[name="ruang_id"]');
        var terpilih = formCatat.querySelector('[data-terpilih]');
        var sisaTeks = formCatat.querySelector('[data-sisa]');
        var jam = formCatat.querySelector('[name="jam_kredit"]');
        var flagCatat = formCatat.querySelector('[data-catat-flag]');
        var bagianCari = formCatat.querySelector('[data-bagian-cari]');
        var bagianRealisasi = formCatat.querySelector('[data-bagian-realisasi]');
        var bagianTanpa = formCatat.querySelector('[data-bagian-tanpa-catat]');
        var cekTanpa = formCatat.querySelector('[data-tanpa-catat]');
        var judulCatat = dialogCatat.querySelector('#judul-catat');
        var subCatat = formCatat.querySelector('[data-catat-sub]');
        var tombolSimpan = formCatat.querySelector('[data-simpan]');
        var timerCari = null;
        var cariController = null;
        var indeksAktif = -1;

        /** Buka/tutup daftar hasil pencarian beserta status ARIA-nya. */
        function aturHasil(terbuka) {
            hasilCari.hidden = !terbuka;
            inputCari.setAttribute('aria-expanded', terbuka ? 'true' : 'false');
            if (!terbuka) {
                inputCari.removeAttribute('aria-activedescendant');
                indeksAktif = -1;
            }
        }

        /** Mode tutup tanpa realisasi: sembunyikan dan nonaktifkan isian jam. */
        function aturTanpaCatat(tanpa) {
            if (flagCatat) { flagCatat.value = tanpa ? '0' : '1'; }
            if (bagianRealisasi) {
                bagianRealisasi.hidden = tanpa;
                bagianRealisasi.querySelectorAll('input, select, textarea').forEach(function (el) {
                    if (el === pilihRuang) { return; }
                    el.disabled = tanpa;
                });
            }
        }

        function resetCatat() {
            bersihForm(formCatat);
            formCatat.reset();
            formCatat.setAttribute('action', urlCatat);
            clearTimeout(timerCari);
            if (cariController) { cariController.abort(); cariController = null; }
            inputId.value = '';
            if (inputPengajuan) { inputPengajuan.value = ''; }
            if (pilihRuang) { pilihRuang.disabled = false; }
            if (bagianCari) { bagianCari.hidden = false; }
            if (bagianTanpa) { bagianTanpa.hidden = true; }
            if (cekTanpa) { cekTanpa.checked = false; cekTanpa.disabled = false; }
            terpilih.hidden = true;
            aturHasil(false);
            hasilCari.innerHTML = '';
            inputCari.value = '';
            if (sisaTeks) { sisaTeks.textContent = '-'; }
            if (jam) { jam.removeAttribute('max'); }
            aturTanpaCatat(false);
            judulCatat.textContent = 'Catat Jam Kompensasi';
            subCatat.textContent = 'Cari mahasiswa, isi jam, lalu unggah 1 sampai 4 foto bukti.';
            tombolSimpan.textContent = 'Simpan';
        }

        document.querySelectorAll('[data-catat-buka]').forEach(function (tombol) {
            tombol.addEventListener('click', function () {
                resetCatat();
                dialogCatat.showModal();
                inputCari.focus();
            });
        });

        document.querySelectorAll('[data-selesaikan]').forEach(function (tombol) {
            tombol.addEventListener('click', function () {
                resetCatat();
                formCatat.setAttribute('action', tombol.dataset.url);
                if (bagianCari) { bagianCari.hidden = true; }
                if (bagianTanpa) { bagianTanpa.hidden = false; }

                inputId.value = tombol.dataset.mahasiswa || '';
                if (inputPengajuan) { inputPengajuan.value = tombol.dataset.pengajuan || ''; }
                if (pilihRuang) { pilihRuang.value = tombol.dataset.ruang || ''; }
                terpilih.hidden = false;
                terpilih.querySelector('[data-terpilih-nama]').textContent = tombol.dataset.nama || '';
                terpilih.querySelector('[data-terpilih-info]').textContent = tombol.dataset.info || '';
                if (sisaTeks) { sisaTeks.textContent = tombol.dataset.sisa || '0'; }
                if (jam) { jam.max = tombol.dataset.sisa || '0'; }

                judulCatat.textContent = 'Selesaikan Kompensasi di Ruang Ini';
                subCatat.textContent = 'Catat jam terakhir bila ada, lalu pengajuan ditutup dan kuota dilepas.';
                tombolSimpan.textContent = 'Simpan & Selesaikan';

                var sisa = parseInt(tombol.dataset.sisa || '0', 10) || 0;
                if (sisa <= 0) {
                    cekTanpa.checked = true;
                    cekTanpa.disabled = true;
                    aturTanpaCatat(true);
                } else {
                    cekTanpa.checked = false;
                    cekTanpa.disabled = false;
                    aturTanpaCatat(false);
                }
                if (pilihRuang) { pilihRuang.disabled = true; }

                dialogCatat.showModal();
                if (sisa > 0) { jam.focus(); }
            });
        });

        if (cekTanpa) {
            cekTanpa.addEventListener('change', function () {
                aturTanpaCatat(cekTanpa.checked);
            });
        }

        if (dialogCatat.querySelector('[data-tutup]')) {
            dialogCatat.querySelectorAll('[data-tutup]').forEach(function (b) {
                b.addEventListener('click', function () { dialogCatat.close(); });
            });
            dialogCatat.addEventListener('click', function (e) {
                if (e.target === dialogCatat) { dialogCatat.close(); }
            });
        }

        /** Pilih satu hasil pencarian. */
        function pilihHasil(li) {
            inputId.value = li.dataset.id;
            if (inputPengajuan) { inputPengajuan.value = li.dataset.pengajuan || ''; }
            if (pilihRuang && li.dataset.ruang) { pilihRuang.value = li.dataset.ruang; }
            terpilih.hidden = false;
            terpilih.querySelector('[data-terpilih-nama]').textContent = li.querySelector('strong').textContent;
            terpilih.querySelector('[data-terpilih-info]').textContent = li.querySelector('span').textContent;
            if (sisaTeks) { sisaTeks.textContent = li.dataset.sisa; }
            if (jam) { jam.max = li.dataset.sisa; }

            aturHasil(false);
            hasilCari.innerHTML = '';
            inputCari.value = '';
            jam.focus();
        }

        /** Tampilkan status singkat di dalam daftar hasil. */
        function tampilStatusHasil(pesan) {
            var li = document.createElement('li');
            li.className = 'cari-hasil__info';
            li.setAttribute('role', 'status');
            li.textContent = pesan;
            hasilCari.appendChild(li);
            aturHasil(true);
        }

        /** Cari mahasiswa setelah berhenti mengetik 300 ms. */
        inputCari.addEventListener('input', function () {
            clearTimeout(timerCari);
            if (cariController) { cariController.abort(); cariController = null; }
            indeksAktif = -1;
            inputCari.removeAttribute('aria-activedescendant');

            // Mengetik lagi berarti memilih ulang; jangan tinggalkan pilihan lama.
            // Backspace pada kolom kosong tidak dianggap memilih ulang.
            if (inputId.value && inputCari.value.trim() !== '') {
                inputId.value = '';
                if (inputPengajuan) { inputPengajuan.value = ''; }
                terpilih.hidden = true;
                if (sisaTeks) { sisaTeks.textContent = '-'; }
                if (jam) { jam.removeAttribute('max'); }
            }

            var q = inputCari.value.trim();
            if (q.length < 3) {
                hasilCari.innerHTML = '';
                aturHasil(false);
                return;
            }

            hasilCari.innerHTML = '';
            tampilStatusHasil('Mencari…');

            timerCari = setTimeout(async function () {
                var controller = new AbortController();
                cariController = controller;

                try {
                    var res = await fetch(inputCari.dataset.url + '?q=' + encodeURIComponent(q), {
                        headers: { 'Accept': 'application/json' },
                        signal: controller.signal
                    });
                    if (!res.ok) { throw new Error('HTTP ' + res.status); }

                    var json = await res.json();
                    if (controller.signal.aborted) { return; }

                    hasilCari.innerHTML = '';

                    if (!json.hasil || json.hasil.length === 0) {
                        tampilStatusHasil(json.pesan || 'Tidak ada mahasiswa dengan sisa jam.');
                        return;
                    }

                    json.hasil.forEach(function (m, i) {
                        var li = document.createElement('li');
                        li.id = 'catat-opsi-' + i;
                        li.setAttribute('role', 'option');
                        li.setAttribute('aria-selected', 'false');
                        li.dataset.id = m.mahasiswa_id;
                        li.dataset.pengajuan = m.pengajuan_id;
                        li.dataset.ruang = m.ruang_id;
                        li.dataset.sisa = m.sisa;

                        var nama = document.createElement('strong');
                        nama.textContent = m.nama;
                        var info = document.createElement('span');
                        info.textContent = m.nim + ' | ' + m.kelas + ' | ' + m.ruang + ' | sisa ' + m.sisa + ' jam';

                        li.appendChild(nama);
                        li.appendChild(info);
                        hasilCari.appendChild(li);
                    });

                    aturHasil(true);
                } catch (err) {
                    if (err.name === 'AbortError') { return; }
                    hasilCari.innerHTML = '';
                    tampilStatusHasil('Tidak dapat mencari. Coba lagi.');
                } finally {
                    if (cariController === controller) { cariController = null; }
                }
            }, 300);
        });

        // Panah atas/bawah memilih hasil, Enter membuka, Escape menutup.
        inputCari.addEventListener('keydown', function (e) {
            var opsi = Array.prototype.slice.call(hasilCari.querySelectorAll('li[data-id]'));
            if (hasilCari.hidden || opsi.length === 0) {
                if (e.key === 'Escape') { aturHasil(false); }
                return;
            }

            if (e.key === 'ArrowDown' || e.key === 'ArrowUp') {
                e.preventDefault();
                indeksAktif = e.key === 'ArrowDown'
                    ? (indeksAktif + 1) % opsi.length
                    : (indeksAktif <= 0 ? opsi.length - 1 : indeksAktif - 1);

                opsi.forEach(function (li, i) {
                    li.setAttribute('aria-selected', i === indeksAktif ? 'true' : 'false');
                });

                var aktif = opsi[indeksAktif];
                inputCari.setAttribute('aria-activedescendant', aktif.id);
                aktif.scrollIntoView({ block: 'nearest' });
            } else if (e.key === 'Enter') {
                // Enter tanpa panah memilih hasil teratas, bukan mengirim form kosong.
                e.preventDefault();
                pilihHasil(opsi[indeksAktif >= 0 ? indeksAktif : 0]);
            } else if (e.key === 'Escape') {
                e.preventDefault();
                aturHasil(false);
            }
        });

        // Klik satu hasil
        hasilCari.addEventListener('click', function (e) {
            var li = e.target.closest('li[data-id]');
            if (li) { pilihHasil(li); }
        });

        formCatat.addEventListener('submit', function (e) {
            e.preventDefault();

            // Form Catat Jam tidak punya kolom mahasiswa yang terlihat;
            // pilihan dari daftar pencarian wajib ada sebelum dikirim.
            if (!inputId.value) {
                bersihForm(formCatat);
                var umum = formCatat.querySelector('[data-galat-umum]');
                if (umum) {
                    umum.textContent = 'Pilih mahasiswa dari hasil pencarian dulu.';
                    umum.hidden = false;
                }
                inputCari.focus();
                return;
            }

            kirimForm(formCatat, 'POST', formCatat.getAttribute('action'));
        });
    }

    // ===== Popup Ubah Realisasi =====
    var dialogUbah = document.querySelector('[data-dialog-ubah]');

    if (dialogUbah) {
        var formUbah = dialogUbah.querySelector('[data-form-ubah]');

        document.querySelectorAll('[data-ubah-realisasi]').forEach(function (tombol) {
            tombol.addEventListener('click', function () {
                bersihForm(formUbah);
                formUbah.reset();
                formUbah.setAttribute('action', tombol.dataset.url);

                dialogUbah.querySelector('[data-ubah-sub]').textContent =
                    tombol.dataset.nama + ' - ' + tombol.dataset.jam + ' jam';
                formUbah.querySelector('[data-ubah-mahasiswa]').value = tombol.dataset.mahasiswa;
                formUbah.querySelector('[data-ubah-ruang]').value = tombol.dataset.ruang;
                var ubahPengajuan = formUbah.querySelector('[data-ubah-pengajuan]');
                if (ubahPengajuan) { ubahPengajuan.value = tombol.dataset.pengajuan || ''; }
                formUbah.querySelector('[name="tanggal"]').value = tombol.dataset.tanggal;
                formUbah.querySelector('[name="jam_kredit"]').value = tombol.dataset.jam;
                formUbah.querySelector('[name="jam_mulai"]').value = tombol.dataset.mulai || '';
                formUbah.querySelector('[name="jam_selesai"]').value = tombol.dataset.selesai || '';
                formUbah.querySelector('[name="kegiatan"]').value = tombol.dataset.kegiatan || '';

                // Bukti lama dengan centang hapus
                var kotak = formUbah.querySelector('[data-bukti-lama]');
                kotak.innerHTML = '';
                var daftar = [];
                try { daftar = JSON.parse(tombol.dataset.bukti || '[]') || []; } catch (err) { daftar = []; }

                daftar.forEach(function (b) {
                    var label = document.createElement('label');
                    var centang = document.createElement('input');
                    centang.type = 'checkbox';
                    centang.name = 'hapus_bukti[]';
                    centang.value = b.id;

                    var img = document.createElement('img');
                    img.src = b.url;
                    img.alt = 'Bukti';

                    var teks = document.createElement('span');
                    teks.textContent = 'Hapus';

                    label.appendChild(img);
                    label.appendChild(centang);
                    label.appendChild(teks);
                    kotak.appendChild(label);
                });

                dialogUbah.showModal();
            });
        });

        if (dialogUbah.querySelector('[data-tutup]')) {
            dialogUbah.querySelectorAll('[data-tutup]').forEach(function (b) {
                b.addEventListener('click', function () { dialogUbah.close(); });
            });
            dialogUbah.addEventListener('click', function (e) {
                if (e.target === dialogUbah) { dialogUbah.close(); }
            });
        }

        formUbah.addEventListener('submit', function (e) {
            e.preventDefault();
            kirimForm(formUbah, 'PUT', formUbah.getAttribute('action'));
        });
    }

    // ===== Hapus realisasi =====
    document.querySelectorAll('[data-hapus-realisasi]').forEach(function (tombol) {
        tombol.addEventListener('click', async function () {
            var lanjut = await konfirmasi({
                judul: 'Hapus realisasi?',
                pesan: 'Catatan ' + tombol.dataset.jam + ' jam milik ' + tombol.dataset.nama +
                       ' akan dihapus dan sisa jamnya kembali.',
                teksOk: 'Ya, hapus',
                bahaya: true,
            });
            if (!lanjut) { return; }

            tombol.disabled = true;
            try {
                var res = await fetch(tombol.dataset.url, {
                    method: 'DELETE',
                    headers: {
                        'Accept': 'application/json',
                        'X-CSRF-TOKEN': csrf,
                        'X-Requested-With': 'XMLHttpRequest'
                    }
                });
                var json = await res.json().catch(function () { return {}; });

                if (!res.ok) {
                    toast(json.message || 'Gagal menghapus realisasi.');
                    return;
                }

                sessionStorage.setItem('sipkom.toast', json.pesan || 'Realisasi dihapus.');
                window.location.reload();
            } catch (err) {
                toast('Tidak dapat terhubung ke server.');
            } finally {
                tombol.disabled = false;
            }
        });
    });

    // ===== Tab per periode (M2 mahasiswa) =====
    document.querySelectorAll('[data-tab-grup]').forEach(function (grup) {
        grup.addEventListener('click', function (e) {
            var tombol = e.target.closest('[data-tab-btn]');
            if (!tombol) { return; }

            grup.querySelectorAll('[data-tab-btn]').forEach(function (b) {
                b.classList.toggle('tab__btn--aktif', b === tombol);
            });

            document.querySelectorAll('[data-tab-panel]').forEach(function (panel) {
                panel.hidden = panel.dataset.tabPanel !== tombol.dataset.tabBtn;
            });
        });
    });

    // ===== Toast yang disimpan sebelum reload =====
    var pesan = sessionStorage.getItem('sipkom.toast');
    if (pesan) {
        sessionStorage.removeItem('sipkom.toast');
        toast(pesan);
    }
})();
