<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\DosenWali;
use App\Models\LogAktivitas;
use App\Models\Mahasiswa;
use App\Models\Pengawas;
use App\Models\Prodi;
use App\Models\Ruang;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** Halaman baca-saja jejak audit admin. Tidak ada aksi ubah atau hapus. */
class LogAktivitasController extends Controller
{
    public function index(Request $request): View
    {
        $aksi = trim((string) $request->query('aksi', ''));
        $userId = (int) $request->query('user');
        $dari = $this->tanggal($request->query('dari'));
        $sampai = $this->tanggal($request->query('sampai'));

        $log = LogAktivitas::with('user')
            ->when($aksi !== '', fn ($q) => $q->where('aksi', $aksi))
            ->when($userId > 0, fn ($q) => $q->where('user_id', $userId))
            ->when($dari, fn ($q) => $q->whereDate('created_at', '>=', $dari))
            ->when($sampai, fn ($q) => $q->whereDate('created_at', '<=', $sampai))
            ->latest()
            ->paginate(30)
            ->withQueryString();

        return view('admin.log.index', [
            'log' => $log,
            'aksi' => $aksi,
            'userId' => $userId,
            'dari' => $dari,
            'sampai' => $sampai,
            'daftarAksi' => LogAktivitas::query()->select('aksi')->distinct()->orderBy('aksi')->pluck('aksi'),
            'daftarUser' => User::query()
                ->whereIn('id', LogAktivitas::query()->select('user_id')->whereNotNull('user_id')->distinct())
                ->orderBy('name')
                ->get(['id', 'name', 'role']),
            'namaReferensi' => $this->namaReferensi($log),
        ]);
    }

    /** Nama baris yang dirujuk id pada halaman ini, supaya perubahan tidak tampil sebagai angka. */
    private function namaReferensi($log): array
    {
        $id = fn (array $kunci): array => $log->getCollection()
            ->flatMap(function (LogAktivitas $item) use ($kunci) {
                $hasil = [];
                foreach ([$item->nilai_lama ?? [], $item->nilai_baru ?? []] as $data) {
                    foreach ($kunci as $k) {
                        if (isset($data[$k]) && is_numeric($data[$k])) {
                            $hasil[] = (int) $data[$k];
                        }
                    }
                }

                return $hasil;
            })
            ->unique()
            ->values()
            ->all();

        $idRuang = $id(['ruang_id']);
        $idPengawas = $id(['pengawas_id', 'pengawas_kedua_id']);
        $idUser = $id(['diproses_oleh', 'oleh_mahasiswa']);

        return [
            'ruang_id'          => Ruang::whereKey($idRuang)->pluck('nama_ruang', 'id'),
            'prodi_id'          => Prodi::whereKey($id(['prodi_id']))->pluck('nama_prodi', 'id'),
            'mahasiswa_id'      => Mahasiswa::whereKey($id(['mahasiswa_id']))->pluck('nama_mahasiswa', 'id'),
            'pengawas_id'       => Pengawas::whereKey($idPengawas)->pluck('nama_pengawas', 'id'),
            'pengawas_kedua_id' => Pengawas::whereKey($idPengawas)->pluck('nama_pengawas', 'id'),
            'dosen_wali_id'     => DosenWali::whereKey($id(['dosen_wali_id']))->pluck('nama_dosen', 'id'),
            'diproses_oleh'     => User::whereKey($idUser)->pluck('name', 'id'),
            'oleh_mahasiswa'    => User::whereKey($idUser)->pluck('name', 'id'),
        ];
    }

    /** Terima hanya tanggal YYYY-MM-DD yang valid; filter rusak diabaikan, bukan error 500. */
    private function tanggal(mixed $nilai): ?string
    {
        if (! is_string($nilai) || ! preg_match('/^\d{4}-\d{2}-\d{2}$/', $nilai)) {
            return null;
        }

        return strtotime($nilai) ? $nilai : null;
    }
}
