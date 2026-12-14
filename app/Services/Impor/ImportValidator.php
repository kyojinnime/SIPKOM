<?php

namespace App\Services\Impor;

use App\Models\DosenWali;
use App\Models\JumlahKompen;
use App\Models\Kelas;
use App\Models\Mahasiswa;
use App\Models\PenugasanDosenWali;
use App\Models\Periode;
use App\Models\Prodi;
use App\Models\RiwayatImpor;
use App\Models\User;
use App\Services\CakupanKompen;
use App\Services\KompenHitung;
use App\Services\SemesterHelper;
use Carbon\Carbon;
use Illuminate\Support\Collection;

/**
 * Memeriksa hasil PdfSiakadParser terhadap database dan aturan bisnis (bagian 2.7 dan 2.7a),
 * lalu menyusun "rencana" untuk halaman pratinjau. TIDAK menyimpan apa pun ke database.
 *
 * Warna baris: hijau = siap, kuning = siap dengan peringatan, merah = ditolak (dilewati saat simpan).
 */
class ImportValidator
{
    private const ROMAWI = [1 => 'I', 2 => 'II', 3 => 'III'];

    public function __construct(private PencocokDosen $pencocok)
    {
    }

    /** Titik masuk: susun rencana lengkap untuk satu file PDF. */
    public function analisis(array $hasil, Periode $periode, User $user, string $namaBerkas, string $hash, string $mode = 'aktif'): array
    {
        $meta = $hasil['meta'];
        /** @var Carbon|null $dicetak */
        $dicetak = $meta['dicetak_pada'];

        // Konteks yang dipakai semua blok
        $ctx = [
            'admin'   => CakupanKompen::semua($user),
            'dosen'   => CakupanKompen::dosenWali($user),   // null bila pengimpor admin
            'periode' => $periode,
            'dicetak' => $dicetak,
            'hash'    => $hash,
            'mode'    => $mode,
            'id_wali' => $meta['id_wali'],
            // Prodi dikunci dengan nama baku agar "D4 - Rekayasa ..." cocok dengan "D4 Rekayasa ..."
            'prodi'   => Prodi::all()->keyBy(fn ($p) => self::kunciProdi($p->nama_prodi)),
        ];

        // ===== Peringatan yang berlaku untuk seluruh file =====
        $global = [];
        if ($dicetak === null) {
            $global[] = 'Tanggal cetak tidak terbaca dari file. Urutan versi import tidak bisa diperiksa.';
        }
        // Rekap boleh tanpa kode semester (PDF dari sistem lain), tetapi admin harus tahu
        // bahwa periode yang dipilih tidak bisa dicocokkan dengan isi file.
        if ($mode === 'rekap' && $meta['id_semester'] === null) {
            $global[] = 'Kode semester tidak terbaca dari file. Pastikan periode yang dipilih memang periode PDF ini; rekap tetap disimpan sebagai riwayat dan tidak mengubah total aktif.';
        }

        // File identik yang sudah pernah diterapkan sebagai data aktif di periode lain tidak
        // boleh diarsipkan sebagai rekap. Pemeriksaan ini juga berlaku saat service dipanggil
        // langsung, bukan hanya lewat halaman import.
        $hashBentrok = null;
        if ($mode === 'rekap') {
            $bentrok = RiwayatImpor::with('periode')
                ->where('hash_berkas', $hash)
                ->where('periode_id', '!=', $periode->id)
                ->where('mode', '!=', 'rekap')
                ->orderByDesc('id')
                ->first();

            if ($bentrok) {
                $hashBentrok = 'File identik sudah pernah diimpor sebagai data aktif untuk periode '
                    . ($bentrok->periode?->label() ?? '-')
                    . '. Periksa kembali periode PDF sebelum menjadikannya rekap.';
            }
        }
        $ctx['hash_bentrok'] = $hashBentrok;
        // Kode semester SIAKAD: tahun mulai + indeks semester (mis. 2025/2026 genap = 20252)
        $harapan = $periode->tahunMulai() . $periode->getSemesterIndex();

        // NIM ganda di seluruh file: tolak semua kemunculan, bukan hanya yang kedua.
        $hitungNim = [];
        foreach ($hasil['blok'] as $b) {
            foreach ($b['baris'] as $r) {
                $hitungNim[$r['nim']] = ($hitungNim[$r['nim']] ?? 0) + 1;
            }
        }
        $ctx['duplikat'] = array_filter($hitungNim, fn ($n) => $n > 1);

        // Periode terpilih harus sama dengan kode semester di file. Kalau tidak, seluruh
        // blok ditolak agar data tidak masuk ke periode yang salah.
        // Kode semester boleh tidak terbaca: rekap tetap diizinkan dengan peringatan global.
        $ctx['semester_galat'] = $meta['id_semester'] !== null && (string) $meta['id_semester'] !== (string) $harapan
            ? "Kode semester di file ({$meta['id_semester']}) tidak sama dengan periode yang dipilih ({$harapan}). Pilih periode yang sesuai dengan file."
            : null;

        // ===== Analisis tiap blok kelas =====
        $blok = [];
        foreach ($hasil['blok'] as $b) {
            $blok[] = $this->analisisBlok($b, $ctx);
        }

        // ===== Ringkasan seluruh file =====
        $rg = ['baris' => 0, 'siap' => 0, 'hijau' => 0, 'kuning' => 0, 'merah' => 0,
               'jam' => 0, 'total_pdf' => 0, 'tambahan' => 0, 'koreksi' => 0, 'turun' => 0,
               'kelas_baru' => 0, 'akun_baru' => 0, 'hilang' => 0, 'rekap' => 0];
        foreach ($blok as $b) {
            $rg['kelas_baru'] += ($b['kelas_baru'] && empty($b['galat']) && !empty($b['baris'])) ? 1 : 0;
            $rg['hilang'] += count($b['hilang']);
            foreach ($b['baris'] as $r) {
                $rg['baris']++;
                $rg[$r['status']]++;
                if ($r['status'] !== 'merah') {
                    $rg['siap']++;
                    $rg['jam'] += $r['a'];
                    $rg['total_pdf'] += $r['a'];
                    $rg['tambahan'] += max(0, (int) $r['tambahan']);
                    $rg['koreksi'] += min(0, (int) $r['tambahan']);
                    if ((int) $r['tambahan'] < 0) {
                        $rg['turun']++;
                    }
                    if (($r['aksi'] ?? '') === 'rekap') {
                        $rg['rekap']++;
                    }
                    $rg['akun_baru'] += $r['akun_baru'] ? 1 : 0;
                }
            }
        }

        return [
            'nama_berkas'       => $namaBerkas,
            'hash'              => $hash,
            'mode'              => $mode,
            'periode_id'        => $periode->id,
            'periode_label'     => ucfirst($periode->semester) . ' ' . $periode->tahun_ajaran,
            // Disimpan sebagai teks agar aman di cache; Langkah 9 mengubahnya kembali ke tanggal
            'dicetak_pada'      => $dicetak?->toIso8601String(),
            'dicetak_teks'      => $dicetak ? self::teksTanggal($dicetak) : null,
            'id_semester'       => $meta['id_semester'],
            'id_wali'           => $meta['id_wali'],
            'peringatan_global' => $global,
            'blok'              => $blok,
            'ringkasan'         => $rg,
        ];
    }

