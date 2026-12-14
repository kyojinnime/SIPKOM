<?php

namespace App\Services\Impor;

use App\Models\DosenWali;
use App\Models\JumlahKompen;
use App\Models\Kelas;
use App\Models\KompenSnapshot;
use App\Models\KoreksiKompen;
use App\Models\LogAktivitas;
use App\Models\Mahasiswa;
use App\Models\PenugasanDosenWali;
use App\Models\Periode;
use App\Models\RiwayatImpor;
use App\Models\User;
use App\Services\FormKompensasiArsipService;
use App\Services\KompenHitung;
use App\Services\NotifikasiService;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Menyimpan hasil import PDF dalam SATU transaksi: kelas, penugasan dosen, mahasiswa, akun,
 * jam wajib, riwayat, log, dan notifikasi. Gagal di mana pun = tidak ada yang berubah.
 *
 * Pemeriksaan DIULANG terhadap database terbaru (pratinjau bisa sudah usang), dan centang
 * "timpa" / "nolkan" dari form hanya dipakai bila cocok dengan hasil pemeriksaan ulang itu.
 */
class ImportKompenService
{
    public function __construct(
        private ImportValidator $validator,
        private NotifikasiService $notifikasi,
        private FormKompensasiArsipService $arsip,
    ) {
    }

    /**
     * @param array $hasil    keluaran PdfSiakadParser::parse()
     * @param int[] $timpa    nomor blok yang dicentang "timpa file lama" (hanya berlaku untuk admin)
     * @param int[] $nolkan   id jumlah_kompen yang dicentang "turunkan jam" (mahasiswa hilang di file)
     * @param string[]|null $pilih     indeks "blok:baris" yang dicentang; null = semua baris
     * @param string[]|null $tersedia  indeks yang punya checkbox saat pratinjau; null = semua baris non-merah
     * @return array ringkasan untuk halaman selesai
     */
    public function simpan(array $hasil, Periode $periode, User $user, string $namaBerkas, string $hash,
                           array $timpa = [], array $nolkan = [], ?array $pilih = null, ?array $tersedia = null,
                           bool $konfirmasiTurun = false, string $mode = 'aktif'): array
    {
        // Pemeriksaan ulang terhadap database saat ini, memakai mode yang sama.
        $rencana = $this->validator->analisis($hasil, $periode, $user, $namaBerkas, $hash, $mode);

        // Tanggal cetak dikonversi ke zona waktu aplikasi: Eloquent menyimpan jam apa adanya tanpa konversi
        $dicetak = $hasil['meta']['dicetak_pada'] instanceof Carbon
            ? $hasil['meta']['dicetak_pada']->copy()->setTimezone(config('app.timezone'))
            : null;

        $ctx = [
            'periode'       => $periode,
            'periode_label' => $rencana['periode_label'],
            'user'          => $user,
            'nama'          => mb_substr($namaBerkas, 0, 255),
            'hash'          => $hash,
            'dicetak'       => $dicetak,
            'timpa'         => array_flip(array_map('intval', $timpa)),
            'nolkan'        => array_flip(array_map('intval', $nolkan)),
            'pilih'         => $pilih === null ? null : array_flip($pilih),
            'tersedia'      => $tersedia === null ? null : array_flip($tersedia),
            'konfirmasi_turun' => $konfirmasiTurun,
            'mode'          => $mode,
            'ambang_notif'  => (int) config('sipkom.ambang_notifikasi_jam', 16),
            'ambang_merah'  => (int) config('sipkom.ambang_merah_jam', 64),
        ];

        return DB::transaction(fn () => $this->jalankan($rencana, $ctx));
    }

    // =====================================================================
    // Alur utama
    // =====================================================================

