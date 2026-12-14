<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\DosenWali;
use App\Models\Kelas;
use App\Models\LogAktivitas;
use App\Models\Mahasiswa;
use App\Models\Pengawas;
use App\Models\Periode;
use App\Models\Prodi;
use App\Models\Ruang;
use App\Models\User;
use DateTimeImmutable;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** Halaman baca-saja jejak audit admin. Tidak ada aksi ubah atau hapus. */
class LogAktivitasController extends Controller
{
    public function index(Request $request): View
    {
        $aksiParam = $request->query('aksi', '');
        $aksi = is_string($aksiParam) ? trim($aksiParam) : '';

        // Hanya angka yang diterima; array atau teks asing diabaikan, bukan memicu warning.
        $userParam = $request->query('user');
        $userId = (is_string($userParam) || is_int($userParam)) && ctype_digit((string) $userParam)
            ? (int) $userParam
            : 0;

        $dari = $this->tanggal($request->query('dari'));
        $sampai = $this->tanggal($request->query('sampai'));

        // Rentang terbalik dibalik, bukan dibiarkan menghasilkan halaman kosong.
        if ($dari !== null && $sampai !== null && $dari > $sampai) {
            [$dari, $sampai] = [$sampai, $dari];
        }

        $q = LogAktivitas::query()
            ->when($aksi !== '', fn ($q) => $q->where('aksi', $aksi))
            ->when($userId > 0, fn ($q) => $q->where('user_id', $userId))
            // Perbandingan tanggal langsung (bukan whereDate) agar index created_at dipakai.
            ->when($dari, fn ($q) => $q->where('created_at', '>=', $dari.' 00:00:00'))
            ->when($sampai, fn ($q) => $q->where('created_at', '<=', $sampai.' 23:59:59'));

        $log = (clone $q)
            ->with('user')
            ->latest()
            ->paginate(30)
            ->withQueryString();

        $hariIni = (clone $q)
            ->where('created_at', '>=', now()->startOfDay())
            ->count();

        $pelaku = (clone $q)
            ->whereNotNull('user_id')
            ->distinct()
            ->count('user_id');

        return view('admin.log.index', [
            'log' => $log,
            'aksi' => $aksi,
            'userId' => $userId,
            'dari' => $dari,
            'sampai' => $sampai,
            'hariIni' => $hariIni,
            'pelaku' => $pelaku,
            'adaFilter' => $aksi !== '' || $userId > 0 || $dari !== null || $sampai !== null,
            'rentangCepat' => $this->rentangCepat($aksi, $userId, $dari, $sampai),
            'daftarAksi' => LogAktivitas::query()->select('aksi')->distinct()->orderBy('aksi')->pluck('aksi'),
            'daftarUser' => User::query()
                ->whereIn('id', LogAktivitas::query()->select('user_id')->whereNotNull('user_id')->distinct())
                ->orderBy('name')
                ->get(['id', 'name', 'role']),
            'namaReferensi' => $this->namaReferensi($log),
        ]);
    }

    /** Tiga rentang yang paling sering dipakai, tanpa perlu mengisi dua kolom tanggal. */
    private function rentangCepat(string $aksi, int $userId, ?string $dari, ?string $sampai): array
    {
        $hariIni = now()->toDateString();

        $rentang = [
            ['label' => 'Hari ini', 'dari' => $hariIni, 'sampai' => $hariIni],
            ['label' => '7 hari terakhir', 'dari' => now()->subDays(6)->toDateString(), 'sampai' => $hariIni],
            ['label' => '30 hari terakhir', 'dari' => now()->subDays(29)->toDateString(), 'sampai' => $hariIni],
        ];

        foreach ($rentang as &$r) {
            $r['aktif'] = $dari === $r['dari'] && $sampai === $r['sampai'];
            $r['url'] = route('admin.log', array_filter([
                'aksi' => $aksi !== '' ? $aksi : null,
                'user' => $userId > 0 ? $userId : null,
                'dari' => $r['dari'],
                'sampai' => $r['sampai'],
            ]));
        }

        return $rentang;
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

        // Peta kecil per halaman; jangan menembak query untuk daftar id kosong.
        $peta = fn (string $kelas, array $ids, string $kolom): array => $ids === []
            ? []
            : $kelas::whereKey($ids)->pluck($kolom, 'id')->all();

        $idRuang = $id(['ruang_id']);
        $idPengawas = $id(['pengawas_id', 'pengawas_kedua_id']);
        $idUser = $id(['diproses_oleh', 'oleh_mahasiswa']);
        $idKelas = $id(['kelas_id']);
        $idPeriode = $id(['periode_id']);

        // Nilai yang sama dipakai dua kolom (pengawas utama/kedua, diproses/oleh mahasiswa):
        // ambil sekali agar tidak ada query kembar.
        $namaPengawas = $peta(Pengawas::class, $idPengawas, 'nama_pengawas');
        $namaUser = $peta(User::class, $idUser, 'name');

        $namaKelas = $idKelas === [] ? [] : Kelas::whereKey($idKelas)
            ->get(['id', 'nama_kelas', 'angkatan'])
            ->mapWithKeys(fn (Kelas $k) => [$k->id => $k->nama_kelas.' ('.$k->angkatan.')'])
            ->all();

        $namaPeriode = $idPeriode === [] ? [] : Periode::whereKey($idPeriode)
            ->get(['id', 'semester', 'tahun_ajaran'])
            ->mapWithKeys(fn (Periode $p) => [$p->id => ucfirst($p->semester).' '.$p->tahun_ajaran])
            ->all();

        return [
            'ruang_id' => $peta(Ruang::class, $idRuang, 'nama_ruang'),
            'prodi_id' => $peta(Prodi::class, $id(['prodi_id']), 'nama_prodi'),
            'mahasiswa_id' => $peta(Mahasiswa::class, $id(['mahasiswa_id']), 'nama_mahasiswa'),
            'pengawas_id' => $namaPengawas,
            'pengawas_kedua_id' => $namaPengawas,
            'dosen_wali_id' => $peta(DosenWali::class, $id(['dosen_wali_id']), 'nama_dosen'),
            'diproses_oleh' => $namaUser,
            'oleh_mahasiswa' => $namaUser,
            'kelas_id' => $namaKelas,
            'periode_id' => $namaPeriode,
        ];
    }

    /** Terima hanya tanggal YYYY-MM-DD yang benar-benar ada; filter rusak diabaikan, bukan error 500. */
    private function tanggal(mixed $nilai): ?string
    {
        if (! is_string($nilai) || ! preg_match('/^\d{4}-\d{2}-\d{2}$/', $nilai)) {
            return null;
        }

        $tanggal = DateTimeImmutable::createFromFormat('!Y-m-d', $nilai);

        return $tanggal !== false && $tanggal->format('Y-m-d') === $nilai ? $nilai : null;
    }
}
