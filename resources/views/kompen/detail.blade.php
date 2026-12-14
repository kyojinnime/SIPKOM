{{-- Detail progres satu mahasiswa: ringkasan, kewajiban per periode, riwayat kompensasi. --}}
@extends('layouts.app')

@section('judul', 'Detail ' . $mahasiswa->nama_mahasiswa)

@push('css')
    <link rel="stylesheet" href="{{ aset('css/kelola-akun.css') }}">
    <link rel="stylesheet" href="{{ aset('css/data-kompen.css') }}">
@endpush

@section('konten')

{{-- ===== Kepala: identitas dan ringkasan ===== --}}
<section class="kelola-kepala kelola-kepala--kompen">
    <div class="kontainer">
        <a href="{{ route('kompen.index') }}" class="kembali">&lsaquo; Data Kompensasi</a>
        <h1>{{ $mahasiswa->nama_mahasiswa }}</h1>
        <p>NIM {{ $mahasiswa->nim }} | {{ $mahasiswa->kelas?->label ?? 'Kelas tidak tercatat' }}</p>
        <div class="ringkas">
            <div class="ringkas__item"><span class="ringkas__angka">{{ $tampilan['total'] }}</span><span class="ringkas__label">Total kewajiban (kumulatif)</span></div>
            <div class="ringkas__item"><span class="ringkas__angka">{{ $tampilan['terlaksana'] }}</span><span class="ringkas__label">Jam terlaksana</span></div>
            <div class="ringkas__item"><span class="ringkas__angka">{{ $tampilan['sisa'] }}</span><span class="ringkas__label">Sisa jam</span></div>
            <div class="ringkas__item"><span class="ringkas__angka ringkas__angka--teks">{{ $tampilan['label'] }}</span><span class="ringkas__label">Status</span></div>
        </div>
    </div>
</section>

