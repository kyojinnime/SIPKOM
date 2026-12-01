<?php

namespace App\Http\Controllers\Pengawas;

use App\Http\Controllers\Controller;
use App\Http\Requests\Pengawas\StatusRuangRequest;
use App\Http\Requests\Pengawas\UbahLokasiRequest;
use App\Models\LogAktivitas;
use App\Models\Kompen;
use App\Models\PengajuanKompen;
use App\Models\Ruang;
use App\Models\SesiRuang;
use App\Services\CakupanRuang;
use App\Services\Pengajuan\PengajuanService;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

/**
 * W2 Lokasi Kompensasi Saya: pengawas utama dan kedua mengelola ruangnya.
 * Isi ruang (jenis pekerjaan, deskripsi, kuota, foto) dan status buka/tutup.
 */
class LokasiSayaController extends Controller
{
    /** Daftar ruang yang dipegang, lengkap dengan peran (utama atau kedua). */
    public function index()
    {
        $user = auth()->user();
        $pengawas = CakupanRuang::pengawas($user);

        $ruang = CakupanRuang::ruang($user)
            ->with(['pengawas.user', 'pengawasKedua.user'])
            ->orderBy('nama_ruang')
            ->get();

        // Riwayat sesi buka kompen: dipakai untuk melihat apa yang pernah dibuka
        // dan mengunduh laporan per sesi.
        $riwayatSesi = SesiRuang::with('ruang')
            ->withCount([
                'pengajuan as diterima_count' => fn ($q) => $q->where('status', PengajuanKompen::DITERIMA),
                'pengajuan as menunggu_count' => fn ($q) => $q->where('status', PengajuanKompen::MENUNGGU),
            ])
            ->whereIn('ruang_id', $ruang->pluck('id'))
            ->orderByDesc('dibuka_pada')
            ->orderByDesc('id')
            ->limit(50)
            ->get();

        // Jam tercatat per sesi, satu query agregat (bukan per baris)
        $jamPerSesi = $this->jamPerSesi($riwayatSesi->pluck('id')->all());

        return view('pengawas.lokasi-saya.index', compact('ruang', 'pengawas', 'riwayatSesi', 'jamPerSesi'));
    }

    /**
     * Total jam realisasi per sesi, dihitung lewat pengajuan yang diterima pada sesi itu.
     * Realisasi lama tanpa pengajuan tidak menempel ke sesi mana pun.
     */
    private function jamPerSesi(array $sesiIds): array
    {
        if (empty($sesiIds)) {
            return [];
        }

        // Tidak memakai scope tervalidasi(): kolom status juga ada di pengajuan_kompen,
        // jadi kedua syarat ditulis dengan nama tabel penuh.
        return Kompen::query()
            ->join('pengajuan_kompen', 'kompen.pengajuan_id', '=', 'pengajuan_kompen.id')
            ->whereIn('pengajuan_kompen.sesi_ruang_id', $sesiIds)
            ->where('kompen.status', 'selesai')
            ->whereNotNull('kompen.divalidasi_pada')
            ->selectRaw('pengajuan_kompen.sesi_ruang_id AS sesi_id, SUM(kompen.jumlah_jam_pelaksanaan) AS jam')
            ->groupBy('pengajuan_kompen.sesi_ruang_id')
            ->pluck('jam', 'sesi_id')
            ->map(fn ($jam) => (int) $jam)
            ->all();
    }

