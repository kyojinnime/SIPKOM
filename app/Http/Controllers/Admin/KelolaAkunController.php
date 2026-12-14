<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\DosenWali;
use App\Models\LogAktivitas;
use App\Models\Pengawas;
use App\Models\Periode;
use App\Models\RiwayatImpor;
use App\Models\User;
use App\Services\PenugasanAkun;
use App\Services\SesiAkun;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\Rule;

class KelolaAkunController extends Controller
{
    /**
     * Halaman Kelola Akun: dosen wali dan pengawas dalam satu halaman (dua tab).
     * Datanya sedikit (puluhan baris), jadi dimuat sekaligus; pencarian dan pindah tab dikerjakan JS.
     */
    public function index()
    {
        // withCount: jumlah penugasan kelas / ruang per orang dalam satu query, bukan satu query per baris
        $dosen = DosenWali::with('user')->withCount($this->hitungArg('dosen'))->orderBy('nama_dosen')->get();
        // Hasil query disimpan ke $pengawas agar ikut terkirim lewat compact() ke view
        $pengawas = Pengawas::with('user')->withCount($this->hitungArg('pengawas'))->orderBy('nama_pengawas')->get();

        return view('admin.kelola-akun', compact('dosen', 'pengawas'));
    }

    /** [BARU] Peta jenis akun: model, kolom nama, role, dan relasi yang dihitung. Tipe lain ditolak (404). */
    private function profil(string $tipe): array
    {
        return match ($tipe) {
            'dosen' => ['model' => DosenWali::class, 'kolomNama' => 'nama_dosen', 'role' => 'dosen_wali'],
            'pengawas' => ['model' => Pengawas::class,  'kolomNama' => 'nama_pengawas', 'role' => 'pengawas'],
            default => abort(404),
        };
    }

    /**
     * [BARU] Argumen withCount/loadCount per jenis akun.
     * Dosen wali: hanya penugasan di periode aktif (bukan semua periode, supaya angka tidak membengkak).
     * Pengawas: semua ruangnya.
     */
    private function hitungArg(string $tipe)
    {
        if ($tipe === 'dosen') {
            $idAktif = Periode::yangAktif()?->id;

            return ['penugasan' => fn ($q) => $q->where('periode_id', $idAktif)];
        }

        return ['ruang', 'ruangKedua'];
    }

    /**
     * [BARU] Aturan validasi popup. $userId diisi saat ubah agar email milik sendiri tidak dianggap bentrok.
     * Email = username (kolom username maksimal 50), jadi keduanya harus unik.
     */
    private function aturan(string $tipe, ?int $userId = null, ?int $itemId = null): array
    {
        $aturan = [
            'nama' => ['required', 'string', 'max:100'],
            'email' => [
                'required',
                'email:rfc',
                'max:50',
                Rule::unique('users', 'email')->ignore($userId),
                Rule::unique('users', 'username')->ignore($userId),
            ],
            // NIP/NIK wajib diisi admin. Identitas orang, jadi satu nomor hanya boleh
            // menunjuk satu akun, termasuk lintas dosen/pengawas dan username login.
            'nip' => ['required', 'digits_between:8,30'],
        ];

        $aturan['nip'][] = $tipe === 'dosen'
            ? Rule::unique('dosen_wali', 'nip')->ignore($itemId)
            : Rule::unique('pengawas', 'nip')->ignore($itemId);

        $aturan['nip'][] = $tipe === 'dosen'
            ? Rule::unique('pengawas', 'nip')
            : Rule::unique('dosen_wali', 'nip');

        // NIP dipakai sebagai alternatif login. Jangan sampai bentrok dengan
        // username/NIM akun lain, karena username diperiksa lebih dulu saat login.
        $aturan['nip'][] = $userId
            ? Rule::unique('users', 'username')->ignore($userId)
            : Rule::unique('users', 'username');

        return $aturan;
    }

    /** [BARU] Pesan error berbahasa Indonesia. */
    private function pesan(): array
    {
        return [
            'nama.required' => 'Nama wajib diisi.',
            'nama.max' => 'Nama maksimal 100 karakter.',
            'email.required' => 'Email wajib diisi.',
            'email.email' => 'Format email tidak valid.',
            'email.max' => 'Email maksimal 50 karakter.',
            'email.unique' => 'Email sudah dipakai akun lain.',
            'nip.required' => 'NIP/NIK wajib diisi.',
            'nip.digits_between' => 'NIP/NIK harus 8 sampai 30 digit angka.',
            'nip.unique' => 'NIP/NIK ini sudah dipakai akun lain.',
        ];
    }

