<?php

namespace App\Services;

use App\Models\FormKompensasiArsip;
use App\Models\JumlahKompen;
use App\Models\KompenSnapshot;
use App\Models\Mahasiswa;
use App\Models\User;

/**
 * Menyimpan salinan beku Form Pelaksanaan Kompensasi saat mahasiswa selesai.
 * Dipakai saat realisasi terakhir masuk, saat form diunduh, sebelum kewajiban
 * dibatalkan, dan sebelum import mengubah baris yang sudah selesai.
 */
class FormKompensasiArsipService
{
    public function __construct(private FormKompensasiData $data)
    {
    }

    /** Simpan hanya bila mahasiswa benar-benar selesai dan bukan "selesai tanpa form". */
    public function simpanJikaSelesai(Mahasiswa $mahasiswa, ?User $oleh = null, ?string $alasan = null): ?FormKompensasiArsip
    {
        $snapshot = KompenSnapshot::terakhir($mahasiswa->id);
        if ($snapshot?->selesaiTanpaForm()) {
            return null;
        }

        if (KompenHitung::ringkasan($mahasiswa)['status'] !== KompenHitung::SELESAI) {
            return null;
        }

        return $this->simpan($mahasiswa, $oleh, $alasan);
    }

    /** Bangun isi form dari kondisi saat ini, lalu simpan sebagai arsip. */
    public function simpan(Mahasiswa $mahasiswa, ?User $oleh = null, ?string $alasan = null): FormKompensasiArsip
    {
        return $this->simpanDariIsi($mahasiswa, $this->data->ambil($mahasiswa), $oleh, $alasan);
    }

    /** Simpan isi yang sudah dihitung, agar pemanggil tidak menghitung form dua kali. */
    public function simpanDariIsi(Mahasiswa $mahasiswa, array $isi, ?User $oleh = null, ?string $alasan = null): FormKompensasiArsip
    {
        $data = [
            'nama'           => $mahasiswa->nama_mahasiswa,
            'nim'            => $mahasiswa->nim,
            'semester'       => $isi['semester'],
            'tingkat'        => $isi['tingkat'],
            'jumlah_jam'     => $isi['jumlah_jam'],
            'prodi'          => $isi['prodi'],
            'dosen_wali'     => $isi['dosen_wali'],
            'dosen_wali_nip' => $isi['dosen_wali_nip'],
            'pengawas'       => $isi['pengawas'],
            'baris'          => $isi['baris'],
            'total_baris'    => $isi['total_baris'],
            'dibuat'         => now()->locale('id')->translatedFormat('j F Y'),
        ];

        $hash = hash('sha256', json_encode($data));

        return FormKompensasiArsip::firstOrCreate(
            ['mahasiswa_id' => $mahasiswa->id, 'hash' => $hash],
            [
                'jumlah_kompen_id' => JumlahKompen::where('mahasiswa_id', $mahasiswa->id)
                    ->whereNull('dibatalkan_pada')->orderByDesc('id')->value('id'),
                'snapshot_id' => KompenSnapshot::terakhir($mahasiswa->id)?->id,
                'data'        => $data,
                'dibuat_pada' => now(),
                'dibuat_oleh' => $oleh?->id,
                'alasan'      => $alasan,
            ]
        );
    }
}
