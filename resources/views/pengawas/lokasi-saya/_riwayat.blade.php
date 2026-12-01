{{-- Riwayat sesi buka kompen: setiap baris = satu kali pengawas membuka ruang. --}}
<div class="panel panel--jarak">
    <div class="panel__kepala">
        <h2>Riwayat sesi buka kompensasi</h2>
        <span class="sel-redup">50 sesi terakhir pada ruang yang kamu pegang</span>
    </div>

    @if ($riwayatSesi->isEmpty())
        <p class="kosong">
            Belum ada sesi. Isi kuota ruang lalu tekan <strong>Buka</strong> pada kartu ruang di atas.
            Setiap kali ruang dibuka, satu baris riwayat akan muncul di sini dan bisa diunduh sebagai PDF.
        </p>
    @else
        <div class="rel-bungkus">
            <table class="rel rel--kartu">
                <thead>
                    <tr>
                        <th>Ruang</th>
                        <th>Dibuka</th>
                        <th>Ditutup</th>
                        <th>Kuota</th>
                        <th>Diterima</th>
                        <th>Jam tercatat</th>
                        {{-- Kolom laporan sesi disembunyikan sementara; kode tetap ada. --}}
                        {{-- <th>Laporan</th> --}}
                    </tr>
                </thead>
                <tbody>
                    @foreach ($riwayatSesi as $s)
                        <tr>
                            <td data-label="Ruang"><strong>{{ $s->ruang?->nama_ruang ?? '-' }}</strong></td>
                            <td data-label="Dibuka">{{ $s->dibuka_pada?->format('d/m/Y H:i') ?? '-' }}</td>
                            <td data-label="Ditutup">
                                @if ($s->ditutup_pada)
                                    {{ $s->ditutup_pada->format('d/m/Y H:i') }}
                                @else
                                    <span class="lencana-kompen lencana-kompen--berjalan">Masih terbuka</span>
                                @endif
                            </td>
                            <td data-label="Kuota">{{ (int) $s->kuota }}</td>
                            <td data-label="Diterima">
                                {{ $s->diterima_count }}
                                @if ($s->menunggu_count > 0)
                                    <small class="sel-redup">+{{ $s->menunggu_count }} menunggu</small>
                                @endif
                            </td>
                            <td data-label="Jam tercatat">{{ $jamPerSesi[$s->id] ?? 0 }} jam</td>
                            {{-- Tombol laporan sesi disembunyikan sementara; kode tetap ada. --}}
                            {{--
                            <td data-label="Laporan">
                                @include('partials.tombol-unduh', [
                                    'url' => route('pengawas.laporan.sesi.pratinjau', $s->id),
                                    'judul' => 'Pratinjau & unduh laporan sesi',
                                    'kelas' => 'btn--garis',
                                ])
                            </td>
                            --}}
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif
</div>
