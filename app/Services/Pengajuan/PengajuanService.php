<?php

namespace App\Services\Pengajuan;

use App\Models\LogAktivitas;
use App\Models\Mahasiswa;
use App\Models\PengajuanKompen;
use App\Models\Ruang;
use App\Models\SesiRuang;
use App\Models\User;
use App\Services\KompenHitung;
use App\Services\NotifikasiService;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Alur sesi ruang dan pengajuan mahasiswa.
 *
 * Keputusan yang dijaga di sini:
 * - Kuota membatasi JUMLAH PENGAJUAN aktif (menunggu + diterima) pada sesi itu.
 * - Pengawas boleh menerima lebih sedikit dari kuota; sisa yang menunggu
 *   ditolak saat sesi ditutup.
 * - Satu mahasiswa maksimal 2 pengajuan aktif.
 * - Saat satu pengajuan diterima, pengajuan aktif lain mahasiswa itu dibatalkan.
 * - Semua transisi memakai lockForUpdate dan notifikasi di transaksi yang sama.
 */
class PengajuanService
{
    public function __construct(private NotifikasiService $notifikasi)
    {
    }

    /** Buka ruang: buat sesi baru dengan snapshot kuota. */
    public function bukaSesi(Ruang $ruang, User $pelaku, int $kuota): SesiRuang
    {
        return DB::transaction(function () use ($ruang, $pelaku, $kuota) {
            $item = Ruang::whereKey($ruang->id)->lockForUpdate()->firstOrFail();

            if (!$item->aktif) {
                throw ValidationException::withMessages([
                    'ruang' => 'Ruang nonaktif. Hubungi admin untuk mengaktifkan.',
                ]);
            }

            if ($item->status_tersedia) {
                throw ValidationException::withMessages([
                    'ruang' => 'Ruang sudah dibuka. Tutup dulu sebelum membuka sesi baru.',
                ]);
            }

            // Bersihkan sesi tertinggal (mis. admin menonaktifkan ruang tanpa menutup sesi)
            SesiRuang::where('ruang_id', $item->id)->terbuka()->lockForUpdate()->get()
                ->each(fn (SesiRuang $s) => $this->tutupSesiDalamTransaksi($s, $pelaku, 'Sesi lama ditutup.'));

            $sesi = SesiRuang::create([
                'ruang_id'    => $item->id,
                'kuota'       => max(1, $kuota),
                'dibuka_pada' => now(),
                'dibuka_oleh' => $pelaku->id,
            ]);

            $item->update(['kuota' => max(1, $kuota), 'status_tersedia' => true]);

            LogAktivitas::catat('sesi_buka', $sesi, null, [
                'ruang_id' => $item->id,
                'kuota'    => $sesi->kuota,
            ]);

            return $sesi->fresh();
        });
    }

    /** Tutup ruang: tutup sesi dan tolak semua pengajuan yang masih menunggu. */
    public function tutupSesi(Ruang $ruang, User $pelaku): int
    {
        return DB::transaction(function () use ($ruang, $pelaku) {
            $item = Ruang::whereKey($ruang->id)->lockForUpdate()->firstOrFail();

            $sesi = SesiRuang::where('ruang_id', $item->id)->terbuka()->lockForUpdate()->first();
            $ditolak = $sesi ? $this->tutupSesiDalamTransaksi($sesi, $pelaku, 'Ruang ditutup.') : 0;

            $item->update(['status_tersedia' => false]);

            LogAktivitas::catat('sesi_tutup', $sesi ?? $item, null, [
                'ruang_id' => $item->id,
                'ditolak'  => $ditolak,
            ]);

            return $ditolak;
        });
    }

