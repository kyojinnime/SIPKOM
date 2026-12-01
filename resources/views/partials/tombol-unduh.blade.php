{{-- Tombol aksi berbentuk ikon.
     Variabel: $url, $judul (teks aksesibilitas & tooltip), $kelas (opsional),
               $ikon ('unduh' bawaan atau 'dokumen'), $teks (label terlihat, opsional). --}}
@php $ikon = $ikon ?? 'unduh'; @endphp
<a href="{{ $url }}"
   class="btn btn--ikon {{ $kelas ?? '' }} {{ !empty($teks) ? 'btn--ikon--teks' : '' }}"
   title="{{ $judul }}" aria-label="{{ $judul }}">
    @if ($ikon === 'dokumen')
        <svg viewBox="0 0 24 24" aria-hidden="true">
            <path d="M14 3H7a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h10a2 2 0 0 0 2-2V8z"/>
            <path d="M14 3v5h5"/>
            <path d="M9 13h6M9 17h4"/>
        </svg>
    @else
        <svg viewBox="0 0 24 24" aria-hidden="true">
            <path d="M12 3v11m0 0-4-4m4 4 4-4"/>
            <path d="M4 17v2a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2v-2"/>
        </svg>
    @endif
    @if (!empty($teks))
        <span class="btn--ikon__teks">{{ $teks }}</span>
    @else
        <span class="sr-only">{{ $judul }}</span>
    @endif
</a>
