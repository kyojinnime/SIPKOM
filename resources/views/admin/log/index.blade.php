@extends('layouts.app')
@section('judul', 'Log Aktivitas')

@push('css')
    <link rel="stylesheet" href="{{ aset('css/kelola-akun.css') }}">
    <link rel="stylesheet" href="{{ aset('css/admin/log-aktivitas.css') }}">
@endpush

@push('js')
    <script src="{{ aset('js/admin/log.js') }}"></script>
@endpush

@section('konten')
@php
    // Ringkasan filter aktif, supaya hasil yang sempit tidak terlihat seperti data hilang.
    $labelFilter = [];
    if ($aksi !== '') {
        $labelFilter[] = \App\Models\LogAktivitas::labelAksi($aksi);
    }
    if ($userId > 0) {
        $labelFilter[] = $daftarUser->firstWhere('id', $userId)?->name ?? 'Pelaku #'.$userId;
    }
    if ($dari && $sampai) {
        $labelFilter[] = date('d/m/Y', strtotime($dari)).' sampai '.date('d/m/Y', strtotime($sampai));
    } elseif ($dari) {
        $labelFilter[] = 'sejak '.date('d/m/Y', strtotime($dari));
    } elseif ($sampai) {
        $labelFilter[] = 'sampai '.date('d/m/Y', strtotime($sampai));
    }

    // Rentang cepat mempertahankan filter aksi dan pelaku yang sedang dipakai.
    $urlSemuaWaktu = route('admin.log', array_filter([
        'aksi' => $aksi !== '' ? $aksi : null,
        'user' => $userId > 0 ? $userId : null,
    ]));
@endphp

{{-- ===== Kepala halaman: pola yang sama dengan halaman admin lain ===== --}}
<section class="kelola-kepala kelola--log">
    <div class="kontainer">
        <h1>Log Aktivitas</h1>
        <p>
            Jejak audit perubahan data SIPKOM: siapa mengubah apa, kapan, dan dari nilai apa
            ke nilai apa. Import PDF dicatat saat data disimpan, bukan saat pratinjau dibaca.
        </p>

        <div class="ringkas">
            <div class="ringkas__item">
                <span class="ringkas__angka">{{ number_format($log->total(), 0, ',', '.') }}</span>
                <span class="ringkas__label">{{ $adaFilter ? 'Aktivitas cocok filter' : 'Aktivitas tercatat' }}</span>
            </div>
            <div class="ringkas__item">
                <span class="ringkas__angka">{{ number_format($hariIni, 0, ',', '.') }}</span>
                <span class="ringkas__label">Aktivitas hari ini</span>
            </div>
            <div class="ringkas__item">
                <span class="ringkas__angka">{{ number_format($pelaku, 0, ',', '.') }}</span>
                <span class="ringkas__label">Pelaku berbeda</span>
            </div>
        </div>
    </div>
</section>