    // =====================================================================
    // Satu blok kelas
    // =====================================================================

    private function analisisBlok(array $b, array $ctx): array
    {
        /** @var Periode $periode */
        $periode = $ctx['periode'];
        $baris = $b['baris'];

        // Bentuk dasar keluaran blok
        $hasil = [
            'prodi_pdf' => $b['prodi'], 'prodi_id' => null, 'prodi_nama' => null,
            'semester' => $b['semester'], 'kelas' => $b['kelas'], 'dpa' => $b['dpa'],
            'dibaca' => $b['jumlah_dibaca'], 'angkatan' => null,
            'kelas_id' => null, 'kelas_baru' => false,
            'penugasan' => ['aksi' => 'tidak_perlu', 'dosen_id' => null, 'dosen_nama' => null],
            'info' => [], 'peringatan' => [], 'galat' => [],
            'butuh_timpa' => false, 'versi' => null, 'file_sama' => false,
            'baris' => [], 'hilang' => [],
            'ringkas' => ['siap' => 0, 'ditolak' => 0, 'jam' => 0, 'tambahan' => 0, 'koreksi' => 0, 'turun' => 0, 'rekap' => 0],
        ];

        // Periode yang dipilih tidak cocok dengan kode semester di file: tolak seluruh blok
        if ($ctx['semester_galat'] !== null) {
            $hasil['galat'][] = $ctx['semester_galat'];
        }

        // File identik sudah pernah diterapkan sebagai data aktif untuk periode lain.
        if (!empty($ctx['hash_bentrok'])) {
            $hasil['galat'][] = $ctx['hash_bentrok'];
        }

        // Blok tanpa mahasiswa beralpa: tidak ada yang disimpan, kelas tidak dibuat
        if (empty($baris)) {
            $hasil['info'][] = 'Tidak ada mahasiswa dengan alpa pada kelas ini. Tidak ada yang disimpan dari blok ini.';
            return $hasil;
        }

        // ----- Angkatan: yang paling banyak muncul pada NIM -----
        $hitung = [];
        foreach ($baris as $r) {
            $a = SemesterHelper::angkatanDariNim($r['nim']);
            if ($a !== null) {
                $hitung[$a] = ($hitung[$a] ?? 0) + 1;
            }
        }
        arsort($hitung);
        $angkatan = $hitung ? array_key_first($hitung) : null;
        $hasil['angkatan'] = $angkatan;

        // ----- Galat tingkat blok (membuat seluruh baris merah) -----
        $prodi = $b['prodi'] ? $ctx['prodi']->get(self::kunciProdi($b['prodi'])) : null;
        $namaKelas = trim((string) $b['kelas']);

        if ($prodi === null) {
            $hasil['galat'][] = 'Program studi "' . ($b['prodi'] ?: 'tidak terbaca')
                . '" tidak ditemukan di Data Master. Buat dulu di menu Kelola Data, Program Studi, lalu unggah ulang.';
        }
        if ($namaKelas === '' || mb_strlen($namaKelas) > 10) {
            $hasil['galat'][] = 'Nama kelas tidak terbaca dari file.';
        }
        if ($angkatan === null) {
            $hasil['galat'][] = 'Angkatan tidak dapat ditentukan dari NIM.';
        }

        // ----- Pemeriksaan silang semester di PDF dengan periode terpilih (kuning) -----
        if ($angkatan !== null && $b['semester'] !== null
            && !SemesterHelper::semesterCocok($angkatan, (int) $b['semester'], $periode)) {
            $seharusnya = SemesterHelper::hitung($angkatan, $periode);
            $hasil['peringatan'][] = "Semester di file ({$b['semester']}) tidak sesuai dengan angkatan {$angkatan} pada periode ini "
                . "(seharusnya semester {$seharusnya}). Periksa pilihan periode.";
        }

        // ----- Kelas, penugasan dosen, dan versi file -----
        $kelas = null;
        $versi = null;
        if (empty($hasil['galat'])) {
            $hasil['prodi_id'] = $prodi->id;
            $hasil['prodi_nama'] = $prodi->nama_prodi;

            $kelas = Kelas::where('prodi_id', $prodi->id)
                ->where('angkatan', $angkatan)
                ->where('nama_kelas', $namaKelas)
                ->first();
            $hasil['kelas_id'] = $kelas?->id;
            $hasil['kelas_baru'] = $kelas === null;
            if ($kelas === null) {
                $hasil['info'][] = 'Kelas ini belum ada dan akan dibuat saat disimpan.';
            }

            $this->periksaPenugasan($hasil, $kelas, $ctx, $b);

            // Versi file hanya bisa dibandingkan bila kelas sudah ada dan blok belum ditolak
            if ($kelas !== null && empty($hasil['galat'])) {
                $versi = $this->periksaVersi($hasil, $kelas, $ctx);
                $hasil['versi'] = $versi;
                $hasil['file_sama'] = $versi === 'sama';
            }
        }

        $galatBlok = !empty($hasil['galat']);

        // ----- Baris mahasiswa -----
        $nims = array_column($baris, 'nim');
        $mhsPeta = collect();
        $jkPeta = collect();
        $userPeta = collect();
        $ringkasanPeta = collect();
        $terlaksanaAsOfPeta = collect();
        if (!$galatBlok) {
            // Beberapa query untuk seluruh blok (bukan satu per baris)
            $mhsPeta = Mahasiswa::with('kelas')->whereIn('nim', $nims)->get()->keyBy('nim');
            $jkPeta = JumlahKompen::where('periode_id', $periode->id)
                ->whereIn('mahasiswa_id', $mhsPeta->pluck('id'))->get()->keyBy('mahasiswa_id');
            $userPeta = User::whereIn('username', $nims)->pluck('id', 'username');
            if ($ctx['mode'] === 'rekap') {
                // Rekap tidak menghitung sisa/delta; cukup data master.
                $ringkasanPeta = collect();
                $terlaksanaAsOfPeta = collect();
            } else {
                // Batas bawah jam (B06) memakai ringkasan semua mahasiswa sekaligus, bukan satu query per baris.
                $ringkasanPeta = collect(KompenHitung::ringkasanBanyak($mhsPeta->pluck('id')->all()));
                // Baseline PDF kumulatif: realisasi sampai tanggal cetak, bukan sampai hari import.
                $terlaksanaAsOfPeta = collect(KompenHitung::terlaksanaSampai(
                    $mhsPeta->pluck('id')->all(), $ctx['dicetak']
                ));
            }
        }

        foreach ($baris as $r) {
            $hasil['baris'][] = $this->nilaiBaris(
                $r, $hasil, $kelas, $versi, $galatBlok, $mhsPeta, $jkPeta, $userPeta,
                $ringkasanPeta, $terlaksanaAsOfPeta, $ctx['duplikat'], $angkatan, $ctx['mode']
            );
        }

        // ----- Mahasiswa yang hilang pada file ini (hanya mode aktif) -----
        if ($ctx['mode'] !== 'rekap' && $kelas !== null && ! $galatBlok && $versi !== 'lebih_lama' && $versi !== 'sama') {
            $hasil['hilang'] = $this->cariHilang($kelas, $periode, array_flip($nims));
        }

        // ----- Ringkasan blok -----
        foreach ($hasil['baris'] as $r) {
            if ($r['status'] === 'merah') {
                $hasil['ringkas']['ditolak']++;
            } else {
                $hasil['ringkas']['siap']++;
                $hasil['ringkas']['jam'] += $r['a'];
                $hasil['ringkas']['tambahan'] += max(0, (int) $r['tambahan']);
                $hasil['ringkas']['koreksi'] += min(0, (int) $r['tambahan']);
                if ((int) $r['tambahan'] < 0) {
                    $hasil['ringkas']['turun']++;
                }
                if (($r['aksi'] ?? '') === 'rekap') {
                    $hasil['ringkas']['rekap']++;
                }
            }
        }

        return $hasil;
    }

