{{-- Import Data Kompensasi, langkah 2 dari 3: pratinjau. Belum menyimpan apa pun. --}}
@extends('layouts.app')

@section('judul', 'Pratinjau Import')

@push('css')
    <link rel="stylesheet" href="{{ aset('css/kelola-akun.css') }}">
    <link rel="stylesheet" href="{{ aset('css/kompen-import.css') }}">
@endpush

@section('konten')
@php
    // Ringkasan seluruh file dan teks tampilan
    $rg = $rencana['ringkasan'];
    $mode = $rencana['mode'] ?? 'aktif';
    $rekap = $mode === 'rekap';
    $labelStatus = ['hijau' => 'Siap', 'kuning' => 'Peringatan', 'merah' => 'Ditolak'];
    $labelAksi = ['baru' => 'Baru', 'ubah' => 'Ubah jam', 'turun' => 'Turunkan', 'sama' => 'Tidak berubah', 'aktifkan' => 'Aktifkan kembali', 'rekap' => 'Rekap', 'dilewati' => 'Tidak disimpan'];
    $labelSimpan = $rekap
        ? 'Simpan Rekap '.$rg['siap'].' Baris'
        : ($rg['siap'] > 0
            ? 'Simpan '.$rg['siap'].' Baris'
            : ($rg['hilang'] > 0 ? 'Simpan Perubahan Jam' : 'Simpan Data'));
@endphp

{{-- ===== Kepala halaman + ringkasan ===== --}}
<section class="kelola-kepala">
    <div class="kontainer">
        <h1>Pratinjau Import</h1>
        @if ($rekap)
            <p><strong>Mode rekap:</strong> data disimpan sebagai riwayat PDF periode lama. Total kewajiban aktif tidak diubah.</p>
        @else
            <p>Periksa hasil bacaan sebelum disimpan. Baris merah tidak akan disimpan. Lepas centang baris yang tidak ingin disimpan.</p>
        @endif
        <div class="ringkas">
            <div class="ringkas__item"><span class="ringkas__angka" data-ringkas-siap>{{ $rg['siap'] }}</span><span class="ringkas__label">Akan disimpan</span></div>
            <div class="ringkas__item"><span class="ringkas__angka">{{ $rg['total_pdf'] }}</span><span class="ringkas__label">Total PDF</span></div>
            @if (! $rekap)
                <div class="ringkas__item"><span class="ringkas__angka" data-ringkas-jam>{{ $rg['tambahan'] }}</span><span class="ringkas__label">Tambahan baru</span></div>
            @else
                <div class="ringkas__item"><span class="ringkas__angka">{{ $rg['rekap'] }}</span><span class="ringkas__label">Baris rekap</span></div>
            @endif
            @if (! $rekap && $rg['koreksi'] < 0)
                <div class="ringkas__item ringkas__item--perhatian"><span class="ringkas__angka">{{ $rg['koreksi'] }}</span><span class="ringkas__label">Penyesuaian turun</span></div>
            @endif
            @if (! $rekap && $rg['hilang'] > 0)
                <div class="ringkas__item"><span class="ringkas__angka">{{ $rg['hilang'] }}</span><span class="ringkas__label">Tidak ada di PDF</span></div>
            @endif
            <div class="ringkas__item"><span class="ringkas__angka">{{ $rg['kelas_baru'] }}</span><span class="ringkas__label">Kelas baru</span></div>
            <div class="ringkas__item"><span class="ringkas__angka">{{ $rg['akun_baru'] }}</span><span class="ringkas__label">Akun baru</span></div>
        </div>
    </div>
</section>

