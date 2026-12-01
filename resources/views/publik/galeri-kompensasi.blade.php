{{-- Galeri Kompensasi publik: dokumentasi dari bukti unggahan pengawas. Satu kartu per pencatatan. --}}
@extends('layouts.app')

@section('judul', 'Galeri Kompensasi')

@push('css')
    <link rel="stylesheet" href="{{ asset('css/beranda.css') }}">
@endpush

@section('konten')
<section class="bagian galeri">
    <div class="kontainer">
        <h2 class="judul">GALERI KOMPENSASI</h2>
        <p class="subjudul">
            Dokumentasi pelaksanaan kompensasi mahasiswa. 
        </p>

        @if ($galeri->isEmpty())
            <p class="pesan-kosong">Belum ada dokumentasi kompensasi.</p>
        @else
            <div class="galeri__grid">
                @foreach ($galeri as $g)
                    @include('partials.kartu-galeri', ['g' => $g])
                @endforeach
            </div>

            {{-- Navigasi halaman galeri --}}
            {{ $galeri->links() }}
        @endif
    </div>
</section>
@endsection

@push('js')
    <script src="{{ asset('js/galeri.js') }}?v={{ filemtime(public_path('js/galeri.js')) }}"></script>
@endpush