    private function jalankan(array $rencana, array $ctx): array
    {
        $total = ['disimpan' => 0, 'ditolak' => 0, 'jam' => 0, 'kelas_baru' => 0, 'mhs_baru' => 0,
                  'akun_baru' => 0, 'diubah' => 0, 'diaktifkan' => 0, 'tidak_berubah' => 0,
                  'dinolkan' => 0, 'dilewati_pengguna' => 0, 'notifikasi' => 0,
                  'total_pdf' => 0, 'tambahan' => 0, 'koreksi' => 0, 'turun' => 0, 'selesai_tanpa_form' => 0,
                  'rekap' => 0];
        $blokHasil = [];
        $galat = [];       // baris yang tidak disimpan (untuk CSV)
        $notifMhs = [];    // notifikasi untuk mahasiswa
        $perDosen = [];    // ringkasan per dosen wali

        foreach ($rencana['blok'] as $i => $b) {
            $entri = $this->entriBaru($this->labelBlok($b));

            if (!empty($b['galat'])) {
                // Blok bermasalah (prodi tidak ada, file lama untuk dosen wali, dll)
                $entri = $this->tolakBlok($entri, $b, 'ditolak', implode(' ', $b['galat']), $galat);
            } elseif (empty($b['baris'])) {
                // Tidak ada mahasiswa beralpa: tidak ada yang dibuat
                $entri['status'] = 'kosong';
                $entri['alasan'] = $b['info'][0] ?? null;
            } elseif (!empty($b['file_sama'])) {
                // File identik sudah pernah diterapkan: jangan buat riwayat/snapshot baru.
                $entri = $this->tolakBlok($entri, $b, 'sudah_diimpor',
                    'File identik sudah pernah diimpor untuk kelas ini. Tidak ada yang disimpan.', $galat);
            } elseif ($b['butuh_timpa'] && !isset($ctx['timpa'][$i])) {
                // Admin, file lebih lama, kotak "Timpa" tidak dicentang
                $entri = $this->tolakBlok($entri, $b, 'dilewati',
                    'File lebih lama dari import terakhir dan kotak "Timpa" tidak dicentang.', $galat);
            } else {
                $entri = $this->simpanBlok($i, $b, $entri, $ctx, $galat, $notifMhs, $perDosen);
            }

            // Jumlahkan ke total seluruh file
            foreach (['disimpan', 'ditolak', 'jam', 'mhs_baru', 'akun_baru', 'diubah', 'diaktifkan', 'tidak_berubah', 'dinolkan', 'dilewati_pengguna',
                      'total_pdf', 'tambahan', 'koreksi', 'turun', 'selesai_tanpa_form', 'rekap'] as $k) {
                $total[$k] += $entri[$k];
            }
            $total['kelas_baru'] += $entri['kelas_baru'] ? 1 : 0;
            $blokHasil[] = $entri;
        }

        // ----- Notifikasi mahasiswa (A mencapai ambang) -----
        $total['notifikasi'] += $this->notifikasi->kirimBanyak($notifMhs);

        // ----- Notifikasi ringkasan untuk dosen wali -----
        if ($perDosen) {
            $akunDosen = DosenWali::whereIn('id', array_keys($perDosen))->pluck('user_id', 'id');
            $daftar = [];
            foreach ($perDosen as $dosenId => $d) {
                if (empty($akunDosen[$dosenId])) {
                    continue;
                }
                $daftar[] = [
                    'user_id' => $akunDosen[$dosenId],
                    'jenis'   => 'ringkasan_import',
                    'judul'   => 'Import data kompensasi selesai',
                    'isi'     => sprintf(
                        '%s: %d mahasiswa berkewajiban kompensasi (%d mahasiswa baru), %d terkena SP, %d dengan %d jam atau lebih.',
                        implode(', ', $d['kelas']), $d['berkewajiban'], $d['mhs_baru'], $d['sp'], $d['besar'], $ctx['ambang_merah']
                    ),
                    'tautan'  => route('kompen.index'),
                ];
            }
            $total['notifikasi'] += $this->notifikasi->kirimBanyak($daftar);
        }

        return [
            'nama_berkas'   => $rencana['nama_berkas'],
            'periode_id'    => $rencana['periode_id'],
            'periode_label' => $rencana['periode_label'],
            'mode'          => $rencana['mode'] ?? 'aktif',
            'dicetak_teks'  => $rencana['dicetak_teks'],
            'waktu'         => now()->locale('id')->translatedFormat('j F Y, H:i'),
            'total'         => $total,
            'blok'          => $blokHasil,
            'galat'         => $galat,
        ];
    }

