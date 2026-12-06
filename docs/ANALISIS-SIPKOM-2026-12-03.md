# Analisis SIPKOM: Rencana, Perubahan, Kelebihan, Kekurangan, dan Kesiapan Deploy

Tanggal analisis: **3 Desember 2026**  
Dasar analisis awal: commit `ab1cff1` (`Perbaiki baca NIM dan nama pada impor PDF SIAKAD`) ditambah perubahan
working tree pada parser PDF saat itu. Saat perbaikan #1 dijalankan, commit `dafc42f`
(`Perkuat validasi import PDF SIAKAD`) masuk dari perubahan import; temuan yang masih relevan sudah dicek ulang
terhadap commit tersebut. Angka tes di dokumen ini adalah **303 tes, 1.300 asersi** dari suite penuh terakhir
sebelum #13. Perbaikan #1, #2, #4, #5, #6, #7, #8, #10, #11, dan #13 sudah di-commit. Saat #13 diverifikasi,
ada perubahan admin lain yang belum selesai di working tree; tes terkait #13 lulus, tetapi suite penuh sementara
tertahan oleh route admin yang belum didefinisikan di perubahan tersebut.

Dokumen ini disusun dari pembacaan kode, dokumen rencana di `Konteks/` dan `tasks/`, riwayat git, serta eksekusi
pemeriksaan yang bisa dijalankan di mesin ini. Dokumen ini **tidak mengubah kode aplikasi**.

---

## 1. Apa isi repo ini dan asumsi beban

SIPKOM adalah aplikasi web Laravel untuk mengelola kompensasi mahasiswa Jurusan Teknik Informatika Polbeng.
Ada empat peran: **admin, dosen wali, pengawas/laboran, dan mahasiswa**. Alurnya: admin menyiapkan data master,
dosen wali mengimpor PDF SIAKAD, mahasiswa mengajukan kompensasi ke ruang, pengawas mencatat realisasi jam,
lalu mahasiswa mengunduh form setelah sisa jam 0.

Tumpukan yang benar-benar dipakai:

| Bagian | Kenyataan di repo |
|---|---|
| Framework | Laravel **12.70.1** (bukan Laravel 11 seperti tertulis di dokumen rencana lama) |
| PHP | 8.3.36 di mesin ini; `composer.json` mensyaratkan PHP ^8.2 |
| Database | MySQL/MariaDB (`sipkom`), tes memakai `sipkom_test` |
| Tampilan | Blade, CSS tulis tangan di `public/css`, JavaScript biasa di `public/js` |
| PDF masuk | `smalot/pdfparser` |
| PDF keluar | `barryvdh/laravel-dompdf` |
| Excel | `phpoffice/phpspreadsheet` |
| Sesi/cache/antrean | database; antrean tidak dipakai untuk proses bisnis |

**Asumsi beban yang saya pakai:** satu jurusan, kira-kira ratusan sampai beberapa ribu mahasiswa, puluhan dosen
dan pengawas, puncak puluhan permintaan bersamaan saat pembukaan kompensasi. Ini bukan sistem nasional.
Catatan performa di bagian temuan berlaku bila data sudah ribuan baris.

---

## 2. Ringkasan eksekutif

**Verdict: belum aman untuk langsung deploy apa adanya.** Fitur inti sudah jalan dan uji otomatis lulus,
tetapi ada **8 hal yang harus diperbaiki dulu** sebelum menyentuh server produksi:

1. Nama folder view `Kompen` tidak cocok dengan pemanggilan `kompen.*`. Di Windows lolos; di Linux (hosting
   produksi yang paling mungkin) halaman Data Kompen, Import, Pemantauan, dan Pratinjau akan **500**.
2. Dependensi PHP yang terpasang punya **CVE high/medium** yang sudah ada perbaikannya.
3. Seeder membuat **42 akun staf dengan password awal yang sama**, ditambah data nama/email/NIP asli.
4. Reset password staf oleh admin **tidak memutus sesi dan cookie "ingat saya"**.
5. Pengawas bisa **memindahkan realisasi ke mahasiswa/ruang lain** lewat request ubah yang dimanipulasi.
6. Mahasiswa dengan **sisa jam 0 tetap bisa mengajukan** lewat POST langsung karena pengecekan hanya di tampilan.
7. Import ulang yang mengaktifkan kembali kewajiban **tidak mengatur `mulai_dihitung_id`**, sehingga realisasi
   lama ikut dihitung dan hasilnya berbeda dari aktivasi manual.
8. Laporan per ruang **tidak menyaring realisasi tervalidasi**, sehingga baris lama/tidak valid bisa muncul
   di PDF resmi meskipun tidak dihitung oleh mesin jam.

Setelah 8 hal itu diperbaiki, aplikasi layak masuk staging dan UAT manual. Sisa temuan di bawah adalah
perbaikan sebelum rilis atau paling lambat setelah rilis pertama.

### Status tindak lanjut (4 Desember 2026)

