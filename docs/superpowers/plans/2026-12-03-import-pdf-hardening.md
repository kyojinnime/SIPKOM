# Penguatan Akurasi Import PDF SIAKAD — Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [x]`) syntax for tracking.

**Goal:** Menutup celah data salah pada import PDF SIAKAD tanpa dependency baru, cocok untuk shared hosting.

**Architecture:** Parser `smalot/pdfparser` tetap menjadi pembaca utama. Outputnya diperkaya dengan `total_sia`; validator menolak baris yang tidak konsisten, duplikat NIM global, dan periode yang tidak cocok. Penyimpanan tidak lagi menimpa nama master.

**Tech Stack:** PHP 8, Laravel, `smalot/pdfparser` v2.13, PHPUnit.

**Spec:** `docs/superpowers/specs/2026-12-03-import-pdf-hardening-design.md`

## Global Constraints

- Tanpa Python, `exec`, `pdftotext`, OCR, atau layanan eksternal.
- Tidak menambah dependency Composer.
- Format output `parse()` yang lama tetap kompatibel; penambahan field boleh.
- Semua test parser/import yang ada harus lulus.

## Review Focus

- PDF dengan `A` dan `Total SIA` berbeda: harus ditolak, bukan disimpan diam-diam.
- NIM sama di dua blok: kedua baris harus ditolak.
- PDF dengan `id_semester` berbeda dari periode terpilih: tidak ada data tersimpan.
- Nama master yang sudah benar: tidak boleh berubah karena PDF.
- PDF dengan `Semester : 1 - 6`: semester harus `null`, bukan `1`.

---

### Task 1: Parser — kalibrasi per halaman, `total_sia`, pemetaan kolom

**Files:**
- Modify: `app/Services/Impor/PdfSiakadParser.php`
- Test: `tests/Unit/PdfSiakadParserTest.php`

**Interfaces:**
- Produces: setiap baris hasil `parse()` memiliki `nim`, `nama`, `a`, `total_sia`, `sp`.

- [x] **Step 1: Ubah penyimpanan halaman agar membawa lebar digit/titik**

`parse()` menyimpan `['frag' => ..., 'lebarDigit' => ..., 'lebarTitik' => ...]`; sebelum `bacaBaris()` set `$this->lebarDigit`/`$this->lebarTitik` dari halaman itu.

- [x] **Step 2: Tambah `total_sia` ke keluaran baris**

`bacaBaris()` mengisi `total_sia` dari `$nilai['TOTAL']`.

- [x] **Step 3: Ganti pemilihan kolom “pusat terdekat” dengan batas midpoint**

Gunakan urutan `S, I, A, TOTAL`; batas tiap kolom = titik tengah dengan kolom tetangga; rentang luar memakai `$kiri`/`$kanan`.

- [x] **Step 4: Tangani semester rentang**

Nilai `Semester` hanya diterima sebagai angka utuh; `1 - 6` menjadi `null`.

- [x] **Step 5: Test**

Tambahkan assertion `total_sia === a` pada kedua fixture dan test unit untuk semester rentang.

- [x] **Step 6: Jalankan test parser**

Run: `php artisan test --filter=PdfSiakadParserTest`  
Expected: PASS.

---

### Task 2: Validator — duplikat global, checksum, periode, warning baru

**Files:**
- Modify: `app/Services/Impor/ImportValidator.php`
- Test: `tests/Feature/ImportKompenServiceTest.php`

**Interfaces:**
- Consumes: `$r['total_sia']` dari Task 1.
- Produces: baris `merah` untuk `A != total_sia`, NIM ganda, dan periode tidak cocok.

- [x] **Step 1: Pindai duplikat NIM seluruh file**

Di `analisis()`, hitung kemunculan NIM dari semua `blok[].baris`; simpan `$ctx['duplikat']`; `nilaiBaris()` menolak semua kemunculan.

- [x] **Step 2: Tolak `A != Total SIA`**

Di `nilaiBaris()`, jika `total_sia` ada dan berbeda dari `a`, jadikan merah.

- [x] **Step 3: Tolak periode tidak cocok**

Jika `id_semester` ada dan berbeda dari `$harapan`, tambahkan galat ke setiap blok sehingga semua baris merah.

- [x] **Step 4: Warning nama, mahasiswa baru, akun baru**

- Nama master berbeda → kuning, “nama master tidak diubah”.
- Mahasiswa/akun baru → kuning, “akan dibuat”.

- [x] **Step 5: Test**

Tambah test: duplikat NIM dua blok, `A != total_sia`, periode tidak cocok, nama master tidak berubah.

- [x] **Step 6: Jalankan test import**

Run: `php artisan test --filter=ImportKompenServiceTest`  
Expected: PASS.

---

### Task 3: Simpan — jangan menimpa nama master

**Files:**
- Modify: `app/Services/Impor/ImportKompenService.php`
- Test: `tests/Feature/ImportKompenServiceTest.php`

- [x] **Step 1: Hanya isi nama jika nama lama kosong**

Saat `$mhs` sudah ada, update `nama_mahasiswa` hanya bila `trim(nama_lama) === ''`; perubahan kelas tetap diproses.

- [x] **Step 2: Akun baru memakai nama master**

Saat membuat `User`, gunakan `$mhs->nama_mahasiswa ?: $nama`.

- [x] **Step 3: Test**

Import ulang dengan nama PDF berbeda; assert nama master tetap.

- [x] **Step 4: Jalankan test**

Run: `php artisan test --filter=ImportKompenServiceTest`  
Expected: PASS.

---

### Task 4: Diagnostik dan verifikasi akhir

**Files:**
- Modify: `app/Console/Commands/UjiPdfSipkom.php`

- [x] **Step 1: Tampilkan Total SIA di tabel diagnostik**

Tambahkan kolom `Total SIA` pada `UjiPdfSipkom`.

- [x] **Step 2: Jalankan seluruh test import/parser**

Run: `php artisan test --filter='PdfSiakadParserTest|Import'`  
Expected: PASS.

- [x] **Step 3: Jalankan parser pada 5 PDF contoh**

Run: `php artisan sipkom:uji-pdf "<path>"` untuk tiap PDF di `Konteks/coba`; pastikan total NIM/A/SP tidak berubah.
