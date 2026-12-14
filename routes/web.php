<?php

use App\Http\Controllers\BerandaController;
use App\Http\Controllers\HalamanPublikController;
use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Admin\KelolaAkunController;
use App\Http\Controllers\LoginController;
use App\Http\Controllers\LupaPasswordController;
use App\Http\Controllers\AkunController;
use App\Http\Controllers\ProfilController;
use App\Http\Controllers\Pengawas\BuktiController;
use App\Http\Controllers\Pengawas\DashboardPengawasController;
use App\Http\Controllers\Pengawas\LaporanRuangController;
use App\Http\Controllers\Pengawas\LaporanSesiController;
use App\Http\Controllers\Pengawas\LokasiSayaController;
use App\Http\Controllers\Pengawas\PengajuanController;
use App\Http\Controllers\Pengawas\PengawasanController;
use App\Http\Controllers\Pengawas\RealisasiController;
use App\Http\Controllers\Mahasiswa\DataKompenMahasiswaController;
use App\Http\Controllers\Mahasiswa\FormKompensasiController;
use App\Http\Controllers\Mahasiswa\LokasiKompenController;
use App\Http\Controllers\Mahasiswa\PengajuanMahasiswaController;
use App\Http\Controllers\Kompen\DataKompenController;
use App\Http\Controllers\Kompen\ImportKompenController;
use App\Http\Controllers\Kompen\JamKompenController;
use App\Http\Controllers\Kompen\ProgresMahasiswaController;
use App\Http\Controllers\Kompen\ResetPasswordMahasiswaController;
use App\Http\Controllers\NotifikasiController;

// Beranda publik; statistik, daftar lokasi, dan galeri. Pencarian jam ada di halaman Data Kompensasi.
Route::get('/', [BerandaController::class, 'index'])->name('beranda');

// Halaman Tentang SIPKOM: penjelasan sistem dan formulir pesan ke admin
Route::get('/tentang-sipkom', [BerandaController::class, 'tentang'])->name('tentang');

// ===== Halaman publik (tanpa login): hanya melihat, tanpa form atau tombol ubah =====
// Tamu, dosen, pengawas, mahasiswa, dan admin boleh membuka halaman ini;
// aksinya tetap dibatasi route ber-middleware auth yang terpisah.
Route::get('/data-kompensasi', [HalamanPublikController::class, 'data'])
    ->middleware('throttle:60,1')->name('publik.data');
Route::get('/lokasi-kompensasi', [HalamanPublikController::class, 'lokasi'])
    ->middleware('throttle:60,1')->name('publik.lokasi');
Route::get('/lokasi-kompensasi/foto/{ruang}', [HalamanPublikController::class, 'fotoRuang'])
    ->whereNumber('ruang')->middleware('throttle:120,1')->name('publik.lokasi.foto');
Route::get('/galeri-kompensasi', [HalamanPublikController::class, 'galeri'])
    ->middleware('throttle:60,1')->name('publik.galeri');

// Form Kompensasi publik: siapa pun boleh mengunduh selama mahasiswa itu selesai (permintaan klien:
// tanpa batas unduhan untuk pemakaian wajar; lonjakan dibatasi 30/menit per IP).
// Kunci memakai id mahasiswa, bukan NIM, agar alamat tidak memuat data pribadi.
Route::get('/form-kompensasi/{mahasiswa}', [FormKompensasiController::class, 'publik'])
    ->whereNumber('mahasiswa')->middleware('throttle:30,1')->name('publik.form');
Route::get('/form-kompensasi/{mahasiswa}/pratinjau', [\App\Http\Controllers\PratinjauController::class, 'formPublik'])
    ->whereNumber('mahasiswa')->middleware('throttle:30,1')->name('publik.form.pratinjau');

// Salinan form arsip: hanya pemilik, admin, atau dosen wali dalam cakupan.
Route::middleware(['auth', 'role:admin,dosen_wali,mahasiswa', 'throttle:30,1'])
    ->get('/form-kompensasi/arsip/{arsip}', [FormKompensasiController::class, 'arsip'])
    ->whereNumber('arsip')->name('form.arsip');