| Temuan | Status |
|---|---|
| #1 Nama folder view `Kompen` | **Selesai dan di-commit** (`464d539`) sebagai 16 rename. |
| #2 Dependensi PHP CVE | **Selesai dan di-commit** (`f7fdf2a`): Laravel 12.75.0, Symfony 7.4.24/25; `composer audit` bersih; 37 paket berubah tanpa tambah/hapus. |
| #3 Seeder akun/password | **Dilewati** atas keputusan pemilik proyek; seeder dianggap disengaja. |
| #4 Reset/ganti password tidak memutus akses lama | **Selesai dan di-commit** (`31a93ff`): service `SesiAkun` dipakai di reset staf, ganti password sendiri, dan reset mahasiswa. |
| #5 Ubah realisasi bisa pindah mahasiswa/ruang | **Selesai dan di-commit** (`0ee7763`): identitas realisasi dikunci di request dan service. |
| #6 Mahasiswa sisa 0 bisa mengajukan lewat POST | **Selesai dan di-commit** (`9806513`): sisa dicek di server dan request bersamaan dikunci. |
| #7 Import aktivasi ulang menghitung realisasi lama | **Selesai dan di-commit** (`041bac1`): method `JumlahKompen::aktifkanKembali` dipakai jalur manual dan import. |
| #8 Laporan ruang memuat baris tidak tervalidasi | **Selesai dan di-commit** (`c585b97`): laporan memakai scope `tervalidasi()`. |
| #10 Lupa password membocorkan akun/peran | **Selesai dan di-commit** (`d4d2761`): satu pesan umum untuk semua kasus; email tetap hanya dikirim bila memenuhi syarat. |
| #11 Aktivasi periode rawan balapan / identitas berubah | **Selesai dan di-commit** (`ad8f597`): baris periode dikunci saat aktivasi; periode berdata tidak bisa diubah tahun/semester. |
| #12 Admin read-only vs boleh mencatat realisasi | **Dilewati**: ditangani agen lain. |
| #13 Aturan pengajuan berbeda dari rencana | **Selesai dan di-commit** (`5a86207`): tunggu besok untuk ruang yang sama; kuota tetap ditolak saat sesi ditutup. |
| #14 Fixture PDF tidak dilacak, tes parser/import dilewati | **Selesai dan di-commit** (`79df777`): fixture PDF sintetis fiktif, tes gagal bila fixture hilang, CI memakai `--fail-on-skipped`. |
| #15 Form PDF dan data publik tanpa batas laju | **Selesai dan di-commit** (`37c154a`): form PDF/pratinjau 30/menit dan data publik 60/menit per IP; tanpa cache PDF. |
| #16 Daftar memuat penuh dan N+1 label kelas | **Selesai sebagian dan di-commit** (`c791cff`): periode aktif dibaca sekali per request dan relasi prodi di-eager load. Pagination database ditunda sampai data benar-benar besar. |
| #17 Build Vite/Tailwind tidak dipakai dan aset tanpa versi | **Selesai dan di-commit** (`33649a8`): build Vite/Tailwind dihapus, semua CSS/JS memakai helper `aset()` dengan `?v=filemtime`, cache aset jangka panjang, CI tanpa Node. |
| #18 Dokumen proyek tertinggal dari kode | **Selesai** (lokal, `Konteks/` di-ignore git): Ringkasan dan Catatan Lanjutan memakai Laravel 12 dan 315 tes, UAT B-10 kini menolak NIP pengawas duplikat, rencana Sprint 3 diberi catatan bahwa keputusan admin realisasi belum final. |

---

## 3. Rencana vs kenyataan

### 3.1 Status sprint menurut dokumen dan kode

| Sprint | Isi rencana | Status kenyataan |
|---|---|---|
| 1 | Login, Beranda, Kelola Akun, Data Master, ganti password, dashboard admin, profil, halaman error | Selesai |
| 2 | Import PDF, Data Kompen, ubah/batalkan jam, laporan perwalian, notifikasi | Selesai |
| 3 | Sisi pengawas: Ruang Saya, realisasi jam + bukti, laporan, dashboard; M2 mahasiswa | Selesai, termasuk tambahan di luar rencana |
| 4 | Sesi ruang, pengajuan, terima/tolak, kedaluwarsa, form kompensasi | Inti selesai; UAT manual belum |
| 5 | Laporan global, pengaturan umum, statistik tambahan, UAT akhir, rilis | **Belum dikerjakan** |

### 3.2 Perubahan yang benar-benar terjadi

1. **Laravel 11 -> Laravel 12.** Struktur `bootstrap/app.php` tetap, tetapi versi framework dan beberapa
   perilaku mengikuti Laravel 12.
2. **Pengajuan dipisah dari realisasi.** Tabel `pengajuan_kompen` dan `sesi_ruang` ditambahkan; `kompen` sekarang
   menjadi catatan realisasi. Ini keputusan yang benar dan membuat alur lebih jelas.
3. **Kuota diubah artinya.** Dokumen lama (B19) belum memutuskan apakah kuota per pembukaan atau kapasitas tetap.
   Implementasi memilih **kuota = batas jumlah pengajuan aktif per sesi**, satu sesi per pembukaan ruang.
4. **Satu pengajuan diterima membatalkan pengajuan aktif lain** milik mahasiswa yang sama. Ini sesuai rencana.
5. **Pengajuan menunggu tidak otomatis ditolak saat kuota penerimaan penuh.** Implementasi menolak pengajuan
   menunggu saat **sesi ditutup**. Ini berbeda dari kalimat B12 di dokumen lama dan harus dikonfirmasi ke klien.
6. **Realisasi dipecah lintas periode** dengan `kelompok_id`; kredit masuk ke periode terlama yang masih punya sisa.
   Ini keputusan Sprint 3 yang dijalankan dengan baik.
7. **`mulai_dihitung_id`** ditambahkan setelah UAT agar aktivasi ulang kewajiban tidak menghabiskan jam baru dengan
   realisasi lama. Sayangnya aturan ini **belum diterapkan di jalur import** (lihat temuan 7).
8. **`penugasan_tertunda`** ditambahkan agar kelas tidak tersandera akun dosen nonaktif.
9. **`pengawas.nip` dibuat unik**, berbeda dari dokumen lama dan dari UAT B-10 yang masih menyatakan NIP pengawas
   boleh sama. Ini perlu diselaraskan di dokumen UAT.
10. **Admin menjadi read-only untuk realisasi.** Rencana Sprint 3 menyebut admin boleh mencatat/mengubah/menghapus
    realisasi, tetapi `KompenPolicy` dan `RuangPolicy` sekarang menolak admin. Kode dan tes konsisten dengan
    perilaku read-only; yang salah adalah dokumen rencana atau ekspektasi fitur.
