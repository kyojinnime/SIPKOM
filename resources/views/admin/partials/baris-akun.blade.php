{{-- Satu baris akun. Variabel: $tipe ('dosen' atau 'pengawas'), $item (model DosenWali / Pengawas) --}}
@php
    $nama = $tipe === 'dosen' ? $item->nama_dosen : $item->nama_pengawas;
    // Pengawas: hitung ruang sebagai utama dan sebagai pengawas kedua
    $jumlah = $tipe === 'dosen' ? $item->penugasan_count : ($item->ruang_count ?? 0) + ($item->ruang_kedua_count ?? 0);
    $aktif = $item->user->is_active;

    // Teks relasi: kelas untuk dosen wali, ruang untuk pengawas
    if ($tipe === 'dosen') {
        $teksMeta = $jumlah > 0 ? "Memegang {$jumlah} kelas" : 'Belum memegang kelas';
    } else {
        $teksMeta = $jumlah > 0 ? "Mengawasi {$jumlah} ruang" : 'Belum mengawasi ruang';
    }

    // Email bisa kosong pada data contoh; tampilkan username sebagai gantinya
    $email = $item->user->email ?: $item->user->username;

    // Id menu unik agar tombol titik tiga terhubung ke menunya untuk pembaca layar
    $menuId = 'menu-' . $tipe . '-' . $item->id;
@endphp

<li class="baris {{ $aktif ? '' : 'baris--nonaktif' }}" data-baris data-id="{{ $item->id }}"
    data-nama="{{ $nama }}" data-email="{{ $item->user->email }}" data-nip="{{ $item->nip }}"
    data-cari="{{ mb_strtolower($nama . ' ' . $email . ' ' . ($item->nip ?: 'nip nik belum diisi')) }}">

    {{-- Identitas: lingkaran inisial, nama, email --}}
    <div class="identitas">
        <span class="avatar" aria-hidden="true">{{ mb_strtoupper(mb_substr($nama, 0, 1)) }}</span>
        <div class="identitas__teks">
            <strong class="identitas__nama" title="{{ $nama }}">{{ $nama }}</strong>
            <span class="identitas__email" title="{{ $email }}">{{ $email }}</span>
            @if ($item->nip)
                <span class="identitas__email identitas__nip">NIP/NIK {{ $item->nip }}</span>
            @else
                <span class="identitas__email identitas__nip">NIP/NIK belum diisi</span>
            @endif
        </div>
    </div>

    <div class="meta {{ $jumlah > 0 ? 'meta--ada' : '' }}">
        <span class="meta__ikon" aria-hidden="true">
            @if ($tipe === 'dosen')
                <svg viewBox="0 0 24 24"><path d="M4 19.5A2.5 2.5 0 0 1 6.5 17H20"/><path d="M6.5 2H20v20H6.5A2.5 2.5 0 0 1 4 19.5v-15A2.5 2.5 0 0 1 6.5 2z"/></svg>
            @else
                <svg viewBox="0 0 24 24"><path d="M21 10c0 7-9 12-9 12S3 17 3 10a9 9 0 0 1 18 0Z"/><circle cx="12" cy="10" r="3"/></svg>
            @endif
        </span>
        <span>{{ $teksMeta }}</span>
    </div>

    <span class="status-akun {{ $aktif ? 'status-akun--aktif' : 'status-akun--nonaktif' }}">
        {{ $aktif ? 'Aktif' : 'Nonaktif' }}
    </span>

    {{-- Menu aksi (titik tiga) --}}
    <div class="baris__aksi">
        <button type="button" class="menu-tombol" data-menu-tombol aria-haspopup="true" aria-expanded="false"
            aria-controls="{{ $menuId }}" aria-label="Aksi untuk {{ $nama }}">
            <svg viewBox="0 0 24 24" aria-hidden="true">
                <circle cx="12" cy="5" r="1.6" />
                <circle cx="12" cy="12" r="1.6" />
                <circle cx="12" cy="19" r="1.6" />
            </svg>
        </button>
        <div class="menu" id="{{ $menuId }}" data-menu hidden>
            <button type="button" class="menu-item" data-aksi="ubah" data-tipe="{{ $tipe }}"
                data-id="{{ $item->id }}">
                <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 20h9"/><path d="M16.5 3.5a2.1 2.1 0 0 1 3 3L7 19l-4 1 1-4Z"/></svg>
                Ubah data
            </button>
            <button type="button" class="menu-item" data-aksi="toggle" data-tipe="{{ $tipe }}"
                data-id="{{ $item->id }}">
                <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M18.36 6.64a9 9 0 1 1-12.73 0"/><line x1="12" y1="2" x2="12" y2="12"/></svg>
                {{ $aktif ? 'Nonaktifkan akun' : 'Aktifkan akun' }}
            </button>
            <button type="button" class="menu-item" data-aksi="reset" data-tipe="{{ $tipe }}"
                data-id="{{ $item->id }}">
                <svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="7.5" cy="15.5" r="4.5"/><path d="m10.5 12.5 8-8"/><path d="m16 7 3 3"/></svg>
                Reset password
            </button>
            <button type="button" class="menu-item menu-item--bahaya" data-aksi="hapus"
                data-tipe="{{ $tipe }}" data-id="{{ $item->id }}">
                <svg viewBox="0 0 24 24" aria-hidden="true"><polyline points="3 6 5 6 21 6"/><path d="M19 6v14a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2V6"/><path d="M8 6V4a2 2 0 0 1 2-2h4a2 2 0 0 1 2 2v2"/></svg>
                Hapus
            </button>
        </div>
    </div>
</li>