    /** [BARU] Simpan akun baru (user + profil) dalam satu transaksi, balas JSON berisi HTML satu baris. */
    public function simpan(Request $request, string $tipe): JsonResponse
    {
        $p = $this->profil($tipe);
        $valid = $request->validate($this->aturan($tipe), $this->pesan());

        $item = DB::transaction(function () use ($valid, $p, $tipe) {
            // Akun login: username = email, password awal dari config, wajib ganti saat login pertama
            $user = User::create([
                'name' => $valid['nama'],
                'username' => $valid['email'],
                'email' => $valid['email'],
                'password' => config('sipkom.password_awal'), // di-hash otomatis oleh cast 'hashed'
                'role' => $p['role'],
                'is_active' => true,
                'must_change_password' => true,
            ]);

            // Profil terhubung ke akun tadi; NIP diisi admin di sini
            $item = $p['model']::create([
                'user_id' => $user->id,
                $p['kolomNama'] => $valid['nama'],
                'nip' => $valid['nip'] ?? null,
            ]);
            LogAktivitas::catat('akun_tambah', $item, null, [
                'tipe'  => $tipe,
                'nama'  => $valid['nama'],
                'email' => $valid['email'],
                'nip'   => $valid['nip'],
                'role'  => $p['role'],
            ]);

            return $item;
        });

        return $this->balasan(
            $tipe,
            $item,
            "{$valid['nama']} ditambahkan. Password awal: ".config('sipkom.password_awal'),
            201
        );
    }

    /** [BARU] Simpan perubahan nama/email. Email berubah berarti username login ikut berubah. */
    public function perbarui(Request $request, string $tipe, int $id): JsonResponse
    {
        $p = $this->profil($tipe);
        $item = $p['model']::with('user')->findOrFail($id);
        $lama = [
            'nama'  => $item->{$p['kolomNama']},
            'email' => $item->user->email,
            'nip'   => $item->nip,
        ];
        $valid = $request->validate($this->aturan($tipe, $item->user_id, $item->id), $this->pesan());

        DB::transaction(function () use ($valid, $item, $p, $lama) {
            $item->user->update([
                'name' => $valid['nama'],
                'username' => $valid['email'],
                'email' => $valid['email'],
            ]);
            $item->update([
                $p['kolomNama'] => $valid['nama'],
                'nip' => $valid['nip'],
            ]);
            LogAktivitas::catat('akun_ubah', $item, $lama, [
                'nama'  => $item->{$p['kolomNama']},
                'email' => $item->user->email,
                'nip'   => $item->nip,
            ]);
        });

        return $this->balasan($tipe, $item, 'Data akun diperbarui.');
    }

    /** [BARU] Aktifkan / nonaktifkan akun. Akun nonaktif tidak bisa login; data dan riwayat tetap aman. */
    public function toggle(string $tipe, int $id): JsonResponse
    {
        $p = $this->profil($tipe);
        $item = $p['model']::with('user')->findOrFail($id);

        $hasil = DB::transaction(function () use ($tipe, $item) {
            // Balik status akun
            $lamaAktif = $item->user->is_active;
            $item->user->update(['is_active' => ! $item->user->is_active]);
            $aktifSekarang = $item->user->is_active;

            // Nonaktif harus langsung memutus akses, termasuk sesi dan cookie "ingat saya",
            // tanpa menunggu pengguna membuka halaman ber-middleware role lagi.
            if (! $aktifSekarang) {
                SesiAkun::putuskan($item->user);
            }

            // Dosen wali: kelas pada periode aktif dilepas saat nonaktif dan dipulihkan saat aktif lagi.
            // Dengan begitu kelas tidak "tersandera" akun nonaktif dan muncul di dashboard admin.
            $jumlahPenugasan = 0;
            $dipulihkan = 0;
            if ($tipe === 'dosen') {
                if ($aktifSekarang) {
                    $dipulihkan = PenugasanAkun::pulihkan($item);
                } else {
                    $jumlahPenugasan = PenugasanAkun::lepas($item);
                }
            }

            $pesan = $aktifSekarang
                ? 'Akun diaktifkan kembali.'
                : 'Akun dinonaktifkan.';

            if ($tipe === 'dosen') {
                if (! $aktifSekarang && $jumlahPenugasan > 0) {
                    $pesan .= " {$jumlahPenugasan} kelas dilepas dan kini tampil sebagai belum ada dosen wali. Tetapkan penggantinya di Kelola Kelas.";
                } elseif ($aktifSekarang && $dipulihkan > 0) {
                    $pesan .= " {$dipulihkan} kelas yang masih kosong dikembalikan kepadanya.";
                } elseif ($aktifSekarang) {
                    $pesan .= ' Kelas yang sudah punya dosen wali lain tidak diambil kembali.';
                }
            } else {
                // Pengawas tidak punya penugasan periode; ruangnya tetap tercatat dan bisa dipindahkan admin
                $jumlah = $item->ruang()->count() + $item->ruangKedua()->count();
                if (! $aktifSekarang && $jumlah > 0) {
                    $pesan .= " Masih mengawasi {$jumlah} ruang, tetapkan pengawas pengganti.";
                }
            }

            LogAktivitas::catat('akun_toggle', $item, ['is_active' => $lamaAktif], [
                'is_active'        => $aktifSekarang,
                'jumlah_penugasan' => $jumlahPenugasan,
                'dipulihkan'       => $dipulihkan,
            ]);

            return $pesan;
        });

        return $this->balasan($tipe, $item, $hasil);
    }

