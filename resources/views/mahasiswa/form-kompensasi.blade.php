<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <title>Form Pelaksanaan Kompensasi - {{ $mahasiswa->nama_mahasiswa }} ({{ $mahasiswa->nim }})</title>
    <style>
        @page { margin: 13mm 14mm 12mm; }
        body { font-family: 'Times New Roman', 'DejaVu Serif', serif; font-size: 9.5pt; color: #111; }

        /* ===== Kop surat: logo kiri, teks tengah, penyeimbang kanan, garis ganda ===== */
        table.kop { width: 100%; border-collapse: collapse; }
        table.kop td { vertical-align: middle; padding: 0; }
        .kop-logo { width: 28mm; }
        .kop-logo img { width: 24mm; }
        .kop-teks { text-align: center; line-height: 1.28; font-size: 9pt; }
        .kop-teks .institusi { font-size: 13pt; font-weight: bold; line-height: 1.2; }
        .garis-ganda { border-top: 3px double #111; margin: 5px 0 12px; }

        .judul { text-align: center; font-size: 12pt; font-weight: bold; margin-bottom: 12px; }

        /* ===== Identitas: dua kolom label/nilai, lalu dua kelompok ===== */
        table.identitas { width: 100%; border-collapse: collapse; margin-bottom: 12px; }
        table.identitas td { padding: 2px 3px; vertical-align: top; font-size: 9.5pt; }
        .lbl { width: 42mm; }
        .titik { width: 4mm; }

        /* ===== Tabel pelaksanaan ===== */
        table.data { width: 100%; border-collapse: collapse; }
        table.data thead { display: table-header-group; }
        table.data th, table.data td { border: 1px solid #555; padding: 4px 5px; vertical-align: middle; }
        table.data th { background: #e8e8e8; text-align: center; font-weight: bold; font-size: 8.5pt; line-height: 1.25; }
        table.data td { font-size: 8.5pt; }
        .tinggi { height: 18px; }
        .tengah { text-align: center; }

        /* ===== Tanda tangan =====
           Tanggal berdiri sendiri di kanan, lalu diberi jarak sebelum blok
           jabatan. Dua kolom memakai tinggi judul sama agar nama dan NIP sejajar. */
        .tgl { text-align: right; margin: 6px 0 12mm; font-size: 9pt; }
        table.ttd { width: 100%; border-collapse: collapse; margin-top: 0; page-break-inside: avoid; }
        table.ttd td { width: 50%; text-align: center; vertical-align: top; font-size: 9pt; padding: 0; }
        .ttd-judul { height: 27px; line-height: 1.35; }
        .ttd-ruang { height: 42px; }
        .ttd-nama { font-weight: bold; line-height: 1.3; }
        .ttd-nip { font-size: 8.2pt; color: #222; line-height: 1.3; }

        .kaki { margin-top: 14px; font-size: 7.8pt; color: #333; line-height: 1.4; }
    </style>
</head>
<body>
    @php
        $logoPath = public_path((string) ($kop['logo'] ?? ''));
        $dosenNip = trim((string) ($dosen_wali_nip ?? ''));
        $ketuaProdi = trim((string) ($kop['ketua_prodi'] ?? ''));
        $ketuaNip = trim((string) ($kop['nip_ketua_prodi'] ?? ''));
    @endphp

    <table class="kop">
        <tr>
            <td class="kop-logo">
                @if (is_file($logoPath))
                    <img src="data:image/png;base64,{{ base64_encode(file_get_contents($logoPath)) }}" alt="Logo">
                @endif
            </td>
            <td class="kop-teks">
                @foreach (array_slice(array_values((array) ($kop['baris'] ?? [])), 0, 5) as $i => $teks)
                    <div class="{{ $i === 1 ? 'institusi' : '' }}">{{ $teks }}</div>
                @endforeach
            </td>
            {{-- Penyeimbang lebar logo agar teks kop benar-benar di tengah halaman --}}
            <td class="kop-logo" aria-hidden="true"></td>
        </tr>
    </table>
    <div class="garis-ganda"></div>

    <div class="judul">FORM PELAKSANAAN KOMPENSASI MAHASISWA</div>

    <table class="identitas">
        <tr>
            <td class="lbl">Nama</td>
            <td class="titik">:</td>
            <td>{{ $mahasiswa->nama_mahasiswa }}</td>
            <td class="lbl">Semester</td>
            <td class="titik">:</td>
            <td>{{ $semester }}</td>
        </tr>
        <tr>
            <td class="lbl">NIM</td>
            <td class="titik">:</td>
            <td>{{ $mahasiswa->nim }}</td>
            <td class="lbl">Jumlah Jam Kompensasi</td>
            <td class="titik">:</td>
            <td>{{ $jumlah_jam }} jam</td>
        </tr>
        <tr>
            <td class="lbl">Tingkat</td>
            <td class="titik">:</td>
            <td>{{ $tingkat }}</td>
            <td class="lbl">Pengawas Lapangan</td>
            <td class="titik">:</td>
            <td>{{ $pengawas }}</td>
        </tr>
        <tr>
            <td class="lbl">Prodi</td>
            <td class="titik">:</td>
            <td>{{ $prodi }}</td>
            <td class="lbl">Dosen Wali</td>
            <td class="titik">:</td>
            <td>{{ $dosen_wali }}</td>
        </tr>
    </table>

    <table class="data">
        <thead>
            <tr>
                <th style="width: 5%">No</th>
                <th style="width: 17%">Hari/tanggal<br>pelaksanaan</th>
                <th style="width: 20%">Tempat<br>pelaksanaan</th>
                <th style="width: 11%">Jumlah jam<br>pelaksanaan</th>
                <th style="width: 11%">Sisa jam<br>kompensasi</th>
                <th style="width: 20%">Tanda tangan<br>pengawas</th>
                <th style="width: 16%">Keterangan</th>
            </tr>
        </thead>
        <tbody>
            @foreach ($baris as $i => $b)
                <tr>
                    <td class="tengah tinggi">{{ $i + 1 }}</td>
                    <td>{{ $b['tanggal'] }}</td>
                    <td>{{ $b['tempat'] }}</td>
                    <td class="tengah">{{ $b['jam'] }}</td>
                    <td class="tengah">{{ $b['sisa'] }}</td>
                    <td></td>
                    <td>{{ $b['keterangan'] }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>

    <div class="tgl">Bengkalis, {{ $dibuat }}</div>

    <table class="ttd">
        <tr>
            <td>
                <div class="ttd-judul">Dosen Wali,<br>&nbsp;</div>
                <div class="ttd-ruang"></div>
                <div class="ttd-nama">{{ $dosen_wali !== '-' ? $dosen_wali : '(..................................)' }}</div>
                @if ($dosenNip !== '')
                    <div class="ttd-nip">NIP. {{ $dosenNip }}</div>
                @endif
            </td>
            <td>
                <div class="ttd-judul">Mengetahui,<br>Koordinator Program Studi,</div>
                <div class="ttd-ruang"></div>
                <div class="ttd-nama">{{ $ketuaProdi !== '' ? $ketuaProdi : '(..................................)' }}</div>
                @if ($ketuaNip !== '')
                    <div class="ttd-nip">NIP. {{ $ketuaNip }}</div>
                @endif
            </td>
        </tr>
    </table>

    <div class="kaki">
        <strong>Keterangan :</strong><br>
        1. Form ini digunakan pada saat registrasi tiap semester (naik kelas)<br>
        2. Diserahkan ke ADMIN JURUSAN sebagai syarat Registrasi
        @if (!empty($arsip))
            <br><br><strong>Salinan arsip</strong> — dibuat {{ $dibuat }} dan tidak berubah walau kewajiban kemudian diubah atau dibatalkan.
        @endif
    </div>
</body>
</html>
