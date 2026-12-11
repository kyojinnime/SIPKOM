/* =====================================================================
   profil.js - halaman Profil Saya (simpan data, unggah dan hapus foto)
   ===================================================================== */

(function () {
    'use strict';

    var form = document.getElementById('form-profil');
    var tombolSimpan = form ? form.querySelector('[data-simpan]') : null;
    var galatUmum = form ? form.querySelector('[data-galat-umum]') : null;
    var inputFoto = document.getElementById('input-foto');
    var tombolHapusFoto = document.querySelector('[data-hapus-foto]');
    var galatFoto = document.querySelector('[data-foto-galat]');
    var csrf = document.querySelector('meta[name="csrf-token"]').getAttribute('content');
    var inputEmail = document.getElementById('email');
    var fieldSandiEmail = document.getElementById('field-sandi-email');
    var inputSandiEmail = document.getElementById('password_lama');
    var emailAwal = inputEmail ? inputEmail.value : '';

    /** Menampilkan pesan lewat toast milik app.js. */
    function toast(pesan) {
        if (window.SIPKOM && window.SIPKOM.toast) { window.SIPKOM.toast(pesan, 3500); }
    }

    /** Mengosongkan semua pesan galat. */
    function bersihGalat() {
        form.querySelectorAll('[data-galat]').forEach(function (s) { s.textContent = ''; });
        form.querySelectorAll('.field--galat').forEach(function (f) { f.classList.remove('field--galat'); });
        form.querySelectorAll('[aria-invalid]').forEach(function (i) { i.removeAttribute('aria-invalid'); });
        galatUmum.hidden = true;
        galatUmum.textContent = '';
        if (galatFoto) { galatFoto.textContent = ''; }
    }

    /** Menampilkan galat di bawah satu kolom. */
    function tampilGalat(kolom, teks) {
        var span = form.querySelector('[data-galat="' + kolom + '"]');
        if (span) {
            span.textContent = teks;
            span.closest('.field').classList.add('field--galat');
            var isian = form.querySelector('[name="' + kolom + '"]');
            if (isian) { isian.setAttribute('aria-invalid', 'true'); }
        }
    }

    /** Menampilkan galat umum (sesi habis, koneksi). */
    function galatUmumTampil(teks) {
        galatUmum.textContent = teks;
        galatUmum.hidden = false;
    }

    /** Mengunci / membuka tombol Simpan. */
    function aturSimpan(sedang) {
        tombolSimpan.disabled = sedang;
        tombolSimpan.textContent = sedang ? 'Menyimpan...' : 'Simpan Profil';
    }

    function namaTampil() {
        var el = document.querySelector('[data-profil-nama]');
        return el ? el.textContent.trim() : '';
    }

    function inisial(nama) {
        var huruf = Array.from((nama || '').trim());
        return huruf.length ? huruf[0].toUpperCase() : '';
    }

    /** Mengganti isi avatar (foto atau inisial) tanpa memuat ulang halaman. */
    function gantiAvatar(wadah, url, nama) {
        wadah.textContent = '';
        if (url) {
            var img = document.createElement('img');
            img.src = url;
            img.alt = wadah.hasAttribute('data-akun-avatar') ? '' : 'Foto profil';
            img.className = wadah.getAttribute('data-kelas-foto') || '';
            wadah.appendChild(img);
        } else {
            wadah.textContent = inisial(nama);
        }
    }

    function perbaruiNama(nama) {
        var namaProfil = document.querySelector('[data-profil-nama]');
        if (namaProfil) { namaProfil.textContent = nama; }

        var namaHeader = document.querySelector('[data-akun-nama]');
        if (namaHeader) { namaHeader.textContent = nama.trim().split(/\s+/)[0]; }

        var namaLengkap = document.querySelector('[data-akun-nama-lengkap]');
        if (namaLengkap) { namaLengkap.textContent = nama; }

        // Inisial ikut berubah, kecuali avatar sedang memakai foto.
        if (!document.querySelector('[data-profil-avatar] img')) {
            document.querySelectorAll('[data-profil-avatar], [data-akun-avatar]').forEach(function (wadah) {
                gantiAvatar(wadah, null, nama);
            });
        }
    }

    function perbaruiFoto(url) {
        document.querySelectorAll('[data-profil-avatar], [data-akun-avatar]').forEach(function (wadah) {
            gantiAvatar(wadah, url, namaTampil());
        });
        if (tombolHapusFoto) { tombolHapusFoto.hidden = !url; }
    }

    /** Menampilkan hasil tanpa reload: nama, avatar, dan tombol hapus foto ikut berubah. */
    function sukses(pesan, opsi) {
        opsi = opsi || {};
        if (opsi.nama) { perbaruiNama(opsi.nama); }
        if (Object.prototype.hasOwnProperty.call(opsi, 'url')) { perbaruiFoto(opsi.url); }
        // Email yang baru tersimpan menjadi acuan: kolom password kembali disembunyikan.
        if (inputEmail) {
            emailAwal = inputEmail.value;
            aturSandiEmail();
        }
        toast(pesan);
    }

    /** Kolom password hanya muncul bila email diubah (email = jalur reset password). */
    function aturSandiEmail() {
        if (!inputEmail || !fieldSandiEmail) { return; }
        var berubah = inputEmail.value.trim().toLowerCase() !== emailAwal.trim().toLowerCase();
        fieldSandiEmail.hidden = !berubah;
        if (!berubah && inputSandiEmail) { inputSandiEmail.value = ''; }
    }
    if (inputEmail) {
        inputEmail.addEventListener('input', aturSandiEmail);
        aturSandiEmail();
    }

    // ===== Simpan data diri =====
    if (form) form.addEventListener('submit', async function (e) {
        e.preventDefault();
        bersihGalat();

        var data = new FormData(form); // sudah berisi _token dan _method

        aturSimpan(true);
        try {
            var res = await fetch(form.getAttribute('data-url'), {
                method: 'POST',
                body: data,
                headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' }
            });
            var json = await res.json().catch(function () { return {}; });

            if (res.status === 422) {
                var errors = json.errors || {};
                Object.keys(errors).forEach(function (k) { tampilGalat(k, errors[k][0]); });
                return;
            }
            if (res.status === 401 || res.status === 419) { galatUmumTampil('Sesi habis. Muat ulang halaman lalu coba lagi.'); return; }
            if (!res.ok) { galatUmumTampil(json.message || 'Terjadi kesalahan. Coba lagi.'); return; }

            sukses(json.pesan || 'Profil diperbarui.', { nama: json.nama });
        } catch (err) {
            galatUmumTampil('Tidak dapat terhubung ke server. Periksa koneksi lalu coba lagi.');
        } finally {
            aturSimpan(false);
        }
    });

    // ===== Unggah foto saat file dipilih =====
    if (inputFoto) {
        inputFoto.addEventListener('change', async function () {
            if (!inputFoto.files.length) { return; }

            // Ambil berkas lalu kosongkan input agar berkas yang sama bisa dipilih
            // lagi ketika unggahan sebelumnya ditolak.
            var berkas = inputFoto.files[0];
            inputFoto.value = '';
            inputFoto.disabled = true;
            if (galatFoto) { galatFoto.textContent = ''; }

            var data = new FormData();
            data.append('_token', csrf);
            data.append('foto', berkas);

            try {
                var res = await fetch(inputFoto.getAttribute('data-url'), {
                    method: 'POST',
                    body: data,
                    headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' }
                });
                var json = await res.json().catch(function () { return {}; });

                if (res.status === 422) {
                    if (galatFoto && json.errors && json.errors.foto) { galatFoto.textContent = json.errors.foto[0]; }
                    return;
                }
                if (res.status === 401 || res.status === 419) { if (galatFoto) galatFoto.textContent = 'Sesi habis. Muat ulang halaman lalu coba lagi.'; return; }
                if (!res.ok) { if (galatFoto) galatFoto.textContent = json.message || 'Gagal mengunggah foto.'; return; }

                sukses(json.pesan || 'Foto diperbarui.', { url: json.url });
            } catch (err) {
                if (galatFoto) { galatFoto.textContent = 'Tidak dapat terhubung ke server.'; }
            } finally {
                inputFoto.disabled = false;
            }
        });
    }

    // ===== Hapus foto profil =====
    if (tombolHapusFoto) {
        tombolHapusFoto.addEventListener('click', async function () {
            tombolHapusFoto.disabled = true;

            var data = new FormData();
            data.append('_token', csrf);
            data.append('_method', 'DELETE');

            try {
                var res = await fetch(tombolHapusFoto.getAttribute('data-url'), {
                    method: 'POST',
                    body: data,
                    headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' }
                });
                var json = await res.json().catch(function () { return {}; });

                if (res.status === 401 || res.status === 419) {
                    if (galatFoto) { galatFoto.textContent = 'Sesi habis. Muat ulang halaman lalu coba lagi.'; }
                    return;
                }
                if (!res.ok) {
                    if (galatFoto) { galatFoto.textContent = json.message || 'Gagal menghapus foto.'; }
                    return;
                }

                sukses(json.pesan || 'Foto profil dihapus.', { url: null });
            } catch (err) {
                if (galatFoto) { galatFoto.textContent = 'Tidak dapat terhubung ke server.'; }
            } finally {
                tombolHapusFoto.disabled = false;
            }
        });
    }
})();
