{{-- Header: logo, menu per peran, lonceng, dan dropdown akun. --}}
@php
    // Jumlah notifikasi belum dibaca untuk badge lonceng (0 untuk tamu)
    $jumlahNotif = auth()->check() ? app(\App\Services\NotifikasiService::class)->jumlahBelumDibaca(auth()->id()) : 0;

    $peran = auth()->check() ? auth()->user()->role : null;

    // Menu dikelompokkan per domain agar header tidak meluber.
    // 'pola' = daftar pola nama rute (array, karena routeIs butuh argumen terpisah),
    // dipakai agar hanya menu yang sedang dibuka yang menyala.
    // 'kecuali' = pola yang tidak boleh ikut menyalakan menu ini.
    // 'anak' = submenu; induk menyala bila salah satu anaknya aktif.
    $menu = [];

    // Jumlah pesan konsultasi yang belum dibaca (hanya ditampilkan ke admin)
    $pesanBaru = $peran === 'admin'
        ? \App\Models\PesanKonsultasi::where('sudah_dibaca', false)->count()
        : 0;

    // Halaman umum untuk peran yang login. Hanya untuk melihat; aksi tulis
    // tetap dijaga middleware role di routes/web.php.
    // Dikelompokkan agar header tidak meluber di layar 1101-1280 px.
    $menuInformasi = [
        ['nama' => 'Lokasi Kompensasi', 'url' => route('publik.lokasi'), 'pola' => 'publik.lokasi'],
        ['nama' => 'Galeri Kompensasi', 'url' => route('publik.galeri'), 'pola' => 'publik.galeri'],
        ['nama' => 'Tentang Sipkom', 'url' => route('tentang'), 'pola' => 'tentang'],
    ];
    $grupInformasi = [
        'nama' => 'Informasi',
        'pola' => ['publik.lokasi', 'publik.galeri', 'tentang'],
        'anak' => $menuInformasi,
    ];

    // Mahasiswa memakai halaman aksi "Lokasi Kompensasi"; tautan Lokasi publik
    // tidak diulang di grup Informasi agar tidak ada dua pintu ke fungsi yang sama.
    $grupInformasiMahasiswa = [
        'nama' => 'Informasi',
        'pola' => ['publik.galeri', 'tentang'],
        'anak' => array_values(array_filter(
            $menuInformasi,
            fn (array $item) => $item['pola'] !== 'publik.lokasi'
        )),
    ];

    if ($peran === null) {
        // Tamu: halaman publik. Semua hanya untuk melihat; aksi tetap butuh login.
        $menu = [
            ['nama' => 'Beranda', 'url' => route('beranda'), 'pola' => 'beranda'],
            ['nama' => 'Data Kompensasi', 'url' => route('publik.data'), 'pola' => 'publik.data'],
            ['nama' => 'Lokasi Kompensasi', 'url' => route('publik.lokasi'), 'pola' => 'publik.lokasi'],
            ['nama' => 'Galeri Kompensasi', 'url' => route('publik.galeri'), 'pola' => 'publik.galeri'],
            ['nama' => 'Tentang Sipkom', 'url' => route('tentang'), 'pola' => 'tentang'],
        ];
    } elseif ($peran === 'mahasiswa') {
        $menu = [
            ['nama' => 'Beranda', 'url' => route('beranda'), 'pola' => 'beranda'],
            ['nama' => 'Kompensasi Saya', 'url' => route('kompen-saya'), 'pola' => 'kompen-saya'],
            // Menu umum: hanya melihat. Lokasi publik digantikan menu Lokasi Kompensasi.
            ['nama' => 'Data Kompensasi', 'url' => route('publik.data'), 'pola' => 'publik.data'],
            ['nama' => 'Lokasi Kompensasi', 'url' => route('mahasiswa.lokasi'), 'pola' => 'mahasiswa.lokasi*'],
            // Informasi diletakkan paling kanan, seperti nav peran lain.
            $grupInformasiMahasiswa,
        ];
    } elseif ($peran === 'dosen_wali') {
        $menu = [
            ['nama' => 'Beranda', 'url' => route('beranda'), 'pola' => 'beranda'],
            ['nama' => 'Data Kompensasi', 'url' => route('kompen.index'), 'pola' => 'kompen.*', 'kecuali' => 'kompen.pemantauan'],
            ['nama' => 'Pemantauan', 'url' => route('kompen.pemantauan'), 'pola' => 'kompen.pemantauan'],
            // Informasi diletakkan paling kanan agar nav dosen hanya satu baris.
            $grupInformasi,
        ];
    } elseif ($peran === 'pengawas') {
        $menu = [
            ['nama' => 'Beranda', 'url' => route('beranda'), 'pola' => 'beranda'],
            ['nama' => 'Dashboard', 'url' => route('pengawas.dashboard'), 'pola' => 'pengawas.dashboard'],
            ['nama' => 'Data Kompensasi', 'url' => route('publik.data'), 'pola' => 'publik.data'],
            ['nama' => 'Ruang Saya', 'url' => route('pengawas.lokasi'), 'pola' => 'pengawas.lokasi*'],
            [
                'nama' => 'Pengawasan',
                'pola' => ['pengawas.pengawasan*', 'pengawas.pengajuan*'],
                'anak' => [

                    ['nama' => 'Pengajuan Masuk', 'url' => route('pengawas.pengajuan'), 'pola' => 'pengawas.pengajuan*'],
                    ['nama' => 'Data Diawasi', 'url' => route('pengawas.pengawasan'), 'pola' => 'pengawas.pengawasan*'],
                ],
            ],
            // Informasi diletakkan paling kanan agar nav pengawas hanya satu baris.
            $grupInformasi,
            // ['nama' => 'Laporan', 'url' => route('pengawas.laporan'), 'pola' => 'pengawas.laporan*'],
        ];
    } elseif ($peran === 'admin') {
        $menu = [
            ['nama' => 'Beranda', 'url' => route('beranda'), 'pola' => 'beranda'],
            ['nama' => 'Dashboard', 'url' => route('admin.dashboard'), 'pola' => 'admin.dashboard'],
            ['nama' => 'Data Kompensasi', 'url' => route('kompen.index'), 'pola' => 'kompen.*', 'kecuali' => 'kompen.pemantauan'],
            [
                'nama' => 'Monitoring',
                'pola' => ['kompen.pemantauan', 'pengawas.pengawasan*', 'pengawas.pengajuan*'],
                'anak' => [
                    ['nama' => 'Pemantauan', 'url' => route('kompen.pemantauan'), 'pola' => 'kompen.pemantauan'],
                    ['nama' => 'Pengajuan', 'url' => route('pengawas.pengajuan'), 'pola' => 'pengawas.pengajuan*'],
                    ['nama' => 'Pengawasan', 'url' => route('pengawas.pengawasan'), 'pola' => 'pengawas.pengawasan*'],
                    // ['nama' => 'Laporan', 'url' => route('pengawas.laporan'), 'pola' => 'pengawas.laporan*'],
                ],
            ],
            [
                'nama' => 'Data Master',
                'pola' => ['admin.prodi.*', 'admin.kelas.*', 'admin.periode.*', 'admin.ruang.*'],
                'anak' => [
                    ['nama' => 'Program Studi', 'url' => route('admin.prodi.index'), 'pola' => 'admin.prodi.*'],
                    ['nama' => 'Kelas', 'url' => route('admin.kelas.index'), 'pola' => 'admin.kelas.*'],
                    ['nama' => 'Periode', 'url' => route('admin.periode.index'), 'pola' => 'admin.periode.*'],
                    ['nama' => 'Ruang Kompensasi', 'url' => route('admin.ruang.index'), 'pola' => 'admin.ruang.*',
                     'kecuali' => 'admin.ruang.operasional'],
                    ['nama' => 'Operasional Ruang', 'url' => route('admin.ruang.operasional'), 'pola' => 'admin.ruang.operasional'],
                ],
            ],
            [
                'nama' => 'Akun',
                'pola' => ['admin.akun*', 'admin.pesan*', 'admin.log*'],
                'anak' => [
                    ['nama' => 'Kelola Akun', 'url' => route('admin.akun'), 'pola' => 'admin.akun*'],
                    [
                        'nama' => 'Pesan Masuk',
                        'url'  => route('admin.pesan.index'),
                        'pola' => 'admin.pesan*',
                        'lencana' => $pesanBaru,
                    ],
                    ['nama' => 'Log Aktivitas', 'url' => route('admin.log'), 'pola' => 'admin.log*'],
                ],
            ],
        ];
    }

    $labelRole = [
        'admin' => 'Admin',
        'dosen_wali' => 'Dosen Wali',
        'pengawas' => 'Pengawas Lapangan',
        'mahasiswa' => 'Mahasiswa',
    ];
