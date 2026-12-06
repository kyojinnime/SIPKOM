<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <title>Laporan Kompensasi {{ $mahasiswa->nim }}</title>
    <style>
        @page { margin: 24px 28px; }
        body { font-family: DejaVu Sans, sans-serif; font-size: 10px; color: #1d2b24; }
        .kop { text-align: center; border-bottom: 2px solid #1f6b4a; padding-bottom: 8px; margin-bottom: 12px; }
        .kop h1 { margin: 0; font-size: 15px; color: #1f6b4a; }
        .kop p { margin: 2px 0 0; font-size: 10px; color: #5b6b63; }
        h2 { font-size: 11.5px; color: #1f6b4a; margin: 14px 0 6px; border-bottom: 1px solid #cfd9d4; padding-bottom: 3px; }
        table { width: 100%; border-collapse: collapse; }
        .identitas td { padding: 2px 8px 2px 0; vertical-align: top; font-size: 10px; }
        table.data th, table.data td { border: 1px solid #b9c8c0; padding: 5px 6px; }
        table.data th { background: #e4f4ea; color: #1f6b4a; text-align: left; font-size: 9.5px; }
        table.data td { font-size: 9.5px; }
        .tengah { text-align: center; }
        .kanan { text-align: right; }
        .ttd { margin-top: 30px; }
        .ttd td { width: 50%; text-align: center; font-size: 10px; }
        .ttd .ruang-ttd { height: 60px; }
        .kaki { margin-top: 12px; font-size: 8.5px; color: #5b6b63; }
    </style>
</head>
<body>
    <div class="kop">
        <h1>SISTEM PENGELOLAAN KOMPENSASI MAHASISWA</h1>
        <p>Laporan Riwayat Kompensasi Mahasiswa</p>
    </div>

    <table class="identitas">
        <tr>
            <td style="width: 110px"><strong>Nama</strong></td>
            <td>: {{ $mahasiswa->nama_mahasiswa }}</td>
            <td style="width: 110px"><strong>NIM</strong></td>
            <td>: {{ $mahasiswa->nim }}</td>
        </tr>
        <tr>
            <td><strong>Kelas</strong></td>
            <td>: {{ $mahasiswa->kelas?->label ?? '-' }}</td>
            <td><strong>Program Studi</strong></td>
            <td>: {{ $mahasiswa->kelas?->prodi?->nama_prodi ?? '-' }}</td>
        </tr>
        <tr>
            <td><strong>Periode</strong></td>
            <td>: {{ $periode ? ucfirst($periode->semester) . ' ' . $periode->tahun_ajaran : 'Semua periode' }}</td>
            <td><strong>Rentang</strong></td>
            <td>: {{ $dari ? \Illuminate\Support\Carbon::parse($dari)->format('d/m/Y') : 'Awal' }}
                &ndash; {{ $sampai ? \Illuminate\Support\Carbon::parse($sampai)->format('d/m/Y') : 'Sekarang' }}</td>
        </tr>
        <tr>
            <td><strong>Jam Kompensasi</strong></td>
            <td>: {{ $ring['wajib'] }} jam</td>
            <td><strong>Terlaksana</strong></td>
            <td>: {{ $ring['terlaksana'] }} jam</td>
        </tr>
        <tr>
            <td><strong>Sisa</strong></td>
            <td>: {{ $ring['sisa'] }} jam</td>
            <td><strong>Status</strong></td>
            <td>: {{ $ring['label'] }}</td>
        </tr>
    </table>

    <h2>Rekap per Ruang</h2>
    <table class="data">
        <thead>
            <tr>
                <th class="tengah" style="width: 28px">No</th>
                <th>Ruang</th>
                <th class="tengah">Jumlah Catatan</th>
                <th class="tengah">Total Jam</th>
            </tr>
        </thead>
        <tbody>
            @forelse ($perRuang as $i => $r)
                <tr>
                    <td class="tengah">{{ $i + 1 }}</td>
                    <td>{{ $r['ruang'] }}</td>
                    <td class="tengah">{{ $r['jumlah'] }}</td>
                    <td class="tengah">{{ $r['jam'] }}</td>
                </tr>
            @empty
                <tr><td colspan="4" class="tengah">Belum ada realisasi pada filter ini.</td></tr>
            @endforelse
        </tbody>
    </table>

    <h2>Riwayat Realisasi</h2>
    <table class="data">
        <thead>
            <tr>
                <th class="tengah" style="width: 28px">No</th>
                <th>Tanggal</th>
                <th>Ruang</th>
                <th>Kegiatan</th>
                <th class="tengah">Mulai</th>
                <th class="tengah">Selesai</th>
                <th class="tengah">Jam Kredit</th>
            </tr>
        </thead>
        <tbody>
            @forelse ($baris as $i => $k)
                <tr>
                    <td class="tengah">{{ $i + 1 }}</td>
                    <td>{{ $k->tgl_kompen?->format('d/m/Y') ?? '-' }}</td>
                    <td>{{ $k->ruang?->nama_ruang ?? '-' }}</td>
                    <td>{{ $k->kegiatan ?: '-' }}</td>
                    <td class="tengah">{{ $k->jam_mulai ? substr($k->jam_mulai, 0, 5) : '-' }}</td>
                    <td class="tengah">{{ $k->jam_selesai ? substr($k->jam_selesai, 0, 5) : '-' }}</td>
                    <td class="tengah">{{ (int) $k->jumlah_jam_pelaksanaan }}</td>
                </tr>
            @empty
                <tr><td colspan="7" class="tengah">Belum ada realisasi pada filter ini.</td></tr>
            @endforelse
        </tbody>
        @if ($baris->isNotEmpty())
            <tfoot>
                <tr>
                    <th colspan="6" class="kanan">Total</th>
                    <th class="tengah">{{ $totalJam }}</th>
                </tr>
            </tfoot>
        @endif
    </table>

    <table class="ttd">
        <tr>
            <td>
                <div>Mahasiswa,</div>
                <div class="ruang-ttd"></div>
                <div><strong>{{ $mahasiswa->nama_mahasiswa }}</strong></div>
            </td>
            <td>
                <div>Pengawas Lapangan,</div>
                <div class="ruang-ttd"></div>
                <div><strong>................................</strong></div>
            </td>
        </tr>
    </table>

    <div class="kaki">
        Dicetak {{ $dibuat }} dari SIPKOM. {{ $baris->count() }} catatan, total {{ $totalJam }} jam kredit.
    </div>
</body>
</html>