<section class="kelola">
    <div class="kontainer">
        <div class="panel impor impor--lebar">

            @include('kompen.import._langkah', ['aktif' => 2])

            <div class="impor__isi">

                {{-- Identitas file --}}
                <p class="berkas-info">
                    <strong>{{ $rencana['nama_berkas'] }}</strong>
                    <span>Periode {{ $rencana['periode_label'] }}</span>
                    <span>Dicetak {{ $rencana['dicetak_teks'] ?? 'tidak terbaca' }}</span>
                </p>

                {{-- Peringatan untuk seluruh file --}}
                @foreach ($rencana['peringatan_global'] as $p)
                    <p class="peringatan" role="alert">{{ $p }}</p>
                @endforeach

                @if ($rg['baris'] === 0)
                    <p class="kosong">Tidak ada mahasiswa dengan jam alpa pada file ini, jadi tidak ada yang bisa disimpan.</p>
                @else
                    {{-- Filter baris: kontrol pil yang sama dengan tab Kelola Akun --}}
                    <div class="tab" role="tablist" aria-label="Filter baris">
                        <button type="button" class="tab__btn tab__btn--aktif" data-filter="semua" role="tab" aria-selected="true">
                            Semua <span class="tab__jumlah">{{ $rg['baris'] }}</span>
                        </button>
                        <button type="button" class="tab__btn" data-filter="peringatan" role="tab" aria-selected="false">
                            Peringatan <span class="tab__jumlah">{{ $rg['kuning'] }}</span>
                        </button>
                        <button type="button" class="tab__btn" data-filter="ditolak" role="tab" aria-selected="false">
                            Ditolak <span class="tab__jumlah">{{ $rg['merah'] }}</span>
                        </button>
                    </div>
                @endif

                {{-- Galat dari proses simpan (gagal, sedang diproses, periode tidak aktif) --}}
                @error('simpan')
                    <p class="galat-umum" role="alert">{{ $message }}</p>
                @enderror

                <form method="POST" action="{{ route('kompen.import.simpan', $token) }}" data-form-simpan data-mode="{{ $rekap ? 'rekap' : 'aktif' }}">
                    @csrf
                    <input type="hidden" name="token" value="{{ $token }}">
                    {{-- Penanda agar server bisa membedakan "tidak ada baris dipilih" dari form lama tanpa fitur ini. --}}
                    <input type="hidden" name="pilih_dikirim" value="1">
                    <input type="hidden" name="konfirmasi_turun" value="0" data-konfirmasi-turun>

                    @if ($rg['siap'] > 0)
                        <div class="pilih-aksi">
                            <p class="pilih-info" data-pilih-info aria-live="polite">Semua {{ $rg['siap'] }} baris siap disimpan.</p>
                            <div class="pilih-aksi__tombol">
                                <button type="button" class="btn btn--garis btn--kecil" data-pilih-semua>Pilih semua</button>
                                <button type="button" class="btn btn--garis btn--kecil" data-pilih-kosong>Kosongkan semua</button>
                            </div>
                        </div>
                    @endif

                    @foreach ($rencana['blok'] as $i => $b)
                        <article class="blok" data-blok>

                            {{-- Kepala blok: identitas kelas --}}
                            <header class="blok__kepala">
                                <div>
                                    <h2>{{ $b['prodi_pdf'] ?: 'Program studi tidak terbaca' }} | Semester {{ $b['semester'] ?? '-' }} | Kelas {{ $b['kelas'] ?? '-' }}</h2>
                                    <p>DPA: {{ $b['dpa'] ?: '-' }} | {{ $b['dibaca'] }} mahasiswa dibaca, {{ count($b['baris']) }} beralpa</p>
                                    @if (!empty($b['baris']) && empty($b['galat']) && $b['ringkas']['siap'] > 0)
                                        <p class="blok__pilih">
                                            <span data-hitung-blok></span>
                                            <button type="button" class="blok__pilih-btn" data-pilih-blok>Pilih semua kelas</button>
                                        </p>
                                    @endif
                                </div>
                                @if (!empty($b['baris']) && empty($b['galat']))
                                    <span class="lencana-pt {{ $b['kelas_baru'] ? 'lencana-pt--kuning' : 'lencana-pt--hijau' }}">
                                        {{ $b['kelas_baru'] ? 'Kelas baru' : 'Kelas sudah ada' }}
                                    </span>
                                @endif
                            </header>

                            {{-- Pesan tingkat blok --}}
                            @foreach ($b['galat'] as $g)
                                <p class="galat-umum" role="alert">{{ $g }}</p>
                            @endforeach
                            @foreach ($b['peringatan'] as $p)
                                <p class="peringatan" role="alert">{{ $p }}</p>
                            @endforeach
                            @foreach ($b['info'] as $info)
                                <p class="info-password">{{ $info }}</p>
                            @endforeach

                            {{-- Admin: izin menimpa file yang lebih lama dari import terakhir --}}
                            @if ($b['butuh_timpa'])
                                <label class="cek-baris">
                                    <input type="checkbox" name="timpa[]" value="{{ $i }}">
                                    <span>Timpa data kelas ini dengan file yang lebih lama.</span>
                                </label>
                            @endif

                            {{-- Tabel baris mahasiswa --}}
                            @if (!empty($b['baris']))
                                <div class="pt-bungkus">
                                    <table class="pt">
                                        <thead>
                                            <tr>
                                                <th>Simpan</th><th>NIM</th><th>Nama</th>
                                                @if (! $rekap)<th>Sisa SIPKOM</th>@endif
                                                <th>Total PDF</th>
                                                @if (! $rekap)<th>Tambahan</th>@endif
                                                <th>Keterangan</th><th>Status</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            @foreach ($b['baris'] as $j => $r)
                                                <tr class="pt__baris pt__baris--{{ $r['status'] }}" data-status="{{ $r['status'] }}"
                                                    data-jam="{{ max(0, (int) $r['tambahan']) }}"
                                                    data-turun="{{ (int) $r['tambahan'] < 0 ? '1' : '0' }}">
                                                    <td data-label="Simpan" class="pt__pilih">
                                                        @if ($r['status'] !== 'merah')
                                                            <input type="checkbox" name="pilih[]" value="{{ $i }}:{{ $j }}" checked
                                                                   data-pilih-baris aria-label="Simpan {{ $r['nim'] }} {{ $r['nama'] }}">
                                                        @else
                                                            <span class="pt__pilih-tanda" aria-hidden="true">&mdash;</span>
                                                        @endif
                                                    </td>
                                                    <td data-label="NIM">{{ $r['nim'] }}</td>
                                                    <td data-label="Nama"><strong>{{ $r['nama'] }}</strong></td>
                                                    @if (! $rekap)<td data-label="Sisa SIPKOM">{{ $r['sisa_sistem'] }} jam</td>@endif
                                                    <td data-label="Total PDF">{{ $r['a'] }} jam</td>
                                                    @if (! $rekap)
                                                    <td data-label="Tambahan">
                                                        @if ((int) $r['tambahan'] < 0)
                                                            <strong class="pt__turun">{{ $r['tambahan'] }} jam</strong>
                                                            <small>Perlu konfirmasi</small>
                                                        @elseif ((int) $r['tambahan'] > 0)
                                                            <strong>+{{ $r['tambahan'] }} jam</strong>
                                                        @else
                                                            <span class="pt__tetap">0 jam</span>
                                                        @endif
                                                    </td>
                                                    @endif
                                                    <td data-label="Keterangan">{{ $r['sp_label'] ?? '-' }}</td>
                                                    <td data-label="Status">
                                                        <span class="lencana-pt lencana-pt--{{ $r['status'] }}">{{ $labelStatus[$r['status']] }}</span>
                                                        <small class="pt__pesan">{{ $labelAksi[$r['aksi']] ?? $r['aksi'] }} @if ($r['aksi'] === 'ubah') ({{ $r['jam_lama'] }} &rarr; {{ $r['row_baru'] }}) @endif</small>
                                                        @if ($r['status'] !== 'merah')
                                                            @if ($r['mhs_baru'])<small class="pt__pesan">Mahasiswa baru</small>@endif
                                                            @if ($r['akun_baru'])<small class="pt__pesan">Akun baru</small>@endif
                                                        @endif
                                                        @foreach ($r['pesan'] as $ps)
                                                            <small class="pt__pesan">{{ $ps }}</small>
                                                        @endforeach
                                                        @if ($r['status'] !== 'merah')
                                                            <small class="pt__pesan pt__dilewati" data-dilewati-label hidden>Tidak akan disimpan.</small>
                                                        @endif
                                                    </td>
                                                </tr>
                                            @endforeach
                                        </tbody>
                                    </table>
                                </div>
                                <p class="kosong kosong--cari" data-kosong-filter hidden>Tidak ada baris untuk filter ini.</p>
                            @endif

                            {{-- Mahasiswa yang tidak ada di PDF: tandai selesai tanpa form, atau biarkan --}}
                            @if (!empty($b['hilang']))
                                <div class="hilang">
                                    <h3>Tidak ada di PDF ini</h3>
                                    <p>Mahasiswa berikut masih punya sisa kewajiban, tetapi tidak ada di PDF.
                                       Centang <strong>Tandai selesai tanpa form</strong> hanya bila PDF ini lengkap.
                                       Tanpa centang, kewajiban lama dibiarkan dan ditandai untuk diperiksa.</p>
                                    @foreach ($b['hilang'] as $h)
                                        <label class="cek-baris">
                                            <input type="checkbox" name="nolkan[]" value="{{ $h['mahasiswa_id'] }}">
                                            <span>
                                                <strong>{{ $h['nim'] }} {{ $h['nama'] }}</strong> — sisa {{ $h['sisa'] }} jam.
                                                <em>Tandai selesai tanpa form.</em>
                                            </span>
                                        </label>
                                    @endforeach
                                </div>
                            @endif
                        </article>
                    @endforeach

                    <div class="impor__aksi">
                        <a href="{{ route('kompen.import') }}" class="btn btn--garis">Unggah Ulang</a>
                        {{-- Nonaktif hanya bila tidak ada yang bisa disimpan sama sekali --}}
                        <button type="submit" class="btn btn--solid" data-simpan data-label-tetap="{{ $labelSimpan }}"
                                @if ($rg['siap'] === 0 && $rg['hilang'] === 0) disabled data-mati @endif>{{ $labelSimpan }}</button>
                    </div>
                </form>

            </div>
        </div>
    </div>
</section>

@endsection

@push('js')
    <script src="{{ aset('js/kompen-pratinjau.js') }}"></script>
@endpush