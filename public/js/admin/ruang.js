/* =====================================================================
   ruang.js - halaman Kelola Ruang (admin).
   Bergantung pada master-data.js (window.SIPKOM.master).
   Admin mengatur nama, pengawas, foto, jenis pekerjaan, deskripsi, dan
   kuota bawaan. Status buka/tutup tetap di Operasional Ruang.
   Urutan daftar mengikuti nama ruang, jadi server membalas seluruh daftar.
   ===================================================================== */
(function () {
    'use strict';

    // ===== BAGIAN: Elemen dan pemeriksaan awal =====
    var M = window.SIPKOM && window.SIPKOM.master;
    var dialog = document.querySelector('[data-dialog="ruang"]');
    var daftar = document.querySelector('[data-daftar="ruang"]');
    var tombolTambah = document.querySelector('[data-tambah]');
    if (!M || !dialog || !daftar || !tombolTambah) { return; }

    var form = dialog.querySelector('[data-form]');
    var inNama = form.querySelector('[name="nama_ruang"]');
    var pilihUtama = form.querySelector('[name="pengawas_id"]');
    var pilihKedua = form.querySelector('[name="pengawas_kedua_id"]');
    var inPekerjaan = form.querySelector('[name="jenis_pekerjaan"]');
    var inDeskripsi = form.querySelector('[name="deskripsi"]');
    var inKuota = form.querySelector('[name="kuota"]');
    var inFoto = form.querySelector('[name="foto"]');
    var pratinjauFoto = form.querySelector('[data-foto-preview]');
    var kosongFoto = form.querySelector('[data-foto-kosong]');
    var subjudul = dialog.querySelector('[data-subjudul]');
    var tombolSimpan = form.querySelector('[data-simpan]');
    var ringkasDibuka = document.querySelector('[data-ringkas="dibuka"]');
    var urlDasar = daftar.dataset.url;       // mis. /admin/ruang
    var barisDiubah = null;                  // null = mode tambah
    var urlPratinjau = null;                 // object URL berkas yang sedang dipilih

    M.pasangDialog(dialog);

    // ===== BAGIAN: Pencarian (nama ruang dan nama kedua pengawas) =====
    var terapkan = M.pasangPencarian({
        input: document.querySelector('[data-cari-input]'),
        daftar: daftar,
        ringkas: document.querySelector('[data-ringkas="total"]'),
        kosongCari: document.querySelector('[data-kosong-cari]')
    });

    // ===== BAGIAN: Ganti seluruh isi daftar =====
    // Ganti semua baris dengan HTML dari server, sorot baris ber-id idSorot, hitung ulang nomor
    function gantiDaftar(html, idSorot) {
        daftar.querySelectorAll('[data-baris]').forEach(function (b) { b.remove(); });
        var t = document.createElement('template');
        t.innerHTML = html;
        daftar.querySelector('[data-kosong-awal]').before(t.content);
        if (idSorot) {
            var baris = daftar.querySelector('[data-baris][data-id="' + idSorot + '"]');
            if (baris) { baris.classList.add('baris--baru'); }
        }
        terapkan();
    }

    // Terapkan balasan sukses: daftar, angka "Sedang Dibuka", dan toast
    function terapkanBalasan(body) {
        gantiDaftar(body.daftar, body.id);
        if (ringkasDibuka) { ringkasDibuka.textContent = body.dibuka; }
        M.toast(body.pesan);
    }

    // ===== BAGIAN: Pratinjau foto =====
    function tampilFoto(url) {
        if (url) {
            pratinjauFoto.src = url;
            pratinjauFoto.hidden = false;
            kosongFoto.hidden = true;
        } else {
            pratinjauFoto.removeAttribute('src');
            pratinjauFoto.hidden = true;
            kosongFoto.hidden = false;
        }
    }

    function lepasPratinjau() {
        if (urlPratinjau) {
            URL.revokeObjectURL(urlPratinjau);
            urlPratinjau = null;
        }
    }

    // ===== BAGIAN: Buka dialog =====
    // Mode tambah (baris null) atau ubah (baris terpilih)
    function bukaForm(baris) {
        barisDiubah = baris;
        dialog.querySelector('[data-judul]').textContent = baris ? 'Ubah Ruang' : 'Tambah Ruang';
        subjudul.textContent = baris
            ? 'Perubahan tersimpan dan tercatat di log aktivitas.'
            : 'Ruang baru berstatus Tutup sampai pengawas membukanya.';

        inNama.value = baris ? baris.dataset.nama : '';
        pilihUtama.value = baris ? baris.dataset.pengawasId : '';
        pilihKedua.value = baris ? baris.dataset.pengawasKeduaId : '';
        inDeskripsi.value = baris ? baris.dataset.deskripsi : '';
        inKuota.value = baris ? baris.dataset.kuota : '';

        var tag = [];
        try { tag = JSON.parse((baris && baris.dataset.pekerjaan) || '[]') || []; } catch (err) { tag = []; }
        inPekerjaan.value = tag.join(', ');

        lepasPratinjau();
        inFoto.value = '';
        tampilFoto(baris ? baris.dataset.foto : '');

        M.bukaDialog(dialog);
        inNama.focus();
    }

    tombolTambah.addEventListener('click', function () { bukaForm(null); });

    inFoto.addEventListener('change', function () {
        lepasPratinjau();
        if (inFoto.files && inFoto.files[0]) {
            urlPratinjau = URL.createObjectURL(inFoto.files[0]);
            tampilFoto(urlPratinjau);
        } else {
            tampilFoto(barisDiubah ? barisDiubah.dataset.foto : '');
        }
    });

    dialog.addEventListener('close', lepasPratinjau);

    // ===== BAGIAN: Simpan (tambah atau ubah) =====
    form.addEventListener('submit', function (e) {
        e.preventDefault();
        var nama = inNama.value.trim();

        // Cek cepat di browser; aturan sebenarnya di server
        M.bersihkanGalat(form);
        var galat = {};
        if (!nama) { galat.nama_ruang = ['Nama ruang wajib diisi.']; }
        if (!pilihUtama.value) { galat.pengawas_id = ['Pengawas utama wajib dipilih.']; }
        if (pilihKedua.value && pilihKedua.value === pilihUtama.value) {
            galat.pengawas_kedua_id = ['Pengawas kedua harus orang yang berbeda dari pengawas utama.'];
        }
        if (inKuota.value && (Number(inKuota.value) < 1 || Number(inKuota.value) > 10000)) {
            galat.kuota = ['Kuota harus antara 1 dan 10000.'];
        }
        if (Object.keys(galat).length) { M.tampilkanGalat(form, galat); return; }

        var ubah = barisDiubah !== null;
        var data = new FormData(form);

        // Tag dikirim sebagai larik, bukan satu teks berkoma
        var tag = inPekerjaan.value.split(',').map(function (s) { return s.trim(); }).filter(Boolean);
        data.delete('jenis_pekerjaan');
        if (tag.length === 0) {
            data.append('jenis_pekerjaan', '');
        } else {
            tag.forEach(function (t, i) { data.append('jenis_pekerjaan[' + i + ']', t); });
        }

        // master-data.js mengubah multipart PUT menjadi POST + _method=PUT
        M.ajukan({
            form: form,
            tombol: tombolSimpan,
            method: ubah ? 'PUT' : 'POST',
            url: ubah ? urlDasar + '/' + barisDiubah.dataset.id : urlDasar,
            data: data
        }).then(function (body) {
            if (!body) { return; }              // gagal: galat sudah tampil di form
            M.tutupDialog(dialog);
            terapkanBalasan(body);
        });
    });

    // ===== BAGIAN: Aksi pada baris =====
    M.delegasi(daftar, {
        ubah: function (tombol, baris) { bukaForm(baris); },

        // Nonaktifkan (dengan konfirmasi) atau aktifkan kembali (langsung)
        toggle: function (tombol, baris) {
            var aktif = baris.dataset.aktif === '1';

            // Kirim PATCH lalu ganti daftar dengan hasil server
            function kirimToggle() {
                tombol.disabled = true;
                M.kirim('PATCH', urlDasar + '/' + baris.dataset.id + '/toggle').then(function (hasil) {
                    tombol.disabled = false;
                    if (hasil.ok) { terapkanBalasan(hasil.body); } else { M.toast(M.pesanDari(hasil)); }
                });
            }

            if (!aktif) { kirimToggle(); return; }

            M.konfirmasi({
                judul: 'Nonaktifkan ruang?',
                pesan: '"' + baris.dataset.nama + '" tidak bisa dipilih mahasiswa lagi. Riwayat pengajuan dan realisasi tetap tersimpan.',
                teksOk: 'Nonaktifkan',
                bahaya: true
            }).then(function (setuju) { if (setuju) { kirimToggle(); } });
        }
    });
})();