    /** Ajukan kompensasi ke sesi ruang yang sedang terbuka. */
    public function ajukan(Mahasiswa $mahasiswa, SesiRuang $sesi, ?string $catatan = null): PengajuanKompen
    {
        return DB::transaction(function () use ($mahasiswa, $sesi, $catatan) {
            $item = SesiRuang::with('ruang')->whereKey($sesi->id)->lockForUpdate()->firstOrFail();

            if (!$item->masih_terbuka) {
                throw ValidationException::withMessages([
                    'sesi' => 'Sesi ini sudah ditutup.',
                ]);
            }

            $ruang = $item->ruang;
            if (!$ruang->aktif || !$ruang->status_tersedia) {
                throw ValidationException::withMessages([
                    'sesi' => 'Ruang tidak sedang menerima pengajuan.',
                ]);
            }

            // Kunci mahasiswa agar dua request bersamaan tidak sama-sama lolos
            // dari batas 2 pengajuan aktif. Sekalian periksa sisa di server,
            // karena tampilan saja tidak cukup (request langsung bisa melewatinya).
            $mahasiswaTerkunci = Mahasiswa::whereKey($mahasiswa->id)->lockForUpdate()->firstOrFail();
            $ring = KompenHitung::ringkasan($mahasiswaTerkunci);

            if ($ring['sisa'] <= 0) {
                throw ValidationException::withMessages([
                    'pengajuan' => $ring['status'] === KompenHitung::TIDAK_ADA
                        ? 'Kamu belum punya kewajiban kompensasi yang aktif.'
                        : 'Sisa jam kompensasi kamu 0. Kamu tidak bisa mengajukan kompensasi baru.',
                ]);
            }

            // B14: yang ditolak di ruang ini boleh mencoba lagi mulai besok,
            // tetapi tetap boleh memakai ruang lain pada hari yang sama.
            $ditolakHariIni = PengajuanKompen::where('mahasiswa_id', $mahasiswa->id)
                ->where('ruang_id', $ruang->id)
                ->where('status', PengajuanKompen::DITOLAK)
                ->whereDate('diproses_pada', now()->toDateString())
                ->exists();

            if ($ditolakHariIni) {
                throw ValidationException::withMessages([
                    'pengajuan' => 'Pengajuanmu di ruang ini ditolak hari ini. Silakan ajukan lagi besok atau pilih ruang lain.',
                ]);
            }

            $aktifMahasiswa = PengajuanKompen::where('mahasiswa_id', $mahasiswa->id)->aktif()->count();
            if ($aktifMahasiswa >= 2) {
                throw ValidationException::withMessages([
                    'pengajuan' => 'Kamu sudah punya 2 pengajuan aktif. Batalkan salah satu dulu.',
                ]);
            }

            $sudahDiSesi = PengajuanKompen::where('sesi_ruang_id', $item->id)
                ->where('mahasiswa_id', $mahasiswa->id)->aktif()->exists();
            if ($sudahDiSesi) {
                throw ValidationException::withMessages([
                    'pengajuan' => 'Kamu sudah punya pengajuan aktif di sesi ini.',
                ]);
            }

            $terpakai = PengajuanKompen::where('sesi_ruang_id', $item->id)->aktif()->count();
            if ($terpakai >= $item->kuota) {
                throw ValidationException::withMessages([
                    'sesi' => 'Kuota pengajuan sesi ini sudah penuh.',
                ]);
            }

            $pengajuan = PengajuanKompen::create([
                'sesi_ruang_id'  => $item->id,
                'ruang_id'       => $item->ruang_id,
                'mahasiswa_id'   => $mahasiswa->id,
                'status'         => PengajuanKompen::MENUNGGU,
                'tanggal_rencana' => now()->toDateString(),
                'catatan'        => $catatan,
                'batas_waktu'    => now()->addDays(PengajuanKompen::BATAS_HARI),
            ]);

            $this->notifikasiPengawas($pengajuan);
            LogAktivitas::catat('pengajuan_ajukan', $pengajuan, null, [
                'ruang_id' => $item->ruang_id,
                'sesi_id'  => $item->id,
            ]);

            return $pengajuan->load('ruang', 'mahasiswa');
        });
    }