    // =====================================================================
    // Bagian-bagian pemeriksaan
    // =====================================================================

    /**
     * Penugasan dosen wali untuk (kelas, periode).
     * Admin: kelas yang belum bertuan ditetapkan dari DPA di file.
     * Dosen wali: hanya boleh mengimpor kelas dengan DPA namanya sendiri dan bukan milik dosen lain;
     * blok lain ditolak supaya simpan tidak mengubah apa pun.
     */
    private function periksaPenugasan(array &$hasil, ?Kelas $kelas, array $ctx, array $b): void
    {
        /** @var DosenWali|null $dosen */
        $dosen = $ctx['dosen'];

        $penugasan = $kelas
            ? PenugasanDosenWali::with('dosenWali')
                ->where('kelas_id', $kelas->id)->where('periode_id', $ctx['periode']->id)->first()
            : null;

        $namaDpa = $b['dpa'] ?: 'tidak terbaca';
        $namaPemilik = $penugasan?->dosenWali?->nama_dosen;

        if ($dosen) {
            // Kelas milik dosen ini hanya bila DPA di file adalah namanya sendiri
            if (!$this->pencocok->cocokNama($dosen, $b['dpa'])) {
                $hasil['galat'][] = "DPA di file ({$namaDpa}) bukan nama Anda. Kelas ini tidak dapat Anda impor.";
                return;
            }

            if ($penugasan && (int) $penugasan->dosen_wali_id !== (int) $dosen->id) {
                $hasil['galat'][] = "Kelas ini ditugaskan kepada {$namaPemilik} pada periode ini, bukan kepada Anda. "
                    . 'Hubungi admin bila penugasan perlu diubah.';
                return;
            }

            if ($penugasan) {
                $hasil['penugasan'] = ['aksi' => 'sudah_ada', 'dosen_id' => (int) $penugasan->dosen_wali_id, 'dosen_nama' => $namaPemilik];
                $hasil['info'][] = "Dosen wali kelas ini: {$namaPemilik}.";
            } else {
                $hasil['penugasan'] = ['aksi' => 'importir', 'dosen_id' => (int) $dosen->id, 'dosen_nama' => $dosen->nama_dosen];
                $hasil['info'][] = 'Kelas ini akan ditugaskan kepada Anda pada periode ini.';
            }
            return;
        }

        if ($penugasan) {
            $hasil['penugasan'] = ['aksi' => 'sudah_ada', 'dosen_id' => (int) $penugasan->dosen_wali_id, 'dosen_nama' => $namaPemilik];
            $hasil['info'][] = "Dosen wali kelas ini: {$namaPemilik}.";
            return;
        }

        // Admin: kelas yang belum bertuan dicarikan dosen dari nama DPA (dan NIP bila terisi)
        $cari = $this->pencocok->cari($b['dpa'], $ctx['id_wali']);
        if ($cari['status'] === 'cocok') {
            $hasil['penugasan'] = ['aksi' => 'cocok', 'dosen_id' => (int) $cari['dosen']->id, 'dosen_nama' => $cari['dosen']->nama_dosen];
            $hasil['info'][] = "Dosen wali akan ditetapkan: {$cari['dosen']->nama_dosen} (dari DPA di file).";
        } else {
            $hasil['penugasan'] = ['aksi' => 'kosong', 'dosen_id' => null, 'dosen_nama' => null];
            $sebab = $cari['status'] === 'ganda' ? 'cocok dengan lebih dari satu dosen wali' : 'tidak ditemukan di data dosen wali';
            $hasil['peringatan'][] = 'DPA "' . $namaDpa . "\" {$sebab}. "
                . 'Kelas tetap dibuat tanpa dosen wali. Atur di Kelola Data, Kelas.';
        }
    }

