<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <title>Laporan Ruang {{ $ruang->nama_ruang }}</title>
    <style>
        @page { margin: 22px 26px; }
        body { font-family: DejaVu Sans, sans-serif; font-size: 10px; color: #1d2b24; }
        .kop { text-align: center; border-bottom: 2px solid #1f6b4a; padding-bottom: 8px; margin-bottom: 12px; }
        .kop h1 { margin: 0; font-size: 15px; color: #1f6b4a; }
        .kop p { margin: 2px 0 0; font-size: 10px; color: #5b6b63; }
        .info { margin-bottom: 10px; }
        .info table { border-collapse: collapse; }
        .info td { padding: 1px 10px 1px 0; font-size: 10px; }
        table.data { width: 100%; border-collapse: collapse; }
        table.data th, table.data td { border: 1px solid #b9c8c0; padding: 5px 6px; }
        table.data th { background: #e4f4ea; color: #1f6b4a; text-align: left; font-size: 9.5px; }
        table.data td { font-size: 9.5px; }
        .tengah { text-align: center; }
        .ttd { margin-top: 28px; width: 100%; }
        .ttd td { width: 50%; font-size: 10px; }
        .ttd .ruang-ttd { height: 58px; }
        .kaki { margin-top: 10px; font-size: 8.5px; color: #5b6b63; }
    </style>
</head>
<body>
    <div class="kop">
        <h1>SISTEM PENGELOLAAN KOMPENSASI MAHASISWA</h1>
        <p>Laporan Realisasi Kompensasi per Ruang</p>
    </div>

    <div class="info">
        <table>
            <tr>
                <td><strong>Ruang</strong></td>
                <td>: {{ $ruang->nama_ruang }}</td>
                <td><strong>Periode</strong></td>
                <td>: {{ $periode ? ucfirst($periode->semester) . ' ' . $periode->tahun_ajaran : 'Semua periode' }}</td>
            </tr>
            <tr>
                <td><strong>Pengawas</strong></td>
                <td>: {{ $pengawas ?: '-' }}</td>
                <td><strong>Dicetak</strong></td>
                <td>: {{ $dibuat }}</td>
            </tr>
        </table>
    </div>

    <table class="data">
        <thead>
            <tr>
                <th class="tengah" style="width: 28px">No</th>
                <th>NIM</th>
                <th>Nama</th>
                <th>Kelas</th>
                <th>Jenis Tugas</th>
                <th>Tanggal</th>
                <th class="tengah">Jam Kredit</th>
                <th>Status</th>
            </tr>
        </thead>
        <tbody>
            @foreach ($baris as $i => $k)
                <tr>
                    <td class="tengah">{{ $i + 1 }}</td>
                    <td>{{ $k->mahasiswa?->nim ?? '-' }}</td>
                    <td>{{ $k->mahasiswa?->nama_mahasiswa ?? '-' }}</td>
                    <td>{{ $k->mahasiswa?->kelas?->label ?? '-' }}</td>
                    <td>{{ $k->kegiatan ?: ($ruang->jenis_pekerjaan ? implode(', ', $ruang->jenis_pekerjaan) : '-') }}</td>
                    <td>{{ $k->tgl_kompen?->format('d/m/Y') ?? '-' }}</td>
                    <td class="tengah">{{ (int) $k->jumlah_jam_pelaksanaan }}</td>
                    <td>{{ $k->status === 'selesai' && $k->divalidasi_pada ? 'Tervalidasi' : ucfirst($k->status) }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>

    <table class="ttd">
        <tr>
            <td></td>
            <td style="text-align: center;">
                <div>Pengawas Ruang,</div>
                <div class="ruang-ttd"></div>
                <div><strong>{{ $pengawas ?: '................................' }}</strong></div>
            </td>
        </tr>
    </table>

    <div class="kaki">
        Dicetak dari SIPKOM. Total {{ $baris->count() }} catatan,
        {{ (int) $baris->sum('jumlah_jam_pelaksanaan') }} jam kredit.
    </div>
</body>
</html>