{{-- ===== Panel daftar ===== --}}
<section class="kontainer kelola kelola--log">
    <div class="panel">
        <div class="log-alat">
            {{-- Rentang cepat: satu klik, tanpa mengisi dua kolom tanggal. --}}
            <div class="log-cepat" role="group" aria-label="Rentang waktu cepat">
                @foreach ($rentangCepat as $r)
                    <a href="{{ $r['url'] }}" class="log-cepat__pil @if ($r['aktif']) is-aktif @endif"
                       @if ($r['aktif']) aria-current="true" @endif>
                        {{ $r['label'] }}
                    </a>
                @endforeach
                <a href="{{ $urlSemuaWaktu }}" class="log-cepat__pil @if (! $dari && ! $sampai) is-aktif @endif"
                   @if (! $dari && ! $sampai) aria-current="true" @endif>
                    Semua waktu
                </a>
            </div>

            @if ($adaFilter)
                <p class="log-filter-aktif">
                    <span class="log-filter-aktif__label">Filter aktif</span>
                    <span class="log-filter-aktif__daftar">{{ implode(', ', $labelFilter) }}</span>
                    <a href="{{ route('admin.log') }}" class="log-filter-aktif__hapus">Hapus semua</a>
                </p>
            @endif
        </div>

        <form method="GET" action="{{ route('admin.log') }}" class="filter-pengawas log-filter">
            <div class="field">
                <label for="f-aksi">Aksi</label>
                <select id="f-aksi" name="aksi">
                    <option value="">Semua aksi</option>
                    @foreach ($daftarAksi as $a)
                        <option value="{{ $a }}" @selected($aksi === $a)>
                            {{ \App\Models\LogAktivitas::labelAksi($a) }}
                        </option>
                    @endforeach
                </select>
            </div>
            <div class="field">
                <label for="f-user">Pelaku</label>
                <select id="f-user" name="user">
                    <option value="">Semua pelaku</option>
                    @foreach ($daftarUser as $u)
                        <option value="{{ $u->id }}" @selected($userId === $u->id)>
                            {{ $u->name }} ({{ \App\Models\LogAktivitas::labelPeran($u->role) }})
                        </option>
                    @endforeach
                </select>
            </div>
            <div class="field">
                <label for="f-dari">Dari</label>
                <input type="date" id="f-dari" name="dari" value="{{ $dari }}">
            </div>
            <div class="field">
                <label for="f-sampai">Sampai</label>
                <input type="date" id="f-sampai" name="sampai" value="{{ $sampai }}">
            </div>
            <div class="filter-pengawas__aksi">
                <button type="submit" class="btn btn--solid btn--kecil">Terapkan</button>
                <a href="{{ route('admin.log') }}" class="btn btn--garis btn--kecil">Reset</a>
            </div>
        </form>

        @if ($log->isEmpty())
            <div class="kosong">
                <span class="kosong__ikon {{ $adaFilter ? 'kosong__ikon--cari' : '' }}" aria-hidden="true">
                    <svg viewBox="0 0 24 24">
                        @if ($adaFilter)
                            <circle cx="11" cy="11" r="7"/><line x1="21" y1="21" x2="16.65" y2="16.65"/>
                        @else
                            <path d="M12 3 5 6v5c0 4.4 3 8.3 7 9.5 4-1.2 7-5.1 7-9.5V6l-7-3Z"/>
                            <path d="M12 8v4"/><path d="M12 16h.01"/>
                        @endif
                    </svg>
                </span>
                @if ($adaFilter)
                    <strong class="kosong__judul">Tidak ada aktivitas yang cocok</strong>
                    <p class="kosong__teks">Longgarkan filter atau hapus semuanya untuk melihat seluruh jejak audit.</p>
                    <a href="{{ route('admin.log') }}" class="btn btn--garis">Hapus semua filter</a>
                @else
                    <strong class="kosong__judul">Belum ada aktivitas</strong>
                    <p class="kosong__teks">Setiap perubahan data akan tercatat di sini secara otomatis.</p>
                @endif
            </div>
        @else
            <noscript>
                <style>
                    /* Tanpa JavaScript, rincian perubahan tetap ditampilkan penuh. */
                    @media (min-width: 721px) {
                        .log-detail { display: table-row; }
                    }
                </style>
            </noscript>

            <div class="rel-bungkus">
                <table class="rel rel--kartu log-tabel" data-log-tabel>
                    <caption class="sr-only">Jejak audit aktivitas pengguna SIPKOM</caption>
                    <colgroup>
                        <col class="log-kolom-waktu">
                        <col class="log-kolom-pelaku">
                        <col class="log-kolom-aksi">
                        <col class="log-kolom-subjek">
                        <col>
                    </colgroup>
                    <thead>
                        <tr>
                            <th scope="col">Waktu</th>
                            <th scope="col">Pelaku</th>
                            <th scope="col">Aksi</th>
                            <th scope="col">Subjek</th>
                            <th scope="col">Perubahan</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($log as $item)
                            @php
                                $nada = \App\Models\LogAktivitas::nadaAksi($item->aksi);
                                $ubah = $item->perubahan();
                                $namaPerubahan = array_map(
                                    fn ($u) => \App\Models\LogAktivitas::labelKolom($u['kunci']),
                                    $ubah
                                );
                                $ringkasPerubahan = implode(', ', array_slice($namaPerubahan, 0, 2));
                                $sisaPerubahan = max(0, count($namaPerubahan) - 2);
                            @endphp
                            <tr class="log-baris log-baris--{{ $nada }}">
                                <td data-label="Waktu" class="log-waktu">
                                    <strong>
                                        @if ($item->created_at)
                                            <time datetime="{{ $item->created_at->toIso8601String() }}">
                                                {{ $item->created_at->format('d/m/Y') }}
                                            </time>
                                        @else
                                            -
                                        @endif
                                    </strong>
                                    <span>{{ $item->created_at?->format('H:i:s') ?? '' }}</span>
                                </td>
                                <td data-label="Pelaku" class="log-pelaku">
                                    <strong>{{ $item->user?->name ?? 'Sistem' }}</strong>
                                    <span>{{ \App\Models\LogAktivitas::labelPeran($item->user?->role) }}</span>
                                </td>
                                <td data-label="Aksi">
                                    <span class="log-aksi log-aksi--{{ $nada }}" title="{{ $item->aksi }}">
                                        {{ \App\Models\LogAktivitas::labelAksi($item->aksi) }}
                                    </span>
                                </td>
                                <td data-label="Subjek" class="log-subjek">
                                    <strong>{{ \App\Models\LogAktivitas::labelSubjek($item->subjek_tipe) }}</strong>
                                    @if ($item->subjek_id)
                                        <span>#{{ $item->subjek_id }}</span>
                                    @endif
                                </td>
                                <td data-label="Perubahan" class="log-sel @if ($ubah !== []) log-sel--buka @endif">
                                    @if ($ubah === [])
                                        <span class="log-nihil">Tidak ada detail</span>
                                    @else
                                        <button type="button" class="log-ringkas"
                                                aria-expanded="false" aria-controls="log-detail-{{ $item->id }}"
                                                data-log-toggle>
                                            <span class="log-ringkas__teks">
                                                <strong>{{ count($ubah) }} perubahan</strong>
                                                <span class="log-ringkas__nama">
                                                    {{ $ringkasPerubahan }}@if ($sisaPerubahan > 0), +{{ $sisaPerubahan }} lagi @endif
                                                </span>
                                            </span>
                                            <svg class="log-ringkas__ikon" viewBox="0 0 24 24" aria-hidden="true">
                                                <path d="m6 9 6 6 6-6"/>
                                            </svg>
                                        </button>
                                    @endif
                                </td>
                            </tr>

                            @if ($ubah !== [])
                                <tr class="log-detail" id="log-detail-{{ $item->id }}">
                                    <td colspan="5">
                                        <div class="log-detail__isi">
                                            <p class="log-detail__kepala">
                                                Rincian perubahan <span>{{ count($ubah) }}</span>
                                            </p>
                                            @include('admin.log._perubahan', ['ubah' => $ubah])
                                        </div>
                                    </td>
                                </tr>
                            @endif
                        @endforeach
                    </tbody>
                </table>
            </div>

            {{ $log->links() }}
        @endif
    </div>
</section>
@endsection