11. **Halaman tambahan di luar rencana awal:** Pemantauan, laporan per sesi, laporan mahasiswa, pratinjau sebelum
    unduh, galeri publik dari foto bukti asli, dan profil lengkap semua peran.
12. **Perbaikan parser PDF sudah di-commit.** Commit `dafc42f` memperkuat validasi import (termasuk pemeriksaan
    Total SIA, duplikat NIM, dan nama master). Uji unit bertambah; fixture PDF tetap tidak dilacak git.
13. **Jumlah tes naik jauh dari dokumen lama:** dokumen menyebut 184 atau 223 tes; kenyataan **303 tes, 1.300 asersi**.

### 3.3 Yang direncanakan tetapi belum ada

- Laporan global admin dan ekspor per status/pengawas (Sprint 5).
- Tabel `pengaturan` untuk informasi umum.
- Status mahasiswa lulus/cuti/DO (B34).
- Bentuk resmi Form Kompensasi dan laporan (B35); yang ada masih versi sederhana.
- Reset password staf lewat email sungguhan (SMTP kampus belum disiapkan).
- UAT manual, keputusan hosting, backup terjadwal, dan prosedur rilis.

---

## 4. Kelebihan yang harus dipertahankan

1. **Otorisasi di server, bukan hanya menu.** Middleware `role:`, policy per model, dan query ter-scope
   (`CakupanKompen`, `CakupanRuang`) dipakai konsisten. Ini pola yang benar dan sudah diuji.
2. **Satu sumber hitungan.** `KompenHitung` menjadi satu-satunya tempat menghitung wajib/terlaksana/sisa/status;
   `AlokasiPeriode` menjadi satu-satunya tempat membagi kredit ke periode. Ini mengurangi angka yang berbeda antar
   halaman.
3. **Transaksi dan penguncian baris** dipakai pada realisasi, penerimaan pengajuan, penutupan sesi, import, dan
   perubahan kewajiban. Untuk aplikasi satu server MySQL, ini sudah tepat.
4. **Import PDF transparan dan aman.** Pratinjau disimpan di cache dengan token milik pengimpor, simpan hanya sekali,
   seluruh import satu transaksi, galat tidak membocorkan detail internal, dan CSV galat difilter dari injeksi rumus.
5. **Penanganan file unggahan rapi.** Bukti realisasi disimpan di disk privat, nama acak, isi diperiksa
   `getimagesize`, dan akses foto lewat rute ber-policy. Ini lebih baik dari sekadar cek ekstensi.
6. **Login dan sesi cukup serius.** Pesan gagal umum, hash dummy untuk menyamakan waktu, rate limit per akun+IP,
   sesi diregenerasi setelah login, akun nonaktif diputus, dan ganti password memutar ID sesi.
7. **Jejak audit dan soft delete** ada untuk perubahan jam, pembatalan, realisasi, import, profil, dan reset password.
8. **Tampilan responsif dan konsisten.** Dokumen proyek mencatat pengujian 360–1920px; struktur CSS/JS dipisah dan
   komentar kode berbahasa Indonesia sehingga mudah dirawat.
9. **Tes otomatis luas.** 303 tes/1.300 asersi lulus di mesin ini, mencakup otorisasi, perhitungan, import,
   pengajuan, realisasi, laporan, dan Excel.
10. **Repositori bersih dari rahasia dan data besar.** `.env`, `vendor`, `node_modules`, `public/build`, PDF contoh,
    dan dump database tidak dilacak git.

---

## 5. Temuan

Urutan: paling berbahaya dulu. Setiap temuan menyebut lokasi, kasus nyata, dampak, dan perbaikan terkecil.

### 1. [P0] Nama folder view `Kompen` berbeda huruf dengan pemanggilan `kompen.*` — halaman akan 500 di Linux

- **Lokasi:** `resources/views/Kompen/` (16 berkas, huruf K besar) vs
  `app/Http/Controllers/Kompen/DataKompenController.php:61,159`,
  `ImportKompenController.php:51,149,231,264`,
  `PemantauanController.php:56,110`,
  `PratinjauUnduhanController.php:44,68`,
  `ProgresMahasiswaController.php:75`.
- **Kasus:** Di Windows nama folder tidak peka huruf besar/kecil, jadi tes dan aplikasi lokal lolos. Di Linux,
  `view('kompen.index')` mencari `resources/views/kompen/index.blade.php`, tidak menemukannya, lalu melempar
  `InvalidArgumentException: View [kompen.index] not found`. Semua halaman Data Kompen, Import PDF, Pemantauan,
  detail mahasiswa, dan pratinjau unduhan ikut gagal. `@include('kompen._aksi')` di dalam view juga terkena.
- **Dampak:** Blocker deploy paling serius. CI Ubuntu di `.github/workflows/uji.yml` seharusnya menangkap ini, tetapi
  belum tentu pernah dijalankan pada repo yang di-push.
- **Perbaikan:** Samakan semuanya ke huruf kecil. Di Windows, rename case-only butuh dua langkah:
  `git mv resources/views/Kompen resources/views/kompen-tmp`
  lalu `git mv resources/views/kompen-tmp resources/views/kompen`.
  Setelah itu jalankan ulang `php artisan view:cache` dan tes di Linux/CI. Alternatifnya, ubah semua pemanggilan
  menjadi `Kompen.*`, tetapi konvensi folder Laravel sebaiknya huruf kecil.

### 2. [P0] Dependensi PHP punya CVE high/medium yang sudah ada perbaikannya