    /** Menyimpan satu blok kelas yang lolos. Mengembalikan entri blok yang sudah terisi hitungan. */
    private function simpanBlok(int $blokIndex, array $b, array $entri, array $ctx, array &$galat, array &$notifMhs, array &$perDosen): array
    {
        /** @var Periode $periode */
        $periode = $ctx['periode'];
        $pilih = $ctx['pilih'];
        $tersedia = $ctx['tersedia'];

        // Baris tanpa checkbox saat pratinjau (merah) tidak boleh dianggap "dilewati pengimpor".
        // Baris seperti itu mengikuti pemeriksaan ulang: ditolak bila masih merah, disimpan bila sudah valid.
        if ($pilih !== null) {
            $dipilih = 0;
            $bisaDipilih = 0;
            $nonMerah = 0;
            $adaBaruValid = false;

            foreach ($b['baris'] as $j => $r) {
                $kunci = $blokIndex.':'.$j;
                $punyaCheckbox = $tersedia === null || isset($tersedia[$kunci]);

                if ($r['status'] !== 'merah') {
                    $nonMerah++;
                }

                if ($punyaCheckbox) {
                    $bisaDipilih++;
                    if (isset($pilih[$kunci])) {
                        $dipilih++;
                    }
                } elseif ($r['status'] !== 'merah') {
                    $adaBaruValid = true;
                }
            }

            $adaNolkan = false;
            foreach ($b['hilang'] as $h) {
                if (isset($ctx['nolkan'][$h['jumlah_kompen_id']])) {
                    $adaNolkan = true;
                    break;
                }
            }

            // Semua baris kini merah, atau semua baris yang punya checkbox dilepas pengimpor
            // dan tidak ada baris baru yang valid: tidak ada yang dibuat.
            if (! $adaNolkan && ($nonMerah === 0 || ($bisaDipilih > 0 && $dipilih === 0 && ! $adaBaruValid))) {
                $entri['status'] = $nonMerah === 0 ? 'ditolak' : 'dilewati_pengguna';
                $entri['alasan'] = $nonMerah === 0
                    ? 'Semua baris kelas ini ditolak.'
                    : 'Semua baris kelas ini dilewati oleh pengimpor.';
                foreach ($b['baris'] as $r) {
                    if ($r['status'] === 'merah') {
                        $entri['ditolak']++;
                        $galat[] = $this->barisGalat($entri['label'], $r, implode(' ', $r['pesan']));
                    } else {
                        $entri['dilewati_pengguna']++;
                        $galat[] = $this->barisGalat($entri['label'], $r, 'Dilewati oleh pengimpor.');
                    }
                }

                return $entri;
            }
        }

        $entri['status'] = 'disimpan';

        // ----- Kelas: cari atau buat (kunci unik: prodi, angkatan, nama kelas) -----
        $kelas = Kelas::firstOrCreate([
            'prodi_id'   => $b['prodi_id'],
            'angkatan'   => $b['angkatan'],
            'nama_kelas' => trim((string) $b['kelas']),
        ]);
        $entri['kelas_baru'] = $kelas->wasRecentlyCreated;

        // ----- Penugasan dosen wali: hanya dibuat bila belum ada, tidak pernah mengubah yang ada -----
        if (in_array($b['penugasan']['aksi'], ['importir', 'cocok'], true) && $b['penugasan']['dosen_id']) {
            PenugasanDosenWali::firstOrCreate(
                ['kelas_id' => $kelas->id, 'periode_id' => $periode->id],
                ['dosen_wali_id' => $b['penugasan']['dosen_id']]
            );
        }
        $dosenId = PenugasanDosenWali::where('kelas_id', $kelas->id)
            ->where('periode_id', $periode->id)->value('dosen_wali_id');

        // Riwayat dibuat lebih awal supaya baris dan snapshot bisa menunjuk import_id.
        // Ringkasan diisi setelah semua baris selesai.
        $riwayat = RiwayatImpor::create([
            'user_id'      => $ctx['user']->id,
            'kelas_id'     => $kelas->id,
            'periode_id'   => $periode->id,
            'nama_berkas'  => $ctx['nama'],
            'hash_berkas'  => $ctx['hash'],
            'dicetak_pada' => $ctx['dicetak'],
            'mode'         => $ctx['mode'],
            'status'       => 'diterapkan',
            'ringkasan'    => [],
        ]);

        $jumlahSp = 0;
        $jumlahBesar = 0;

        // ----- Baris mahasiswa -----
        foreach ($b['baris'] as $j => $r) {
            if ($r['status'] === 'merah') {
                $galat[] = $this->barisGalat($entri['label'], $r, implode(' ', $r['pesan']));
                $entri['ditolak']++;
                continue;
            }

            // Dilewati pengimpor: hanya baris yang punya checkbox saat pratinjau.
            // Baris yang tadinya merah tetap diproses dan diperiksa ulang.
            $kunci = $blokIndex.':'.$j;
            $punyaCheckbox = $tersedia === null || isset($tersedia[$kunci]);
            if ($pilih !== null && $punyaCheckbox && ! isset($pilih[$kunci])) {
                $entri['dilewati_pengguna']++;
                $galat[] = $this->barisGalat($entri['label'], $r, 'Dilewati oleh pengimpor.');
                continue;
            }

            // Mahasiswa: buat, atau perbarui nama dan kelas seperlunya
            $nama = $r['nama'] !== '' ? $r['nama'] : $r['nim'];
            $mhs = Mahasiswa::where('nim', $r['nim'])->first();
            if ($mhs === null) {
                $mhs = Mahasiswa::create([
                    'user_id' => null, 'nim' => $r['nim'], 'nama_mahasiswa' => $nama, 'kelas_id' => $kelas->id,
                ]);
                $entri['mhs_baru']++;
            } else {
                $kelasLama = (int) $mhs->kelas_id;
                $perubahan = [];
                // Nama master yang sudah terisi tidak ditimpa hasil PDF; hanya nama kosong yang diisi.
                if (trim((string) $mhs->nama_mahasiswa) === '' && $mhs->nama_mahasiswa !== $nama) {
                    $perubahan['nama_mahasiswa'] = $nama;
                }
                if ($ctx['mode'] !== 'rekap' && $kelasLama !== (int) $kelas->id) {
                    $perubahan['kelas_id'] = $kelas->id;
                }
                if (!empty($perubahan)) {
                    $mhs->update($perubahan);
                    if (isset($perubahan['kelas_id'])) {
                        LogAktivitas::catat('impor_pindah_kelas', $mhs, ['kelas_id' => $kelasLama], ['kelas_id' => $kelas->id]);
                    }
                }
            }

            // Akun login: hanya dibuat bila belum punya; akun yang ada tidak disentuh (password tidak direset)
            if (!$mhs->user_id) {
                $akun = User::create([
                    'name'                 => $mhs->nama_mahasiswa ?: $nama,
                    'username'             => $r['nim'],
                    'email'                => null,
                    'password'             => config('sipkom.password_awal'),   // di-hash otomatis oleh cast
                    'role'                 => 'mahasiswa',
                    'is_active'            => true,
                    'must_change_password' => true,
                ]);
                $mhs->update(['user_id' => $akun->id]);
                $entri['akun_baru']++;
            }

            // ===== Mode rekap: hanya snapshot riwayat, total aktif tidak disentuh =====
            if ($ctx['mode'] === 'rekap') {
                $pdfTotal = (int) $r['a'];

                KompenSnapshot::create([
                    'import_id'        => $riwayat->id,
                    'mahasiswa_id'     => $mhs->id,
                    'periode_id'       => $periode->id,
                    'kelas_id'         => $kelas->id,
                    'pdf_total'        => $pdfTotal,
                    'dicetak_pada'     => $ctx['dicetak'],
                    'terlaksana_as_of' => 0,
                    'assigned_before'  => 0,
                    'delta'            => 0,
                    'koreksi'          => 0,
                    'status'           => 'rekap',
                    'mode'             => 'rekap',
                ]);

                $entri['disimpan']++;
                $entri['rekap']++;
                $entri['total_pdf'] += $pdfTotal;
                $entri['jam'] += $pdfTotal;
                $jumlahSp += $r['sp_label'] !== null ? 1 : 0;
                $jumlahBesar += $pdfTotal >= $ctx['ambang_merah'] ? 1 : 0;
                continue;
            }

            // ===== Ledger kumulatif =====
            // Baris yang sebelumnya sudah selesai diarsipkan dulu: import berikutnya
            // tidak boleh menghapus form yang sudah sah.
            if (($r['status_ringkasan'] ?? null) === KompenHitung::SELESAI) {
                $this->arsip->simpanJikaSelesai($mhs, $ctx['user'], 'sebelum import');
            }

            // `row_baru` adalah nilai baris periode setelah import.
            // `tambahan` adalah perubahan bersih terhadap total kewajiban (untuk tampilan/konfirmasi).
            $jam = (int) $r['row_baru'];
            $tambahan = (int) $r['tambahan'];
            $koreksi = (int) $r['koreksi'];
            $pdfTotal = (int) $r['pdf_total'];
            $ket = $r['sp_label'];
            $statusSnapshot = $tambahan > 0 ? 'naik' : ($tambahan < 0 ? 'turun' : 'tetap');

            // Penurunan wajib dikonfirmasi; kalau belum, baris dilewati tetapi tetap diaudit.
            if ($tambahan < 0 && ! $ctx['konfirmasi_turun']) {
                KompenSnapshot::create([
                    'import_id'       => $riwayat->id,
                    'mahasiswa_id'    => $mhs->id,
                    'periode_id'      => $periode->id,
                    'kelas_id'        => $kelas->id,
                    'pdf_total'       => $pdfTotal,
                    'dicetak_pada'    => $ctx['dicetak'],
                    'terlaksana_as_of'=> (int) $r['terlaksana_as_of'],
                    'assigned_before' => (int) $r['assigned_before'],
                    'delta'           => 0,
                    'koreksi'         => 0,
                    'status'          => 'turun',
                    'mode'            => 'aktif',
                ]);
                $entri['dilewati_pengguna']++;
                $entri['turun']++;
                $galat[] = $this->barisGalat($entri['label'], $r, 'Penurunan kewajiban belum dikonfirmasi.');
                continue;
            }

            $jk = JumlahKompen::where('mahasiswa_id', $mhs->id)->where('periode_id', $periode->id)->first();
            $aksi = 'sama';

            if ($jk === null) {
                // Tetap buat baris periode walau tambahan 0, supaya mahasiswa muncul di daftar
                // periode aktif dan menyimpan angka kumulatif PDF-nya.
                JumlahKompen::create([
                    'mahasiswa_id'     => $mhs->id,
                    'kelas_id'         => $kelas->id,
                    'periode_id'       => $periode->id,
                    'import_id'        => $riwayat->id,
                    'jumlah_jam'       => max(0, $jam),
                    'jumlah_kumulatif' => $pdfTotal,
                    'keterangan'       => $ket,
                    'selesai_tanpa_form' => false,
                ]);
                $aksi = $jam > 0 ? 'baru' : ($tambahan < 0 ? 'turun' : 'sama');
            } else {
                $lama = (int) $jk->jumlah_jam;
                $batal = $jk->dibatalkan_pada !== null;

                if ($batal) {
                    if ($jam > 0) {
                        // Method model mengisi mulai_dihitung_id agar realisasi lama tidak dihitung.
                        $jk->aktifkanKembali($jam, $ket);
                        $jk->kelas_id = $kelas->id;
                        $jk->import_id = $riwayat->id;
                        $jk->jumlah_kumulatif = $pdfTotal;
                        $jk->selesai_tanpa_form = false;
                        $jk->save();
                        $aksi = 'aktifkan';
                        $entri['diaktifkan']++;
                        LogAktivitas::catat('impor_aktifkan_kembali', $jk, ['jumlah_jam' => $lama, 'dibatalkan' => true], ['jumlah_jam' => $jam]);
                    } else {
                        $jk->kelas_id = $kelas->id;
                        $jk->import_id = $riwayat->id;
                        $jk->jumlah_kumulatif = $pdfTotal;
                        $jk->selesai_tanpa_form = false;
                        $jk->save();
                        $entri['tidak_berubah']++;
                    }
                } else {
                    $jk->kelas_id = $kelas->id;
                    $jk->import_id = $riwayat->id;
                    $jk->jumlah_kumulatif = $pdfTotal;
                    $jk->keterangan = $ket;
                    $jk->jumlah_jam = $jam;
                    $jk->selesai_tanpa_form = false;
                    $jk->save();

                    if ($tambahan === 0) {
                        $aksi = 'sama';
                        $entri['tidak_berubah']++;
                    } else {
                        $aksi = $tambahan < 0 ? 'turun' : 'ubah';
                        $entri['diubah']++;
                        LogAktivitas::catat('impor_ubah_jam', $jk, ['jumlah_jam' => $lama], ['jumlah_jam' => $jam]);
                    }
                }
            }

            // Koreksi negatif: penyesuaian bila PDF lebih kecil dari sisa sistem.
            if ($koreksi < 0) {
                KoreksiKompen::create([
                    'mahasiswa_id' => $mhs->id,
                    'periode_id'   => $periode->id,
                    'import_id'    => $riwayat->id,
                    'jumlah_jam'   => $koreksi,
                    'alasan'       => "Penyesuaian import kumulatif: total PDF {$pdfTotal} jam, sisa sistem {$r['sisa_sistem']} jam.",
                    'created_by'   => $ctx['user']->id,
                ]);
                LogAktivitas::catat('impor_koreksi_jam', $mhs, ['sisa' => $r['sisa_sistem']], ['koreksi' => $koreksi, 'total_pdf' => $pdfTotal]);
            }

            KompenSnapshot::create([
                'import_id'        => $riwayat->id,
                'mahasiswa_id'     => $mhs->id,
                'periode_id'       => $periode->id,
                'kelas_id'         => $kelas->id,
                'pdf_total'        => $pdfTotal,
                'dicetak_pada'     => $ctx['dicetak'],
                'terlaksana_as_of' => (int) $r['terlaksana_as_of'],
                'assigned_before'  => (int) $r['assigned_before'],
                'delta'            => $tambahan,
                'koreksi'          => $koreksi,
                'status'           => $statusSnapshot,
                'mode'             => 'aktif',
            ]);

            $entri['disimpan']++;
            $entri['jam'] += $tambahan;
            $entri['total_pdf'] += $pdfTotal;
            $entri['tambahan'] += max(0, $tambahan);
            $entri['koreksi'] += min(0, $tambahan);
            if ($tambahan < 0) {
                $entri['turun']++;
            }
            $jumlahSp += $r['sp_label'] !== null ? 1 : 0;
            $jumlahBesar += $pdfTotal >= $ctx['ambang_merah'] ? 1 : 0;

            // Notifikasi ke mahasiswa: hanya bila ada perubahan dan total kumulatif mencapai ambang
            if ($aksi !== 'sama' && $pdfTotal >= $ctx['ambang_notif']) {
                $notifMhs[] = [
                    'user_id' => $mhs->user_id,
                    'jenis'   => 'kompen_wajib',
                    'judul'   => "Anda memiliki kewajiban kompensasi {$pdfTotal} jam",
                    'isi'     => "Kewajiban kompensasi kumulatif {$pdfTotal} jam" . ($ket ? " ({$ket})" : '')
                        . ($tambahan > 0 ? ", tambahan periode ini {$tambahan} jam" : '')
                        . ". Buka Lokasi Kompensasi di Beranda dan ajukan kompensasi ke ruang yang tersedia.",
                    'tautan'  => route('beranda') . '#lokasi-kompen',
                ];
            }
            if ($aksi === 'baru') {
                $entri['baru']++;
            }
        }

        // ----- Mahasiswa hilang: "selesai tanpa form" atau biarkan -----
        foreach ($b['hilang'] as $h) {
            $mhsId = (int) ($h['mahasiswa_id'] ?? 0);
            $mhs = $mhsId > 0 ? Mahasiswa::find($mhsId) : null;
            if (! $mhs) {
                continue;
            }

            if (isset($ctx['nolkan'][$mhsId])) {
                $sisa = (int) ($h['sisa'] ?? 0);
                if ($sisa <= 0) {
                    continue;
                }

                KoreksiKompen::create([
                    'mahasiswa_id' => $mhs->id,
                    'periode_id'   => $periode->id,
                    'import_id'    => $riwayat->id,
                    'jumlah_jam'   => -$sisa,
                    'alasan'       => 'Mahasiswa tidak ada di PDF; ditandai selesai tanpa form.',
                    'created_by'   => $ctx['user']->id,
                ]);

                // Baris 0 pada periode ini supaya mahasiswa tetap muncul di daftar aktif
                // dengan label "Selesai tanpa form".
                JumlahKompen::updateOrCreate(
                    ['mahasiswa_id' => $mhs->id, 'periode_id' => $periode->id],
                    [
                        'kelas_id'         => $kelas->id,
                        'import_id'        => $riwayat->id,
                        'jumlah_jam'       => 0,
                        'jumlah_kumulatif' => 0,
                        'keterangan'       => null,
                        'selesai_tanpa_form' => true,
                    ]
                );

                KompenSnapshot::create([
                    'import_id'        => $riwayat->id,
                    'mahasiswa_id'     => $mhs->id,
                    'periode_id'       => $periode->id,
                    'kelas_id'         => $kelas->id,
                    'pdf_total'        => 0,
                    'dicetak_pada'     => $ctx['dicetak'],
                    'terlaksana_as_of' => (int) ($h['terlaksana'] ?? 0),
                    'assigned_before'  => (int) ($h['assigned_before'] ?? 0),
                    'delta'            => -$sisa,
                    'koreksi'          => -$sisa,
                    'status'           => 'selesai_tanpa_form',
                    'mode'             => 'aktif',
                ]);

                $entri['dinolkan']++;
                $entri['selesai_tanpa_form']++;
                LogAktivitas::catat('impor_selesai_tanpa_form', $mhs, ['sisa' => $sisa], ['sisa' => 0]);
            } else {
                // Tetap dipertahankan; snapshot dicatat agar terlihat sebagai "hilang di PDF".
                KompenSnapshot::create([
                    'import_id'        => $riwayat->id,
                    'mahasiswa_id'     => $mhs->id,
                    'periode_id'       => $periode->id,
                    'kelas_id'         => $kelas->id,
                    'pdf_total'        => (int) ($h['sisa'] ?? 0),
                    'dicetak_pada'     => $ctx['dicetak'],
                    'terlaksana_as_of' => (int) ($h['terlaksana'] ?? 0),
                    'assigned_before'  => (int) ($h['assigned_before'] ?? 0),
                    'delta'            => 0,
                    'koreksi'          => 0,
                    'status'           => 'hilang',
                    'mode'             => 'aktif',
                ]);
            }
        }

        // ----- Riwayat dan log: satu baris per kelas per import -----
        $ringkasanBlok = array_diff_key($entri, array_flip(['label', 'status', 'alasan']));
        $riwayat->update(['ringkasan' => $ringkasanBlok]);
        LogAktivitas::catat('impor_pdf', $riwayat, null, $ringkasanBlok);

        // ----- Ringkasan untuk dosen wali kelas ini (hanya bila ada yang berubah) -----
        if ($dosenId && ($entri['baru'] + $entri['diubah'] + $entri['diaktifkan']) > 0) {
            $d = $perDosen[$dosenId] ?? ['kelas' => [], 'berkewajiban' => 0, 'mhs_baru' => 0, 'sp' => 0, 'besar' => 0];
            $d['kelas'][] = 'Semester ' . $b['semester'] . ' kelas ' . $b['kelas'];
            $d['berkewajiban'] += $entri['disimpan'];
            $d['mhs_baru'] += $entri['mhs_baru'];
            $d['sp'] += $jumlahSp;
            $d['besar'] += $jumlahBesar;
            $perDosen[$dosenId] = $d;
        }

        return $entri;
    }

