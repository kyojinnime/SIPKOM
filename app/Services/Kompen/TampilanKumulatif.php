<?php

namespace App\Services\Kompen;

use App\Models\KompenSnapshot;
use App\Models\Mahasiswa;
use App\Services\KompenHitung;

/**
 * Angka yang ditampilkan ke pengguna: total kumulatif PDF terbaru, progres
 * sejak snapshot, sisa ledger, dan status form.
 *
 * Snapshot adalah dokumen pembanding; sisa tetap berasal dari ledger
 * (jumlah_kompen + koreksi_kompen - realisasi).
 */
class TampilanKumulatif
{
    /**
     * @param  int[]  $mahasiswaIds
     * @param  array<int,array>  $ringkasan  keluaran KompenHitung::ringkasanBanyak()
     * @return array<int,array>
     */
    public static function banyak(array $mahasiswaIds, array $ringkasan): array
    {
        $mahasiswaIds = array_values(array_unique(array_map('intval', $mahasiswaIds)));
        if (empty($mahasiswaIds)) {
            return [];
        }

        $snapshots = KompenSnapshot::whereIn('mahasiswa_id', $mahasiswaIds)
            ->where('mode', 'aktif')
            ->orderByDesc('id')
            ->get()
            ->groupBy('mahasiswa_id')
            ->map(fn ($rows) => $rows->first());

        $hasil = [];
        foreach ($mahasiswaIds as $id) {
            $r = $ringkasan[$id] ?? [
                'wajib' => 0, 'terlaksana' => 0, 'sisa' => 0,
                'status' => KompenHitung::TIDAK_ADA, 'label' => KompenHitung::label(KompenHitung::TIDAK_ADA),
            ];

            /** @var KompenSnapshot|null $s */
            $s = $snapshots->get($id);

            if ($s) {
                $total = (int) $s->pdf_total;
                $sisa = (int) ($r['sisa'] ?? 0);
                $terlaksana = max(0, $total - $sisa);
                $tanpaForm = $s->selesaiTanpaForm();
                $status = $tanpaForm ? 'selesai_tanpa_form' : ($r['status'] ?? KompenHitung::TIDAK_ADA);
                $label = $tanpaForm ? 'Selesai tanpa form' : ($r['label'] ?? KompenHitung::label($status));
                $tambahan = max(0, (int) $s->delta);
                $koreksi = (int) $s->koreksi;
            } else {
                // Data lama tanpa snapshot: pakai angka seumur hidup agar tidak berubah.
                $total = (int) ($r['wajib'] ?? 0);
                $sisa = (int) ($r['sisa'] ?? 0);
                $terlaksana = (int) ($r['terlaksana'] ?? 0);
                $status = $r['status'] ?? KompenHitung::TIDAK_ADA;
                $label = $r['label'] ?? KompenHitung::label($status);
                $tanpaForm = false;
                $tambahan = null;
                $koreksi = 0;
            }

            $persen = $total > 0
                ? min(100, (int) round($terlaksana / $total * 100))
                : ($sisa === 0 ? 100 : 0);

            $hasil[$id] = [
                'total'          => $total,
                'terlaksana'     => $terlaksana,
                'sisa'           => $sisa,
                'persen'         => $persen,
                'status'         => $status,
                'label'          => $label,
                'tambahan'       => $tambahan,
                'koreksi'        => $koreksi,
                'status_form'    => $tanpaForm ? 'tanpa_form' : 'boleh',
                'snapshot_status' => $s?->status,
                'snapshot_ada'   => $s !== null,
            ];
        }

        return $hasil;
    }

    /** @return array<string,mixed> */
    public static function untuk(Mahasiswa|int $mahasiswa, ?array $ringkasan = null): array
    {
        $id = $mahasiswa instanceof Mahasiswa ? $mahasiswa->id : $mahasiswa;
        $ringkasan ??= KompenHitung::ringkasan($id);

        return self::banyak([$id], [$id => $ringkasan])[$id];
    }
}
