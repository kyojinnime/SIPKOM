<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <title>Laporan Kompensasi</title>
    <style>
        @page { margin: 16mm 12mm 14mm; }
        body { font-family: 'Times New Roman', 'DejaVu Serif', serif; font-size: 9.5pt; color: #111; }

        /* ===== Kop: logo di kiri, lima baris teks di tengah, garis ganda ===== */
        table.kop { width: 100%; border-collapse: collapse; table-layout: fixed; }
        table.kop td { vertical-align: middle; padding: 0; }
        .kop-logo { width: 15%; }
        .kop-logo img { width: 24mm; }
        .kop-teks { width: 70%; text-align: center; line-height: 1.25; font-size: 9.5pt; }
        .kop-teks .institusi { font-size: 12pt; font-weight: bold; }
        .garis-ganda { border-top: 3px double #111; margin: 3px 0 10px; }

        /* ===== Judul laporan ===== */
        .judul { text-align: center; line-height: 1.35; margin-bottom: 10px; }
        .judul .utama { font-size: 11.5pt; font-weight: bold; }
        .judul .tebal { font-weight: bold; }
        .keterangan { margin: 0 0 10px; text-align: center; font-size: 8.5pt; font-style: italic; }

        /* ===== Tabel data: kepala hijau web, isi tint lembut senada ===== */
        table.data { width: 100%; border-collapse: collapse; }
        table.data thead { display: table-header-group; }
        table.data th, table.data td { border: 1px solid #b8ccc3; padding: 3px 4px; vertical-align: middle; }
        table.data th {
            background: #659C8B; color: #fff; font-weight: bold;
            text-align: center; font-size: 8.5pt; line-height: 1.2;
        }
        table.data td { background: #EAF3EF; color: #111; font-size: 8.5pt; }
        .tengah { text-align: center; }
        .kiri { text-align: left; }
        .kaki { margin-top: 10px; font-size: 7.5pt; color: #444; }
    </style>
</head>
<body>
    {{-- Kop surat dari config/sipkom.kop: teks dan logo yang sama dengan pratinjau --}}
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
            {{-- Penyeimbang lebar logo agar teks kop benar-benar di tengah halaman --}}
            <td class="kop-logo"></td>
        </tr>
    </table>
    <div class="garis-ganda"></div>

    <div class="judul">
        <div class="utama">LAPORAN KOMPENSASI MAHASISWA</div>
        <div class="tebal">SEMESTER {{ mb_strtoupper($periode->semester) }} {{ $periode->tahun_ajaran }}</div>
        <div class="tebal">{{ $kop['jurusan'] ?? 'JURUSAN TEKNIK INFORMATIKA' }}</div>
        <div class="tebal">{{ $kop['institusi'] ?? 'POLITEKNIK NEGERI BENGKALIS' }}</div>
    </div>

    @if ($keterangan)
        <div class="keterangan">{{ $keterangan }}</div>
    @endif

    <table class="data">
        <thead>
            <tr>
                <th style="width: 5%">NO</th>
                <th style="width: 11%">NIM</th>
                <th style="width: 19%">NAMA</th>
                <th style="width: 13%">PRODI</th>
                <th style="width: 6%">KELAS</th>
                <th style="width: 17%">DOSEN WALI</th>
                <th style="width: 8%">JAM<br>KOMPENSASI</th>
                <th style="width: 8%">TERLAK-<br>SANA</th>
                <th style="width: 5%">SISA</th>
                <th style="width: 8%">STATUS</th>
            </tr>
        </thead>
        <tbody>
            @forelse ($baris as $i => $b)
                <tr>
                    <td class="tengah">{{ $i + 1 }}</td>
                    <td class="tengah">{{ $b['nim'] }}</td>
                    <td class="kiri">{{ $b['nama'] }}</td>
                    <td class="kiri">{{ $b['prodi'] }}</td>
                    <td class="tengah">{{ $b['kelas'] }}</td>
                    <td class="kiri">{{ $b['dosen'] }}</td>
                    <td class="tengah">{{ $b['wajib'] }}</td>
                    <td class="tengah">{{ $b['terlaksana'] }}</td>
                    <td class="tengah">{{ $b['sisa'] }}</td>
                    <td class="tengah">{{ $b['label'] }}</td>
                </tr>
            @empty
                <tr>
                    <td colspan="10" class="tengah">Belum ada mahasiswa berkompensasi pada pilihan ini.</td>
                </tr>
            @endforelse
        </tbody>
    </table>

    <div class="kaki">
        Dicetak: {{ $dibuat }} dari SIPKOM.
        Total {{ count($baris) }} mahasiswa, sisa {{ array_sum(array_column($baris, 'sisa')) }} jam
        (akumulasi lintas periode).
    </div>
</body>
</html>