// Foto galeri publik: hanya untuk pencatatan yang sudah selesai dan divalidasi.
// Berkas aslinya ada di disk privat, jadi tanpa rute ini foto tidak bisa tampil di Beranda.
Route::get('/galeri/bukti/{bukti}', [\App\Http\Controllers\GaleriController::class, 'bukti'])
    ->whereNumber('bukti')->middleware('throttle:120,1')->name('galeri.bukti');

// Kirim pertanyaan dari formulir pesan ke admin; dibatasi 5 kiriman per menit per pengguna
Route::post('/konsultasi', [BerandaController::class, 'kirimKonsultasi'])
    ->middleware('throttle:5,1')
    ->name('konsultasi.kirim');

// ===== Login, lupa password, dan keluar =====
// 'guest': pengguna yang sudah login dialihkan keluar dari halaman login
Route::middleware('guest')->group(function () {
    Route::get('/login', [LoginController::class, 'tampil'])->name('login');
    Route::post('/login', [LoginController::class, 'proses'])->name('login.proses');

    // Lupa password: tautan reset dikirim ke email admin, pengawas, dan dosen wali.
    // Mahasiswa tidak punya email; halaman menampilkan petunjuk hubungi dosen wali/admin.
    Route::get('/lupa-password', [LupaPasswordController::class, 'tampil'])->name('password.request');
    Route::post('/lupa-password', [LupaPasswordController::class, 'kirim'])
        ->middleware('throttle:5,1')->name('password.email');
    Route::get('/reset-password/{token}', [LupaPasswordController::class, 'form'])->name('password.reset');
    Route::post('/reset-password', [LupaPasswordController::class, 'simpan'])
        ->middleware('throttle:5,1')->name('password.store');
});

// Keluar lewat POST + CSRF, bukan tautan biasa
Route::post('/logout', [LoginController::class, 'keluar'])->middleware('auth')->name('logout');

// Ganti password akun sendiri (dari popup). Dibatasi 5 percobaan per menit karena
// kolom "password saat ini" bisa dipakai menebak password pada sesi yang ditinggal terbuka.
Route::put('/akun/password', [AkunController::class, 'ubahPassword'])
    ->middleware(['auth', 'throttle:5,1'])->name('akun.password');

// ===== Profil Saya: semua peran (role: juga mengeluarkan akun yang dinonaktifkan) =====
Route::middleware(['auth', 'role:admin,dosen_wali,pengawas,mahasiswa'])->group(function () {
    Route::get('/profil', [ProfilController::class, 'index'])->name('profil');
    // Halaman Ganti Password: memakai form HTML biasa ke route akun.password.
    Route::get('/profil/keamanan', [ProfilController::class, 'index'])->name('profil.keamanan');
    Route::put('/profil', [ProfilController::class, 'perbarui'])
        ->middleware('throttle:30,1')->name('profil.perbarui');
    Route::post('/profil/foto', [ProfilController::class, 'foto'])->middleware('throttle:20,1')->name('profil.foto');
    Route::delete('/profil/foto', [ProfilController::class, 'hapusFoto'])->middleware('throttle:20,1')->name('profil.foto.hapus');
});

// ===== Notifikasi dalam aplikasi: semua role (role: juga mengeluarkan akun yang dinonaktifkan) =====
// Setiap akun hanya bisa mengakses notifikasi miliknya; milik orang lain menghasilkan 404.
Route::middleware(['auth', 'role:admin,dosen_wali,pengawas,mahasiswa'])->prefix('notifikasi')->name('notifikasi.')->group(function () {
    Route::get('/', [NotifikasiController::class, 'index'])->name('index');

    // Data lonceng (JSON) dan tandai semua dibaca
    Route::get('ringkas', [NotifikasiController::class, 'ringkas'])
        ->middleware('throttle:60,1')->name('ringkas');
    Route::post('dibaca-semua', [NotifikasiController::class, 'dibacaSemua'])
        ->middleware('throttle:20,1')->name('dibaca_semua');

    // Satu notifikasi: tandai dibaca, dan buka (tandai dibaca lalu menuju tautannya)
    Route::post('{id}/dibaca', [NotifikasiController::class, 'dibaca'])
        ->whereNumber('id')->middleware('throttle:60,1')->name('dibaca');
    Route::get('{id}/buka', [NotifikasiController::class, 'buka'])
        ->whereNumber('id')->name('buka');
});