    /** Terima pengajuan; batalkan pengajuan aktif lain milik mahasiswa. */
    public function terima(PengajuanKompen $pengajuan, User $pelaku): void
    {
        DB::transaction(function () use ($pengajuan, $pelaku) {
            // Urutan lock sama dengan tutupSesi (sesi dulu, baru pengajuan)
            // agar terima dan tutup sesi tidak saling deadlock.
            $sesiId = (int) PengajuanKompen::whereKey($pengajuan->id)->value('sesi_ruang_id');
            $sesi = SesiRuang::whereKey($sesiId)->lockForUpdate()->firstOrFail();

            $item = PengajuanKompen::whereKey($pengajuan->id)->lockForUpdate()->firstOrFail();
            $this->pastikanMenunggu($item);

            if (!$sesi->masih_terbuka) {
                throw ValidationException::withMessages([
                    'pengajuan' => 'Sesi sudah ditutup. Pengajuan tidak bisa diterima.',
                ]);
            }

            $item->update([
                'status'        => PengajuanKompen::DITERIMA,
                'diproses_oleh' => $pelaku->id,
                'diproses_pada' => now(),
                'alasan_tolak'  => null,
            ]);

            // Satu mahasiswa hanya boleh punya satu pengajuan diterima.
            $lain = PengajuanKompen::with('ruang', 'mahasiswa')
                ->where('mahasiswa_id', $item->mahasiswa_id)
                ->aktif()->whereKeyNot($item->id)->lockForUpdate()->get();

            foreach ($lain as $p) {
                $p->update([
                    'status'        => PengajuanKompen::DIBATALKAN,
                    'alasan_tolak'  => 'Pengajuan lain mahasiswa ini diterima.',
                    'diproses_oleh' => $pelaku->id,
                    'diproses_pada' => now(),
                ]);
                $this->notifikasiMahasiswa($p, 'Pengajuan dibatalkan',
                    'Pengajuanmu di ' . ($p->ruang->nama_ruang ?? 'ruang') . ' dibatalkan karena pengajuan lain diterima.');
                LogAktivitas::catat('pengajuan_batal', $p, null, ['otomatis' => true]);
            }

            $this->notifikasiMahasiswa($item, 'Pengajuan diterima',
                'Pengajuanmu di ' . ($item->ruang->nama_ruang ?? 'ruang') . ' diterima. Silakan datang sesuai jadwal.');
            LogAktivitas::catat('pengajuan_terima', $item, null, ['diproses_oleh' => $pelaku->id]);
        });
    }

    /** Tolak pengajuan dengan alasan opsional. */
    public function tolak(PengajuanKompen $pengajuan, User $pelaku, ?string $alasan = null): void
    {
        DB::transaction(function () use ($pengajuan, $pelaku, $alasan) {
            $item = PengajuanKompen::with('ruang', 'mahasiswa')->whereKey($pengajuan->id)->lockForUpdate()->firstOrFail();
            $this->pastikanMenunggu($item);

            $alasan = trim((string) $alasan) ?: null;

            $item->update([
                'status'        => PengajuanKompen::DITOLAK,
                'alasan_tolak'  => $alasan,
                'diproses_oleh' => $pelaku->id,
                'diproses_pada' => now(),
            ]);

            $this->notifikasiMahasiswa($item, 'Pengajuan ditolak',
                'Pengajuanmu di ' . ($item->ruang->nama_ruang ?? 'ruang') . ' ditolak.' . ($alasan ? ' Alasan: ' . $alasan : ''));
            LogAktivitas::catat('pengajuan_tolak', $item, null, ['alasan' => $alasan]);
        });
    }

    /** Batalkan pengajuan selama masih menunggu. */
    public function batalkan(PengajuanKompen $pengajuan, User $pelaku): void
    {
        DB::transaction(function () use ($pengajuan, $pelaku) {
            $item = PengajuanKompen::with('ruang')->whereKey($pengajuan->id)->lockForUpdate()->firstOrFail();
            $this->pastikanMenunggu($item);

            $item->update([
                'status'        => PengajuanKompen::DIBATALKAN,
                'diproses_oleh' => null,
                'diproses_pada' => now(),
                'alasan_tolak'  => 'Dibatalkan oleh mahasiswa.',
            ]);

            $this->notifikasiPengawas($item, 'Pengajuan dibatalkan',
                ($item->mahasiswa?->nama_mahasiswa ?? 'Mahasiswa') . ' membatalkan pengajuan di ' . ($item->ruang->nama_ruang ?? 'ruang') . '.');
            LogAktivitas::catat('pengajuan_batal', $item, null, ['oleh_mahasiswa' => $pelaku->id]);
        });
    }