- **Lokasi:** `composer.lock`; hasil `composer audit --locked` keluar dengan kode 1.
- **Bukti versi terpasang dan yang terkena:**
  - `laravel/framework 12.70.1`: CVE high **DoS lewat body JSON yang dibuat khusus** (diperbaiki pada 12.74.0) dan
    CVE medium **bypass validasi kunci array kosong** (diperbaiki pada 12.73.0).
  - `symfony/routing 7.4.21`, `symfony/http-foundation 7.4.21`, `symfony/http-kernel 7.4.21`,
    `symfony/mime 7.4.19`, `symfony/mailer 7.4.19`, `symfony/yaml 7.4.21`: beberapa advisory, termasuk
    `UrlGenerator` yang bisa diarahkan ke host lain dan bypass aturan path/HEAD.
- **Dampak:** Aplikasi yang menangani input pengguna dan URL absolut (reset password, aset, notifikasi) berisiko.
  CVE DoS JSON bisa membuat worker sibuk; CVE validasi bisa membuat aturan `array` tidak sesuai harapan.
- **Perbaikan:** `composer update "laravel/framework" "symfony/*" --with-all-dependencies`, lalu `composer audit`
  sampai bersih, lalu `php artisan test`. Jangan hanya menaikkan `composer.json` tanpa memperbarui lock.
- **Catatan:** `npm audit --omit=dev` menghasilkan 0 kerentanan; masalah ada di sisi PHP.

### 3. [P0] Seeder membuat 42 akun staf aktif dengan password awal yang sama, lengkap dengan data pribadi asli

- **Lokasi:** `database/seeders/DatabaseSeeder.php:15-18` memanggil `DataMasterSeeder`;
  `database/seeders/DataMasterSeeder.php:71-147` berisi daftar dosen/pengawas dan 42 alamat `@polbeng.ac.id`;
  `config/sipkom.php:19` memberi password awal bawaan `12345678`.
- **Kasus:** README menyarankan `php artisan migrate --seed`. Di server baru, perintah itu membuat admin, 33 dosen,
  dan 9 pengawas dengan password yang sama dan `must_change_password = true`. Penanda itu hanya memunculkan popup;
  pengguna tetap bisa menekan "Nanti" dan memakai password awal seterusnya.
- **Dampak:** Siapa pun yang tahu email staf bisa mencoba password awal. Data nama, NIP, dan email asli juga masuk
  ke repositori. Ini masalah keamanan dan privasi, bukan sekadar data demo.
- **Perbaikan:** Pisahkan seeder demo dari produksi:
  - Produksi: `php artisan migrate --force` **tanpa** `--seed`, lalu buat satu admin dengan password acak.
  - Atau jadikan `DataMasterSeeder` khusus `APP_ENV=local/testing` dan jangan pernah dipanggil di produksi.
  - Paksa ganti password di server (middleware atau cek `must_change_password` pada semua route selain halaman ganti
  password/profil/logout), bukan hanya popup.
  - Ganti `SIPKOM_PASSWORD_AWAL` sebelum instalasi dan pertimbangkan menghapus data pribadi staf dari repo.

### 4. [P0] Reset password staf oleh admin tidak memutus sesi dan cookie "ingat saya"

- **Lokasi:** `app/Http/Controllers/Admin/KelolaAkunController.php:203-217` (reset admin) dan
  `app/Http/Controllers/AkunController.php:48-64` (ganti password sendiri).
- **Bandingkan dengan yang sudah benar:** `app/Http/Controllers/Kompen/ResetPasswordMahasiswaController.php:42-53`
  menghapus semua baris `sessions` milik akun dan memutar `remember_token`.
- **Kasus:** Admin me-reset password dosen yang akunnya dicurigai bocor. Password di database berubah, tetapi sesi
  browser lain tetap hidup. Lebih buruk, bila akun pernah login dengan "Ingat saya", cookie remember lama masih
  bisa membuat sesi baru karena `remember_token` tidak diubah. Untuk ganti password sendiri, sesi lain dihapus,
  tetapi cookie remember juga tidak diputar.
- **Dampak:** Reset password tidak benar-benar mengeluarkan penyerang dari akun. Ini melanggar prinsip di dokumen
  9.4 dan 6.3.
- **Perbaikan:** Buat satu helper `PutuskanAksesAkun::semuaSesi(User $user)` yang mengosongkan `remember_token`,
  menghapus baris `sessions`, dan dipakai oleh reset staf, reset mahasiswa, serta ganti password sendiri. Tambahkan
  tes: setelah reset, cookie remember lama tidak bisa dipakai dan sesi lama hilang.

### 5. [P0] Request ubah realisasi bisa memindahkan catatan ke mahasiswa/ruang lain

- **Lokasi:** `app/Http/Requests/Pengawas/RealisasiRequest.php:22-38` hanya memeriksa policy pada **kelompok lama**;
  `app/Services/Realisasi/RealisasiService.php:108-171` memakai `mahasiswa`/`ruang` dari input dan
  `pastikanPengajuan(..., false)` mengizinkan `pengajuan_id` kosong; `RealisasiController.php:50-68` meneruskan
  input itu apa adanya.
- **Kasus:** Pengawas ruang A membuka request ubah realisasi miliknya sendiri (jadi policy `update` pada kelompok
  lama lolos), lalu mengirim `mahasiswa_id` mahasiswa B dan `ruang_id` ruang C, tanpa `pengajuan_id`. Validasi
  `exists` lolos, `pastikanPengajuan(null)` tidak melakukan apa-apa, dan service membuat ulang baris realisasi
  untuk mahasiswa B di ruang C. Foto bukti lama ikut kelompok itu, sehingga bisa berpindah akses.
- **Dampak:** Integritas data rusak: jam mahasiswa lain bisa bertambah/berkurang, laporan ruang lain berubah, dan
  bukti bisa terlihat oleh pihak yang tidak semestinya. Pelakunya pengawas, bukan admin.