// ===== Sprint 3: area pengawas (pengawas utama dan kedua punya hak sama) =====
// Cakupan ruang dibatasi di CakupanRuang dan policy, bukan di sini.
Route::middleware(['auth', 'role:pengawas,admin'])->name('pengawas.')->group(function () {
    // W2 Lokasi Kompensasi Saya: pengawas dan admin (operasional ruang)
    Route::get('/lokasi-saya', [LokasiSayaController::class, 'index'])->name('lokasi');
    Route::put('/lokasi-saya/{ruang}', [LokasiSayaController::class, 'ubah'])
        ->whereNumber('ruang')->name('lokasi.ubah');
    Route::patch('/lokasi-saya/{ruang}/status', [LokasiSayaController::class, 'status'])
        ->whereNumber('ruang')->name('lokasi.status');

    // W4 Data kompensasi diawasi + pencarian mahasiswa untuk form realisasi
    Route::get('/pengawasan', [PengawasanController::class, 'index'])->name('pengawasan');
    Route::get('/pengawasan/mahasiswa', [PengawasanController::class, 'cariMahasiswa'])
        ->middleware('throttle:60,1')->name('pengawasan.mahasiswa');

    // W5 Realisasi jam: catat, ubah, hapus (soft delete). Unggah dibatasi 20 per menit
    Route::post('/pengawasan/realisasi', [RealisasiController::class, 'catat'])
        ->middleware('throttle:20,1')->name('realisasi.catat');
    Route::put('/pengawasan/realisasi/{kelompok}', [RealisasiController::class, 'ubah'])
        ->where('kelompok', '[A-Za-z0-9\-]{1,64}')
        ->middleware('throttle:20,1')->name('realisasi.ubah');
    Route::delete('/pengawasan/realisasi/{kelompok}', [RealisasiController::class, 'hapus'])
        ->where('kelompok', '[A-Za-z0-9\-]{1,64}')
        ->middleware('throttle:20,1')->name('realisasi.hapus');

    // W3 Pengajuan masuk: terima atau tolak
    Route::get('/pengajuan', [PengajuanController::class, 'index'])->name('pengajuan');
    Route::patch('/pengajuan/{pengajuan}/terima', [PengajuanController::class, 'terima'])
        ->whereNumber('pengajuan')->middleware('throttle:60,1')->name('pengajuan.terima');
    Route::patch('/pengajuan/{pengajuan}/tolak', [PengajuanController::class, 'tolak'])
        ->whereNumber('pengajuan')->middleware('throttle:60,1')->name('pengajuan.tolak');
    // Selesaikan + opsional catat jam terakhir (multipart)
    Route::post('/pengajuan/{pengajuan}/selesaikan', [PengajuanController::class, 'selesaikan'])
        ->whereNumber('pengajuan')->middleware('throttle:20,1')->name('pengajuan.selesaikan');

    // W1 Dashboard pengawas
    Route::get('/dashboard/pengawas', [DashboardPengawasController::class, 'index'])->name('dashboard');

    // W6 Laporan per ruang (PDF)
    Route::get('/laporan/ruang', [LaporanRuangController::class, 'unduh'])
        ->middleware('throttle:10,1')->name('laporan');
    Route::get('/laporan/ruang/pratinjau', [\App\Http\Controllers\PratinjauController::class, 'laporanRuang'])
        ->name('laporan.pratinjau');

    // W6b Laporan satu sesi buka kompen (PDF): riwayat pengajuan diterima dan realisasinya
    Route::get('/laporan/sesi/{sesi}', [LaporanSesiController::class, 'unduh'])
        ->whereNumber('sesi')->middleware('throttle:10,1')->name('laporan.sesi');
    Route::get('/laporan/sesi/{sesi}/pratinjau', [\App\Http\Controllers\PratinjauController::class, 'laporanSesi'])
        ->whereNumber('sesi')->name('laporan.sesi.pratinjau');
});