    // =====================================================================
    // Alat bantu
    // =====================================================================

    /** Entri hasil satu blok dengan semua hitungan bernilai 0. */
    private function entriBaru(string $label): array
    {
        return ['label' => $label, 'status' => 'kosong', 'alasan' => null,
                'disimpan' => 0, 'ditolak' => 0, 'jam' => 0, 'kelas_baru' => false,
                'mhs_baru' => 0, 'akun_baru' => 0, 'baru' => 0, 'diubah' => 0,
                'diaktifkan' => 0, 'tidak_berubah' => 0, 'dinolkan' => 0, 'dilewati_pengguna' => 0,
                'total_pdf' => 0, 'tambahan' => 0, 'koreksi' => 0, 'turun' => 0, 'selesai_tanpa_form' => 0,
                'rekap' => 0];
    }

    /** Blok tidak disimpan: semua barisnya masuk daftar galat dengan satu alasan. */
    private function tolakBlok(array $entri, array $b, string $status, string $alasan, array &$galat): array
    {
        $entri['status'] = $status;
        $entri['alasan'] = $alasan;
        $entri['ditolak'] = count($b['baris']);
        foreach ($b['baris'] as $r) {
            $galat[] = $this->barisGalat($entri['label'], $r, $alasan);
        }
        return $entri;
    }

    /** Satu baris daftar galat (untuk halaman ringkasan dan CSV). */
    private function barisGalat(string $label, array $r, string $alasan): array
    {
        return ['kelas' => $label, 'nim' => $r['nim'], 'nama' => $r['nama'], 'jam' => $r['a'], 'alasan' => $alasan];
    }

    /** Label blok untuk tampilan, mis. "D4 Rekayasa Perangkat Lunak | Semester 4 | Kelas C". */
    private function labelBlok(array $b): string
    {
        return ($b['prodi_nama'] ?: ($b['prodi_pdf'] ?: 'Program studi tidak terbaca'))
            . ' | Semester ' . ($b['semester'] ?? '-') . ' | Kelas ' . ($b['kelas'] ?? '-');
    }
}