<?php

namespace App\Services\Realisasi;

use App\Models\JumlahKompen;
use App\Models\Kompen;
use App\Models\LogAktivitas;
use App\Models\Mahasiswa;
use App\Models\PengajuanKompen;
use App\Models\PenugasanDosenWali;
use App\Models\Ruang;
use App\Models\User;
use App\Services\CakupanRuang;
use App\Services\FormKompensasiArsipService;
use App\Services\KompenHitung;
use App\Services\NotifikasiService;
use App\Services\Pengajuan\PengajuanService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Inti pencatatan realisasi jam kompensasi oleh pengawas (W5).
 *
 * Semua perubahan berjalan dalam satu transaksi dan mengunci baris jumlah_kompen
 * mahasiswa lebih dulu. Dengan begitu dua pengawas yang mencatat bersamaan
 * tidak bisa sama-sama lolos dari sisa jam yang sama.
 */
class RealisasiService
{
    public function __construct(
        private BuktiService $bukti,
        private NotifikasiService $notifikasi,
        private PengajuanService $pengajuan,
        private FormKompensasiArsipService $arsip,
    ) {
    }

    /** Baris aktif satu kelompok pencatatan. */
    public function barisKelompok(string $kelompokId)
    {
        return Kompen::where('kelompok_id', $kelompokId);
    }

    /**
     * Catat realisasi baru.
     *
     * $data: mahasiswa (Mahasiswa), ruang (Ruang), tanggal (Y-m-d), jam_kredit (int),
     *        jam_mulai?, jam_selesai?, kegiatan?, bukti (UploadedFile[]).
     */
    public function catat(User $pelaku, array $data): Kompen
    {
        /** @var Mahasiswa $mahasiswa */
        $mahasiswa = $data['mahasiswa'];
        /** @var Ruang $ruang */
        $ruang = $data['ruang'];
        $jam = (int) $data['jam_kredit'];

        return DB::transaction(function () use ($pelaku, $data, $mahasiswa, $ruang, $jam) {
            $this->pastikanPengajuan($data['pengajuan_id'] ?? null, $mahasiswa->id, $ruang->id, true);
            $this->kunciKewajiban($mahasiswa->id);

            $alokasi = AlokasiPeriode::bagi($mahasiswa, $jam);
            $kelompokId = (string) Str::uuid();

            $barisPertama = null;
            foreach ($alokasi as $bagian) {
                $baris = Kompen::create([
                    'jumlah_kompen_id'       => $bagian['jumlah_kompen_id'],
                    'mahasiswa_id'           => $mahasiswa->id,
                    'ruang_id'               => $ruang->id,
                    'status'                 => KompenHitung::SELESAI,
                    'tgl_kompen'             => $data['tanggal'],
                    'jam_mulai'              => $data['jam_mulai'] ?? null,
                    'jam_selesai'            => $data['jam_selesai'] ?? null,
                    'jumlah_jam_pelaksanaan' => $bagian['jam'],
                    'kegiatan'               => $data['kegiatan'] ?? null,
                    'divalidasi_oleh'        => CakupanRuang::pengawas($pelaku)?->id,
                    'divalidasi_pada'        => now(),
                    'dicatat_oleh'           => $pelaku->id,
                    'kelompok_id'            => $kelompokId,
                    'pengajuan_id'           => $data['pengajuan_id'] ?? null,
                ]);

                $barisPertama ??= $baris;
            }

            $this->bukti->simpan($data['bukti'] ?? [], $kelompokId, $pelaku->id);

            LogAktivitas::catat('realisasi_tambah', $barisPertama, null, [
                'kelompok_id' => $kelompokId,
                'mahasiswa_id' => $mahasiswa->id,
                'ruang_id'     => $ruang->id,
                'tanggal'      => $data['tanggal'],
                'jam'          => $jam,
                'alokasi'      => $alokasi,
                'jumlah_bukti' => count($data['bukti'] ?? []),
            ]);

            $this->kirimNotifikasiCatat($mahasiswa, $ruang, $jam);

            // Sisa 0 berarti kerja di ruang ini tuntas; simpan form sebagai arsip
            // lebih dulu, lalu lepas kuota mahasiswa tanpa menunggu tombol Selesaikan.
            if (KompenHitung::ringkasan($mahasiswa)['sisa'] === 0) {
                $this->arsip->simpanJikaSelesai($mahasiswa, $pelaku, 'selesai');
                $this->pengajuan->tutupKarenaSisaNol($mahasiswa, $pelaku);
            }

            return $barisPertama;
        });
    }