    /** [BARU] Reset password ke password awal dan wajibkan ganti saat login berikutnya. */
    public function reset(string $tipe, int $id): JsonResponse
    {
        $p = $this->profil($tipe);
        $item = $p['model']::with('user')->findOrFail($id);

        DB::transaction(function () use ($item, $p, $tipe) {
            $item->user->update([
                'password' => config('sipkom.password_awal'), // di-hash otomatis oleh cast 'hashed'
                'must_change_password' => true,
            ]);

            // Password baru tidak berguna bila sesi/cookie lama masih bisa masuk.
            SesiAkun::putuskan($item->user);

            LogAktivitas::catat('akun_reset', $item, null, [
                'tipe' => $tipe,
                'nama' => $item->{$p['kolomNama']},
            ]);
        });

        return response()->json([
            'pesan' => 'Password '.$item->{$p['kolomNama']}.' direset ke password awal: '.config('sipkom.password_awal'),
        ]);
    }

    /** [BARU] Hapus permanen. DITOLAK (409) bila masih ada relasi; sarankan Nonaktifkan. */
    public function hapus(string $tipe, int $id): JsonResponse
    {
        $p = $this->profil($tipe);
        $item = $p['model']::with('user')->findOrFail($id);

        // Cek relasi aktif sebelum menghapus
        if ($tipe === 'dosen') {
            // Riwayat penugasan dan riwayat import menahan penghapusan agar jejak data aman.
            $punyaPenugasan = $item->penugasan()->exists();
            $punyaImpor = RiwayatImpor::where('user_id', $item->user_id)->exists();
            $tertahan = $punyaPenugasan || $punyaImpor;
            $alasan = 'Tidak bisa dihapus: dosen wali punya riwayat penugasan atau import. Gunakan Nonaktifkan.';
        } else {
            // Tabel kompen mungkin belum dimigrasi; cek hanya bila tabelnya ada
            $tertahan = $item->ruang()->exists() || $item->ruangKedua()->exists()
                || (Schema::hasTable('kompen') && DB::table('kompen')->where('divalidasi_oleh', $item->id)->exists());
            $alasan = 'Tidak bisa dihapus: pengawas masih punya ruang atau riwayat validasi. Gunakan Nonaktifkan.';
        }
        if ($tertahan) {
            return response()->json(['message' => $alasan], 409);
        }

        DB::transaction(function () use ($item, $tipe, $p) {
            $user = $item->user;
            LogAktivitas::catat('akun_hapus', $item, [
                'tipe'  => $tipe,
                'nama'  => $item->{$p['kolomNama']},
                'email' => $user?->email,
            ], null);

            $item->delete();   // profil dulu, karena user_id memakai restrictOnDelete
            $user?->delete();
        });

        return response()->json(['pesan' => 'Akun dihapus.', 'id' => $id]);
    }

    /** [BARU] Susun balasan JSON: pesan + HTML satu baris (memakai partial yang sama dengan halaman). */
    private function balasan(string $tipe, $item, string $pesan, int $status = 200): JsonResponse
    {
        $item->load('user')->loadCount($this->hitungArg($tipe));

        return response()->json([
            'pesan' => $pesan,
            'id' => $item->id,
            'html' => view('admin.partials.baris-akun', ['tipe' => $tipe, 'item' => $item])->render(),
        ], $status);
    }
}