- **Perbaikan:** Saat `ubah`, jangan izinkan `mahasiswa_id`/`ruang_id` berubah; kunci ke nilai baris lama. Bila
  memang perlu, periksa `can('catatRealisasi', Ruang::find(input('ruang_id')))` dan pastikan mahasiswa itu punya
  pengajuan diterima di ruang tersebut. Tambahkan tes: pengawas ruang A mengirim `ruang_id` ruang B harus 403/422.

### 6. [P1] Mahasiswa dengan sisa 0 tetap bisa mengajukan lewat POST langsung

- **Lokasi:** `app/Services/Pengajuan/PengajuanService.php:93-151` tidak memeriksa
  `KompenHitung::ringkasan($mahasiswa)['sisa']`; `app/Http/Controllers/Mahasiswa/LokasiKompenController.php:86-105`
  juga tidak. Pencegahan hanya di tampilan `resources/views/mahasiswa/lokasi.blade.php:53` yang menampilkan pesan
  saat sisa 0.
- **Kasus:** Mahasiswa sudah selesai (sisa 0) mengirim POST `/lokasi-kompen/{sesi}/ajukan` langsung dengan alat uji
  atau curl. Server hanya memeriksa sesi terbuka, kuota, dan maksimal 2 pengajuan aktif. Pengajuan tetap dibuat,
  memakan kuota mahasiswa lain, dan bisa diterima pengawas; realisasi kemudian ditolak karena sisa 0.
- **Dampak:** Melanggar aturan B10 yang secara eksplisit menyebut "dicek ulang di server", mengacaukan kuota, dan
  menciptakan pengajuan yang tidak bisa diselesaikan.
- **Perbaikan:** Di dalam transaksi `ajukan`, panggil `KompenHitung::ringkasan($mahasiswa)` dan tolak bila
  `sisa <= 0` atau status bukan `belum_mulai`/`berjalan`. Tambahkan tes POST langsung untuk mahasiswa selesai.
  Sekalian tambahkan penguncian untuk batas 2 pengajuan aktif; saat ini dua request ke sesi berbeda bisa lolos
  bersamaan karena yang dikunci hanya baris sesi masing-masing.

### 7. [P1] Import yang mengaktifkan kembali kewajiban tidak mengatur `mulai_dihitung_id`

- **Lokasi:** `app/Services/Impor/ImportKompenService.php:222-248` menghapus `dibatalkan_pada` tanpa mengisi
  `mulai_dihitung_id`; `app/Http/Controllers/Kompen/KewajibanKompenController.php:41-57` sudah benar untuk jalur
  manual; `tests/Feature/KewajibanAktivasiTest.php:24-52` membuktikan aturan "aktivasi ulang dihitung dari 0".
- **Kasus:** Mahasiswa punya kewajiban 16 jam, sudah 8 jam terlaksana, lalu dosen membatalkan karena salah input.
  Berkas PDF baru diimpor dan baris yang dibatalkan diaktifkan kembali. Karena `mulai_dihitung_id` tetap kosong,
  `KompenHitung` menghitung 8 jam lama, sehingga sisa langsung 8 dari 8 (atau bahkan 0 bila jam baru lebih kecil).
  Aktivasi lewat tombol manual tidak begini; jadi hasil berbeda tergantung jalur.
- **Dampak:** Data jam mahasiswa salah setelah import ulang, dan dosen wali tidak punya cara mudah mengetahui
  mengapa angkanya berbeda.
- **Perbaikan:** Sebelum mengosongkan pembatalan, isi `mulai_dihitung_id` dengan `MAX(kompen.id)` mahasiswa itu
  (sama seperti jalur manual), atau ekstrak helper yang dipakai kedua jalur. Tambahkan tes import untuk skenario
  batal + realisasi lama + import ulang.

### 8. [P1] Laporan per ruang bisa memuat baris realisasi yang tidak tervalidasi

- **Lokasi:** `app/Http/Controllers/Pengawas/LaporanRuangController.php:61-67` mengambil semua `Kompen` di ruang,
  hanya menyaring `status = selesai` bila pengguna memilih filter itu. Saat filter "semua" (bawaan), baris
  `menunggu`/`ditolak` atau baris `selesai` tanpa `divalidasi_pada` ikut masuk PDF. Mesin jam hanya menghitung
  `Kompen::tervalidasi()` (`app/Models/Kompen.php:72-75`).
- **Kasus:** Ada data lama atau data yang dibuat sebelum alur validasi (mis. baris `selesai` dengan
  `divalidasi_pada` kosong). PDF laporan per ruang menampilkan jam yang tidak dihitung di Data Kompen, sehingga
  laporan resmi dan layar berbeda.
- **Dampak:** Laporan PDF bisa dipakai sebagai bukti resmi, jadi selisih angka adalah masalah serius.
- **Perbaikan:** Pakai `->tervalidasi()` (atau `where('status','selesai')->whereNotNull('divalidasi_pada')`) pada
  query laporan. Tambahkan tes dengan satu baris `divalidasi_pada = null` dan pastikan tidak muncul di PDF.

### 9. [P1, keputusan privasi] Halaman publik menampilkan seluruh nama mahasiswa berkompensasi, tanpa batas 3 huruf/10 hasil

- **Lokasi:** `app/Http/Controllers/HalamanPublikController.php:58-118`; rute `routes/web.php:41`.
- **Kasus:** Siapa pun membuka `/data-kompensasi` tanpa login dan langsung melihat daftar seluruh mahasiswa
  periode aktif: nama lengkap, kelas, prodi, jam wajib, terlaksana, dan sisa. NIM disamarkan, tetapi nama tidak.
  Pencarian menerima satu huruf dan menampilkan semua yang cocok, serta tidak ada throttle. Rencana B31 meminta
  minimal 3 karakter, maksimal 10 hasil, dan pembatasan laju.