    /**
     * Ubah isi ruang. Ruang nonaktif ditolak (409); semua perubahan tercatat di log.
     * Baris dikunci agar admin yang menonaktifkan ruang bersamaan tidak terlewat.
     */
    public function ubah(UbahLokasiRequest $request, int $ruang): JsonResponse
    {
        $hasil = DB::transaction(function () use ($request, $ruang) {
            $item = Ruang::whereKey($ruang)->lockForUpdate()->firstOrFail();

            if (!$item->aktif) {
                return ['galat' => 'Ruang nonaktif. Hubungi admin untuk mengaktifkan.', 'status' => 409];
            }

            $data = $request->validated();

            // Kolom yang tidak dikirim berarti dikosongkan (mis. semua tag dihapus di antarmuka)
            $data['jenis_pekerjaan'] = $data['jenis_pekerjaan'] ?? [];
            $data['deskripsi'] = $data['deskripsi'] ?? null;

            $fotoLama = $item->foto;
            $lama = [
                'jenis_pekerjaan' => $item->jenis_pekerjaan,
                'deskripsi'       => $item->deskripsi,
                'kuota'           => $item->kuota,
                'foto'            => $fotoLama,
            ];

            // Simpan berkas baru dulu; berkas lama baru dihapus setelah data tersimpan
            if ($request->hasFile('foto')) {
                $data['foto'] = $request->file('foto')->store('ruang', 'public');
            } else {
                unset($data['foto']);
            }

            $item->update($data);

            LogAktivitas::catat('ruang_ubah', $item, $lama, [
                'jenis_pekerjaan' => $item->jenis_pekerjaan,
                'deskripsi'       => $item->deskripsi,
                'kuota'           => $item->kuota,
                'foto'            => $item->foto,
            ]);

            // Hanya hapus berkas yang kita unggah sendiri (folder "ruang/");
            // nilai seperti "images/..." adalah data contoh di folder public, jangan disentuh.
            $hapusFoto = isset($data['foto']) && $fotoLama && str_starts_with($fotoLama, 'ruang/')
                ? $fotoLama
                : null;

            return ['item' => $item, 'hapusFoto' => $hapusFoto];
        });

        if (isset($hasil['galat'])) {
            return response()->json(['message' => $hasil['galat']], $hasil['status']);
        }

        // Di luar transaksi: data sudah tersimpan, jadi berkas lama aman dibuang.
        if ($hasil['hapusFoto']) {
            Storage::disk('public')->delete($hasil['hapusFoto']);
        }

        return response()->json([
            'pesan' => 'Ruang diperbarui.',
            'id'    => $hasil['item']->id,
        ]);
    }

    /** Buka atau tutup ruang. Buka membuat sesi baru dengan kuota; tutup menolak pengajuan menunggu. */
    public function status(StatusRuangRequest $request, int $ruang, PengajuanService $pengajuan): JsonResponse
    {
        $buka = (bool) $request->validated('tersedia');
        $item = Ruang::findOrFail($ruang);

        // Pemeriksaan awal supaya pesan 409 tetap sama seperti Sprint 3
        if ($buka) {
            if (!$item->aktif) {
                return response()->json(['message' => 'Ruang nonaktif. Hubungi admin untuk mengaktifkan.'], 409);
            }
            if ($item->status_tersedia) {
                return response()->json(['message' => 'Ruang sudah dibuka. Tutup dulu sebelum membuka sesi baru.'], 409);
            }

            $kuota = (int) ($request->validated('kuota') ?? $item->kuota ?? 0);
            if ($kuota < 1) {
                return response()->json(['message' => 'Isi kuota sesi dulu sebelum membuka ruang.'], 422);
            }

            try {
                $sesi = $pengajuan->bukaSesi($item, $request->user(), $kuota);
            } catch (ValidationException $e) {
                return response()->json(['message' => $e->validator->errors()->first()], 422);
            }

            return response()->json([
                'pesan'    => 'Ruang dibuka. Sesi baru dengan kuota ' . $sesi->kuota . '.',
                'id'       => $item->id,
                'sesi_id'  => $sesi->id,
            ]);
        }

        $ditolak = $pengajuan->tutupSesi($item, $request->user());

        return response()->json([
            'pesan' => 'Ruang ditutup.' . ($ditolak > 0 ? " {$ditolak} pengajuan menunggu ditolak." : ''),
            'id'    => $item->id,
        ]);
    }
}
