<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <title>Laporan Sesi {{ $ruang->nama_ruang }}</title>
    <style>
        @page { margin: 22px 26px; }
        body { font-family: DejaVu Sans, sans-serif; font-size: 10px; color: #1d2b24; }
        .kop { text-align: center; border-bottom: 2px solid #1f6b4a; padding-bottom: 8px; margin-bottom: 12px; }
        .kop h1 { margin: 0; font-size: 15px; color: #1f6b4a; }
        .kop p { margin: 2px 0 0; font-size: 10px; color: #5b6b63; }
        h2 { font-size: 11.5px; color: #1f6b4a; margin: 14px 0 6px; border-bottom: 1px solid #cfd9d4; padding-bottom: 3px; }
        .info { margin-bottom: 8px; }
        .info table { border-collapse: collapse; }
        .info td { padding: 1px 10px 1px 0; font-size: 10px; }
        table.data { width: 100%; border-collapse: collapse; }
        table.data th, table.data td { border: 1px solid #b9c8c0; padding: 5px 6px; }
        table.data th { background: #e4f4ea; color: #1f6b4a; text-align: left; font-size: 9.5px; }
        table.data td { font-size: 9.5px; }
        .tengah { text-align: center; }
        .kanan { text-align: right; }
        .kosong { text-align: center; color: #5b6b63; }
        .ttd { margin-top: 26px; width: 100%; }
        .ttd td { width: 50%; font-size: 10px; }
        .ttd .ruang-ttd { height: 58px; }
        .kaki { margin-top: 10px; font-size: 8.5px; color: #5b6b63; }
    </style>
</head>
<body>
    <div class="kop">
        <h1>SISTEM PENGELOLAAN KOMPENSASI MAHASISWA</h1>
        <p>Laporan Sesi Buka Kompensasi</p>
    </div>

    <div class="info">
        <table>
            <tr>
                <td><strong>Ruang</strong></td>
                <td>: {{ $ruang->nama_ruang }}</td>
                <td><strong>Kuota sesi</strong></td>
                <td>: {{ (int) $sesi->kuota }} pengajuan</td>
            </tr>
            <tr>
                <td><strong>Dibuka</strong></td>
                <td>: {{ $sesi->dibuka_pada?->locale('id')->translatedFormat('j F Y H:i') ?? '-' }}</td>
                <td><strong>Ditutup</strong></td>
                <td>: {{ $sesi->ditutup_pada?->locale('id')->translatedFormat('j F Y H:i') ?? 'Masih terbuka' }}</td>
            </tr>
            <tr>
                <td><strong>Pengawas utama</strong></td>
                <td>: {{ $ruang->pengawas?->nama_pengawas ?? '-' }}</td>
                <td><strong>Pengawas kedua</strong></td>
                <td>: {{ $ruang->pengawasKedua?->nama_pengawas ?? '-' }}</td>
            </tr>
            <tr>
                <td><strong>Diterima</strong></td>
                <td>: {{ $pengajuan->count() }} mahasiswa</td>
                <td><strong>Jam tercatat</strong></td>
                <td>: {{ $totalJam }} jam</td>
            </tr>
        </table>
    </div>

    <h2>Pengajuan Diterima</h2>
    <table class="data">
        <thead>
            <tr>
                <th class="tengah" style="width: 28px">No</th>
                <th>NIM</th>
                <th>Nama</th>
                <th>Kelas</th>
                <th>Diterima Pada</th>
                <th>Catatan Mahasiswa</th>
            </tr>
        </thead>
        <tbody>
            @forelse ($pengajuan as $i => $p)
                <tr>
                    <td class="tengah">{{ $i + 1 }}</td>
                    <td>{{ $p->mahasiswa?->nim ?? '-' }}</td>
                    <td>{{ $p->mahasiswa?->nama_mahasiswa ?? '-' }}</td>
                    <td>{{ $p->mahasiswa?->kelas?->label ?? '-' }}</td>
                    <td>{{ $p->diproses_pada?->locale('id')->translatedFormat('j M Y H:i') ?? '-' }}</td>
                    <td>{{ $p->catatan ?: '-' }}</td>
                </tr>
            @empty
                <tr><td colspan="6" class="kosong">Tidak ada pengajuan yang diterima pada sesi ini.</td></tr>
            @endforelse
        </tbody>
    </table>

    <h2>Realisasi Jam pada Sesi Ini</h2>
    <table class="data">
        <thead>
            <tr>
                <th class="tengah" style="width: 28px">No</th>
                <th>Tanggal</th>
                <th>NIM</th>
                <th>Nama</th>
                <th>Kegiatan</th>
                <th class="tengah">Mulai</th>
                <th class="tengah">Selesai</th>
                <th class="tengah">Jam Kredit</th>
            </tr>
        </thead>
        <tbody>
            @forelse ($realisasi as $i => $k)
                <tr>
                    <td class="tengah">{{ $i + 1 }}</td>
                    <td>{{ $k->tgl_kompen?->format('d/m/Y') ?? '-' }}</td>
                    <td>{{ $k->mahasiswa?->nim ?? '-' }}</td>
                    <td>{{ $k->mahasiswa?->nama_mahasiswa ?? '-' }}</td>
                    <td>{{ $k->kegiatan ?: '-' }}</td>
                    <td class="tengah">{{ $k->jam_mulai ? substr($k->jam_mulai, 0, 5) : '-' }}</td>
                    <td class="tengah">{{ $k->jam_selesai ? substr($k->jam_selesai, 0, 5) : '-' }}</td>
                    <td class="tengah">{{ (int) $k->jumlah_jam_pelaksanaan }}</td>
                </tr>
            @empty
                <tr><td colspan="8" class="kosong">Tidak ada realisasi pada sesi ini.</td></tr>
            @endforelse
        </tbody>
        @if ($realisasi->isNotEmpty())
            <tfoot>
                <tr>
                    <th colspan="7" class="kanan">Total</th>
                    <th class="tengah">{{ $totalJam }}</th>
                </tr>
            </tfoot>
        @endif
    </table>

    <table class="ttd">
        <tr>
            <td></td>
            <td style="text-align: center;">
                <div>Pengawas Ruang,</div>
                <div class="ruang-ttd"></div>
                <div><strong>{{ $ruang->pengawas?->nama_pengawas ?: '................................' }}</strong></div>
            </td>
        </tr>
    </table>

    <div class="kaki">
        Dicetak {{ $dibuat }} dari SIPKOM. Sesi {{ $sesi->id }} ruang {{ $ruang->nama_ruang }}.
    </div>
</body>
</html>