- **Dampak:** Data pribadi dan kondisi akademik (alpa/kompensasi) terbuka untuk publik dan mudah di-scrape.
  Kebijakan privasi kampus mungkin menolak ini saat UAT.
- **Perbaikan:** Putuskan bersama klien: (a) tampilkan agregat/statistik saja, (b) wajib login untuk daftar nama,
  atau (c) pertahankan halaman tetapi terapkan minimal 3 karakter, maksimal 10 hasil, NIM disamarkan, dan throttle.
  Jika tetap publik, tambahkan `throttle` dan pertimbangkan menyembunyikan nama menjadi inisial.

### 10. [P1] Lupa password membocorkan keberadaan akun dan perannya

- **Lokasi:** `app/Http/Controllers/LupaPasswordController.php:45-62`.
- **Kasus:** Email/NIM yang tidak terdaftar mendapat pesan "tidak ditemukan"; akun nonaktif mendapat pesan khusus;
  mahasiswa mendapat pesan "akun mahasiswa tidak memakai reset lewat email". Login sudah memakai pesan umum,
  tetapi endpoint ini membocorkan informasi yang sama.
- **Dampak:** Penyerang bisa memetakan akun kampus (dosen, pengawas, mahasiswa) dan status aktifnya. Melanggar
  prinsip 9.4 "jangan membocorkan keberadaan akun".
- **Perbaikan:** Selalu balas dengan pesan umum "Jika akun terdaftar dan memakai email, tautan sudah dikirim."
  Kirim email hanya bila akun memenuhi syarat, tanpa mengubah pesan respons. Pesan khusus untuk mahasiswa bisa
  tetap ditampilkan sebagai halaman bantuan tanpa menyebut apakah NIM tertentu terdaftar.

### 11. [P1] Aktivasi periode rawan balapan, dan identitas periode aktif bisa diubah setelah punya data

- **Lokasi:** `app/Http/Controllers/Admin/PeriodeController.php:126-148` dan `178-196` (tidak ada `lockForUpdate`
  atau kunci unik "hanya satu aktif"); `153-173` mengizinkan perubahan `tahun_ajaran`/`semester`.
- **Kasus:** Dua admin menekan "Aktifkan" pada dua periode berbeda hampir bersamaan. Keduanya membaca "tidak ada
  periode aktif" atau saling menimpa, dan hasil akhirnya bisa dua baris `aktif = true`. `Periode::yangAktif()`
  hanya mengambil `first()`, jadi statistik, filter, dan penyalinan penugasan memakai periode yang tidak pasti.
  Kasus kedua: periode aktif 2025/2026 genap sudah punya data kompensasi, lalu admin mengubahnya menjadi
  2026/2027 ganjil. Semua data lama ikut berlabel periode baru, dan semester kelas berubah.
- **Dampak:** Data akademik dan laporan bisa menunjuk periode yang salah.
- **Perbaikan:** Kunci baris periode yang sedang aktif di dalam transaksi; pertimbangkan indeks unik parsial/kolom
  `aktif` yang dijamin database. Tolak perubahan `tahun_ajaran`/`semester` bila periode sudah punya
  `jumlah_kompen`, atau minta konfirmasi khusus dan catat di log.

### 12. [P2] Admin tidak bisa mencatat realisasi, berbeda dari rencana Sprint 3

- **Lokasi:** `app/Policies/KompenPolicy.php:57-74` (`bolehKelola` hanya `pengawas`) dan
  `app/Policies/RuangPolicy.php:42-45` (`catatRealisasi` hanya `pengawas`). Rute pengawas tetap memasukkan admin
  (`routes/web.php:114`), sehingga admin bisa membuka halaman tetapi tombol aksi akan 403.
- **Bandingkan:** keputusan rencana Sprint 3 butir 7: "Admin ikut boleh catat/ubah/hapus realisasi di semua ruang."
- **Dampak:** Ekspektasi fitur dan kode tidak sama. Bisa menjadi temuan UAT ("admin tidak bisa mencatat") atau
  justru keputusan baru yang belum didokumentasikan.
- **Perbaikan:** Pilih satu: (a) ubah policy agar admin boleh, atau (b) perbarui dokumen rencana/UAT dan jelaskan
  bahwa admin hanya melihat. Jangan biarkan rute, policy, dan komentar `RealisasiService.php:50` saling bertentangan.

### 13. [P2] Dua aturan pengajuan berbeda dari rencana lama

- **Lokasi:** `app/Services/Pengajuan/PengajuanService.php:118-131` (tidak ada larangan mengajukan lagi pada hari
  yang sama setelah ditolak) dan `287-309` (pengajuan menunggu baru ditolak saat sesi ditutup).
- **Kasus:** (a) Rencana B14: mahasiswa yang ditolak boleh mengajukan lagi ke ruang yang sama **mulai hari
  berikutnya**. Kode saat ini mengizinkan pengajuan ulang segera setelah ditolak. (b) Rencana B12: saat jumlah
  mahasiswa diterima mencapai kuota, pengajuan menunggu lain di ruang itu otomatis ditolak. Kode saat ini
  membiarkannya menunggu sampai pengawas menutup sesi; bila pengawas lupa menutup, mahasiswa menunggu sampai
  kedaluwarsa 3 hari.
- **Dampak:** Bukan crash, tetapi perilaku berbeda dari kesepakatan dan bisa membingungkan mahasiswa/pengawas.
- **Perbaikan:** Konfirmasi ke klien. Jika mengikuti rencana, tambahkan cek tanggal penolakan terakhir dan tolak
  pengajuan menunggu lain saat penerimaan mencapai kuota. Jika keputusan baru dipertahankan, catat di dokumen
  konteks/UAT.