// ===== Sprint 3-4: area mahasiswa, hanya data dirinya =====
Route::middleware(['auth', 'role:mahasiswa'])->group(function () {
    Route::get('/kompen-saya', [DataKompenMahasiswaController::class, 'index'])->name('kompen-saya');

    // M3 Lokasi Kompen: daftar sesi terbuka dan form pengajuan
    Route::get('/lokasi-kompen', [LokasiKompenController::class, 'index'])->name('mahasiswa.lokasi');
    Route::post('/lokasi-kompen/{sesi}/ajukan', [LokasiKompenController::class, 'ajukan'])
        ->whereNumber('sesi')->middleware('throttle:20,1')->name('mahasiswa.ajukan');

    // M4 Batalkan pengajuan selama masih menunggu
    Route::patch('/pengajuan/{pengajuan}/batal', [PengajuanMahasiswaController::class, 'batalkan'])
        ->whereNumber('pengajuan')->middleware('throttle:30,1')->name('mahasiswa.batal');

    // M5 Form Kompensasi PDF (aktif bila sisa jam 0); tanpa throttle, sama seperti versi publik
    Route::get('/form-kompensasi', [FormKompensasiController::class, 'sendiri'])
        ->name('mahasiswa.form');
    Route::get('/form-kompensasi/pratinjau', [\App\Http\Controllers\PratinjauController::class, 'formSendiri'])
        ->name('mahasiswa.form.pratinjau');
});

// ===== Sprint 3: tampil foto bukti (S3-F16) =====
// Semua peran boleh membuka rutenya; hak akses per kelompok dicek KompenPolicy di controller:
// pengawas ruang itu, admin, dosen wali kelas mahasiswa, dan mahasiswa pemilik.
Route::middleware(['auth', 'role:admin,dosen_wali,pengawas,mahasiswa'])
    ->get('/bukti/{bukti}', [BuktiController::class, 'tampil'])
    ->whereNumber('bukti')->name('pengawas.bukti');

    // ===== Area Data Kompen: dosen wali dan admin =====