    /** Tandai pengajuan menunggu yang lewat 3 hari sebagai kedaluwarsa. */
    public function kedaluwarsakan(): int
    {
        $jumlah = 0;

        PengajuanKompen::lewatBatas()->chunkById(100, function ($daftar) use (&$jumlah) {
            foreach ($daftar as $baris) {
                DB::transaction(function () use ($baris, &$jumlah) {
                    $item = PengajuanKompen::with('ruang', 'mahasiswa')
                        ->whereKey($baris->id)->lockForUpdate()->first();

                    if (!$item || $item->status !== PengajuanKompen::MENUNGGU || $item->batas_waktu->isFuture()) {
                        return;
                    }

                    $item->update([
                        'status'        => PengajuanKompen::KEDALUWARSA,
                        'alasan_tolak'  => 'Tidak ditanggapi dalam 3 hari.',
                        'diproses_pada' => now(),
                    ]);

                    $this->notifikasiMahasiswa($item, 'Pengajuan kedaluwarsa',
                        'Pengajuanmu di ' . ($item->ruang->nama_ruang ?? 'ruang') . ' kedaluwarsa karena tidak ditanggapi 3 hari.');
                    LogAktivitas::catat('pengajuan_kedaluwarsa', $item, null, null);

                    $jumlah++;
                });
            }
        });

        return $jumlah;
    }

    // ===== Alat bantu =====

    private function pastikanMenunggu(PengajuanKompen $item): void
    {
        if ($item->status !== PengajuanKompen::MENUNGGU) {
            throw ValidationException::withMessages([
                'pengajuan' => 'Pengajuan ini sudah diproses (status: ' . $item->label_status . ').',
            ]);
        }
    }

    private function tutupSesiDalamTransaksi(SesiRuang $sesi, User $pelaku, string $alasan): int
    {
        $pending = PengajuanKompen::with('ruang', 'mahasiswa')
            ->where('sesi_ruang_id', $sesi->id)->menunggu()->lockForUpdate()->get();

        foreach ($pending as $p) {
            $p->update([
                'status'        => PengajuanKompen::DITOLAK,
                'alasan_tolak'  => $alasan,
                'diproses_oleh' => $pelaku->id,
                'diproses_pada' => now(),
            ]);

            $this->notifikasiMahasiswa($p, 'Pengajuan ditolak',
                'Pengajuanmu di ' . ($p->ruang->nama_ruang ?? 'ruang') . ' ditolak. ' . $alasan);
            LogAktivitas::catat('pengajuan_tolak', $p, null, ['alasan' => $alasan, 'sesi_ditutup' => true]);
        }

        if ($sesi->masih_terbuka) {
            $sesi->update(['ditutup_pada' => now(), 'ditutup_oleh' => $pelaku->id]);
        }

        return $pending->count();
    }

    private function notifikasiPengawas(PengajuanKompen $p, string $judul = 'Pengajuan kompensasi baru', ?string $isi = null): void
    {
        $p->loadMissing('ruang.pengawas.user', 'ruang.pengawasKedua.user', 'mahasiswa');

        $penerima = collect([
            $p->ruang?->pengawas?->user_id,
            $p->ruang?->pengawasKedua?->user_id,
        ])->filter()->unique();

        $isi ??= ($p->mahasiswa?->nama_mahasiswa ?? 'Mahasiswa') . ' mengajukan kompensasi di '
            . ($p->ruang?->nama_ruang ?? 'ruang') . '.';

        foreach ($penerima as $userId) {
            $this->notifikasi->kirim((int) $userId, 'pengajuan', $judul, $isi, route('pengawas.pengajuan'));
        }
    }

    private function notifikasiMahasiswa(PengajuanKompen $p, string $judul, string $isi): void
    {
        $userId = $p->mahasiswa?->user_id;
        if ($userId) {
            $this->notifikasi->kirim((int) $userId, 'pengajuan', $judul, $isi, route('kompen-saya'));
        }
    }
}