### 14. [P2] Uji parser/import tidak berjalan di clone bersih atau CI

- **Lokasi:** `.gitignore:53` mengabaikan `*.pdf`; `tests/Fixtures` tidak dilacak (`git ls-files tests/Fixtures`
  kosong). `tests/Unit/PdfSiakadParserTest.php:14-17,126-129`, `tests/Feature/ImportKepemilikanTest.php` dan
  `ImportKompenServiceTest` memakai `markTestSkipped` bila PDF tidak ada.
- **Kasus:** Clone baru atau CI Ubuntu tidak punya `laporan-evaluasi.pdf`, sehingga tes parser, import, dan
  periode-otomatis **dilewati**. Perubahan parser terbaru sudah di-commit, tetapi fixture PDF tetap tidak dilacak
  sehingga tes parser tetap tidak berjalan di CI/clone bersih.
- **Dampak:** Regresi parser PDF paling berisiko justru tidak terlindungi saat rilis.
- **Perbaikan:** Buat fixture PDF sintetis (tanpa data mahasiswa asli) yang cukup untuk menguji format kolom,
  atau simpan fixture asli di storage privat CI dengan akses terbatas. Jangan hanya mengandalkan mesin lokal.

### 15. [P2] Form PDF publik tanpa batas laju, dan halaman data publik tanpa throttle

- **Lokasi:** `routes/web.php:47-50` (form publik, komentar menyebut "tanpa batas unduhan" atas permintaan klien)
  dan `routes/web.php:41` (data publik). `FormKompensasiController.php:56-69` membuat PDF setiap permintaan.
- **Kasus:** Siapa pun bisa memanggil `/form-kompensasi/{id}` berulang kali. Setiap panggilan memuat DOM PDF dan
  data mahasiswa. Dengan ID berurutan, ini juga bisa dipakai untuk memanen form mahasiswa yang sudah selesai.
- **Dampak:** Beban CPU/memori server naik dan biaya hosting membengkak; privasi form yang sudah selesai tetap
  terbuka. Ini keputusan klien, jadi jangan diubah tanpa persetujuan.
- **Perbaikan:** Pertahankan "tanpa batas" untuk pengguna wajar, tetapi tambahkan throttle per IP (mis. 30/menit),
  cache PDF selesai per mahasiswa, dan monitoring. Untuk data publik, tambahkan throttle dan batas hasil.

### 16. [P2] Beberapa daftar memuat seluruh tabel ke memori, dan `Kelas::label` memicu query per baris

- **Lokasi:** `app/Http/Controllers/Kompen/DataKompenController.php:92-103` memuat semua `JumlahKompen` dalam
  cakupan lalu memaginasi di PHP; `PengawasanController.php:62-72,134-140` memuat semua pengajuan diterima dan
  semua realisasi; `Kelas.php:34-47` menjalankan query periode aktif setiap kali accessor `semester`/`label`
  dipanggil, dan dipakai per baris di `PengawasanController.php:96` serta view terkait.
- **Kasus:** Jurusan dengan 2.000 mahasiswa dan riwayat beberapa periode bisa memuat puluhan ribu baris per
  request. N+1 `Kelas::label` menambah satu query per baris (25 baris = 25 query). Saat pembukaan kompensasi,
  banyak pengguna membuka halaman bersamaan.
- **Dampak:** Halaman melambat dan memori naik. Masih wajar untuk ratusan baris, tetapi tidak nyaman untuk
  ribuan.
- **Perbaikan:** Pindahkan filter/pagination ke query database, gunakan `with`/`withCount` dan `SemesterHelper`
  dengan periode yang sudah diketahui (bukan accessor yang query ulang). Ini perbaikan bertahap, bukan blocker
  untuk data awal.

### 17. [P3, lean] Build Vite/Tailwind tidak dipakai oleh tampilan, dan aset tidak konsisten di-cache

- **Lokasi:** `vite.config.js:5-11` membangun `resources/css/app.css` dan `resources/js/app.js`;
  `resources/css/app.css` hanya 390 byte, `resources/js/app.js` 22 byte. Layout justru memuat
  `public/css/app.css` dan `public/js/app.js` langsung (`resources/views/layouts/app.blade.php:17,45-53`).
  `public/build` diabaikan git.
- **Dampak:** `npm run build` dan dependensi Tailwind menjadi beban tanpa manfaat untuk UI saat ini. Selain itu,
  hanya `app.js` yang memakai `?v=filemtime`; CSS/JS halaman lain tidak punya versi, sehingga setelah deploy
  browser bisa memakai CSS/JS lama.
- **Perbaikan:** Pilih salah satu: hapus Vite/Tailwind dan build, atau pindahkan aset ke `@vite`. Tambahkan
  cache-busting (`filemtime`) untuk semua CSS/JS halaman, dan atur header cache jangka panjang untuk aset
  ber-hash.

### 18. [P3] Dokumen proyek sudah tertinggal dari kode

- **Lokasi:** `Konteks/SIPKOM_Ringkasan_Serah_Terima.md` menyebut 184 tes; `Konteks/SIPKOM_Catatan_Lanjutan_Sesi.md`
  menyebut 223; kenyataan 315. `Konteks/SIPKOM_Daftar_Periksa_UAT.md` B-10 masih menyatakan NIP pengawas boleh
  sama, padahal migrasi `pengawas.nip` unik. Rencana menyebut Laravel 11, kenyataan Laravel 12. Rencana Sprint 3
  menyebut admin boleh mencatat realisasi, kode saat audit read-only.
- **Dampak:** Penguji UAT dan pengembang berikutnya bisa menguji perilaku yang salah atau mengira fitur belum
  selesai. Ini bukan bug runtime, tetapi memperlambat serah terima.
