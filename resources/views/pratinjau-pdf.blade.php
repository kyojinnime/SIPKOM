{{-- Kerangka pratinjau dokumen PDF: dokumen asli ditampilkan di iframe (mode inline),
     tombol unduh memakai berkas yang sama dengan disposisi unduhan. --}}
@extends('layouts.app')

@section('judul', $judul)

@push('css')
    <link rel="stylesheet" href="{{ aset('css/kelola-akun.css') }}">
    <link rel="stylesheet" href="{{ aset('css/pratinjau.css') }}">
@endpush

@section('konten')
<section class="kelola-kepala">
    <div class="kontainer">
        <a href="{{ $kembaliUrl }}" class="kembali">&lsaquo; {{ $kembaliLabel }}</a>
        <h1>{{ $judul }}</h1>
        <p>{{ $subjudul }}</p>
    </div>
</section>

<section class="kontainer kelola">
    <div class="panel panel--pratinjau">
        <div class="panel__bar">
            <span class="sel-redup">Pratinjau dokumen PDF di bawah. Di sebagian ponsel pratinjau tidak tampil; gunakan tombol Unduh. Berkas unduhan berisi dokumen yang sama.</span>
            @include('partials.tombol-unduh', [
                'url' => $unduhUrl,
                'judul' => 'Unduh ' . $labelUnduh,
                'kelas' => 'btn--solid',
                'teks' => 'Unduh ' . $labelUnduh,
            ])
        </div>

        <iframe class="pratinjau-iframe" src="{{ $dokumenUrl }}" title="Pratinjau {{ $judul }}"></iframe>
    </div>
</section>
@endsection
