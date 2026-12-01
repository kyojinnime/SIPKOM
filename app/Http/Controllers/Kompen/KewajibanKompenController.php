<?php

namespace App\Http\Controllers\Kompen;

use App\Http\Controllers\Controller;
use App\Http\Requests\Kompen\TambahKewajibanRequest;
use App\Models\JumlahKompen;
use App\Models\Kompen;
use App\Models\LogAktivitas;
use App\Models\Mahasiswa;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

/**
 * Tambah dan hapus kewajiban kompensasi manual.
 * Tambah dipakai bila mahasiswa belum punya baris pada periode itu, termasuk mahasiswa
 * yang belum pernah diimpor (datanya dibuat sekaligus di sini).
 * Hapus hanya bila belum ada realisasi; bila sudah ada, pakai Batalkan.
 */
class KewajibanKompenController extends Controller
{
    public function simpan(TambahKewajibanRequest $request): JsonResponse
    {
        $data = $request->validated();

        return DB::transaction(function () use ($request, $data) {
            $mahasiswa = $request->mahasiswaBaru()
                ? $this->buatMahasiswa($data)
                : Mahasiswa::findOrFail((int) $data['mahasiswa_id']);

            // Satu mahasiswa hanya boleh punya satu baris per periode (unique di database)
            $ada = JumlahKompen::where('mahasiswa_id', $mahasiswa->id)
                ->where('periode_id', (int) $data['periode_id'])
                ->first();

            // Baris yang pernah dibatalkan diaktifkan kembali sebagai kewajiban BARU:
            // jam dihitung dari 0 lagi, jam terlaksana sebelum pembatalan tidak dipakai.
            if ($ada && $ada->dibatalkan_pada !== null) {
                $lama = [
                    'jumlah_jam' => (int) $ada->jumlah_jam,
                    'keterangan' => $ada->keterangan,
                    'dibatalkan' => true,
                ];

                // Penanda: id realisasi terakhir saat ini; yang lebih lama dari ini diabaikan
                $idTerakhir = (int) (Kompen::where('mahasiswa_id', $mahasiswa->id)->max('id') ?? 0);

                $ada->update([
                    'jumlah_jam' => (int) $data['jumlah_jam'],
                    'keterangan' => ($data['keterangan'] ?? null) ?: null,
                    'dibatalkan_pada' => null,
                    'alasan_batal' => null,
                    'mulai_dihitung_id' => $idTerakhir ?: null,
                ]);
                LogAktivitas::catat('kewajiban_aktifkan', $ada, $lama, [
                    'jumlah_jam' => (int) $data['jumlah_jam'],
                    'keterangan' => $ada->keterangan,
                    'dibatalkan' => false,
                ]);

                return response()->json([
                    'pesan' => "Kewajiban {$mahasiswa->nama_mahasiswa} diaktifkan kembali: {$ada->jumlah_jam} jam. Jam terlaksana sebelumnya tidak dihitung.",
                ]);
            }

            if ($ada) {
                $pesan = 'Mahasiswa ini sudah punya kewajiban pada periode tersebut. Ubah jamnya lewat tombol Ubah.';

                return response()->json([
                    'message' => $pesan,
                    'errors' => ['mahasiswa_id' => [$pesan]],
                ], 422);
            }

            $baris = JumlahKompen::create([
                'mahasiswa_id' => $mahasiswa->id,
                'periode_id' => (int) $data['periode_id'],
                'jumlah_jam' => (int) $data['jumlah_jam'],
                'keterangan' => ($data['keterangan'] ?? null) ?: null,
            ]);

            LogAktivitas::catat('kewajiban_tambah', $baris, null, [
                'mahasiswa_id' => $mahasiswa->id,
                'periode_id' => (int) $data['periode_id'],
                'jumlah_jam' => (int) $data['jumlah_jam'],
                'keterangan' => $baris->keterangan,
                'mahasiswa_baru' => $request->mahasiswaBaru(),
            ]);

            return response()->json([
                'pesan' => "Kewajiban {$mahasiswa->nama_mahasiswa} ditambahkan: {$baris->jumlah_jam} jam.",
            ], 201);
        });
    }

