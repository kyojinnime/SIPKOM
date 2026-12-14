<?php

namespace App\Console\Commands;

use App\Models\JumlahKompen;
use App\Models\KompenSnapshot;
use App\Models\LogAktivitas;
use App\Models\Mahasiswa;
use App\Services\FormKompensasiArsipService;
use App\Services\KompenHitung;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Menemukan snapshot import kumulatif yang baseline-nya salah karena memakai
 * realisasi setelah tanggal cetak PDF. Laporan saja; perbaikan satu snapshot
 * harus diminta eksplisit dengan --mahasiswa, --snapshot, dan --terapkan.
 */
class PerbaikiImportKumulatif extends Command
{
    protected $signature = 'kompen:perbaiki-import-kumulatif
                            {--mahasiswa= : ID mahasiswa yang diperbaiki}
                            {--snapshot= : ID snapshot yang dikoreksi}
                            {--terapkan : Terapkan perbaikan (tanpa ini hanya laporan)}
                            {--aktifkan-kembali : Pulihkan baris yang terlanjur dibatalkan}';

    protected $description = 'Deteksi snapshot import kumulatif yang memakai realisasi setelah tanggal cetak PDF';

    public function handle(FormKompensasiArsipService $arsip): int
    {
        $snapshotId = (int) $this->option('snapshot');

        return $snapshotId > 0
            ? $this->perbaikiSatu($snapshotId, $arsip)
            : $this->laporan();
    }

    private function laporan(): int
    {
        $temuan = [];

        $snapshots = KompenSnapshot::where('mode', 'aktif')
            ->whereIn('status', ['naik', 'turun', 'tetap'])
            ->orderBy('id')->get();

        foreach ($snapshots as $s) {
            $benar = (int) (KompenHitung::terlaksanaSampai([$s->mahasiswa_id], $s->dicetak_pada)[$s->mahasiswa_id] ?? 0);
            if ($benar === (int) $s->terlaksana_as_of) {
                continue;
            }

            $deltaBenar = (int) $s->pdf_total + $benar - (int) $s->assigned_before;
            $temuan[] = [
                $s->id, $s->mahasiswa_id, $s->pdf_total, $s->assigned_before,
                $s->terlaksana_as_of, $benar, $s->delta, $deltaBenar,
                $deltaBenar - (int) $s->delta,
            ];
        }

        if (empty($temuan)) {
            $this->info('Tidak ada snapshot yang baseline-nya salah.');
            return self::SUCCESS;
        }

        $this->warn('Snapshot dengan baseline salah (as-of tersimpan != hitungan ulang):');
        $this->table(
            ['Snapshot', 'Mahasiswa', 'PDF', 'Assigned', 'As-of simpan', 'As-of benar', 'Delta', 'Delta benar', 'Selisih baris'],
            $temuan
        );
        $this->line('Perbaiki satu per satu, mis.: php artisan kompen:perbaiki-import-kumulatif --mahasiswa=8 --snapshot=1 --terapkan --aktifkan-kembali');

        return self::SUCCESS;
    }

    private function perbaikiSatu(int $snapshotId, FormKompensasiArsipService $arsip): int
    {
        $s = KompenSnapshot::find($snapshotId);
        if (! $s) {
            $this->error("Snapshot {$snapshotId} tidak ditemukan.");
            return self::FAILURE;
        }

        $mahasiswaId = (int) $this->option('mahasiswa');
        if ($mahasiswaId > 0 && $mahasiswaId !== (int) $s->mahasiswa_id) {
            $this->error('Snapshot bukan milik mahasiswa yang diminta.');
            return self::FAILURE;
        }

        $benar = (int) (KompenHitung::terlaksanaSampai([$s->mahasiswa_id], $s->dicetak_pada)[$s->mahasiswa_id] ?? 0);
        $deltaBenar = (int) $s->pdf_total + $benar - (int) $s->assigned_before;
        $selisih = $deltaBenar - (int) $s->delta;

        $baris = JumlahKompen::where('mahasiswa_id', $s->mahasiswa_id)
            ->where('periode_id', $s->periode_id)
            ->where('import_id', $s->import_id)
            ->first();

        if (! $baris) {
            $this->error('Baris jumlah_kompen untuk snapshot ini tidak ditemukan. Periksa manual.');
            return self::FAILURE;
        }

        $pulihkan = (bool) $this->option('aktifkan-kembali');

        $this->table(['Item', 'Sebelum', 'Sesudah'], [
            ['snapshot.terlaksana_as_of', $s->terlaksana_as_of, $benar],
            ['snapshot.delta', $s->delta, $deltaBenar],
            ['jumlah_kompen.jumlah_jam', $baris->jumlah_jam, max(0, (int) $baris->jumlah_jam + $selisih)],
            ['dibatalkan_pada', $baris->dibatalkan_pada ?? '-', $pulihkan ? '-' : ($baris->dibatalkan_pada ?? '-')],
        ]);

        if (! $this->option('terapkan')) {
            $this->warn('Laporan saja. Tambahkan --terapkan untuk mengubah data.');
            return self::SUCCESS;
        }

        DB::transaction(function () use ($s, $baris, $benar, $deltaBenar, $selisih, $pulihkan) {
            $row = JumlahKompen::whereKey($baris->id)->lockForUpdate()->firstOrFail();
            $snap = KompenSnapshot::whereKey($s->id)->lockForUpdate()->firstOrFail();

            $lamaBaris = $row->only(['jumlah_jam', 'dibatalkan_pada', 'alasan_batal', 'mulai_dihitung_id']);
            $lamaSnap = $snap->only(['terlaksana_as_of', 'delta', 'status']);

            $perubahan = ['jumlah_jam' => max(0, (int) $row->jumlah_jam + $selisih)];
            if ($pulihkan) {
                $perubahan += [
                    'dibatalkan_pada'   => null,
                    'alasan_batal'      => null,
                    'mulai_dihitung_id' => null,
                ];
            }
            $row->update($perubahan);

            $snap->update([
                'terlaksana_as_of' => $benar,
                'delta'            => $deltaBenar,
                'status'           => $deltaBenar > 0 ? 'naik' : ($deltaBenar < 0 ? 'turun' : 'tetap'),
            ]);

            LogAktivitas::catat('perbaikan_import_kumulatif', $row, [
                'baris' => $lamaBaris, 'snapshot' => $lamaSnap,
            ], [
                'baris' => $row->only(['jumlah_jam', 'dibatalkan_pada', 'alasan_batal', 'mulai_dihitung_id']),
                'snapshot' => $snap->only(['terlaksana_as_of', 'delta', 'status']),
            ]);
        });

        $mahasiswa = Mahasiswa::find($s->mahasiswa_id);
        if ($mahasiswa) {
            // Setelah pulih dan selesai, form langsung disalin ke arsip.
            $arsip->simpanJikaSelesai($mahasiswa, null, 'pemulihan data');
        }

        $this->info('Perbaikan diterapkan.');

        return self::SUCCESS;
    }
}