// Cakupan data (kelas mana yang boleh dilihat) dibatasi di controller dan policy, bukan di sini.
Route::middleware(['auth', 'role:dosen_wali,admin'])->prefix('data-kompen')->name('kompen.')->group(function () {
    Route::get('/', [DataKompenController::class, 'index'])->name('index');

    // Import PDF: halaman unggah, dan baca file (dibatasi 10 permintaan per menit)
    Route::get('import', [ImportKompenController::class, 'unggah'])->name('import');
    Route::post('import/pratinjau', [ImportKompenController::class, 'pratinjau'])
        ->middleware('throttle:10,1')->name('import.pratinjau');

    // Halaman pratinjau (token 40 karakter dari cache, hanya milik pengimpor)
    Route::get('import/{token}', [ImportKompenController::class, 'lihat'])
        ->where('token', '[A-Za-z0-9]{40}')->name('import.lihat');

    // Simpan hasil pratinjau (dibatasi 6 per menit), halaman ringkasan, dan unduhan CSV galat
    Route::post('import/{token}/simpan', [ImportKompenController::class, 'simpan'])
        ->where('token', '[A-Za-z0-9]{40}')->middleware('throttle:6,1')->name('import.simpan');
    Route::get('import/{token}/selesai', [ImportKompenController::class, 'selesai'])
        ->where('token', '[A-Za-z0-9]{40}')->name('import.selesai');
    Route::get('import/{token}/galat.csv', [ImportKompenController::class, 'galat'])
        ->where('token', '[A-Za-z0-9]{40}')->name('import.galat');
    Route::get('import/{token}/galat/pratinjau', [ImportKompenController::class, 'galatPratinjau'])
        ->where('token', '[A-Za-z0-9]{40}')->name('import.galat.pratinjau');

    // Detail progres satu mahasiswa
    Route::get('mahasiswa/{mahasiswa}', [ProgresMahasiswaController::class, 'tampil'])
        ->whereNumber('mahasiswa')->name('mahasiswa');

    // Pratinjau Form Pelaksanaan Kompensasi dari halaman detail (unduh ada di halaman pratinjau)
    Route::get('mahasiswa/{mahasiswa}/form/pratinjau', [\App\Http\Controllers\PratinjauController::class, 'formPerwalian'])
        ->whereNumber('mahasiswa')->name('form.pratinjau');

    // Pemantauan: progres dan pengajuan aktif mahasiswa perwalian (dosen wali dan admin)
    Route::get('pemantauan', [\App\Http\Controllers\Kompen\PemantauanController::class, 'index'])
        ->name('pemantauan');

    // Reset password mahasiswa ke password awal (dosen wali: kelasnya, admin: semua); dibatasi 10 permintaan per menit
    Route::patch('mahasiswa/{mahasiswa}/reset-password', ResetPasswordMahasiswaController::class)
        ->whereNumber('mahasiswa')->middleware('throttle:10,1')->name('reset');

    // Pratinjau sebelum unduh laporan kompensasi (PDF)
    Route::get('laporan-perwalian/pratinjau', [\App\Http\Controllers\Kompen\PratinjauUnduhanController::class, 'laporan'])
        ->name('laporan.perwalian.pratinjau');

    // Laporan PDF kompensasi seluruh mahasiswa (selesai dan belum), mengikuti filter halaman
    Route::get('laporan-perwalian', \App\Http\Controllers\Kompen\LaporanPerwalianController::class)
        ->middleware('throttle:10,1')->name('laporan.perwalian');

    // Tambah kewajiban manual dan hapus (hanya bila belum ada realisasi)
    Route::post('kewajiban', [\App\Http\Controllers\Kompen\KewajibanKompenController::class, 'simpan'])
        ->middleware('throttle:30,1')->name('kewajiban.simpan');
    Route::delete('kewajiban/{jumlahKompen}', [\App\Http\Controllers\Kompen\KewajibanKompenController::class, 'hapus'])
        ->whereNumber('jumlahKompen')->name('kewajiban.hapus');
    // Hapus beberapa kewajiban sekaligus dari pilihan (centang) di daftar
    Route::delete('kewajiban', [\App\Http\Controllers\Kompen\KewajibanKompenController::class, 'hapusBanyak'])
        ->middleware('throttle:20,1')->name('kewajiban.hapus.banyak');

    // Ubah jam wajib dan batalkan kewajiban (satu baris jumlah_kompen); dibatasi 30 permintaan per menit
    Route::put('{jumlahKompen}', [JamKompenController::class, 'ubah'])
        ->whereNumber('jumlahKompen')->middleware('throttle:30,1')->name('ubah');
    Route::patch('{jumlahKompen}/batal', [JamKompenController::class, 'batalkan'])
        ->whereNumber('jumlahKompen')->middleware('throttle:30,1')->name('batal');
});