- **Perbaikan:** Perbarui dokumen status, jumlah tes, versi framework, aturan NIP, dan keputusan admin realisasi.
  Catat juga bahwa perbaikan parser PDF sudah masuk commit `dafc42f` dan rename folder view masuk `464d539`.
- **Status 4 Desember 2026:** selesai di dokumen lokal. Ringkasan memakai Laravel 12 dan 315 tes, Catatan Lanjutan
  diperbarui, UAT B-10 kini mengharapkan penolakan, dan rencana Sprint 3 diberi catatan bahwa keputusan admin
  realisasi belum final. `Konteks/` di-ignore git, jadi perubahan ini tidak ikut commit.

---

## 6. Checklist sebelum deploy

Ini bukan temuan kode, tetapi wajib dikerjakan di server:

- [ ] Jalankan tes di **Linux/CI**, bukan hanya Windows.
- [ ] Update Composer dan pastikan `composer audit` bersih.
- [ ] `.env` produksi: `APP_ENV=production`, `APP_DEBUG=false`, `APP_URL=https://...`, koneksi DB produksi,
  `SESSION_SECURE_COOKIE=true`, `SESSION_ENCRYPT` sesuai kebutuhan, `MAIL_MAILER=smtp` yang benar.
- [ ] Jangan jalankan `--seed` di produksi; buat admin dengan password kuat dan paksa ganti password.
- [ ] `php artisan migrate --force` (setelah backup), bukan `migrate:fresh`.
- [ ] `php artisan storage:link`, izin tulis `storage/` dan `bootstrap/cache/`, document root ke `public/`.
- [ ] Jalankan scheduler (`php artisan schedule:run` tiap menit lewat cron, atau `schedule:work`) agar
  `pengajuan:kedaluwarsa` berjalan.
- [ ] Backup database terjadwal dan **uji restore** sekali.
- [ ] Aktifkan HTTPS; cookie sesi `Secure`; pertimbangkan HSTS.
- [ ] Set `SIPKOM_PASSWORD_AWAL` yang kuat untuk instalasi baru; semua akun staf lama harus mengganti password.
- [ ] `php artisan optimize` (config/route/view cache) setelah `.env` final; ulangi setelah deploy berikutnya.
- [ ] Siapkan SMTP kampus dan uji satu email reset password sungguhan.
- [ ] Jalankan UAT manual dari `Konteks/SIPKOM_Daftar_Periksa_UAT.md`, minimal bagian P0: login/otorisasi,
  import, pengajuan, realisasi, unduhan PDF/Excel.
- [ ] Pantau `storage/logs/laravel.log`, error 500, dan waktu respons setelah rilis.

---

## 7. Pemeriksaan yang saya jalankan

| Pemeriksaan | Hasil |
|---|---|
| `php artisan test --fail-on-skipped` | **315 lulus, 1.411 asersi**, sekitar 78 detik (setelah perbaikan #13–#17) |
| `composer audit --locked` | **gagal (kode 1)**, ada advisory high/medium (lihat temuan 2) |
| Pemuatan aset CSS/JS | semua memakai `aset()` dengan `?v=filemtime`; tidak ada build frontend (setelah #17) |
| `composer validate --no-check-publish` | valid |
| `php artisan view:cache` | berhasil (di Windows) |
| `php artisan config:cache` / `route:cache` | berhasil |
| `php artisan route:list --except-vendor` | 101 rute, tidak ada error |
| `php artisan schedule:list` | `pengajuan:kedaluwarsa` tiap jam |
| `php artisan migrate:status` | semua migrasi `Ran` |
| Pemeriksaan nama view/include/aset secara eksak | semua cocok **kecuali** folder `Kompen` (temuan 1) |
| `git status` | rename folder view **staged**; parser/import sudah di-commit di `dafc42f`; dokumen ini untracked |

---

## 8. Yang tidak saya periksa / batas analisis

- Saya **tidak** menjalankan Dusk atau browser nyata; analisis UI didasarkan pada kode dan dokumen pengujian.
- Saya **tidak** menjalankan aplikasi di Linux atau server produksi; temuan case-sensitive disimpulkan dari nama
  berkas/folder dan perilaku filesystem, bukan dari reproduksi runtime.
- Saya **tidak** menguji SMTP, hosting, backup/restore, atau beban ribuan pengguna bersamaan.
- Saya **tidak** membaca setiap baris Blade/CSS/JS; fokus pada alur data, otorisasi, perhitungan, dan deploy.
- Saya **tidak** melakukan penetration test penuh; temuan keamanan berasal dari pembacaan kode dan audit dependensi.
- Saya **tidak** mengubah kode. Semua perbaikan di atas masih berupa rekomendasi.

---

## 9. Kesimpulan

SIPKOM sudah jauh lebih matang daripada dokumen rencana awalnya: empat peran, import PDF, pengajuan, realisasi,
laporan, notifikasi, dan tampilan responsif sudah ada; 303 tes lulus; pola otorisasi dan transaksi cukup disiplin.
Kekurangan terbesarnya bukan pada fitur, melainkan pada **kesiapan produksi**: portabilitas nama file Linux,
dependensi yang sudah punya CVE, akun seeder dengan password bersama, pencabutan sesi yang belum tuntas, dan
beberapa aturan bisnis yang hanya dijaga di tampilan.

Urutan kerja yang saya sarankan:

1. Perbaiki temuan **1–8** dan jalankan ulang seluruh tes di Linux/CI.
2. Siapkan `.env` produksi dan checklist deploy; jangan pakai seeder data asli.
3. Lakukan UAT manual P0 dengan data salinan, lalu perbaiki temuan 9–15 sesuai keputusan klien.
4. Baru pertimbangkan rilis terbatas. Sprint 5 (laporan global, pengaturan, UAT akhir) bisa menjadi rilis berikutnya
   bila klien menerima cakupan saat ini.
