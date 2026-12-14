<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\RuangRequest;
use App\Models\LogAktivitas;
use App\Models\Pengawas;
use App\Models\Ruang;
use App\Services\Ruang\FotoRuang;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;

/**
 * Kelola Ruang (khusus admin): identitas ruang, penugasan pengawas, dan detail
 * isi ruang (foto, jenis pekerjaan, deskripsi, kuota bawaan).
 * Status buka/tutup tetap dijalankan dari Operasional Ruang.
 */
class RuangController extends Controller
{
    /** Halaman Kelola Ruang: daftar ruang, pilihan pengawas, dan angka ringkasan status. */
    public function index()
    {
        $ruang = $this->semuaRuang();
        $pengawas = Pengawas::with('user')->orderBy('nama_pengawas')->get();
        $dibuka = $this->hitungDibuka($ruang);
        $nonaktif = $ruang->where('aktif', false)->count();
        $tanpaKuota = $ruang->whereNull('kuota')->count();

        return view('admin.ruang.index', compact('ruang', 'pengawas', 'dibuka', 'nonaktif', 'tanpaKuota'));
    }

    /** Semua ruang (termasuk nonaktif) urut nama; kedua pengawas dan akunnya dimuat sekaligus agar tidak N+1. */
    private function semuaRuang()
    {
        return Ruang::with(['pengawas.user', 'pengawasKedua.user'])->orderBy('nama_ruang')->get();
    }

    /** Ruang yang sedang dibuka pengawas untuk kompensasi: aktif dan berstatus tersedia. */
    private function hitungDibuka($ruang): int
    {
        return $ruang->where('aktif', true)->where('status_tersedia', true)->count();
    }

    /** Nilai ruang yang dicatat di log; foto hanya path, bukan isi berkas. */
    private function nilaiLog(Ruang $ruang): array
    {
        return [
            'nama_ruang'        => $ruang->nama_ruang,
            'pengawas_id'       => $ruang->pengawas_id,
            'pengawas_kedua_id' => $ruang->pengawas_kedua_id,
            'jenis_pekerjaan'   => $ruang->jenis_pekerjaan,
            'deskripsi'         => $ruang->deskripsi,
            'kuota'             => $ruang->kuota,
            'foto'              => $ruang->foto,
        ];
    }

    /** Simpan ruang baru. Langsung aktif, berstatus Tutup, detail opsional boleh kosong. */
    public function store(RuangRequest $request): JsonResponse
    {
        $valid = $request->validated();
        unset($valid['hapus_foto']);

        if ($request->hasFile('foto')) {
            $valid['foto'] = FotoRuang::simpan($request->file('foto'));
        } else {
            unset($valid['foto']);
        }

        $ruang = DB::transaction(function () use ($valid) {
            $ruang = Ruang::create($valid + ['aktif' => true, 'status_tersedia' => false]);
            LogAktivitas::catat('ruang_tambah', $ruang, null, $this->nilaiLog($ruang));

            return $ruang;
        });

        return $this->balasan($ruang, 'Ruang ditambahkan.', 201);
    }

    /** Simpan perubahan identitas dan detail ruang. Status buka/tutup tidak disentuh. */
    public function update(RuangRequest $request, int $id): JsonResponse
    {
        $hasil = DB::transaction(function () use ($request, $id) {
            $ruang = Ruang::whereKey($id)->lockForUpdate()->firstOrFail();
            $lama = $this->nilaiLog($ruang);
            $valid = $request->validated();
            $fotoLama = null;
            unset($valid['hapus_foto']);

            // Simpan berkas baru dulu; berkas lama baru dihapus setelah data tersimpan
            if ($request->hasFile('foto')) {
                $valid['foto'] = FotoRuang::simpan($request->file('foto'));
                $fotoLama = $ruang->foto;
            } elseif ($request->boolean('hapus_foto')) {
                // Hapus foto tanpa unggahan pengganti; ruang kembali memakai ikon bawaan
                $valid['foto'] = null;
                $fotoLama = $ruang->foto;
            } else {
                unset($valid['foto']);
            }

            $ruang->update($valid);

            LogAktivitas::catat('ruang_ubah', $ruang, $lama, $this->nilaiLog($ruang));

            return ['ruang' => $ruang, 'fotoLama' => $fotoLama];
        });

        // Di luar transaksi: data sudah tersimpan, jadi berkas lama aman dibuang.
        FotoRuang::hapusLama($hasil['fotoLama']);

        return $this->balasan($hasil['ruang'], 'Ruang diperbarui.');
    }

    /**
     * Nonaktifkan atau aktifkan kembali ruang. Data tidak dihapus agar riwayat tetap utuh.
     * Saat dinonaktifkan, status ikut ditutup; saat diaktifkan kembali tetap Tutup
     * sampai pengawas membukanya sendiri.
     */
    public function toggle(int $id): JsonResponse
    {
        $hasil = DB::transaction(function () use ($id) {
            $ruang = Ruang::whereKey($id)->lockForUpdate()->firstOrFail();
            $lama = ['aktif' => $ruang->aktif, 'status_tersedia' => $ruang->status_tersedia];

            if ($ruang->aktif) {
                // Menutup sesi yang masih berjalan sekaligus menolak pengajuan menunggu
                if ($ruang->status_tersedia || $ruang->sesiTerbuka()->exists()) {
                    app(\App\Services\Pengajuan\PengajuanService::class)->tutupSesi($ruang, auth()->user());
                }
                $ruang->update(['aktif' => false, 'status_tersedia' => false]);
                $pesan = 'Ruang dinonaktifkan.';
            } else {
                $ruang->update(['aktif' => true]);
                $pesan = 'Ruang diaktifkan kembali. Status masih Tutup sampai pengawas membukanya.';
            }

            LogAktivitas::catat('ruang_toggle', $ruang, $lama, [
                'aktif'           => $ruang->aktif,
                'status_tersedia' => $ruang->status_tersedia,
            ]);

            return ['ruang' => $ruang, 'pesan' => $pesan];
        });

        return $this->balasan($hasil['ruang'], $hasil['pesan']);
    }

    /**
     * Susun balasan JSON: pesan, id, jumlah ruang dibuka, dan HTML seluruh daftar.
     * Seluruh daftar dikirim karena urutan nama bisa berubah setelah tambah atau ubah.
     */
    private function balasan(Ruang $ruang, string $pesan, int $status = 200): JsonResponse
    {
        $semua = $this->semuaRuang();

        $html = $semua->map(fn ($r, $i) => view('admin.ruang._baris', [
            'item' => $r, 'nomor' => $i + 1,
        ])->render())->implode('');

        return response()->json([
            'pesan'  => $pesan,
            'id'     => $ruang->id,
            'daftar' => $html,
            'dibuka' => $this->hitungDibuka($semua),
        ], $status);
    }
}