    /**
     * Ubah satu kelompok realisasi: baris lama di-soft-delete, alokasi baru dibuat
     * dengan kelompok_id yang sama agar foto bukti tetap menempel.
     *
     * $data sama dengan catat(), ditambah hapus_bukti (int[]).
     */
    public function ubah(string $kelompokId, User $pelaku, array $data): Kompen
    {
        /** @var Mahasiswa $mahasiswa */
        $mahasiswa = $data['mahasiswa'];
        /** @var Ruang $ruang */
        $ruang = $data['ruang'];
        $jam = (int) $data['jam_kredit'];

        return DB::transaction(function () use ($kelompokId, $pelaku, $data, $mahasiswa, $ruang, $jam) {
            // Kunci baris kelompok agar dua pengawas tidak mengubah kelompok yang sama bersamaan
            $lamaRows = Kompen::where('kelompok_id', $kelompokId)->lockForUpdate()->orderBy('id')->get();
            if ($lamaRows->isEmpty()) {
                abort(404);
            }

            // Identitas catatan tidak boleh berubah lewat request ubah. Pengaman kedua
            // setelah validasi request, agar bypass langsung ke service tetap ditolak.
            $barisLama = $lamaRows->first();
            if ((int) $barisLama->mahasiswa_id !== (int) $mahasiswa->getKey()
                || (int) $barisLama->ruang_id !== (int) $ruang->getKey()) {
                throw ValidationException::withMessages([
                    'ruang_id' => 'Mahasiswa dan ruang realisasi tidak bisa diubah. Hapus lalu catat ulang bila perlu.',
                ]);
            }

            $this->kunciKewajiban($mahasiswa->id);

            // Nilai lama untuk log dan perbandingan
            $nilaiLama = $this->ringkasKelompok($lamaRows);

            // Data lama tanpa pengajuan tetap mempertahankan nilai kosongnya
            $pengajuanId = $data['pengajuan_id'] ?? $lamaRows->first()->pengajuan_id;
            $this->pastikanPengajuan($pengajuanId, $mahasiswa->id, $ruang->id, false);

            // Soft delete baris lama lebih dulu, lalu hitung alokasi baru tanpa kelompok ini
            Kompen::where('kelompok_id', $kelompokId)->delete();

            $alokasi = AlokasiPeriode::bagi($mahasiswa, $jam, $kelompokId);

            $barisPertama = null;
            foreach ($alokasi as $bagian) {
                $baris = Kompen::create([
                    'jumlah_kompen_id'       => $bagian['jumlah_kompen_id'],
                    'mahasiswa_id'           => $mahasiswa->id,
                    'ruang_id'               => $ruang->id,
                    'status'                 => KompenHitung::SELESAI,
                    'tgl_kompen'             => $data['tanggal'],
                    'jam_mulai'              => $data['jam_mulai'] ?? null,
                    'jam_selesai'            => $data['jam_selesai'] ?? null,
                    'jumlah_jam_pelaksanaan' => $bagian['jam'],
                    'kegiatan'               => $data['kegiatan'] ?? null,
                    'divalidasi_oleh'        => CakupanRuang::pengawas($pelaku)?->id,
                    'divalidasi_pada'        => now(),
                    'dicatat_oleh'           => $pelaku->id,
                    'kelompok_id'            => $kelompokId,
                    'pengajuan_id'           => $pengajuanId,
                ]);

                $barisPertama ??= $baris;
            }

            $this->perbaruiBukti($kelompokId, $pelaku, $data);

            $nilaiBaru = $this->ringkasKelompok(Kompen::where('kelompok_id', $kelompokId)->get());

            LogAktivitas::catat('realisasi_ubah', $barisPertama, $nilaiLama, $nilaiBaru + [
                'kelompok_id' => $kelompokId,
                'ruang_id'    => $ruang->id,
            ]);

            $this->kirimNotifikasiUbah($mahasiswa, $ruang);

            // Koreksi jam yang membuat sisa 0 juga menutup pengajuan yang masih aktif.
            if (KompenHitung::ringkasan($mahasiswa)['sisa'] === 0) {
                $this->arsip->simpanJikaSelesai($mahasiswa, $pelaku, 'selesai');
                $this->pengajuan->tutupKarenaSisaNol($mahasiswa, $pelaku);
            }

            return $barisPertama;
        });
    }