// ===== Area Admin: hanya akun aktif ber-role admin =====
Route::middleware(['auth', 'role:admin'])->prefix('admin')->name('admin.')->group(function () {
    // Dashboard admin: ringkasan periode aktif dan tindak lanjut
    Route::get('dashboard', [\App\Http\Controllers\Admin\DashboardController::class, 'index'])->name('dashboard');

    // Log aktivitas: baca saja, menampilkan pelaku dan nilai lama/baru
    Route::get('log', [\App\Http\Controllers\Admin\LogAktivitasController::class, 'index'])->name('log');

    // Pesan dari formulir "pesan ke admin" di halaman Tentang SIPKOM
    Route::get('pesan', [\App\Http\Controllers\Admin\PesanKonsultasiController::class, 'index'])->name('pesan.index');
    Route::post('pesan/dibaca-semua', [\App\Http\Controllers\Admin\PesanKonsultasiController::class, 'dibacaSemua'])
        ->name('pesan.dibaca_semua');
    Route::patch('pesan/{id}/dibaca', [\App\Http\Controllers\Admin\PesanKonsultasiController::class, 'dibaca'])
        ->whereNumber('id')->name('pesan.dibaca');

    // Halaman Kelola Akun: sekarang lewat controller agar data dosen wali dan pengawas ikut dimuat
    Route::get('kelola-akun', [KelolaAkunController::class, 'index'])->name('akun');

    // [BARU] Simpan dan ubah akun dari popup. {tipe} hanya boleh dosen / pengawas.
    // Aksi tulis dibatasi 30 permintaan/menit agar tidak bisa dijalankan berulang tanpa kendali.
    Route::middleware('throttle:30,1')->group(function () {
        Route::post('kelola-akun/{tipe}', [KelolaAkunController::class, 'simpan'])
            ->whereIn('tipe', ['dosen', 'pengawas'])->name('akun.simpan');
        Route::put('kelola-akun/{tipe}/{id}', [KelolaAkunController::class, 'perbarui'])
            ->whereIn('tipe', ['dosen', 'pengawas'])->whereNumber('id')->name('akun.ubah');
        // [BARU] Aksi pada baris: aktif/nonaktif, reset password, hapus
        Route::patch('kelola-akun/{tipe}/{id}/toggle', [KelolaAkunController::class, 'toggle'])
            ->whereIn('tipe', ['dosen', 'pengawas'])->whereNumber('id')->name('akun.toggle');
        Route::patch('kelola-akun/{tipe}/{id}/reset', [KelolaAkunController::class, 'reset'])
            ->whereIn('tipe', ['dosen', 'pengawas'])->whereNumber('id')->name('akun.reset');
        Route::delete('kelola-akun/{tipe}/{id}', [KelolaAkunController::class, 'hapus'])
            ->whereIn('tipe', ['dosen', 'pengawas'])->whereNumber('id')->name('akun.hapus');
    });

    // Routes for Master Data (Kelola Data)
// [UBAH] Prodi hanya butuh index, store, update, destroy (form lewat dialog, bukan halaman terpisah)
Route::resource('prodi', \App\Http\Controllers\Admin\ProdiController::class)
    ->only(['index', 'store', 'update', 'destroy']);    
// [UBAH] Kelas: hanya index, store, update, destroy (form lewat dialog)
Route::resource('kelas', \App\Http\Controllers\Admin\KelasController::class)
    ->only(['index', 'store', 'update', 'destroy']);// [UBAH] Periode: hanya index, store, update, destroy
Route::resource('periode', \App\Http\Controllers\Admin\PeriodeController::class)
    ->only(['index', 'store', 'update', 'destroy']);
// [BARU] Jadikan periode aktif
Route::patch('periode/{id}/aktifkan', [\App\Http\Controllers\Admin\PeriodeController::class, 'aktifkan'])
    ->whereNumber('id')->name('periode.aktifkan');    // [UBAH] Ruang: route destroy diganti toggle (nonaktifkan / aktifkan kembali)
// Operasional ruang: halaman yang sama dengan pengawas, dengan URL area admin
Route::get('ruang/operasional', [LokasiSayaController::class, 'index'])->name('ruang.operasional');
Route::get('ruang', [\App\Http\Controllers\Admin\RuangController::class, 'index'])->name('ruang.index');
Route::post('ruang', [\App\Http\Controllers\Admin\RuangController::class, 'store'])->name('ruang.store');
Route::put('ruang/{id}', [\App\Http\Controllers\Admin\RuangController::class, 'update'])->whereNumber('id')->name('ruang.update');
Route::patch('ruang/{id}/toggle', [\App\Http\Controllers\Admin\RuangController::class, 'toggle'])->whereNumber('id')->name('ruang.toggle');
});