    /**
     * Membandingkan tanggal cetak file dengan import terakhir (kelas, periode) yang sama.
     * Hasil: null (belum pernah diimpor), 'baru', 'sama', atau 'lebih_lama'.
     */
    private function periksaVersi(array &$hasil, Kelas $kelas, array $ctx): ?string
    {
        // Rekap lama tidak dibandingkan dengan versi import aktif: hanya menyimpan riwayat.
        if ($ctx['mode'] === 'rekap') {
            return null;
        }

        // File identik yang sudah pernah DITERAPKAN tidak perlu diimpor ulang.
        // Riwayat yang semua barisnya dilewati (mis. penurunan belum dikonfirmasi) boleh dicoba lagi.
        $riwayatSama = RiwayatImpor::where('kelas_id', $kelas->id)
            ->where('periode_id', $ctx['periode']->id)
            ->where('mode', '!=', 'rekap')
            ->where('hash_berkas', $ctx['hash'])
            ->orderByDesc('id')
            ->get();

        $samaPersis = $riwayatSama->first(fn (RiwayatImpor $r) => $this->diterapkan($r));
        if ($samaPersis) {
            $tgl = $samaPersis->dicetak_pada ? self::teksTanggal($samaPersis->dicetak_pada) : 'tanggal tidak tercatat';
            $hasil['peringatan'][] = "File identik sudah pernah diimpor untuk kelas ini ({$tgl}). Tidak ada yang disimpan.";
            return 'sama';
        }

        if ($riwayatSama->isNotEmpty()) {
            $hasil['info'][] = 'File ini pernah dibaca, tetapi belum ada baris yang diterapkan. Periksa lalu simpan ulang bila perlu.';
        }

        $terakhir = RiwayatImpor::terakhir($kelas->id, $ctx['periode']->id);
        if (!$terakhir) {
            return null;
        }

        /** @var Carbon|null $dicetak */
        $dicetak = $ctx['dicetak'];
        $tglTerakhir = $terakhir->dicetak_pada ? self::teksTanggal($terakhir->dicetak_pada) : 'tanggal tidak tercatat';
        $terakhirDiterapkan = $this->diterapkan($terakhir);

        // File yang isinya sama atau dicetak pada detik yang sama
        $sama = $terakhir->hash_berkas === $ctx['hash'];
        $lebihLama = false;
        if ($dicetak && $terakhir->dicetak_pada) {
            $cmp = $dicetak->getTimestamp() <=> $terakhir->dicetak_pada->getTimestamp();
            $sama = $sama || $cmp === 0;
            $lebihLama = !$sama && $cmp < 0;
        }

        // Percobaan yang belum menerapkan apa pun tidak menghalangi percobaan berikutnya.
        $sama = $sama && $terakhirDiterapkan;
        $lebihLama = $lebihLama && $terakhirDiterapkan;

        if ($sama) {
            $hasil['peringatan'][] = "File dengan tanggal cetak ini sudah pernah diimpor untuk kelas ini (import terakhir: {$tglTerakhir}). Tidak ada yang disimpan.";
            return 'sama';
        }

        if ($lebihLama) {
            $pesan = 'File ini dicetak ' . self::teksTanggal($dicetak) . ", lebih lama dari import terakhir untuk kelas ini ({$tglTerakhir}).";
            if ($ctx['admin']) {
                // Admin boleh menimpa dengan konfirmasi
                $hasil['butuh_timpa'] = true;
                $hasil['peringatan'][] = $pesan . ' Centang "Timpa" di bawah bila tetap ingin memakai file ini.';
            } else {
                $hasil['galat'][] = $pesan . ' Gunakan file yang lebih baru dari SIAKAD.';
            }
            return 'lebih_lama';
        }

        return 'baru';
    }

