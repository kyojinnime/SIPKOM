<?php

namespace Database\Seeders;

use App\Models\DosenWali;
use App\Models\Kelas;
use App\Models\Pengawas;
use App\Models\PenugasanDosenWali;
use App\Models\Periode;
use App\Models\Prodi;
use App\Models\Ruang;
use App\Models\User;
use Illuminate\Database\Seeder;

/**
 * Data master SIPKOM dari Konteks/Update SIPKOM.xlsx:
 * prodi, periode, dosen wali, pengawas, ruang/lab, kelas, dan penugasan dosen wali.
 * Aman dijalankan berulang karena memakai firstOrCreate/updateOrCreate.
 */
class DataMasterSeeder extends Seeder
{
    public function run(): void
    {
        $password = (string) config('sipkom.password_awal');

        $prodi = $this->prodi();
        $periode = $this->periode();
        $dosen = $this->dosenWali($password);
        $pengawas = $this->pengawas($password);
        $this->ruang($pengawas);
        $kelas = $this->kelas($prodi);
        $this->penugasan($kelas, $periode, $dosen);
    }

    private function prodi(): array
    {
        $hasil = [];

        foreach ([
            'D3 Teknik Informatika',
            'D4 Rekayasa Perangkat Lunak',
            'D4 Keamanan Sistem Informasi',
        ] as $nama) {
            $hasil[$nama] = Prodi::firstOrCreate(['nama_prodi' => $nama]);
        }

        return $hasil;
    }

    private function periode(): array
    {
        $daftar = [
            ['2025/2026', 'genap', false],
            ['2026/2027', 'ganjil', true],
            ['2026/2027', 'genap', false],
            ['2027/2028', 'ganjil', false],
        ];

        $hasil = [];

        foreach ($daftar as [$tahun, $semester, $aktif]) {
            $hasil[$tahun.'|'.$semester] = Periode::updateOrCreate(
                ['tahun_ajaran' => $tahun, 'semester' => $semester],
                ['aktif' => $aktif]
            );
        }

        return $hasil;
    }

