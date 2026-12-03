# Penguatan Akurasi Import PDF SIAKAD — Desain

**Tanggal:** 2026-12-03
**Keputusan:** Opsi A — tetap memakai `smalot/pdfparser`, tanpa Python/binary eksternal, cocok untuk shared hosting.

## Tujuan

Mengurangi risiko data salah masuk dari import PDF: NIM, nama, nilai A, SP, identitas kelas, dan periode.

## Batasan

- Shared hosting: tidak boleh bergantung pada `exec`, Python, `pdftotext`, `mutool`, atau OCR lokal.
- Tidak menambah dependency baru.
- PDF berisi data pribadi; tidak boleh dikirim ke layanan eksternal.
- Perubahan harus tetap kompatibel dengan format PDF yang sudah ada dan test yang lulus.

## Keputusan Desain

1. **Checksum nilai** — parser membaca `A` dan `Total SIA`; validator menolak baris jika keduanya berbeda. Ini memanfaatkan invariant yang terbukti pada 179 baris sampel: `A = Total SIA = Total Evaluasi`.
2. **Duplikat NIM global** — pindai seluruh file sebelum validasi; semua kemunculan NIM ganda ditolak, bukan hanya kemunculan kedua dalam satu blok.
3. **Kalibrasi per halaman** — lebar digit disimpan bersama fragmen tiap halaman dan dipakai saat halaman itu diproses, bukan lebar halaman terakhir.
4. **Batas kolom** — kolom S/I/A/Total dipetakan memakai titik tengah antar-header, bukan “pusat terdekat” dengan offset tetap.
5. **Semester rentang** — nilai seperti `1 - 6` tidak lagi dipaksa menjadi `1`; menjadi `null` agar tidak menyesatkan validasi.
6. **Periode tidak cocok** — jika `id_semester` terbaca dan tidak sama dengan periode terpilih, seluruh blok ditolak.
7. **Nama master tidak ditimpa** — nama mahasiswa lama yang sudah terisi dipertahankan; perbedaan nama menjadi peringatan.
8. **Mahasiswa/akun baru** — baris baru menjadi kuning dengan pesan “akan dibuat”, bukan hijau tanpa peringatan.

## Non-goals

- OCR untuk PDF hasil pindai.
- Penggantian parser dengan PyMuPDF/pdftotext.
- API eksternal/LLM.
- Edit baris di halaman pratinjau.

## Kriteria Penerimaan

- Semua test parser dan import yang ada tetap lulus.
- Baris dengan `A != Total SIA` ditolak.
- NIM yang muncul di dua blok ditolak di kedua kemunculan.
- Import dengan periode yang tidak sesuai `id_semester` tidak menyimpan apa pun.
- Nama master yang sudah ada tidak berubah karena perbedaan nama di PDF.
- `semester` untuk nilai rentang menjadi `null`.
- Parsing 5 PDF contoh tetap menghasilkan NIM/nama/A/SP yang sama seperti sebelumnya.