<section class="kelola">
    <div class="kontainer">
        <div class="panel detail">

            {{-- ===== Progres ===== --}}
            <div class="detail__bar">
                <h2>Progres</h2>
                <div class="tindakan">
                    {{-- Form hanya bisa dicetak bila semua jam selesai dan tidak ditandai "selesai tanpa form" --}}
                    @if ($tampilan['status'] === 'selesai' && $tampilan['status_form'] !== 'tanpa_form')
                        <a href="{{ route('kompen.form.pratinjau', $mahasiswa->id) }}" class="btn btn--solid btn--kecil"
                           title="Pratinjau Form Pelaksanaan Kompensasi">Pratinjau Form</a>
                    @endif
                    {{-- Data selalu diambil dari database saat halaman dibuka; tombol ini memuat ulang --}}
                    <a href="{{ route('kompen.mahasiswa', $mahasiswa->id) }}" class="btn btn--garis btn--kecil">Segarkan</a>
                </div>
            </div>

            @if (in_array($tampilan['status'], ['dibatalkan', 'tidak_ada'], true))
                <p class="kosong kosong--cari">
                    {{ $tampilan['status'] === 'dibatalkan' ? 'Semua kewajiban kompensasi mahasiswa ini dibatalkan.' : 'Mahasiswa ini tidak punya kewajiban kompensasi.' }}
                </p>
            @else
                <div class="progres progres--besar" role="progressbar" aria-valuemin="0" aria-valuemax="100"
                     aria-valuenow="{{ $persen }}" aria-label="Progres kompensasi">
                    <span class="progres__isi {{ in_array($tampilan['status'], ['selesai', 'selesai_tanpa_form'], true) ? 'progres__isi--selesai' : '' }}" style="width: {{ $persen }}%"></span>
                </div>
                <p class="detail__teks">{{ $tampilan['terlaksana'] }} dari {{ $tampilan['total'] }} jam terlaksana ({{ $persen }}%), sisa {{ $tampilan['sisa'] }} jam.</p>
                @if ($tampilan['status_form'] === 'tanpa_form')
                    <p class="detail__teks"><strong>Selesai tanpa form:</strong> mahasiswa ini tidak ada di PDF terbaru dan ditandai selesai. Form kompensasi tidak dicetak karena tidak ada realisasi yang bisa ditampilkan.</p>
                @endif
            @endif

            {{-- ===== Akun login mahasiswa ===== --}}
            <h2 class="detail__judul">Akun login</h2>
            @if ($mahasiswa->user)
                <div class="akun-baris">
                    <div class="akun-baris__info">
                        <strong>Username: {{ $mahasiswa->user->username }}</strong>
                        <span>{{ $mahasiswa->user->must_change_password ? 'Masih memakai password awal.' : 'Password sudah pernah diganti oleh mahasiswa.' }}</span>
                    </div>
                    <button type="button" class="btn btn--garis btn--kecil" data-aksi="reset"
                            data-id="{{ $mahasiswa->id }}" data-nama="{{ $mahasiswa->nama_mahasiswa }}"
                            data-nim="{{ $mahasiswa->nim }}" data-awal="{{ config('sipkom.password_awal') }}">
                        Reset Password
                    </button>
                </div>
            @else
                <p class="kosong kosong--cari">Mahasiswa ini belum punya akun login. Akun dibuat otomatis saat import PDF.</p>
            @endif

            {{-- ===== Riwayat rekap PDF (periode lama, tidak mengubah total) ===== --}}
            @if ($rekap->isNotEmpty())
                <h2 class="detail__judul">Riwayat rekap PDF</h2>
                <div class="rel-bungkus">
                    <table class="rel rel--kartu">
                        <thead>
                            <tr><th>Periode</th><th>Total PDF</th><th>Tanggal cetak</th><th>Diimpor</th></tr>
                        </thead>
                        <tbody>
                            @foreach ($rekap as $r)
                                <tr>
                                    <td data-label="Periode">{{ $r->periode?->label() ?? '-' }}</td>
                                    <td data-label="Total PDF">{{ $r->pdf_total }} jam</td>
                                    <td data-label="Tanggal cetak">{{ $r->dicetak_pada?->format('d/m/Y') ?? 'tidak tercatat' }}</td>
                                    <td data-label="Diimpor">{{ $r->created_at?->format('d/m/Y H:i') ?? '-' }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif

            {{-- ===== Form arsip (salinan beku saat selesai) ===== --}}
            @if ($arsip->isNotEmpty())
                <h2 class="detail__judul">Form arsip</h2>
                <div class="rel-bungkus">
                    <table class="rel rel--kartu">
                        <thead>
                            <tr><th>Dibuat</th><th>Total jam</th><th>Keterangan</th><th>Aksi</th></tr>
                        </thead>
                        <tbody>
                            @foreach ($arsip as $a)
                                <tr>
                                    <td data-label="Dibuat">{{ $a->dibuat_pada?->format('d/m/Y H:i') ?? '-' }}</td>
                                    <td data-label="Total jam">{{ $a->data['jumlah_jam'] ?? '-' }} jam</td>
                                    <td data-label="Keterangan">{{ $a->alasan ?? '-' }}</td>
                                    <td data-label="Aksi">
                                        <a href="{{ route('form.arsip', $a) }}" class="btn btn--garis btn--kecil">Unduh</a>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif

            {{-- ===== Kewajiban per periode ===== --}}
            <h2 class="detail__judul">Kewajiban per periode</h2>
            @if ($kewajiban->isEmpty())
                <p class="kosong kosong--cari">Belum ada kewajiban kompensasi.</p>
            @else
                <ul class="periode-daftar">
                    @foreach ($kewajiban as $k)
                        <li class="periode-baris {{ $k['batal'] ? 'periode-baris--batal' : '' }}">
                            <div class="periode-baris__info">
                                <strong>{{ $k['periode'] }}</strong>
                                <span>Tambahan {{ $k['jam'] }} jam{{ $k['kumulatif'] !== null ? ' (kumulatif PDF ' . $k['kumulatif'] . ' jam)' : '' }}, terlaksana {{ $k['terlaksana'] }} jam
                                    @if ($k['ket'])<span class="ket-kewajiban" title="{{ $k['ket'] }}">{{ $k['ket'] }}</span>@endif
                                </span>
                                @if ($k['batal'])
                                    <small>Dibatalkan {{ $k['tgl_batal'] }}: {{ $k['alasan'] }}</small>
                                @endif
                            </div>
                            <span class="lencana-kompen lencana-kompen--{{ $k['batal'] ? 'dibatalkan' : 'berjalan' }}">{{ $k['batal'] ? 'Dibatalkan' : 'Berlaku' }}</span>
                            @if (! $k['batal'] && $k['boleh'])
                                <div class="tindakan">
                                    @include('kompen._aksi', ['id' => $k['id'], 'nama' => $mahasiswa->nama_mahasiswa, 'nim' => $mahasiswa->nim, 'jam' => $k['jam'], 'min' => $k['jam_min'], 'terlaksana' => $ring['terlaksana']])
                                </div>
                            @endif
                        </li>
                    @endforeach
                </ul>
            @endif

            {{-- ===== Riwayat kompensasi ===== --}}
            <h2 class="detail__judul">Riwayat kompensasi</h2>
            @if ($riwayat->isEmpty())
                <p class="kosong kosong--cari">Belum ada riwayat kompensasi.</p>
            @else
                <div class="rel-bungkus">
                    <table class="rel rel--kartu">
                        <thead>
                            <tr><th>Tanggal</th><th>Ruang</th><th>Mulai</th><th>Selesai</th><th>Jam</th><th>Status</th></tr>
                        </thead>
                        <tbody>
                            @foreach ($riwayat as $r)
                                <tr>
                                    <td data-label="Tanggal">{{ $r['tanggal'] ?? '-' }}</td>
                                    <td data-label="Ruang">{{ $r['ruang'] }}</td>
                                    <td data-label="Mulai">{{ $r['mulai'] ?? '-' }}</td>
                                    <td data-label="Selesai">{{ $r['selesai'] ?? '-' }}</td>
                                    <td data-label="Jam">{{ $r['jam'] }} jam</td>
                                    <td data-label="Status">{{ $r['status'] }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif

        </div>
    </div>
</section>

{{-- Popup ubah jam dan batalkan kewajiban --}}
@include('kompen._dialog')

{{-- Popup konfirmasi reset password (hanya di halaman detail). Gaya .konf dari kelola-akun.css --}}
<dialog class="modal modal--konfirmasi" id="modal-reset" aria-labelledby="reset-judul"
        data-url="{{ route('kompen.reset', '__ID__') }}">
    <form class="konf" novalidate>
        <div class="konf__ikon konf__ikon--info" aria-hidden="true">
            <svg viewBox="0 0 24 24"><rect x="4" y="11" width="16" height="9" rx="2"/><path d="M8 11V8a4 4 0 0 1 8 0v3"/></svg>
        </div>
        <h2 id="reset-judul">Reset password?</h2>
        <p data-teks></p>
        <p class="galat-umum" data-galat-umum role="alert" hidden></p>
        <div class="konf__aksi">
            <button type="button" class="btn btn--garis" data-tutup>Batal</button>
            <button type="submit" class="btn btn--solid" data-kirim>Reset Password</button>
        </div>
    </form>
</dialog>

@endsection

@push('js')
    <script src="{{ aset('js/data-kompen.js') }}"></script>
@endpush