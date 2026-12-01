<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <title>Form Pelaksanaan Kompensasi Mahasiswa {{ $mahasiswa->nim }}</title>
    <style>
        @page { margin: 14mm 14mm 12mm; }
        body { font-family: 'Times New Roman', 'DejaVu Serif', serif; font-size: 9.5pt; color: #111; }

        /* ===== Kop surat: logo kiri, teks tengah, garis ganda ===== */
        table.kop { width: 100%; border-collapse: collapse; }
        table.kop td { vertical-align: middle; padding: 0; }
        .kop-logo { width: 18mm; }
        .kop-logo img { width: 16mm; }
        .kop-teks { text-align: center; line-height: 1.25; font-size: 9pt; }
        .kop-teks .institusi { font-size: 12pt; font-weight: bold; }
        .garis-ganda { border-top: 3px double #111; margin: 3px 0 12px; }

        .judul { text-align: center; font-size: 11.5pt; font-weight: bold; margin-bottom: 14px; }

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

        /* ===== Tanda tangan ===== */
        table.ttd { width: 100%; border-collapse: collapse; margin-top: 22px; }
        table.ttd td { width: 50%; text-align: center; vertical-align: top; font-size: 9pt; }
        .ttd-ruang { height: 46px; }
        .kanan { text-align: right; margin-bottom: 18px; }

        .kaki { margin-top: 14px; font-size: 7.8pt; color: #333; line-height: 1.4; }
    </style>
</head>
<body>
    @php
        $logoPath = public_path((string) ($kop['logo'] ?? ''));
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
            <td class="lbl">Juml. jam Kompensasi</td>
            <td class="titik">:</td>
            <td>{{ $jumlah_jam }} jam</td>
        </tr>
        <tr>
            <td class="lbl">Tingkat</td>
            <td class="titik">:</td>
            <td>{{ $tingkat }}</td>
            <td class="lbl">Pengawas lapangan</td>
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
                <th style="width: 20%">Tandatangan<br>pengawas</th>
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

    <table class="ttd">
        <tr>
            <td>
                <div>Dosen Wali</div>
                <div class="ttd-ruang"></div>
                <div><strong>{{ $dosen_wali !== '-' ? $dosen_wali : '(..................................)' }}</strong></div>
            </td>
            <td>
                <div class="kanan">Bengkalis, {{ $dibuat }}</div>
                <div>Mengetahui,</div>
                <div>Ketua Program Studi</div>
                <div class="ttd-ruang"></div>
                <div><strong>(....................................)</strong></div>
            </td>
        </tr>
    </table>

    <div class="kaki">
        <strong>Keterangan :</strong><br>
        1. Form ini digunakan pada saat registrasi tiap semester (naik kelas)<br>
        2. Diserahkan ke ADMIN JURUSAN sebagai syarat Registrasi
    </div>
</body>
</html>
