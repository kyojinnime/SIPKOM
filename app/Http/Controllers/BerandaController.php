<?php

namespace App\Http\Controllers;

use App\Models\JumlahKompen;
use App\Models\Kelas;
use App\Models\Periode;
use App\Models\PesanKonsultasi;
use App\Models\Ruang;
use App\Models\User;
use App\Services\GaleriKompen;
use App\Services\NotifikasiService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class BerandaController extends Controller
{
    /**
     * Menampilkan Beranda: statistik, form cek jam, galeri, dan lokasi kompensasi.
     * Hasil pencarian jam tidak lagi ditampilkan di sini; formulir cek jam
     * mengarah ke halaman Data Kompensasi publik.
     */
    public function index(Request $request): View
    {
        // Periode aktif menentukan data mana yang dihitung di statistik
        $periode = Periode::yangAktif();

        $q = $request->query('q', '');
        $q = is_string($q) ? mb_substr(trim($q), 0, 50) : '';

        $kelas = $request->query('kelas');
        $kelasTerpilih = is_scalar($kelas) ? (int) $kelas : 0;

        return view('beranda', [
            'periode' => $periode,
            'statistik' => $this->hitungStatistik($periode),
            'galeri' => $this->galeri(),
            'lokasi' => $this->lokasi(),
            'daftarKelas' => $periode ? Kelas::pilihanBerkompen($periode) : collect(),
            'q' => $q,
            'kelasTerpilih' => $kelasTerpilih,
        ]);
    }

    /**
     * Halaman Tentang SIPKOM: penjelasan sistem dan formulir pesan ke admin.
     * Tidak ada statistik di halaman ini, jadi data kompensasi tidak perlu dimuat.
     */
    public function tentang(): Response
    {
        return response()->view('tentang-sipkom')->withHeaders([
            // Halaman berisi form; jangan sampai dibingkai situs lain.
            'X-Frame-Options' => 'SAMEORIGIN',
            'X-Content-Type-Options' => 'nosniff',
            'Referrer-Policy' => 'strict-origin-when-cross-origin',
            // HTML berisi token CSRF; jangan disimpan cache bersama.
            'Cache-Control' => 'private, no-store',
        ]);
    }

    /**
     * Menyimpan pertanyaan dari formulir pesan ke admin lalu kembali ke halaman Tentang SIPKOM.
     * Admin menerima notifikasi dalam aplikasi supaya pesan tidak terlewat.
     */
    public function kirimKonsultasi(Request $request, NotifikasiService $notifikasi): RedirectResponse
    {
        // Validasi input; pesan error otomatis dikirim ke view lewat $errors
        $data = $request->validate([
            'email' => ['required', 'email', 'max:100'],
            'pertanyaan' => ['required', 'string', 'min:5', 'max:1000'],
        ], [
            'email.required' => 'Email wajib diisi.',
            'email.email' => 'Format email tidak valid.',
            'pertanyaan.required' => 'Pertanyaan wajib diisi.',
            'pertanyaan.min' => 'Pertanyaan minimal 5 karakter.',
        ]);

        DB::transaction(function () use ($data, $notifikasi) {
            $pesan = PesanKonsultasi::create($data);

            // Satu notifikasi per admin aktif, berisi potongan pertanyaan.
            // Tautan memakai jangkar pesan agar admin langsung mendarat di baris yang dimaksud.
            $ringkas = mb_substr(trim($data['pertanyaan']), 0, 120);
            $tautan = route('admin.pesan.index', [], false).'#pesan-'.$pesan->id;
            $daftar = User::where('role', 'admin')->where('is_active', true)->pluck('id')
                ->map(fn ($id) => [
                    'user_id' => (int) $id,
                    'jenis' => 'pesan_konsultasi',
                    'judul' => 'Pesan baru dari '.$data['email'],
                    'isi' => $ringkas,
                    'tautan' => $tautan,
                ])->all();

            $notifikasi->kirimBanyak($daftar);
        });

        return redirect()->to(route('tentang').'#pesan')
            ->with('sukses', 'Pesan terkirim. Admin akan membalas lewat email yang Anda isi.');
    }

    /**
     * Galeri Beranda: cuplikan enam pencatatan terbaru.
     * Aturan sumber foto ada di GaleriKompen (dipakai juga halaman galeri lengkap).
     */
    private function galeri()
    {
        return GaleriKompen::ambil(6);
    }

    /** Lokasi: ruang aktif, yang sedang tersedia lebih dulu. */
    private function lokasi()
    {
        return Ruang::with(['pengawas', 'sesiTerbuka.pengajuanAktif'])
            ->where('aktif', true)
            ->orderByDesc('status_tersedia')
            ->orderBy('nama_ruang')
            ->get();
    }

    /**
     * Menghitung tiga angka statistik Beranda untuk periode aktif.
     * Mahasiswa dianggap selesai bila sisa jam = 0.
     *
     * @return array{total:int, selesai:int, belum:int}
     */
    private function hitungStatistik(?Periode $periode): array
    {
        // Belum ada periode aktif -> semua angka nol
        if (! $periode) {
            return ['total' => 0, 'selesai' => 0, 'belum' => 0];
        }

        $baris = JumlahKompen::where('periode_id', $periode->id)
            ->whereNull('dibatalkan_pada')
            ->denganJamTerlaksana()
            ->get();

        $total = $baris->count();
        $selesai = $baris->filter(fn ($b) => $b->selesai)->count();

        return ['total' => $total, 'selesai' => $selesai, 'belum' => $total - $selesai];
    }
}
