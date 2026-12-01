/* =====================================================================
   data-kompen.js - halaman Data Kompen dan Detail Progres
   Isi: kirim otomatis filter, popup ubah jam wajib, popup batalkan kewajiban.
   Mandiri: tidak memakai master-data.js.
   ===================================================================== */

(function () {
    'use strict';

    // ===== BAGIAN 1: filter otomatis (hanya ada di halaman daftar) =====
    var formSaring = document.querySelector('[data-form-saring]');
    if (formSaring) {
        // Pilihan periode, kelas, dan dosen: begitu diganti, langsung terapkan.
        // Pencarian dikirim dengan menekan Enter (form GET biasa).
        formSaring.querySelectorAll('select[data-otomatis]').forEach(function (pilihan) {
            pilihan.addEventListener('change', function () {
                // form.submit() memuat ulang halaman, jadi tidak ada risiko kirim ganda
                formSaring.submit();
            });
        });
    }

    // ===== BAGIAN 2: toast dari aksi sebelumnya (halaman dimuat ulang setelah berhasil) =====
    try {
        var pesanTersimpan = sessionStorage.getItem('kompen_toast');
        if (pesanTersimpan) {
            sessionStorage.removeItem('kompen_toast');
            if (window.SIPKOM && window.SIPKOM.toast) { window.SIPKOM.toast(pesanTersimpan, 4000); }
        }
    } catch (e) { /* penyimpanan browser diblokir: toast dilewati */ }

    // ===== BAGIAN 3: popup ubah jam dan batalkan =====
    var dlgUbah = document.getElementById('modal-ubah');
    var dlgBatal = document.getElementById('modal-batal');
    if (!dlgUbah || !dlgBatal) { return; }   // halaman tanpa popup

    // Popup tambah/hapus kewajiban hanya ada di halaman daftar Data Kompen
    var dlgTambah = document.getElementById('modal-tambah-kewajiban');
    var dlgHapus = document.getElementById('modal-hapus-kewajiban');

    var metaCsrf = document.querySelector('meta[name="csrf-token"]');
    var csrf = metaCsrf ? metaCsrf.content : '';

    // Keadaan baris yang sedang diproses
    var idAktif = null;      // id jumlah_kompen
    var minAktif = 1;        // batas bawah jam wajib
    var terlaksanaAktif = 0; // jam terlaksana mahasiswa

    // Pesan bila server tidak memberi pesan sendiri
    var PESAN_BAWAAN = {
        0: 'Koneksi gagal. Periksa jaringan lalu coba lagi.',
        403: 'Anda tidak berhak melakukan aksi ini.',
        404: 'Data tidak ditemukan. Muat ulang halaman.',
        419: 'Sesi habis. Muat ulang halaman lalu coba lagi.',
        429: 'Terlalu banyak percobaan. Tunggu sebentar.',
        500: 'Terjadi kesalahan di server.'
    };

    /** Kirim JSON ke server. Selalu menghasilkan {ok, status, body}, tidak pernah melempar galat. */
    function kirim(method, url, data) {
        return fetch(url, {
            method: method,
            headers: { 'Accept': 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': csrf },
            body: JSON.stringify(data)
        })
            .then(function (res) {
                // Balasan bukan JSON (mis. halaman 419 atau 500) dianggap body kosong
                return res.json().catch(function () { return {}; })
                    .then(function (body) { return { ok: res.ok, status: res.status, body: body }; });
            })
            .catch(function () { return { ok: false, status: 0, body: {} }; });
    }

    /** Hapus semua tanda galat pada form. */
    function bersihkan(form) {
        form.querySelectorAll('[data-galat]').forEach(function (el) { el.textContent = ''; });
        form.querySelectorAll('.field--galat').forEach(function (el) { el.classList.remove('field--galat'); });
        var umum = form.querySelector('[data-galat-umum]');
        if (umum) { umum.textContent = ''; umum.hidden = true; }
    }

    /** Tampilkan galat: errors = {kolom: [pesan]} di bawah kolom, umum = teks di kotak merah. */
    function tampilkan(form, errors, umum) {
        var pertama = null;
        Object.keys(errors || {}).forEach(function (kolom) {
            var tempat = form.querySelector('[data-galat="' + kolom + '"]');
            var input = form.elements[kolom];
            if (tempat) { tempat.textContent = errors[kolom][0]; }
            if (input) {
                var field = input.closest('.field');
                if (field) { field.classList.add('field--galat'); }
                if (!pertama) { pertama = input; }
            }
        });
        if (umum) {
            var kotak = form.querySelector('[data-galat-umum]');
            kotak.textContent = umum;
            kotak.hidden = false;
        }
        if (pertama) { pertama.focus(); }
    }

    /** Kunci tombol agar tidak terklik dua kali; teks asli dipulihkan saat dibuka. */
    function kunci(tombol, aktif, teks) {
        if (aktif) {
            tombol.dataset.teksAsli = tombol.textContent;
            tombol.disabled = true;
            if (teks) { tombol.textContent = teks; }
        } else {
            tombol.disabled = false;
            if (tombol.dataset.teksAsli) {
                tombol.textContent = tombol.dataset.teksAsli;
                delete tombol.dataset.teksAsli;
            }
        }
    }

    /** Perilaku standar popup: tombol [data-tutup], klik latar, dan bersihkan form saat tertutup. */
    function pasangDialog(dlg) {
        // Menyeret teks dari kolom ke latar tidak boleh menutup popup: catat di mana klik dimulai
        var mulaiDiLatar = false;
        dlg.addEventListener('mousedown', function (e) { mulaiDiLatar = (e.target === dlg); });
        dlg.addEventListener('click', function (e) {
            if ((e.target === dlg && mulaiDiLatar) || e.target.closest('[data-tutup]')) { dlg.close(); }
        });
        dlg.addEventListener('close', function () {
            var form = dlg.querySelector('form');
            form.reset();
            bersihkan(form);
        });
    }

    /**
     * Pasang pengiriman form popup.
     * ambilData(form) -> objek yang dikirim; periksa(data) -> {kolom: [pesan]} atau null.
     * Berhasil: pesan disimpan untuk toast lalu halaman dimuat ulang.
     */
    function pasangKirim(dlg, method, teksMemuat, ambilData, periksa) {
        var form = dlg.querySelector('form');
        var tombol = form.querySelector('[data-kirim]');

        form.addEventListener('submit', function (e) {
            e.preventDefault();
            bersihkan(form);

            var data = ambilData(form);
            var galat = periksa(data);
            if (galat) { tampilkan(form, galat); return; }

            var url = dlg.getAttribute('data-url').replace('__ID__', idAktif);
            kunci(tombol, true, teksMemuat);

            kirim(method, url, data).then(function (h) {
                if (h.ok) {
                    try { sessionStorage.setItem('kompen_toast', h.body.pesan || 'Berhasil disimpan.'); } catch (x) { /* abaikan */ }
                    location.reload();   // tombol tetap terkunci sampai halaman dimuat ulang
                    return;
                }
                kunci(tombol, false);
                if (h.status === 422 && h.body.errors) {
                    tampilkan(form, h.body.errors);
                } else {
                    tampilkan(form, null, h.body.message || PESAN_BAWAAN[h.status] || 'Permintaan gagal diproses.');
                }
            });
        });
    }

    pasangDialog(dlgUbah);
    pasangDialog(dlgBatal);

    // ----- Popup reset password (hanya ada di halaman detail) -----
    var dlgReset = document.getElementById('modal-reset');
    if (dlgReset) {
        pasangDialog(dlgReset);
        // Tanpa isian: cukup konfirmasi. Berhasil: toast memuat password awal, lalu halaman dimuat ulang
        pasangKirim(dlgReset, 'PATCH', 'Memproses...', function () { return {}; }, function () { return null; });
    }
    // ----- Popup ubah jam: pemeriksaan di browser (server tetap yang utama) -----
    pasangKirim(dlgUbah, 'PUT', 'Menyimpan...',
        function (form) {
            return { jumlah_jam: form.elements['jumlah_jam'].value.trim(), alasan: form.elements['alasan'].value.trim() };
        },
        function (d) {
            if (d.jumlah_jam === '') { return { jumlah_jam: ['Jam wajib harus diisi.'] }; }
            if (!/^\d+$/.test(d.jumlah_jam)) { return { jumlah_jam: ['Jam wajib harus bilangan bulat.'] }; }
            var n = Number(d.jumlah_jam);
            if (n < minAktif) {
                return { jumlah_jam: [minAktif > 1
                    ? 'Jam wajib tidak boleh kurang dari ' + minAktif + ' jam karena sebagian sudah terlaksana.'
                    : 'Jam wajib minimal 1 jam. Untuk menghapus kewajiban, gunakan Batalkan.'] };
            }
            if (n > 999) { return { jumlah_jam: ['Jam wajib maksimal 999 jam.'] }; }
            return null;
        });

    // ----- Popup batalkan: alasan wajib -----
    pasangKirim(dlgBatal, 'PATCH', 'Memproses...',
        function (form) { return { alasan: form.elements['alasan'].value.trim() }; },
        function (d) {
            if (d.alasan.length < 3) { return { alasan: ['Alasan pembatalan wajib diisi (minimal 3 karakter).'] }; }
            return null;
        });

    // ----- Popup tambah kewajiban manual -----
    if (dlgTambah) {
        pasangDialog(dlgTambah);

        var formTambah = dlgTambah.querySelector('form');
        var pilihMahasiswa = formTambah.elements['mahasiswa_id'];
        var blokBaru = dlgTambah.querySelector('[data-baru]');

        /** Tampilkan isian mahasiswa baru hanya saat pilihan mahasiswa dikosongkan. */
        function aturModeMahasiswa() {
            if (!blokBaru) { return; }
            blokBaru.hidden = pilihMahasiswa.value !== '';
            formTambah.elements['nim'].required = pilihMahasiswa.value === '';
            formTambah.elements['nama_mahasiswa'].required = pilihMahasiswa.value === '';
            formTambah.elements['kelas_id'].required = pilihMahasiswa.value === '';
        }
        pilihMahasiswa.addEventListener('change', aturModeMahasiswa);

        pasangKirim(dlgTambah, 'POST', 'Menyimpan...',
            function (form) {
                var data = {
                    mahasiswa_id: form.elements['mahasiswa_id'].value,
                    periode_id: form.elements['periode_id'].value,
                    jumlah_jam: form.elements['jumlah_jam'].value.trim(),
                    keterangan: form.elements['keterangan'].value.trim()
                };

                // Data mahasiswa baru hanya dikirim bila tidak memilih mahasiswa terdaftar
                if (data.mahasiswa_id === '') {
                    data.nim = form.elements['nim'].value.trim();
                    data.nama_mahasiswa = form.elements['nama_mahasiswa'].value.trim();
                    data.kelas_id = form.elements['kelas_id'].value;
                }

                return data;
            },
            function (d) {
                if (d.mahasiswa_id === '') {
                    if (d.nim === '') { return { nim: ['NIM wajib diisi untuk mahasiswa baru.'] }; }
                    if (!/^\d+$/.test(d.nim)) { return { nim: ['NIM harus berupa angka.'] }; }
                    if (d.nama_mahasiswa === '') { return { nama_mahasiswa: ['Nama mahasiswa wajib diisi.'] }; }
                    if (d.kelas_id === '') { return { kelas_id: ['Kelas wajib dipilih untuk mahasiswa baru.'] }; }
                }
                if (!d.periode_id) { return { periode_id: ['Periode wajib dipilih.'] }; }
                if (d.jumlah_jam === '') { return { jumlah_jam: ['Jam wajib harus diisi.'] }; }
                if (!/^\d+$/.test(d.jumlah_jam)) { return { jumlah_jam: ['Jam wajib harus bilangan bulat.'] }; }
                var n = Number(d.jumlah_jam);
                if (n < 1 || n > 999) { return { jumlah_jam: ['Jam wajib antara 1 dan 999 jam.'] }; }
                return null;
            });
    }

    // ----- Popup hapus kewajiban (hanya bila belum ada realisasi) -----
    if (dlgHapus) {
        pasangDialog(dlgHapus);
        pasangKirim(dlgHapus, 'DELETE', 'Menghapus...', function () { return {}; }, function () { return null; });
    }

    // ----- Pilih beberapa baris lalu hapus sekaligus -----
    var dlgHapusBanyak = document.getElementById('modal-hapus-terpilih');
    var tombolHapusBanyak = document.querySelector('[data-hapus-terpilih]');
    var semuaPilih = document.querySelector('[data-pilih-semua]');
    var kotakPilih = Array.prototype.slice.call(document.querySelectorAll('[data-pilih]'));

    if (dlgHapusBanyak && tombolHapusBanyak && kotakPilih.length) {
        pasangDialog(dlgHapusBanyak);
        kotakPilih.forEach(function (k) { k.addEventListener('change', segarkanPilihan); });

        if (semuaPilih) {
            semuaPilih.addEventListener('change', function () {
                kotakPilih.forEach(function (k) { k.checked = semuaPilih.checked; });
                segarkanPilihan();
            });
        }

        tombolHapusBanyak.addEventListener('click', function () {
            var terpilih = kotakPilih.filter(function (k) { return k.checked; });
            if (!terpilih.length) { return; }

            dlgHapusBanyak.querySelector('[data-sub]').textContent =
                'Hapus ' + terpilih.length + ' kewajiban terpilih? Tindakan ini tidak bisa dibatalkan.';
            dlgHapusBanyak.showModal();
            var batal = dlgHapusBanyak.querySelector('[data-tutup]');
            if (batal) { batal.focus(); }
        });

        // Kirim id baris yang dicentang; server memeriksa ulang cakupan dan realisasi
        pasangKirim(dlgHapusBanyak, 'DELETE', 'Menghapus...',
            function () {
                return { id: kotakPilih.filter(function (k) { return k.checked; }).map(function (k) { return Number(k.value); }) };
            },
            function (d) { return d.id.length ? null : { id: ['Pilih minimal satu kewajiban.'] }; });
    }

    /** Perbarui jumlah terpilih, tampilkan tombol, dan sinkronkan centang "pilih semua". */
    function segarkanPilihan() {
        if (!tombolHapusBanyak) { return; }

        var jumlah = kotakPilih.filter(function (k) { return k.checked; }).length;
        tombolHapusBanyak.querySelector('[data-jumlah-terpilih]').textContent = String(jumlah);
        tombolHapusBanyak.hidden = jumlah === 0;

        if (semuaPilih) {
            semuaPilih.checked = jumlah === kotakPilih.length;
            semuaPilih.indeterminate = jumlah > 0 && jumlah < kotakPilih.length;
        }
    }

    /** Buka popup ubah jam dari tombol yang diklik. */
    function bukaUbah(tombol) {
        idAktif = tombol.getAttribute('data-id');
        minAktif = Number(tombol.getAttribute('data-min')) || 1;
        terlaksanaAktif = Number(tombol.getAttribute('data-terlaksana')) || 0;

        var form = dlgUbah.querySelector('form');
        dlgUbah.querySelector('[data-sub]').textContent = tombol.getAttribute('data-nama') + ' (' + tombol.getAttribute('data-nim') + ')';
        form.elements['jumlah_jam'].value = tombol.getAttribute('data-jam');
        form.elements['jumlah_jam'].min = String(minAktif);
        dlgUbah.querySelector('[data-bantuan]').textContent = 'Minimal ' + minAktif + ' jam'
            + (terlaksanaAktif > 0 ? '. Sudah terlaksana ' + terlaksanaAktif + ' jam.' : '.');

        dlgUbah.showModal();
        form.elements['jumlah_jam'].focus();
        form.elements['jumlah_jam'].select();
    }

    /** Buka popup batalkan dari tombol yang diklik. */
    function bukaBatal(tombol) {
        idAktif = tombol.getAttribute('data-id');
        terlaksanaAktif = Number(tombol.getAttribute('data-terlaksana')) || 0;

        dlgBatal.querySelector('[data-sub]').textContent = tombol.getAttribute('data-nama') + ' (' + tombol.getAttribute('data-nim') + ')';

        // Peringatan hanya bila sudah ada jam terlaksana
        var peringatan = dlgBatal.querySelector('[data-peringatan]');
        peringatan.hidden = terlaksanaAktif === 0;
        peringatan.textContent = terlaksanaAktif > 0
            ? 'Mahasiswa ini sudah menyelesaikan ' + terlaksanaAktif + ' jam kompensasi. Jam yang sudah terlaksana tetap tercatat.'
            : '';

        dlgBatal.showModal();
        dlgBatal.querySelector('textarea').focus();
    }

    
    /** Buka popup reset password dari tombol yang diklik. idAktif di sini adalah id mahasiswa. */
    function bukaReset(tombol) {
        idAktif = tombol.getAttribute('data-id');

        dlgReset.querySelector('[data-teks]').textContent =
            'Password ' + tombol.getAttribute('data-nama') + ' (' + tombol.getAttribute('data-nim') + ') '
            + 'dikembalikan ke password awal (' + tombol.getAttribute('data-awal') + ') dan wajib diganti saat login berikutnya. '
            + 'Sesi login yang sedang berjalan ikut diakhiri.';

        dlgReset.showModal();
        dlgReset.querySelector('[data-tutup]').focus();   // fokus awal di Batal agar tidak tertekan tak sengaja
    }

    /** Buka popup tambah kewajiban manual. */
    function bukaTambahKewajiban() {
        if (!dlgTambah) { return; }

        var form = dlgTambah.querySelector('form');
        form.reset();

        // Default: periode yang sedang dipilih di halaman (atau periode aktif)
        var periode = dlgTambah.getAttribute('data-periode');
        if (periode) { form.elements['periode_id'].value = periode; }

        // Kembali ke mode "pilih mahasiswa terdaftar"
        var blokBaru = dlgTambah.querySelector('[data-baru]');
        if (blokBaru) { blokBaru.hidden = true; }
        form.elements['nim'].required = false;
        form.elements['nama_mahasiswa'].required = false;
        form.elements['kelas_id'].required = false;

        dlgTambah.showModal();
        form.elements['mahasiswa_id'].focus();
    }

    /** Buka konfirmasi hapus kewajiban dari tombol baris. */
    function bukaHapusKewajiban(tombol) {
        if (!dlgHapus) { return; }

        idAktif = tombol.getAttribute('data-id');
        dlgHapus.querySelector('[data-sub]').textContent =
            'Hapus kewajiban ' + tombol.getAttribute('data-nama') + ' (' + tombol.getAttribute('data-jam') + ' jam)?';
        dlgHapus.showModal();
        var batal = dlgHapus.querySelector('[data-tutup]');
        if (batal) { batal.focus(); }
    }

    // Satu pendengar klik untuk semua tombol aksi
    document.addEventListener('click', function (e) {
        if (e.target.closest('[data-tambah-kewajiban]')) { bukaTambahKewajiban(); return; }

        var tombol = e.target.closest('[data-aksi]');
        if (!tombol) { return; }
        var aksi = tombol.getAttribute('data-aksi');
        if (aksi === 'ubah') { bukaUbah(tombol); }
        if (aksi === 'batal') { bukaBatal(tombol); }
        if (aksi === 'hapus') { bukaHapusKewajiban(tombol); }
        if (aksi === 'reset' && dlgReset) { bukaReset(tombol); }
    });
})();