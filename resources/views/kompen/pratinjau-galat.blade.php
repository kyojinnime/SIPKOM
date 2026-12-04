{{-- Pratinjau daftar baris yang tidak disimpan saat import (isi sama dengan berkas CSV). --}}
@extends('layouts.app')

@section('judul', 'Pratinjau Daftar Galat Import')

@push('css')
    <link rel="stylesheet" href="{{ asset('css/kelola-akun.css') }}">
    <link rel="stylesheet" href="{{ asset('css/pratinjau.css') }}">
@endpush

@section('konten')
<section class="kelola-kepala">
    <div class="kontainer">
        <a href="{{ $kembaliUrl }}" class="kembali">&lsaquo; Kembali ke Ringkasan Import</a>
        <h1>Pratinjau Daftar Galat</h1>
        <p>
            {{ count($galat) }} baris tidak disimpan{{ $periode_label ? ' pada periode '.$periode_label : '' }}.
            Berkas CSV diunduh dengan isi yang sama.
        </p>
    </div>
</section>

<section class="kontainer kelola">
    <div class="panel panel--pratinjau">
        <div class="panel__bar">
            <span class="sel-redup">{{ count($galat) }} baris galat</span>
            @include('partials.tombol-unduh', [
                'url' => $unduhUrl,
                'judul' => 'Unduh CSV',
                'kelas' => 'btn--solid',
            ])
        </div>

        <div class="pratinjau-dokumen">
            <div class="pratinjau-gulir">
                <table class="pratinjau-tabel">
                    <thead>
                        <tr>
                            <th>NO</th><th>KELAS</th><th>NIM</th><th>NAMA</th><th>JAM ALPA</th><th>ALASAN</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($galat as $i => $g)
                            <tr>
                                <td class="tengah">{{ $i + 1 }}</td>
                                <td class="tengah">{{ $g['kelas'] }}</td>
                                <td class="tengah">{{ $g['nim'] }}</td>
                                <td>{{ $g['nama'] }}</td>
                                <td class="tengah">{{ $g['jam'] }}</td>
                                <td>{{ $g['alasan'] }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</section>
@endsection
