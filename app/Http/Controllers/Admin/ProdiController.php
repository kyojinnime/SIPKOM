<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\LogAktivitas;
use App\Models\Prodi;
use Illuminate\Database\QueryException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class ProdiController extends Controller
{
    /** Halaman Kelola Program Studi. withCount: jumlah kelas per prodi dalam satu query. */
    public function index()
    {
        $prodi = Prodi::withCount('kelas')->orderBy('nama_prodi')->get();
        $totalKelas = $prodi->sum('kelas_count'); // sudah ada dari withCount, tanpa query tambahan

        return view('admin.prodi.index', compact('prodi', 'totalKelas'));
    }

    /**
     * Aturan validasi tambah dan ubah.
     * $id diisi saat ubah agar nama miliknya sendiri tidak dianggap bentrok.
     */
    private function aturan(?int $id = null): array
    {
        return [
            'nama_prodi' => ['required', 'string', 'max:100',
                             Rule::unique('prodi', 'nama_prodi')->ignore($id)],
        ];
    }

    /** Pesan galat berbahasa Indonesia. */
    private function pesan(): array
    {
        return [
            'nama_prodi.required' => 'Nama program studi wajib diisi.',
            'nama_prodi.max'      => 'Nama program studi maksimal 100 karakter.',
            'nama_prodi.unique'   => 'Program studi dengan nama ini sudah ada.',
        ];
    }

    /** Balasan 422 untuk nama bentrok, termasuk saat dua admin menyimpan bersamaan. */
    private function galatNamaBentrok(): JsonResponse
    {
        $pesan = 'Program studi dengan nama ini sudah ada.';

        return response()->json([
            'message' => $pesan,
            'errors'  => ['nama_prodi' => [$pesan]],
        ], 422);
    }

    /** Simpan prodi baru. Balasan 201 berisi pesan dan HTML satu baris. */
    public function store(Request $request): JsonResponse
    {
        $valid = $request->validate($this->aturan(), $this->pesan());

        try {
            $prodi = DB::transaction(function () use ($valid) {
                $prodi = Prodi::create($valid);
                LogAktivitas::catat('prodi_tambah', $prodi, null, ['nama_prodi' => $prodi->nama_prodi]);

                return $prodi;
            });
        } catch (QueryException $e) {
            if ((string) $e->getCode() === '23000') { return $this->galatNamaBentrok(); }
            throw $e;
        }

        return $this->balasan($prodi, 'Program studi ditambahkan.', 201);
    }

    /** Simpan perubahan nama prodi. */
    public function update(Request $request, int $id): JsonResponse
    {
        $prodi = Prodi::findOrFail($id);
        $lama = ['nama_prodi' => $prodi->nama_prodi];
        $valid = $request->validate($this->aturan($id), $this->pesan());

        try {
            DB::transaction(function () use ($prodi, $valid, $lama) {
                $prodi->update($valid);
                LogAktivitas::catat('prodi_ubah', $prodi, $lama, ['nama_prodi' => $prodi->nama_prodi]);
            });
        } catch (QueryException $e) {
            if ((string) $e->getCode() === '23000') { return $this->galatNamaBentrok(); }
            throw $e;
        }

        return $this->balasan($prodi, 'Program studi diperbarui.');
    }

    /** Hapus prodi. DITOLAK (409) bila masih dipakai kelas, supaya data kelas tidak yatim. */
    public function destroy(int $id): JsonResponse
    {
        $prodi = Prodi::findOrFail($id);

        // Cek relasi aktif sebelum menghapus
        $jumlahKelas = $prodi->kelas()->count();
        if ($jumlahKelas > 0) {
            return response()->json([
                'pesan' => "Tidak bisa dihapus: masih dipakai {$jumlahKelas} kelas.",
            ], 409);
        }

        try {
            DB::transaction(function () use ($prodi) {
                $prodi->delete();
                LogAktivitas::catat('prodi_hapus', $prodi, ['nama_prodi' => $prodi->nama_prodi], null);
            });
        } catch (QueryException $e) {
            // Kelas baru bisa ditambahkan di antara cek dan hapus: kunci asing menolak (23000).
            if ((string) $e->getCode() === '23000') {
                return response()->json([
                    'pesan' => 'Tidak bisa dihapus: prodi baru saja dipakai kelas.',
                ], 409);
            }
            throw $e;
        }

        return response()->json(['pesan' => 'Program studi dihapus.', 'id' => $id]);
    }

    /** Susun balasan JSON: pesan, id, dan HTML satu baris dari partial yang sama dengan halaman. */
    private function balasan(Prodi $prodi, string $pesan, int $status = 200): JsonResponse
    {
        $prodi->loadCount('kelas'); // jumlah kelas untuk teks di baris

        return response()->json([
            'pesan' => $pesan,
            'id'    => $prodi->id,
            'html'  => view('admin.prodi._baris', ['item' => $prodi])->render(),
        ], $status);
    }
}