    /**
     * Hapus (soft delete) seluruh baris satu kelompok. Bukti dan berkasnya dipertahankan
     * agar data bisa dipulihkan lewat tinker bila terjadi kesalahan.
     */
    public function hapus(string $kelompokId, User $pelaku): void
    {
        DB::transaction(function () use ($kelompokId, $pelaku) {
            $rows = Kompen::with('mahasiswa')->where('kelompok_id', $kelompokId)->lockForUpdate()->get();
            if ($rows->isEmpty()) {
                abort(404);
            }

            /** @var Mahasiswa $mahasiswa */
            $mahasiswa = $rows->first()->mahasiswa;
            $this->kunciKewajiban($mahasiswa->id);

            $nilaiLama = $this->ringkasKelompok($rows);
            $barisPertama = $rows->first();

            // Realisasi yang membuat selesai disimpan sebagai arsip sebelum dihapus.
            if (KompenHitung::ringkasan($mahasiswa)['status'] === KompenHitung::SELESAI) {
                $this->arsip->simpanJikaSelesai($mahasiswa, $pelaku, 'sebelum hapus realisasi');
            }

            Kompen::where('kelompok_id', $kelompokId)->delete();

            LogAktivitas::catat('realisasi_hapus', $barisPertama, $nilaiLama, null);
            $this->kirimNotifikasiHapus($mahasiswa, $pelaku);
        });
    }

    /**
     * Realisasi baru wajib menempel ke pengajuan yang sudah diterima.
     * Setelah pengajuan ditutup (selesai), catatan lama masih boleh diubah,
     * tetapi jam baru tidak boleh ditambahkan ke ruang itu.
     */
    private function pastikanPengajuan(?int $pengajuanId, int $mahasiswaId, int $ruangId, bool $wajib): void
    {
        if (!$pengajuanId) {
            if ($wajib) {
                throw ValidationException::withMessages([
                    'pengajuan_id' => 'Realisasi harus menempel ke pengajuan yang sudah diterima.',
                ]);
            }
            return;
        }

        $pengajuan = PengajuanKompen::find($pengajuanId);
        $boleh = $pengajuan !== null
            && ($pengajuan->status === PengajuanKompen::DITERIMA
                || (!$wajib && $pengajuan->status === PengajuanKompen::SELESAI));

        if (!$boleh
            || (int) $pengajuan->mahasiswa_id !== $mahasiswaId
            || (int) $pengajuan->ruang_id !== $ruangId) {
            throw ValidationException::withMessages([
                'pengajuan_id' => 'Pengajuan yang dipilih bukan pengajuan diterima untuk mahasiswa dan ruang ini.',
            ]);
        }
    }

    /** Kunci semua baris kewajiban mahasiswa agar sisa jam tidak dilampaui dua transaksi sekaligus. */
    private function kunciKewajiban(int $mahasiswaId): void
    {
        JumlahKompen::where('mahasiswa_id', $mahasiswaId)->lockForUpdate()->get();
    }

    /** Ringkasan nilai satu kelompok untuk log (total jam dan rincian per periode). */
    private function ringkasKelompok($rows): array
    {
        return [
            'tanggal' => $rows->first()?->tgl_kompen?->toDateString(),
            'jam'     => (int) $rows->sum('jumlah_jam_pelaksanaan'),
            'alokasi' => $rows->map(fn (Kompen $k) => [
                'jumlah_kompen_id' => (int) $k->jumlah_kompen_id,
                'jam'              => (int) $k->jumlah_jam_pelaksanaan,
            ])->values()->all(),
        ];
    }