    /** True bila import ini benar-benar mengubah/menyimpan sesuatu (bukan hanya riwayat kosong). */
    private function diterapkan(RiwayatImpor $riwayat): bool
    {
        $rg = $riwayat->ringkasan ?? [];

        return (int) ($rg['disimpan'] ?? 0) > 0
            || (int) ($rg['dinolkan'] ?? 0) > 0
            || (int) ($rg['selesai_tanpa_form'] ?? 0) > 0;
    }

    /** Menilai satu baris mahasiswa: status, pesan, dan tindakan yang akan dilakukan saat simpan. */
    private function nilaiBaris(array $r, array $hasil, ?Kelas $kelas, ?string $versi, bool $galatBlok,
                                Collection $mhsPeta, Collection $jkPeta, Collection $userPeta,
                                Collection $ringkasanPeta, Collection $terlaksanaAsOfPeta,
                                array $duplikat, ?int $angkatan, string $mode = 'aktif'): array
    {
        $pdfTotal = (int) round((float) $r['a']);
        $mhs = $mhsPeta->get($r['nim']);
        $jk = $mhs ? $jkPeta->get($mhs->id) : null;

        $merah = null;
        $pesan = [];
        $aksi = 'baru';
        $jamLama = null;

        $ring = $mhs
            ? ($ringkasanPeta[$mhs->id] ?? ['terlaksana' => 0, 'wajib' => 0, 'sisa' => 0])
            : ['terlaksana' => 0, 'wajib' => 0, 'sisa' => 0];
        // 0 bila tidak ada realisasi sampai tanggal cetak. Jangan fallback ke total saat ini:
        // realisasi setelah PDF dicetak belum boleh menaikkan kewajiban kumulatif.
        $terlaksanaAsOf = $mhs ? (int) ($terlaksanaAsOfPeta[$mhs->id] ?? 0) : 0;
        $assignedBefore = (int) ($ring['wajib'] ?? 0);
        $jamBarisLama = $jk && ! $jk->dibatalkan_pada ? (int) $jk->jumlah_jam : 0;
        $assignedOther = max(0, $assignedBefore - $jamBarisLama);
        $targetAssigned = $pdfTotal + $terlaksanaAsOf;
        $newRow = $targetAssigned - $assignedOther;
        $rowBaru = max(0, $newRow);
        $koreksi = min(0, $newRow);
        $sisaSistem = max(0, $assignedBefore - (int) $ring['terlaksana']);
        // Perubahan bersih terhadap total kewajiban (termasuk re-import periode yang sama).
        $tambahan = $rowBaru + $koreksi - $jamBarisLama;

        // ----- Alasan MERAH (baris dilewati); pemeriksaan pertama yang kena dipakai -----
        if ($galatBlok) {
            $merah = $versi === 'lebih_lama' ? 'File lebih lama dari import terakhir.' : 'Blok kelas bermasalah. Lihat pesan di atas.';
        } elseif ($versi === 'sama') {
            $merah = 'File identik sudah pernah diimpor untuk kelas ini. Tidak ada yang disimpan.';
        } elseif (isset($duplikat[$r['nim']])) {
            $merah = 'NIM muncul lebih dari sekali di file ini.';
        } elseif (fmod((float) $r['a'], 1.0) !== 0.0) {
            $merah = "Jam harus bilangan bulat (nilai di file: {$r['a']}).";
        } elseif (($r['total_sia'] ?? null) !== null && abs((float) $r['total_sia'] - (float) $r['a']) > 0.001) {
            $merah = "Nilai A ({$r['a']}) berbeda dengan Total SIA ({$r['total_sia']}). Periksa PDF sebelum menyimpan.";
        } elseif ($mode !== 'rekap' && $targetAssigned < (int) $ring['terlaksana']) {
            $merah = "Total PDF + realisasi saat cetak ({$targetAssigned}) lebih kecil dari realisasi SIPKOM ({$ring['terlaksana']}). Periksa PDF atau catatan realisasi.";
        } else {
            // Username NIM sudah dipakai akun yang bukan milik mahasiswa ini
            $uid = $userPeta->get($r['nim']);
            if ($uid !== null && (! $mhs || (int) $mhs->user_id !== (int) $uid)) {
                $merah = 'Username NIM ini sudah dipakai akun lain.';
            }
        }

        // ----- Tindakan dan peringatan KUNING (hanya bila tidak merah) -----
        if ($merah === null) {
            if ($mode === 'rekap') {
                // Rekap hanya menyimpan riwayat; total aktif tidak dihitung ulang.
                $aksi = 'rekap';
                $tambahan = 0;
                $rowBaru = 0;
                $koreksi = 0;
                $newRow = 0;
            } else {
                if ($jk) {
                $jamLama = (int) $jk->jumlah_jam;
                if ($jk->dibatalkan_pada) {
                    $aksi = $rowBaru > 0 ? 'aktifkan' : ($tambahan < 0 ? 'turun' : 'sama');
                    if ($aksi === 'aktifkan') {
                        $pesan[] = 'Kewajiban sebelumnya dibatalkan. Import akan mengaktifkannya kembali.';
                    }
                } else {
                    $aksi = $tambahan === 0 ? 'sama' : ($tambahan < 0 ? 'turun' : 'ubah');
                }
            } else {
                $aksi = $tambahan < 0 ? 'turun' : ($rowBaru > 0 ? 'baru' : 'sama');
            }

            // Penurunan tidak boleh diterapkan tanpa konfirmasi pengimpor.
            if ($tambahan < 0) {
                $pesan[] = 'PDF lebih kecil ' . abs($tambahan) . " jam dari sisa sistem (sisa {$sisaSistem} jam, total PDF {$pdfTotal} jam). "
                    . 'Perlu konfirmasi sebelum diterapkan.';
            }
            }

            if ($mhs && ($kelas === null || (int) $mhs->kelas_id !== (int) $kelas->id)) {
                $kl = $mhs->kelas;
                $pesan[] = 'Pindah kelas: sebelumnya kelas ' . ($kl?->nama_kelas ?? '-') . ' angkatan ' . ($kl?->angkatan ?? '-') . '.';
            }
            $angNim = SemesterHelper::angkatanDariNim($r['nim']);
            if ($angkatan !== null && $angNim !== null && $angNim !== $angkatan) {
                $pesan[] = "Angkatan NIM ({$angNim}) berbeda dengan angkatan kelas ({$angkatan}).";
            }
            if ($mhs && trim((string) $mhs->nama_mahasiswa) !== '' && $mhs->nama_mahasiswa !== $r['nama']) {
                $pesan[] = 'Nama di file berbeda dengan data master; nama master tidak diubah.';
            }
            if (! $mhs) {
                $pesan[] = 'Mahasiswa baru akan dibuat.';
            } elseif (! $mhs->user_id) {
                $pesan[] = 'Akun login baru akan dibuat.';
            }
        }

        // SP hanya dari file. Client: ikuti PDF; kalau tidak ada SP, jangan dikarang.
        $sp = $r['sp'] ? self::ROMAWI[$r['sp']] : null;

        return [
            'nim'                => $r['nim'],
            'nama'               => $r['nama'],
            'a'                  => $pdfTotal,          // angka kumulatif PDF
            'sp_label'           => $sp ? "SP {$sp}" : null,
            'status'             => $merah ? 'merah' : ($pesan ? 'kuning' : 'hijau'),
            'pesan'              => $merah ? [$merah] : $pesan,
            'aksi'               => $merah ? 'dilewati' : $aksi,
            'jam_lama'           => $jamLama,
            'mhs_baru'           => ! $mhs,
            'akun_baru'          => ! $mhs || ! $mhs->user_id,
            'pdf_total'          => $pdfTotal,
            'sisa_sistem'        => $sisaSistem,
            'terlaksana_as_of'   => $terlaksanaAsOf,
            'assigned_before'    => $assignedBefore,
            'row_baru'           => $rowBaru,
            'koreksi'            => $koreksi,
            'new_row'            => $newRow,
            'tambahan'           => $tambahan,
            'status_ringkasan'   => $ring['status'] ?? null,
        ];
    }