    private function dosenWali(string $password): array
    {
        $daftar = [
            ['Agus Tedyyana, M.Kom., Ph.D.', '198510052015041001', 'agustedyyana@polbeng.ac.id'],
            ['Fajar Ratnawati, S.Kom., M.Cs.', '198312122019032011', 'fajarratnawati@polbeng.ac.id'],
            ['Depandi Enda, S.ST., M.Kom.', '199005222019031010', 'depandienda@polbeng.ac.id'],
            ['Wahyat, S.Kom., M.Kom', '198911262020121006', 'wahyat@polbeng.ac.id'],
            ['Nurmi Hidayasari, S.T., M.Kom.', '199109012022032006', 'nurmihidayasari@polbeng.ac.id'],
            ['Desi Amirullah, M.T.', '198712092019031010', 'desiamirullah@polbeng.ac.id'],
            ['Kasmawi, M.Kom. CISA', '197706072014041001', 'kasmawi@polbeng.ac.id'],
            ['Miftahul Jannah, S.Pd., M.Kom.', '199409212024062002', 'miftahuljannah@polbeng.ac.id'],
            ['Nurul Fahmi, S.ST., M.T.', '198901312025211048', 'nurulfahmi@polbeng.ac.id'],
            ['Rezki Kurniati, S.Kom., M.Kom.', '198306162018032001', 'rezkikurniati@polbeng.ac.id'],
            ['Tengku Musri, S.ST., M.Kom.', '198503082024211009', 'tengkumusri@polbeng.ac.id'],
            ['Niky Hardinata, M.Kom.', '199203042025211058', 'nikyhardinata@polbeng.ac.id'],
            ['Danuri, M.Cs', '198508122014041001', 'danuri@polbeng.ac.id'],
            ['Fajri Profesio Putra, S.Kom., M.Cs.', '198805072015041003', 'fajriprofesioputra@polbeng.ac.id'],
            ['Jaroji', '198611072015041002', 'jaroji@polbeng.ac.id'],
            ['Lipantri Mashur Gultom', '198708122019031010', 'lipantrimashurgultom@polbeng.ac.id'],
            ['Mansur, S.Kom., M.Kom.', '198209192021211003', 'mansur@polbeng.ac.id'],
            ['Muhamad Nasir', '198611062019031006', 'muhamadnasir@polbeng.ac.id'],
            ['Sri Mawarni', '1979171220212008', 'srimawarni@polbeng.ac.id'],
            ['Supria, S.ST., M.Kom.', '198708122019031011', 'supria@polbeng.ac.id'],
            ['Afis Julianto, M.Kom', '199707302024061002', 'afisjulianto@polbeng.ac.id'],
            ['Desi Wahana, M. Li.', '198812012022032002', 'desiwahana@polbeng.ac.id'],
            ['Eko Prayitno, M.Kom.', '198512302019031006', 'ekoprayitno@polbeng.ac.id'],
            ['Elvi Rahmi, S.T., M.Kom.', '198705092022032004', 'elvirahmi@polbeng.ac.id'],
            ['Eva Kurniawaty', null, 'evakurniawaty@polbeng.ac.id'],
            ['Eva Yumami, S.Kom., M.T', '198904182022032008', 'evayumami@polbeng.ac.id'],
            ['I Gusti Agung Putu Mahendra, M.Kom.', '199907282025061009', 'igustiagungputumahendra@polbeng.ac.id'],
            ['Muhammad Asep Subandri, M.Kom.', '199212092022031006', 'muhammadasepsubandri@polbeng.ac.id'],
            ['Muhammad Ikhsan Wibowo, S.Kom., M.T.', '199207252025061007', 'muhammadikhsanwibowo@polbeng.ac.id'],
            ['Muhammad Ridho Nosa, S.T.,M.Kom', '199412102025211053', 'muhammadridhonosa@polbeng.ac.id'],
            ['PRETTI RISTRA, S.Pd., M.Ed.', '198710132022032004', 'prettiristra@polbeng.ac.id'],
            ['Zuliar Efendi, M.Kom.', '199605192025061008', 'zuliarefendi@polbeng.ac.id'],
            ['Ryci Rahmatil Fiska, S.Kom., M.Kom.', '199107112020122022', 'rycirahmatilfiska@polbeng.ac.id'],
        ];

        $hasil = [];

        foreach ($daftar as [$nama, $nip, $email]) {
            $user = $this->akun($nama, $email, 'dosen_wali', $password);
            $hasil[$nama] = DosenWali::updateOrCreate(
                ['user_id' => $user->id],
                ['nama_dosen' => $nama, 'nip' => $nip]
            );
        }

        return $hasil;
    }

    private function pengawas(string $password): array
    {
        $daftar = [
            ['Adelia Fitriyani, A.Md', '199005072025212057', 'adeliafitriyani@polbeng.ac.id'],
            ['Dedi Hermawan, A.Md', '198905222021211004', 'dedihermawan@polbeng.ac.id'],
            ['Isna Yulia, A.Md', '199006072015042004', 'isnayulia@polbeng.ac.id'],
            ['Nurhimaddin, A.Md', '199105312025211047', 'nurhimaddin@polbeng.ac.id'],
            ['Ayu Rahmadhani, S.Kom', '199601222025212044', 'ayurahmadhani@polbeng.ac.id'],
            ['Khairus Suhada, S.Kom', '199501142025211036', 'khairussuhada@polbeng.ac.id'],
            ['Mariam Marlina, A.Md', '199701232025062010', 'mariammarlina@polbeng.ac.id'],
            ['Supendi S,Kom', '198908242025211047', 'supendi@polbeng.ac.id'],
            ['Rapim Abrianto Saputra, A.Md', '198003272021211003', 'rapimabriantosaputra@polbeng.ac.id'],
        ];

        $hasil = [];

        foreach ($daftar as [$nama, $nip, $email]) {
            $user = $this->akun($nama, $email, 'pengawas', $password);
            $hasil[$nama] = Pengawas::updateOrCreate(
                ['user_id' => $user->id],
                ['nama_pengawas' => $nama, 'nip' => $nip]
            );
        }

        return $hasil;
    }

