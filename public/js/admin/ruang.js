/* =====================================================================
   ruang.js - halaman Kelola Ruang (admin).
   Bergantung pada master-data.js (window.SIPKOM.master).
   Admin mengatur nama, pengawas, foto, jenis pekerjaan, deskripsi, dan
   kuota bawaan. Status buka/tutup tetap di Operasional Ruang.
   Tab status menyaring daftar di browser; urutan tetap mengikuti nama ruang,
   jadi server membalas seluruh daftar.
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
    var hapusFoto = form.querySelector('[data-hapus-foto]');
    var bungkusHapusFoto = form.querySelector('[data-hapus-foto-bungkus]');
    var subjudul = dialog.querySelector('[data-subjudul]');
    var tombolSimpan = form.querySelector('[data-simpan]');
    var tabs = Array.prototype.slice.call(document.querySelectorAll('[data-tab]'));
    var urlDasar = daftar.dataset.url;       // mis. /admin/ruang
    var barisDiubah = null;                  // null = mode tambah
    var urlPratinjau = null;                 // object URL berkas yang sedang dipilih
    var tabAktif = 'semua';

    M.pasangDialog(dialog);

    // ===== BAGIAN: Penyaringan tab dan pencarian =====
    function cocokFilter(baris) {
        return tabAktif === 'semua' || baris.dataset.status === tabAktif;
    }

    var terapkan = M.pasangPencarian({
        input: document.querySelector('[data-cari-input]'),
        daftar: daftar,
        kosongCari: document.querySelector('[data-kosong-cari]'),
        filterLain: cocokFilter
    });

    // Tulis angka ke elemen yang ada agar halaman lain tidak ikut rusak
    function isiAngka(selector, nilai) {
        var el = document.querySelector(selector);
        if (el) { el.textContent = nilai; }
    }

    // Hitung ulang angka tab dan kartu ringkasan dari isi daftar
    function hitungAngka() {
        var jumlah = { semua: 0, buka: 0, tutup: 0, nonaktif: 0, tanpaKuota: 0 };

        daftar.querySelectorAll('[data-baris]').forEach(function (b) {
            jumlah.semua++;
            var status = b.dataset.status;
            if (status in jumlah) { jumlah[status]++; }
            if (!b.dataset.kuota) { jumlah.tanpaKuota++; }
        });

        ['semua', 'buka', 'tutup', 'nonaktif'].forEach(function (k) {
            isiAngka('[data-tab-jumlah="' + k + '"]', jumlah[k]);
        });
        isiAngka('[data-ringkas="total"]', jumlah.semua);
        isiAngka('[data-ringkas="dibuka"]', jumlah.buka);
        isiAngka('[data-ringkas="tanpa-kuota"]', jumlah.tanpaKuota);
    }

    // Pindah tab lalu terapkan penyaringan
    function pilihTab(nama) {
        tabAktif = nama;
        tabs.forEach(function (t) {
            var hidup = t.dataset.tab === nama;
            t.classList.toggle('tab__btn--aktif', hidup);
            t.setAttribute('aria-selected', hidup ? 'true' : 'false');
            t.tabIndex = hidup ? 0 : -1;
        });
        terapkan();
        hitungAngka();
    }

    tabs.forEach(function (t) { t.addEventListener('click', function () { pilihTab(t.dataset.tab); }); });

    // Panah kiri/kanan memindahkan fokus dan pilihan tab (pola tablist)
    tabs.forEach(function (t, i) {
        t.addEventListener('keydown', function (e) {
            if (e.key !== 'ArrowRight' && e.key !== 'ArrowLeft' && e.key !== 'Home' && e.key !== 'End') { return; }
            e.preventDefault();
            var tujuan = e.key === 'Home' ? 0
                : e.key === 'End' ? tabs.length - 1
                : (i + (e.key === 'ArrowRight' ? 1 : -1) + tabs.length) % tabs.length;
            pilihTab(tabs[tujuan].dataset.tab);
            tabs[tujuan].focus();
        });
    });

    // ===== BAGIAN: Ganti seluruh isi daftar =====
    // Bila berkas foto hilang/rusak, tampilkan ikon ruang, bukan ikon gambar rusak
    var IKON_RUANG = '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M3 21h18M5 21V7l7-4 7 4v14M9 21v-6h6v6"/></svg>';

    function pasangFallbackFoto() {
        daftar.querySelectorAll('.avatar--foto img').forEach(function (img) {
            function ganti() {
                var avatar = img.closest('.avatar');
                if (!avatar) { return; }
                avatar.classList.remove('avatar--foto');
                avatar.innerHTML = IKON_RUANG;
            }
            // Gambar bisa gagal sebelum JS sempat memasang pendengar
            if (img.complete && img.naturalWidth === 0) { ganti(); }
            else { img.addEventListener('error', ganti, { once: true }); }
        });
    }

    // Ganti semua baris dengan HTML dari server, sorot baris ber-id idSorot, hitung ulang angka
    function gantiDaftar(html, idSorot) {
        daftar.querySelectorAll('[data-baris]').forEach(function (b) { b.remove(); });
        var t = document.createElement('template');
        t.innerHTML = html;
        daftar.querySelector('[data-kosong-awal]').before(t.content);

        var baris = idSorot ? daftar.querySelector('[data-baris][data-id="' + idSorot + '"]') : null;
        if (baris) {
            baris.classList.add('baris--baru');
            // Baris yang berubah status bisa keluar dari tab aktif; tampilkan semua agar tetap terlihat
            if (tabAktif !== 'semua' && baris.dataset.status !== tabAktif) { tabAktif = 'semua'; }
        }
        pilihTab(tabAktif);
        pasangFallbackFoto();
    }

    // Terapkan balasan sukses: daftar, angka ringkasan, dan toast
    function terapkanBalasan(body) {
        gantiDaftar(body.daftar, body.id);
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

        // Hapus foto hanya relevan saat ruang yang diubah masih punya foto
        if (hapusFoto) {
            hapusFoto.checked = false;
            bungkusHapusFoto.hidden = !(baris && baris.dataset.foto);
        }

        M.bukaDialog(dialog);
        inNama.focus();
    }

    tombolTambah.addEventListener('click', function () { bukaForm(null); });

    inFoto.addEventListener('change', function () {
        lepasPratinjau();
        if (inFoto.files && inFoto.files[0]) {
            if (hapusFoto) {
                hapusFoto.checked = false;
                bungkusHapusFoto.hidden = true;
            }
            urlPratinjau = URL.createObjectURL(inFoto.files[0]);
            tampilFoto(urlPratinjau);
        } else {
            if (hapusFoto) { bungkusHapusFoto.hidden = !(barisDiubah && barisDiubah.dataset.foto); }
            tampilFoto(hapusFoto && hapusFoto.checked ? '' : (barisDiubah ? barisDiubah.dataset.foto : ''));
        }
    });

    if (hapusFoto) {
        hapusFoto.addEventListener('change', function () {
            tampilFoto(hapusFoto.checked ? '' : (barisDiubah ? barisDiubah.dataset.foto : ''));
        });
    }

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

    pasangFallbackFoto();
})();