    /**
     * Mahasiswa di kelas ini yang masih punya sisa kewajiban tetapi tidak ada di PDF.
     * Sisa dihitung lintas periode (bukan hanya baris periode ini), karena kewajiban
     * lama yang belum selesai tetap terbawa.
     */
    private function cariHilang(Kelas $kelas, Periode $periode, array $adaDiFile): array
    {
        $kandidat = Mahasiswa::where('kelas_id', $kelas->id)
            ->whereNotIn('nim', array_keys($adaDiFile))
            ->get();

        if ($kandidat->isEmpty()) {
            return [];
        }

        $ring = KompenHitung::ringkasanBanyak($kandidat->pluck('id')->all());
        $hilang = [];

        foreach ($kandidat as $m) {
            $r = $ring[$m->id] ?? null;
            $sisa = (int) ($r['sisa'] ?? 0);
            if ($sisa <= 0) {
                continue;
            }

            $hilang[] = [
                'mahasiswa_id'    => $m->id,
                'nim'             => $m->nim,
                'nama'            => $m->nama_mahasiswa,
                'sisa'            => $sisa,
                'assigned_before' => (int) ($r['wajib'] ?? 0),
                'terlaksana'      => (int) ($r['terlaksana'] ?? 0),
                // Kompatibilitas tampilan lama: kolom jam_lama/jam_setelah.
                'jam_lama'        => $sisa,
                'jam_setelah'     => 0,
            ];
        }

        return $hilang;
    }

    // =====================================================================
    // Alat bantu
    // =====================================================================

    /** Nama prodi baku: huruf kecil, hanya huruf dan angka. "D4 - Rekayasa PL" sama dengan "D4 Rekayasa PL". */
    private static function kunciProdi(?string $nama): string
    {
        return preg_replace('/[^a-z0-9]/', '', mb_strtolower((string) $nama));
    }

    /** Tanggal untuk tampilan, mis. "17 April 2026, 16:04". Memakai salinan agar objek asli tidak berubah. */
    private static function teksTanggal(Carbon $tgl): string
    {
        return (clone $tgl)->locale('id')->translatedFormat('j F Y, H:i');
    }
}