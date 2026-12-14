/* =====================================================================
   kelola-akun.js - halaman Kelola Akun
   Isi: pindah tab, pencarian langsung, menu aksi, popup tambah/ubah,
   serta konfirmasi nonaktifkan / reset password / hapus (tanpa reload).
   ===================================================================== */

(function () {
    'use strict';

    // ===== BAGIAN: Elemen dan keadaan =====
    var tombolTab = Array.prototype.slice.call(document.querySelectorAll('[data-tab]'));
    var panel = document.querySelectorAll('[data-panel]');
    var inputCari = document.getElementById('cari-akun');
    var labelTambah = document.querySelector('[data-tambah-label]');
    var kepalaDaftar = document.querySelector('[data-daftar-kepala]');
    var tombolBersihCari = document.querySelectorAll('[data-cari-bersih]');
    var kurangiGerak = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;

    // [BARU] elemen popup
    var modal = document.getElementById('modal-akun');
    var form = document.getElementById('form-akun');
    var judulModal = document.getElementById('modal-judul');
    var subModal = document.getElementById('modal-sub');
    var tombolSimpan = form.querySelector('[data-simpan]');
    var infoPassword = form.querySelector('[data-info-password]');
    var galatUmum = form.querySelector('[data-galat-umum]');

    // [BARU] elemen popup konfirmasi
    var konf = document.getElementById('modal-konfirmasi');
    var konfJudul = document.getElementById('konf-judul');
    var konfTeks = konf.querySelector('[data-konf-teks]');
    var konfIkon = konf.querySelector('[data-konf-ikon]');
    var konfGalat = konf.querySelector('[data-konf-galat]');
    var konfOk = konf.querySelector('[data-konf-ok]');
    var konfBatal = konf.querySelector('[data-konf-batal]');
    var token = form.elements['_token'].value; // token CSRF dipakai ulang untuk semua aksi

    // [BARU] keadaan konfirmasi: aksi apa, jenis akun, dan baris mana
    var aksiKonf = null;
    var tipeKonf = null;
    var barisKonf = null;

    // Nama tab untuk label tombol "Tambah ..." dan judul popup
    var namaTab = { dosen: 'Dosen Wali', pengawas: 'Pengawas' };
    var tabAktif = 'dosen';

    // [BARU] keadaan popup
    var mode = 'tambah';       // 'tambah' atau 'ubah'
    var tipeModal = 'dosen';   // jenis akun yang sedang ada di popup
    var idModal = null;        // id profil yang sedang diubah
    var urutanModal = 0;       // penanda agar balasan lama tidak menutup popup baru
    var urutanKonf = 0;        // penanda yang sama untuk popup konfirmasi

    /** Menampilkan pesan lewat toast milik app.js (bila ada); lama = milidetik. */
    function toast(pesan, lama) {
        if (window.SIPKOM && window.SIPKOM.toast) { window.SIPKOM.toast(pesan, lama); }
    }

    // ===== BAGIAN: Tab dan pencarian =====

    /** Menyaring baris pada tab aktif sesuai kata kunci, lalu mengatur pesan kosong. */
    function saring() {
        var kata = inputCari.value.trim().toLowerCase();
        var panelAktif = document.querySelector('[data-panel="' + tabAktif + '"]');
        var baris = panelAktif.querySelectorAll('[data-baris]');
        var tampil = 0;

        baris.forEach(function (b) {
            var cocok = kata === '' || b.getAttribute('data-cari').indexOf(kata) !== -1;
            b.hidden = !cocok;
            if (cocok) { tampil++; }
        });

        // Kosong total (belum ada data) vs kosong karena pencarian
        panelAktif.querySelector('[data-kosong]').hidden = baris.length !== 0;
        panelAktif.querySelector('[data-kosong-cari]').hidden = !(baris.length > 0 && tampil === 0);

        // Judul kolom tidak berguna bila tidak ada baris yang tampil
        if (kepalaDaftar) {
            kepalaDaftar.hidden = !(baris.length > 0 && tampil > 0);
        }
    }

    /** Pindah ke tab tertentu: ubah tampilan tab, panel, label tombol, dan alamat (#dosen / #pengawas). */
    function pilihTab(nama) {
        if (!namaTab[nama]) { nama = 'dosen'; }
        tabAktif = nama;

        tombolTab.forEach(function (t) {
            var aktif = t.getAttribute('data-tab') === nama;
            t.classList.toggle('tab__btn--aktif', aktif);
            t.setAttribute('aria-selected', aktif ? 'true' : 'false');
            // Roving tabindex: Tab masuk ke tab aktif, panah kiri/kanan pindah tab.
            t.tabIndex = aktif ? 0 : -1;
        });
        panel.forEach(function (p) {
            p.hidden = p.getAttribute('data-panel') !== nama;
        });

        labelTambah.textContent = namaTab[nama];
        history.replaceState(null, '', '#' + nama); // refresh halaman tetap di tab ini
        tutupSemuaMenu();
        saring();
    }

    /** [BARU] Menghitung ulang angka di tab dan di kepala halaman dari isi daftar saat ini. */
    function perbaruiAngka() {
        Object.keys(namaTab).forEach(function (t) {
            var jumlah = document.querySelectorAll('[data-panel="' + t + '"] [data-baris]').length;
            document.querySelector('[data-jumlah-tab="' + t + '"]').textContent = jumlah;
            document.querySelector('[data-ringkas="' + t + '"]').textContent = jumlah;
        });

        var jumlahNonaktif = document.querySelectorAll('.baris--nonaktif').length;
        document.querySelector('[data-ringkas="nonaktif"]').textContent = jumlahNonaktif;
    }

    // ===== BAGIAN: Menu aksi (titik tiga) =====

    /** Menutup semua menu aksi yang terbuka, kecuali satu (opsional). */
    function tutupSemuaMenu(kecuali) {
        document.querySelectorAll('[data-menu]').forEach(function (m) {
            if (m === kecuali) { return; }
            m.hidden = true;
            var tombol = m.parentNode.querySelector('[data-menu-tombol]');
            if (tombol) { tombol.setAttribute('aria-expanded', 'false'); }
        });
    }

    // ===== BAGIAN: [BARU] Popup tambah / ubah =====

    /** Mengosongkan semua pesan galat di popup. */
    function hapusGalat() {
        form.querySelectorAll('[data-galat]').forEach(function (s) { s.textContent = ''; });
        form.querySelectorAll('.field--galat').forEach(function (f) { f.classList.remove('field--galat'); });
        form.querySelectorAll('[aria-invalid="true"]').forEach(function (i) { i.removeAttribute('aria-invalid'); });
        galatUmum.hidden = true;
        galatUmum.textContent = '';
    }

    /** Membuka popup. modeBaru: 'tambah' / 'ubah'; baris: elemen <li> yang diubah (hanya untuk mode ubah). */
    function bukaModal(modeBaru, tipe, baris) {
        mode = modeBaru;
        tipeModal = tipe;
        idModal = baris ? baris.getAttribute('data-id') : null;
        urutanModal++;

        hapusGalat();
        form.reset();
        form.removeAttribute('aria-busy');

        judulModal.textContent = (mode === 'tambah' ? 'Tambah ' : 'Ubah ') + namaTab[tipe];
        subModal.textContent = mode === 'tambah'
            ? 'Akun dibuat dengan email sebagai username login.'
            : 'Mengubah email juga mengubah username login.';
        infoPassword.hidden = mode !== 'tambah';

        // Mode ubah: isi form dari atribut baris
        if (mode === 'ubah' && baris) {
            form.elements['nama'].value = baris.getAttribute('data-nama') || '';
            form.elements['email'].value = baris.getAttribute('data-email') || '';
            form.elements['nip'].value = baris.getAttribute('data-nip') || '';
        }

        modal.showModal();
    }

    /** Menampilkan galat validasi (422) di bawah kolom masing-masing. */
    function tampilkanGalat(galat) {
        var adaKolom = false;

        Object.keys(galat).forEach(function (kolom) {
            var span = form.querySelector('[data-galat="' + kolom + '"]');
            if (!span) { return; }

            adaKolom = true;
            span.textContent = galat[kolom][0];
            span.closest('.field').classList.add('field--galat');

            var input = span.closest('.field').querySelector('input');
            if (input) { input.setAttribute('aria-invalid', 'true'); }
        });

        // Fokus ke kolom bermasalah pertama
        var pertama = form.querySelector('.field--galat input');
        if (pertama) { pertama.focus(); }

        if (!adaKolom) {
            galatUmum.textContent = 'Periksa kembali data yang diisi.';
            galatUmum.hidden = false;
        }
    }

    /** Mengubah teks HTML dari server menjadi elemen <li>. */
    function buatElemen(html) {
        var t = document.createElement('template');
        t.innerHTML = html.trim();
        return t.content.firstElementChild;
    }

    /** Mengunci / membuka tombol Simpan selama proses kirim (cegah klik ganda). */
    function aturSimpan(sedangKirim) {
        tombolSimpan.disabled = sedangKirim;
        tombolSimpan.textContent = sedangKirim ? 'Menyimpan...' : 'Simpan';
        if (sedangKirim) {
            form.setAttribute('aria-busy', 'true');
        } else {
            form.removeAttribute('aria-busy');
        }
    }

    /** Mengirim form lewat fetch lalu memperbarui daftar tanpa reload. */
    form.addEventListener('submit', async function (e) {
        e.preventDefault();
        hapusGalat();

        // Simpan keadaan saat kirim. Bila pengguna menutup/membuka popup lain
        // selama menunggu balasan, balasan lama tidak boleh mengubah baris yang salah.
        var modeKirim = mode;
        var tipeKirim = tipeModal;
        var idKirim = idModal;
        var urutanKirim = urutanModal;

        // Alamat dari atribut form; __TIPE__ dan __ID__ diganti nilai sebenarnya
        var url = (modeKirim === 'tambah' ? form.getAttribute('data-url-simpan') : form.getAttribute('data-url-ubah'))
            .replace('__TIPE__', tipeKirim)
            .replace('__ID__', idKirim);

        var data = new FormData(form);                       // sudah berisi _token (CSRF)
        if (modeKirim === 'ubah') { data.append('_method', 'PUT'); }

        aturSimpan(true);
        try {
            var res = await fetch(url, {
                method: 'POST',
                body: data,
                headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' }
            });
            var json = await res.json().catch(function () { return {}; });

            if (res.status === 422) { tampilkanGalat(json.errors || {}); return; }
            if (res.status === 419) { galatUmum.textContent = 'Sesi habis. Muat ulang halaman lalu coba lagi.'; galatUmum.hidden = false; return; }
            if (res.status === 403) { galatUmum.textContent = 'Akses ditolak.'; galatUmum.hidden = false; return; }
            if (!res.ok) { galatUmum.textContent = json.message || 'Terjadi kesalahan. Coba lagi.'; galatUmum.hidden = false; return; }

            // Berhasil: sisipkan baris baru (di paling atas) atau ganti baris lama
            var el = buatElemen(json.html);
            if (modeKirim === 'tambah') {
                var daftar = document.querySelector('[data-panel="' + tipeKirim + '"] .daftar');
                daftar.insertBefore(el, daftar.firstChild);
                el.classList.add('baris--baru');
                if (tabAktif === tipeKirim) {
                    inputCari.value = ''; // agar baris baru tidak tersaring dan hilang dari tampilan
                }
            } else {
                var lama = document.querySelector('[data-panel="' + tipeKirim + '"] [data-baris][data-id="' + idKirim + '"]');
                if (lama) { lama.replaceWith(el); }
            }

            // Hanya tutup popup yang masih menjadi popup aktif
            if (urutanKirim === urutanModal) { modal.close(); }
            perbaruiAngka();
            saring();
            // Pesan tambah memuat password awal, jadi ditampilkan lebih lama
            toast(json.pesan, modeKirim === 'tambah' ? 7000 : 2500);
        } catch (err) {
            galatUmum.textContent = 'Tidak dapat terhubung ke server. Periksa koneksi lalu coba lagi.';
            galatUmum.hidden = false;
        } finally {
            aturSimpan(false);
        }
    });

    // Tombol Batal / X menutup popup; klik latar gelap (backdrop) juga menutup
    modal.querySelectorAll('[data-modal-tutup]').forEach(function (t) {
        t.addEventListener('click', function () { modal.close(); });
    });
    modal.addEventListener('click', function (e) {
        if (e.target === modal) { modal.close(); }
    });

    // ===== BAGIAN: [BARU] Popup konfirmasi (nonaktifkan, reset password, hapus) =====

    /** Isi popup per aksi: judul, teks, label tombol, dan gaya ('info' = hijau, 'bahaya' = merah). */
    function isiKonfirmasi(aksi, nama, aktif) {
        var awal = konf.getAttribute('data-password-awal');

        if (aksi === 'toggle' && aktif) {
            return { judul: 'Nonaktifkan akun?', gaya: 'bahaya', tombol: 'Nonaktifkan',
                teks: nama + ' tidak akan bisa login sampai akunnya diaktifkan kembali. Data dan riwayatnya tetap tersimpan.' };
        }
        if (aksi === 'toggle') {
            return { judul: 'Aktifkan akun?', gaya: 'info', tombol: 'Aktifkan',
                teks: nama + ' akan bisa login kembali.' };
        }
        if (aksi === 'reset') {
            return { judul: 'Reset password?', gaya: 'info', tombol: 'Reset password',
                teks: 'Password ' + nama + ' dikembalikan ke password awal (' + awal + ') dan wajib diganti saat login berikutnya.' };
        }
        return { judul: 'Hapus akun?', gaya: 'bahaya', tombol: 'Hapus permanen',
            teks: 'Akun ' + nama + ' dihapus permanen dan tidak bisa dikembalikan. Bila hanya ingin menghentikan akses, gunakan Nonaktifkan.' };
    }

    /** Membuka popup konfirmasi untuk satu aksi pada satu baris. Fokus awal di Batal agar aman. */
    function bukaKonfirmasi(aksi, tipe, baris) {
        aksiKonf = aksi;
        tipeKonf = tipe;
        barisKonf = baris;
        urutanKonf++;

        var isi = isiKonfirmasi(aksi, baris.getAttribute('data-nama'), !baris.classList.contains('baris--nonaktif'));
        konfJudul.textContent = isi.judul;
        konfTeks.textContent = isi.teks;          // textContent (bukan innerHTML) agar nama tidak bisa menyisipkan HTML
        konfOk.textContent = isi.tombol;
        konfOk.className = 'btn ' + (isi.gaya === 'bahaya' ? 'btn--bahaya' : 'btn--solid');
        konfIkon.className = 'konf__ikon konf__ikon--' + isi.gaya;
        konfGalat.hidden = true;
        konfGalat.textContent = '';
        konfOk.disabled = false;
        konf.removeAttribute('aria-busy');

        konf.showModal();
        konfBatal.focus();
    }

    /** Menghapus baris dengan animasi singkat, lalu memindahkan fokus ke baris terdekat. */
    function hapusBaris(baris) {
        var berikut = baris.nextElementSibling;
        while (berikut && (!berikut.matches('[data-baris]') || berikut.hidden)) {
            berikut = berikut.nextElementSibling;
        }

        var fokus = berikut ? berikut.querySelector('[data-menu-tombol]') : null;
        if (!fokus) {
            var sebelum = baris.previousElementSibling;
            while (sebelum && (!sebelum.matches('[data-baris]') || sebelum.hidden)) {
                sebelum = sebelum.previousElementSibling;
            }
            if (sebelum) { fokus = sebelum.querySelector('[data-menu-tombol]'); }
        }
        if (!fokus) { fokus = document.querySelector('[data-tambah]'); }

        function selesai() {
            if (baris.parentNode) { baris.remove(); }
            perbaruiAngka();
            saring();
            if (fokus && document.contains(fokus)) { fokus.focus(); }
        }

        if (kurangiGerak) { selesai(); return; }

        var selesaiSekali = false;
        function selesaiAman() {
            if (selesaiSekali) { return; }
            selesaiSekali = true;
            selesai();
        }

        baris.classList.add('baris--keluar');
        baris.addEventListener('animationend', selesaiAman, { once: true });
        setTimeout(selesaiAman, 260); // jaring pengaman bila animationend tidak terpanggil
    }

    /** Menjalankan aksi yang dikonfirmasi lewat fetch, lalu memperbarui daftar tanpa reload. */
    konfOk.addEventListener('click', async function () {
        if (!barisKonf || !aksiKonf) { return; }

        // Simpan keadaan saat kirim; hindari menutup/mengubah popup yang lebih baru.
        var aksiKirim = aksiKonf;
        var tipeKirim = tipeKonf;
        var barisKirim = barisKonf;
        var urutanKirim = urutanKonf;
        var id = barisKirim.getAttribute('data-id');

        var url = konf.getAttribute('data-url-' + aksiKirim)
            .replace('__TIPE__', tipeKirim)
            .replace('__ID__', id);

        // Laravel memakai method spoofing: dikirim POST dengan _method PATCH / DELETE
        var data = new FormData();
        data.append('_token', token);
        data.append('_method', aksiKirim === 'hapus' ? 'DELETE' : 'PATCH');

        var teksAsal = konfOk.textContent;
        konfOk.disabled = true;                   // cegah klik ganda
        konfOk.textContent = 'Memproses...';
        konf.setAttribute('aria-busy', 'true');
        try {
            var res = await fetch(url, {
                method: 'POST',
                body: data,
                headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' }
            });
            var json = await res.json().catch(function () { return {}; });

            if (!res.ok) {
                // Popup tetap terbuka agar alasan penolakan terbaca
                var pesanGalat = json.message || 'Terjadi kesalahan. Coba lagi.';
                if (res.status === 419) { pesanGalat = 'Sesi habis. Muat ulang halaman lalu coba lagi.'; }
                if (res.status === 403) { pesanGalat = 'Akses ditolak.'; }
                konfGalat.textContent = pesanGalat;
                konfGalat.hidden = false;
                return;
            }

            // Berhasil: sesuaikan daftar
            if (aksiKirim === 'hapus') {
                hapusBaris(barisKirim);
            } else if (aksiKirim === 'toggle') {
                var el = buatElemen(json.html);   // baris baru dari server (status dan teks menu sudah benar)
                el.classList.add('baris--baru');
                barisKirim.replaceWith(el);
            }

            if (urutanKirim === urutanKonf) { konf.close(); }
            perbaruiAngka();
            saring();
            // Pesan panjang (memuat password awal atau peringatan) tampil lebih lama
            toast(json.pesan, json.pesan.length > 60 ? 7000 : 2500);
        } catch (err) {
            konfGalat.textContent = 'Tidak dapat terhubung ke server. Periksa koneksi lalu coba lagi.';
            konfGalat.hidden = false;
        } finally {
            if (urutanKirim === urutanKonf) {
                konf.removeAttribute('aria-busy');
                konfOk.disabled = false;
                konfOk.textContent = teksAsal;
            }
        }
    });

    // Tombol Batal dan klik latar gelap menutup popup konfirmasi
    konfBatal.addEventListener('click', function () { konf.close(); });
    konf.addEventListener('click', function (e) {
        if (e.target === konf) { konf.close(); }
    });

    // ===== BAGIAN: Klik di halaman (satu pendengar untuk semua, termasuk baris yang ditambah belakangan) =====
    document.addEventListener('click', function (e) {
        // Klik titik tiga: buka/tutup menu baris itu saja
        var tombolMenu = e.target.closest('[data-menu-tombol]');
        if (tombolMenu) {
            var menu = tombolMenu.parentNode.querySelector('[data-menu]');
            var akanBuka = menu.hidden;
            tutupSemuaMenu();
            menu.hidden = !akanBuka;
            tombolMenu.setAttribute('aria-expanded', akanBuka ? 'true' : 'false');
            return;
        }

        // Klik item menu
        var aksi = e.target.closest('[data-aksi]');
        if (aksi) {
            tutupSemuaMenu();
            var jenis = aksi.getAttribute('data-aksi');
            if (jenis === 'ubah') {
                // Ubah data: buka popup terisi data baris itu
                bukaModal('ubah', aksi.getAttribute('data-tipe'), aksi.closest('[data-baris]'));
            } else {
                // [BARU] toggle / reset / hapus: minta konfirmasi dulu
                bukaKonfirmasi(jenis, aksi.getAttribute('data-tipe'), aksi.closest('[data-baris]'));
            }
            return;
        }

        // [BARU] Klik "Tambah": buka popup sesuai tab aktif
        if (e.target.closest('[data-tambah]')) {
            bukaModal('tambah', tabAktif, null);
            return;
        }

        // Klik di tempat lain: tutup menu
        tutupSemuaMenu();
    });

    // Tombol Esc menutup menu aksi dan mengembalikan fokus ke tombolnya.
    // Popup memakai <dialog>, jadi Esc sudah ditangani browser.
    document.addEventListener('keydown', function (e) {
        if (e.key !== 'Escape') { return; }

        var menuTerbuka = document.querySelector('[data-menu]:not([hidden])');
        if (!menuTerbuka) { return; }

        var tombol = menuTerbuka.parentNode.querySelector('[data-menu-tombol]');
        tutupSemuaMenu();
        if (tombol) { tombol.focus(); }
    });

    // ===== BAGIAN: Inisialisasi =====
    tombolTab.forEach(function (t) {
        t.addEventListener('click', function () { pilihTab(t.getAttribute('data-tab')); });

        // Panah kiri/kanan (dan Home/End) berpindah tab sesuai pola ARIA tabs.
        t.addEventListener('keydown', function (e) {
            var i = tombolTab.indexOf(t);
            var berikut = null;

            if (e.key === 'ArrowRight' || e.key === 'ArrowDown') {
                berikut = tombolTab[(i + 1) % tombolTab.length];
            } else if (e.key === 'ArrowLeft' || e.key === 'ArrowUp') {
                berikut = tombolTab[(i - 1 + tombolTab.length) % tombolTab.length];
            } else if (e.key === 'Home') {
                berikut = tombolTab[0];
            } else if (e.key === 'End') {
                berikut = tombolTab[tombolTab.length - 1];
            }

            if (!berikut) { return; }
            e.preventDefault();
            pilihTab(berikut.getAttribute('data-tab'));
            berikut.focus();
        });
    });

    inputCari.addEventListener('input', saring);
    inputCari.addEventListener('keydown', function (e) {
        if (e.key === 'Escape' && inputCari.value !== '') {
            e.preventDefault();
            inputCari.value = '';
            saring();
        }
    });

    tombolBersihCari.forEach(function (t) {
        t.addEventListener('click', function () {
            inputCari.value = '';
            saring();
            inputCari.focus();
        });
    });

    // Buka tab sesuai alamat (#pengawas), bila tidak ada pakai tab pertama.
    // Ikuti juga perubahan hash dari tombol Back/Forward atau tautan lain di halaman.
    window.addEventListener('hashchange', function () {
        pilihTab(location.hash.replace('#', ''));
    });
    pilihTab(location.hash.replace('#', ''));
})();