    /**
     * Terapkan hapus_bukti[] dan bukti[] baru. Total setelah perubahan wajib 1-4 foto.
     * Jumlah diperiksa sebelum berkas lama dihapus, supaya transaksi gagal tidak menghapus apa pun.
     */
    private function perbaruiBukti(string $kelompokId, User $pelaku, array $data): void
    {
        $hapusIds = collect($data['hapus_bukti'] ?? [])->map(fn ($id) => (int) $id)->filter()->all();

        // Hanya hitung id yang benar-benar milik kelompok ini
        $idMilikKelompok = empty($hapusIds)
            ? []
            : \App\Models\KompenBukti::where('kelompok_id', $kelompokId)
                ->whereIn('id', $hapusIds)
                ->pluck('id')->all();

        $jumlahLama = $this->bukti->jumlah($kelompokId);
        $jumlahBaru = count($data['bukti'] ?? []);
        $sisa = $jumlahLama - count($idMilikKelompok) + $jumlahBaru;

        if ($sisa < 1 || $sisa > 4) {
            throw ValidationException::withMessages([
                'bukti' => "Total bukti harus 1 sampai 4 foto (setelah perubahan: {$sisa}).",
            ]);
        }

        $this->bukti->hapusSebagian($kelompokId, $idMilikKelompok);
        $this->bukti->simpan($data['bukti'] ?? [], $kelompokId, $pelaku->id);
    }

    // ===== Notifikasi (dibuat di transaksi yang sama) =====

    private function kirimNotifikasiCatat(Mahasiswa $mahasiswa, Ruang $ruang, int $jam): void
    {
        $sisa = KompenHitung::ringkasan($mahasiswa)['sisa'];
        $tautan = route('kompen-saya');

        if ($mahasiswa->user_id) {
            $this->notifikasi->kirim(
                (int) $mahasiswa->user_id,
                'realisasi',
                'Jam kompensasi dicatat',
                "{$jam} jam kompensasi dicatat di {$ruang->nama_ruang}. Sisa {$sisa} jam.",
                $tautan
            );
        }

        if ($sisa === 0) {
            $this->kirimNotifikasiSelesai($mahasiswa);
        }
    }

    private function kirimNotifikasiUbah(Mahasiswa $mahasiswa, Ruang $ruang): void
    {
        if ($mahasiswa->user_id) {
            $this->notifikasi->kirim(
                (int) $mahasiswa->user_id,
                'realisasi',
                'Catatan kompensasi diperbarui',
                "Catatan kompensasi Anda di {$ruang->nama_ruang} diperbarui.",
                route('kompen-saya')
            );
        }

        if (KompenHitung::ringkasan($mahasiswa)['sisa'] === 0) {
            $this->kirimNotifikasiSelesai($mahasiswa);
        }
    }

    private function kirimNotifikasiHapus(Mahasiswa $mahasiswa, User $pelaku): void
    {
        if ($mahasiswa->user_id) {
            $aktor = $pelaku->role === 'admin' ? 'admin' : 'pengawas';
            $this->notifikasi->kirim(
                (int) $mahasiswa->user_id,
                'realisasi',
                'Catatan kompensasi dihapus',
                "Satu catatan kompensasi Anda telah dihapus oleh {$aktor}.",
                route('kompen-saya')
            );
        }
    }

    /** Sisa 0: beri tahu mahasiswa dan dosen wali kelas pada periode aktif. */
    private function kirimNotifikasiSelesai(Mahasiswa $mahasiswa): void
    {
        $judul = 'Kompensasi selesai';
        $isi = 'Seluruh jam kompensasi Anda sudah terpenuhi.';

        if ($mahasiswa->user_id) {
            $this->notifikasi->kirim((int) $mahasiswa->user_id, 'selesai', $judul, $isi, route('kompen-saya'));
        }

        $periode = \App\Models\Periode::yangAktif();
        if (!$periode || !$mahasiswa->kelas_id) {
            return;
        }

        $dosen = PenugasanDosenWali::with('dosenWali')
            ->where('kelas_id', $mahasiswa->kelas_id)
            ->where('periode_id', $periode->id)
            ->first()?->dosenWali;

        if ($dosen?->user_id) {
            $this->notifikasi->kirim(
                (int) $dosen->user_id,
                'selesai',
                $judul,
                "Kompensasi {$mahasiswa->nama_mahasiswa} ({$mahasiswa->nim}) sudah selesai.",
                route('kompen.mahasiswa', $mahasiswa->id)
            );
        }
    }
}
