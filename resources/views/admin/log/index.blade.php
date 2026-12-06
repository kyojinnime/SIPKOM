@extends('layouts.app')
@section('judul', 'Log Aktivitas')

@push('css')
    <link rel="stylesheet" href="{{ aset('css/kelola-akun.css') }}">
    <link rel="stylesheet" href="{{ aset('css/admin/log-aktivitas.css') }}">
@endpush

@section('konten')
<section class="kelola-kepala">
    <div class="kontainer">
        <h1>Log Aktivitas</h1>
        <p>
            Jejak audit perubahan data. Import PDF dicatat saat data disimpan,
            bukan saat pratinjau dibaca.
        </p>
        <div class="ringkas">
            <div class="ringkas__item">
                <span class="ringkas__angka">{{ number_format($log->total(), 0, ',', '.') }}</span>
                <span class="ringkas__label">Aktivitas ditemukan</span>
            </div>
        </div>
    </div>
</section>

<section class="kontainer kelola">
    <div class="panel">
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
            <p class="kosong">Tidak ada aktivitas yang cocok dengan filter.</p>
        @else
            <div class="rel-bungkus">
                <table class="rel rel--kartu log-tabel">
                    <colgroup>
                        <col class="log-kolom-waktu">
                        <col class="log-kolom-pelaku">
                        <col class="log-kolom-aksi">
                        <col class="log-kolom-subjek">
                        <col>
                    </colgroup>
                    <thead>
                        <tr>
                            <th>Waktu</th>
                            <th>Pelaku</th>
                            <th>Aksi</th>
                            <th>Subjek</th>
                            <th>Perubahan</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($log as $item)
                            <tr>
                                <td data-label="Waktu" class="log-waktu">
                                    <strong>{{ $item->created_at?->format('d/m/Y') ?? '-' }}</strong>
                                    <span>{{ $item->created_at?->format('H:i:s') ?? '' }}</span>
                                </td>
                                <td data-label="Pelaku" class="log-pelaku">
                                    <strong>{{ $item->user?->name ?? 'Sistem' }}</strong>
                                    <span>{{ \App\Models\LogAktivitas::labelPeran($item->user?->role) }}</span>
                                </td>
                                <td data-label="Aksi">
                                    <span class="log-aksi log-aksi--{{ \App\Models\LogAktivitas::nadaAksi($item->aksi) }}"
                                          title="{{ $item->aksi }}">
                                        {{ \App\Models\LogAktivitas::labelAksi($item->aksi) }}
                                    </span>
                                </td>
                                <td data-label="Subjek" class="log-subjek">
                                    <strong>{{ \App\Models\LogAktivitas::labelSubjek($item->subjek_tipe) }}</strong>
                                    @if ($item->subjek_id)
                                        <span>#{{ $item->subjek_id }}</span>
                                    @endif
                                </td>
                                <td data-label="Perubahan" class="log-sel">
                                    @include('admin.log._perubahan', ['ubah' => $item->perubahan()])
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>

            {{ $log->links() }}
        @endif
    </div>
</section>
@endsection