    /**
     * Buat data mahasiswa beserta akun loginnya untuk mahasiswa yang belum pernah diimpor.
     * Aturan akun sama dengan hasil import: username = NIM, password awal dari config,
     * wajib ganti saat login pertama.
     */
    private function buatMahasiswa(array $data): Mahasiswa
    {
        $nama = trim((string) $data['nama_mahasiswa']);
        $nim = trim((string) $data['nim']);

        $akun = User::create([
            'name' => $nama,
            'username' => $nim,
            'email' => null,
            'password' => config('sipkom.password_awal'),
            'role' => 'mahasiswa',
            'is_active' => true,
            'must_change_password' => true,
        ]);

        $mahasiswa = Mahasiswa::create([
            'user_id' => $akun->id,
            'nim' => $nim,
            'nama_mahasiswa' => $nama,
            'kelas_id' => (int) $data['kelas_id'],
        ]);

        LogAktivitas::catat('mahasiswa_tambah_manual', $mahasiswa, null, [
            'nim' => $nim,
            'nama' => $nama,
            'kelas_id' => (int) $data['kelas_id'],
        ]);

        return $mahasiswa;
    }

    public function hapus(JumlahKompen $jumlahKompen): JsonResponse
    {
        Gate::authorize('delete', $jumlahKompen);

        return DB::transaction(function () use ($jumlahKompen) {
            $baris = JumlahKompen::with('mahasiswa')->whereKey($jumlahKompen->id)->lockForUpdate()->firstOrFail();

            // Riwayat realisasi (termasuk yang sudah dihapus) menahan penghapusan agar audit tetap utuh
            if ($baris->kompen()->withTrashed()->exists()) {
                return response()->json([
                    'message' => 'Tidak bisa dihapus: sudah ada realisasi. Gunakan Batalkan agar riwayatnya tetap tersimpan.',
                ], 422);
            }

            $nama = $baris->mahasiswa?->nama_mahasiswa ?? 'Mahasiswa';
            $jam = (int) $baris->jumlah_jam;

            $this->hapusBaris($baris);

            return response()->json(['pesan' => "Kewajiban {$nama} ({$jam} jam) dihapus."]);
        });
    }

    /**
     * Hapus beberapa kewajiban sekaligus (mis. membersihkan hasil import yang salah).
     * Baris yang sudah punya realisasi atau di luar cakupan akun dilewati, bukan menggagalkan semuanya.
     */
    public function hapusBanyak(Request $request): JsonResponse
    {
        Gate::authorize('viewAny', JumlahKompen::class);

        $data = $request->validate([
            'id' => ['required', 'array', 'min:1', 'max:200'],
            'id.*' => ['integer', 'min:1'],
        ]);

        $ids = array_values(array_unique(array_map('intval', $data['id'])));

        return DB::transaction(function () use ($request, $ids) {
            $daftar = JumlahKompen::with('mahasiswa')
                ->whereIn('id', $ids)->orderBy('id')->lockForUpdate()->get();

            $terhapus = 0;
            $dilewati = 0;

            foreach ($daftar as $baris) {
                if (! Gate::forUser($request->user())->allows('delete', $baris)
                    || $baris->kompen()->withTrashed()->exists()) {
                    $dilewati++;
                    continue;
                }

                $this->hapusBaris($baris);
                $terhapus++;
            }

            if ($terhapus === 0) {
                return response()->json([
                    'message' => 'Tidak ada kewajiban yang dihapus. Baris terpilih sudah punya realisasi, di luar cakupan Anda, atau sudah tidak ada.',
                ], 422);
            }

            $pesan = "{$terhapus} kewajiban dihapus.";
            if ($dilewati > 0) {
                $pesan .= " {$dilewati} dilewati karena sudah ada realisasi atau di luar cakupan Anda.";
            }

            return response()->json(['pesan' => $pesan]);
        });
    }

    /** Hapus satu baris beserta log auditnya. Pemanggil sudah memastikan tidak ada realisasi. */
    private function hapusBaris(JumlahKompen $baris): void
    {
        $jam = (int) $baris->jumlah_jam;

        $baris->delete();

        LogAktivitas::catat('kewajiban_hapus', $baris, [
            'mahasiswa_id' => $baris->mahasiswa_id,
            'periode_id' => $baris->periode_id,
            'jumlah_jam' => $jam,
            'keterangan' => $baris->keterangan,
        ], null);
    }
}