@endphp

<header class="header">
    <div class="header__isi kontainer">
        {{-- Logo dan nama sistem --}}
        <a href="{{ route('beranda') }}" class="brand">
            <span class="brand__merek">
                <img src="{{ asset('images/logo-sipkom-ikon.png') }}" alt="" class="brand__logo">
                <span class="brand__sipkom">SIPKOM</span>
            </span>
            <span class="brand__nama">SISTEM PENGELOLAAN<br>KOMPENSASI MAHASISWA</span>
        </a>

        {{-- Tombol hamburger: hanya tampil di layar kecil --}}
        <button type="button" class="header__toggle" id="menuToggle" aria-label="Buka menu" aria-expanded="false"
            aria-controls="menuPanel">
            <span></span><span></span><span></span>
        </button>

        {{-- Panel berisi menu dan tombol; di layar kecil menjadi dropdown --}}
        <div class="header__panel" id="menuPanel">
            <nav class="nav" aria-label="Menu utama">
                @foreach ($menu as $m)
                    @if (!empty($m['anak']))
                        {{-- Menu berkelompok: tombol membuka daftar anaknya --}}
                        @php $indukAktif = request()->routeIs($m['pola']); @endphp
                        <div class="nav-dropdown" data-nav-dropdown>
                            <button type="button"
                                    class="nav__link nav__link--dropdown {{ $indukAktif ? 'nav__link--aktif' : '' }}"
                                    data-nav-dropdown-tombol aria-haspopup="true" aria-expanded="false">
                                {{ $m['nama'] }}
                            </button>
                            <div class="nav-dropdown__menu" data-nav-dropdown-menu hidden>
                                @foreach ($m['anak'] as $anak)
                                    @php
                                        // Anak yang 'kecuali' tidak menyala di halaman yang dikecualikan,
                                        // supaya induk dan anak yang pola rutenya bertumpuk tidak aktif bersamaan.
                                        $anakNyala = request()->routeIs($anak['pola'])
                                            && (empty($anak['kecuali']) || !request()->routeIs($anak['kecuali']));
                                    @endphp
                                    <a href="{{ $anak['url'] }}"
                                       class="nav-dropdown__item {{ $anakNyala ? 'nav-dropdown__item--aktif' : '' }}">
                                        {{ $anak['nama'] }}
                                        @if (array_key_exists('lencana', $anak))
                                            <span class="nav-dropdown__lencana" data-pesan-menu
                                                @if ((int) $anak['lencana'] === 0) hidden @endif>{{ (int) $anak['lencana'] }}</span>
                                        @endif
                                    </a>
                                @endforeach
                            </div>
                        </div>
                    @elseif ($m['url'] === null)
                        {{-- Menu tanpa halaman tujuan: tidak bisa diklik --}}
                        <span class="nav__link nav__link--nonaktif" role="link" aria-disabled="true" tabindex="0"
                            data-butuh-login>{{ $m['nama'] }}</span>
                    @else
                        @php
                            // Menu dengan 'kecuali' tidak menyala di halaman yang dikecualikan.
                            // 'pola' null = tautan ke bagian halaman (mis. #lokasi-kompen), tidak pernah menyala.
                            $nyala = !empty($m['pola']) && request()->routeIs($m['pola'])
                                && (empty($m['kecuali']) || !request()->routeIs($m['kecuali']));
                        @endphp
                        <a href="{{ $m['url'] }}"
                           class="nav__link {{ $nyala ? 'nav__link--aktif' : '' }}">
                            {{ $m['nama'] }}
                        </a>
                    @endif
                @endforeach
            </nav>

            {{-- Login dan menu akun --}}
            <div class="auth">
                @guest
                    <a href="{{ route('login') }}" class="btn btn--kecil" id="tombolLogin">Login</a>
                @endguest

                @auth
                    {{-- Lonceng notifikasi: badge dari server, daftar dimuat saat dibuka (notifikasi.js) --}}
                    <div class="lonceng" data-lonceng
                         data-url-ringkas="{{ route('notifikasi.ringkas') }}"
                         data-url-semua="{{ route('notifikasi.dibaca_semua') }}">
                        <button type="button" class="lonceng__tombol" data-lonceng-tombol
                                aria-haspopup="true" aria-expanded="false"
                                aria-label="Notifikasi{{ $jumlahNotif > 0 ? ', ' . $jumlahNotif . ' belum dibaca' : '' }}">
                            <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M6 8a6 6 0 0 1 12 0c0 7 3 8 3 8H3s3-1 3-8"/><path d="M10.3 20a1.9 1.9 0 0 0 3.4 0"/></svg>
                            <span class="lonceng__teks">Notifikasi</span>
                            <span class="lonceng__badge" data-lonceng-badge @if ($jumlahNotif === 0) hidden @endif>{{ $jumlahNotif > 99 ? '99+' : $jumlahNotif }}</span>
                        </button>

                        <div class="lonceng__panel" data-lonceng-panel hidden>
                            <div class="lonceng__kepala">
                                <strong>Notifikasi</strong>
                                <button type="button" class="lonceng__semua" data-lonceng-semua>Tandai semua dibaca</button>
                            </div>
                            <ul class="lonceng__daftar" data-lonceng-daftar></ul>
                            <p class="lonceng__kosong" data-lonceng-kosong hidden>Belum ada notifikasi.</p>
                            <a href="{{ route('notifikasi.index') }}" class="lonceng__lihat">Lihat semua</a>
                        </div>
                    </div>

                    <div class="akun" data-akun>
                        <button type="button" class="akun__tombol" data-akun-tombol
                                aria-haspopup="true" aria-expanded="false">
                            <span class="akun__inisial" aria-hidden="true" data-akun-avatar data-kelas-foto="akun__foto">
                                @if (auth()->user()->url_foto)
                                    <img src="{{ auth()->user()->url_foto }}" alt="" class="akun__foto">
                                @else
                                    {{ mb_strtoupper(mb_substr(auth()->user()->name, 0, 1)) }}
                                @endif
                            </span>

                            @if (auth()->user()->must_change_password)
                                <span class="akun__titik" data-sandi-pengingat title="Password awal belum diganti"></span>
                            @endif

                            <span class="akun__nama" data-akun-nama>{{ explode(' ', auth()->user()->name)[0] }}</span>
                        </button>

                        <div class="akun__menu" data-akun-menu hidden>
                            <div class="akun__info">
                                <strong data-akun-nama-lengkap>{{ auth()->user()->name }}</strong>
                                <small>{{ $labelRole[auth()->user()->role] ?? auth()->user()->role }}</small>
                            </div>

                            @if (auth()->user()->must_change_password)
                                <div class="akun__pengingat" data-sandi-pengingat>Password awal belum diganti</div>
                            @endif

                            <a href="{{ route('profil') }}" class="akun__item">Profil Saya</a>

                            @if (Route::has('logout'))
                                <form method="POST" action="{{ route('logout') }}">
                                    @csrf
                                    <button type="submit" class="akun__item">Keluar</button>
                                </form>
                            @endif
                        </div>
                    </div>
                @endauth
            </div>
        </div>
    </div>
</header>