    private function ruang(array $pengawas): void
    {
        $daftar = [
            ['Lab. Sistem Informasi', 'Adelia Fitriyani, A.Md', null],
            ['Lab. Jaringan dan Komputer', 'Dedi Hermawan, A.Md', null],
            ['Lab. Keamanan Informasi', 'Adelia Fitriyani, A.Md', 'Isna Yulia, A.Md'],
            ['Lab. Multimedia', 'Supendi S,Kom', null],
            ['Jurusan', 'Rapim Abrianto Saputra, A.Md', null],
            ['Lab. Artificial Intelligence', 'Isna Yulia, A.Md', null],
            ['Lab. Software Testing', 'Nurhimaddin, A.Md', null],
            ['Lab. Software Developer', 'Ayu Rahmadhani, S.Kom', null],
            ['Lab. Internet of Things', 'Khairus Suhada, S.Kom', null],
            ['Lab. High Performance Komputing', 'Mariam Marlina, A.Md', null],
            ['Lab. Pemrograman', 'Mariam Marlina, A.Md', null],
        ];

        foreach ($daftar as [$nama, $utama, $kedua]) {
            Ruang::updateOrCreate(
                ['nama_ruang' => $nama],
                [
                    'pengawas_id' => $pengawas[$utama]->id,
                    'pengawas_kedua_id' => $kedua ? $pengawas[$kedua]->id : null,
                    'aktif' => true,
                    'status_tersedia' => false,
                ]
            );
        }
    }

    private function kelas(array $prodi): array
    {
        $daftar = [
            'D3 Teknik Informatika' => [
                2026 => ['A', 'B', 'C'],
                2025 => ['A', 'B', 'C'],
                2024 => ['A', 'B', 'C'],
            ],
            'D4 Rekayasa Perangkat Lunak' => [
                2026 => ['A', 'B', 'C'],
                2025 => ['A', 'B', 'C'],
                2024 => ['A', 'B', 'C'],
                2023 => ['A', 'B', 'C'],
            ],
            'D4 Keamanan Sistem Informasi' => [
                2026 => ['A', 'B'],
                2025 => ['A', 'B'],
                2024 => ['A', 'B'],
                2023 => ['A', 'B'],
            ],
        ];

        $hasil = [];

        foreach ($daftar as $namaProdi => $perAngkatan) {
            foreach ($perAngkatan as $angkatan => $huruf) {
                foreach ($huruf as $namaKelas) {
                    $kelas = Kelas::firstOrCreate([
                        'prodi_id' => $prodi[$namaProdi]->id,
                        'angkatan' => $angkatan,
                        'nama_kelas' => $namaKelas,
                    ]);

                    $hasil[$namaProdi.'|'.$angkatan.'|'.$namaKelas] = $kelas;
                }
            }
        }

        return $hasil;
    }

    private function penugasan(array $kelas, array $periode, array $dosen): void
    {
        $daftar = [
            ['D4 Rekayasa Perangkat Lunak', 2024, 'C', '2025/2026', 'genap', 'Eva Yumami, S.Kom., M.T'],
            ['D4 Rekayasa Perangkat Lunak', 2023, 'B', '2025/2026', 'genap', 'Eva Yumami, S.Kom., M.T'],
            ['D4 Rekayasa Perangkat Lunak', 2024, 'C', '2026/2027', 'ganjil', 'Eva Yumami, S.Kom., M.T'],
            ['D4 Rekayasa Perangkat Lunak', 2023, 'B', '2026/2027', 'ganjil', 'Eva Yumami, S.Kom., M.T'],
            ['D3 Teknik Informatika', 2025, 'C', '2026/2027', 'ganjil', 'Tengku Musri, S.ST., M.Kom.'],
        ];

        foreach ($daftar as [$namaProdi, $angkatan, $namaKelas, $tahun, $semester, $namaDosen]) {
            PenugasanDosenWali::updateOrCreate(
                [
                    'kelas_id' => $kelas[$namaProdi.'|'.$angkatan.'|'.$namaKelas]->id,
                    'periode_id' => $periode[$tahun.'|'.$semester]->id,
                ],
                ['dosen_wali_id' => $dosen[$namaDosen]->id]
            );
        }
    }

    private function akun(string $nama, string $email, string $role, string $password): User
    {
        $user = User::where('username', $email)->orWhere('email', $email)->first();

        if (! $user) {
            return User::create([
                'name' => $nama,
                'username' => $email,
                'email' => $email,
                'password' => $password,
                'role' => $role,
                'is_active' => true,
                'must_change_password' => true,
            ]);
        }

        $user->update([
            'name' => $nama,
            'username' => $email,
            'email' => $email,
            'role' => $role,
            'is_active' => true,
        ]);

        return $user;
    }
}
