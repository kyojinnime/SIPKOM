<?php

namespace App\Services\Rekap;

use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Worksheet\Drawing;
use PhpOffice\PhpSpreadsheet\Worksheet\PageSetup;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

/**
 * Membuat berkas Excel pemantauan mahasiswa.
 * Kop dan judul mengikuti pola laporan: kop (baris 1-6), judul (7-10),
 * keterangan filter (11), judul kolom hijau (12), data (13 dst).
 * Kelas ini murni: hanya menerima data siap tulis.
 */
class PemantauanXlsx
{
    private const FONT = 'Times New Roman';
    private const BARIS_HEADER = 12;
    private const BARIS_MULAI = 13;
    private const WARNA_HEADER = 'C3D69B';
    private const KOLOM_AKHIR = 'I';

    private const LEBAR = ['A' => 5.5, 'B' => 15, 'C' => 30, 'D' => 12, 'E' => 9, 'F' => 11, 'G' => 8, 'H' => 13, 'I' => 15];

    private const JUDUL_KOLOM = [
        'NO', 'NIM', 'NAMA', 'KELAS', 'JAM KOMPENSASI', 'TERLAKSANA', 'SISA', 'STATUS', 'PENGAJUAN AKTIF',
    ];

    /**
     * @param array $baris [['nim','nama','kelas','wajib','terlaksana','sisa','status','pengajuan'], ...]
     */
    public function buat(array $baris, string $judulSemester, ?string $keterangan, string $tanggalCetak): Spreadsheet
    {
        $wb = new Spreadsheet();
        $wb->getProperties()->setCreator('SIPKOM')->setTitle('Pemantauan Kompensasi Mahasiswa');
        $wb->getDefaultStyle()->getFont()->setName(self::FONT)->setSize(11);

        $ws = $wb->getActiveSheet();
        $ws->setTitle('Pemantauan');

        foreach (self::LEBAR as $kolom => $lebar) {
            $ws->getColumnDimension($kolom)->setWidth($lebar);
        }

        $this->kop($ws);
        $this->judul($ws, $judulSemester, $keterangan);
        $this->headerKolom($ws);
        $terakhir = $this->isi($ws, $baris);
        $this->aturCetak($ws, $terakhir, $tanggalCetak);

        return $wb;
    }

    /** Kop surat: lima baris teks di B:I, garis ganda, logo di kiri. */
    private function kop(Worksheet $ws): void
    {
        $teks = array_slice(array_values((array) config('sipkom.kop.baris', [])), 0, 5);

        foreach ($teks as $i => $isi) {
            $r = $i + 1;
            $ws->mergeCells("B{$r}:" . self::KOLOM_AKHIR . "{$r}");
            $ws->setCellValueExplicit("B{$r}", (string) $isi, DataType::TYPE_STRING);
            $ws->getStyle("B{$r}")->getFont()->setSize($r === 2 ? 14 : 11)->setBold($r === 2);
            $ws->getStyle("B{$r}:" . self::KOLOM_AKHIR . "{$r}")->getAlignment()
                ->setHorizontal(Alignment::HORIZONTAL_CENTER)->setVertical(Alignment::VERTICAL_CENTER);
            $ws->getRowDimension($r)->setRowHeight($r === 2 ? 18 : 15);
        }

        $ws->getStyle('A5:' . self::KOLOM_AKHIR . '5')->getBorders()->getBottom()->setBorderStyle(Border::BORDER_DOUBLE);
        $ws->getRowDimension(6)->setRowHeight(17);

        $jalur = public_path((string) config('sipkom.kop.logo', ''));
        if (is_file($jalur)) {
            $logo = new Drawing();
            $logo->setName('Logo');
            $logo->setPath($jalur);
            $logo->setCoordinates('A1');
            $logo->setOffsetX(8);
            $logo->setOffsetY(3);
            $logo->setHeight(92);
            $logo->setWorksheet($ws);
        }
    }

    /** Judul tengah dan keterangan filter. */
    private function judul(Worksheet $ws, string $judulSemester, ?string $keterangan): void
    {
        $baris = [
            7  => 'PEMANTAUAN KOMPENSASI MAHASISWA',
            8  => $judulSemester,
            9  => (string) config('sipkom.kop.jurusan', 'JURUSAN TEKNIK INFORMATIKA'),
            10 => (string) config('sipkom.kop.institusi', 'POLITEKNIK NEGERI BENGKALIS'),
        ];

        foreach ($baris as $r => $isi) {
            $ws->mergeCells("A{$r}:" . self::KOLOM_AKHIR . "{$r}");
            $ws->setCellValueExplicit("A{$r}", $isi, DataType::TYPE_STRING);
            $ws->getStyle("A{$r}")->getFont()->setBold(true);
            $ws->getStyle("A{$r}:" . self::KOLOM_AKHIR . "{$r}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
        }
        $ws->getRowDimension(10)->setRowHeight(17.25);

        if ($keterangan !== null && $keterangan !== '') {
            $ws->mergeCells('A11:' . self::KOLOM_AKHIR . '11');
            $ws->setCellValueExplicit('A11', $keterangan, DataType::TYPE_STRING);
            $ws->getStyle('A11')->getFont()->setSize(10)->setItalic(true);
            $ws->getStyle('A11:' . self::KOLOM_AKHIR . '11')->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
        }
        $ws->getRowDimension(11)->setRowHeight(15);
    }

    /** Judul kolom: tebal, tengah, latar hijau, bergaris. */
    private function headerKolom(Worksheet $ws): void
    {
        $r = self::BARIS_HEADER;

        foreach (self::JUDUL_KOLOM as $i => $isi) {
            $ws->setCellValueExplicit(chr(65 + $i) . $r, $isi, DataType::TYPE_STRING);
        }

        $blok = 'A' . $r . ':' . self::KOLOM_AKHIR . $r;
        $gaya = $ws->getStyle($blok);
        $gaya->getFont()->setBold(true);
        $gaya->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER)
            ->setVertical(Alignment::VERTICAL_CENTER)->setWrapText(true);
        $gaya->getBorders()->getAllBorders()->setBorderStyle(Border::BORDER_THIN);
        $gaya->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB(self::WARNA_HEADER);

        $ws->getRowDimension($r)->setRowHeight(36);
    }

    /** Baris data. Semua teks ditulis eksplisit sebagai string agar tidak dibaca sebagai rumus. */
    private function isi(Worksheet $ws, array $baris): int
    {
        $r = self::BARIS_MULAI;

        foreach (array_values($baris) as $i => $b) {
            $ws->setCellValue("A{$r}", $i + 1);
            $ws->setCellValueExplicit("B{$r}", (string) $b['nim'], DataType::TYPE_STRING);
            $ws->setCellValueExplicit("C{$r}", (string) $b['nama'], DataType::TYPE_STRING);
            $ws->setCellValueExplicit("D{$r}", (string) $b['kelas'], DataType::TYPE_STRING);
            $ws->setCellValue("E{$r}", (int) $b['wajib']);
            $ws->setCellValue("F{$r}", (int) $b['terlaksana']);
            $ws->setCellValue("G{$r}", (int) $b['sisa']);
            $ws->setCellValueExplicit("H{$r}", (string) $b['status'], DataType::TYPE_STRING);
            $ws->setCellValueExplicit("I{$r}", (string) $b['pengajuan'], DataType::TYPE_STRING);

            $ws->getRowDimension($r)->setRowHeight(20);
            $r++;
        }

        $akhir = $r - 1;
        if ($akhir < self::BARIS_MULAI) {
            return self::BARIS_HEADER;
        }

        $blok = 'A' . self::BARIS_MULAI . ':' . self::KOLOM_AKHIR . $akhir;
        $ws->getStyle($blok)->getFont()->setSize(10);
        $ws->getStyle($blok)->getBorders()->getAllBorders()->setBorderStyle(Border::BORDER_THIN);
        $ws->getStyle($blok)->getAlignment()->setVertical(Alignment::VERTICAL_CENTER);

        foreach (['A', 'B', 'D', 'E', 'F', 'G', 'H'] as $kolom) {
            $ws->getStyle("{$kolom}" . self::BARIS_MULAI . ":{$kolom}{$akhir}")
                ->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
        }
        foreach (['C', 'I'] as $kolom) {
            $ws->getStyle("{$kolom}" . self::BARIS_MULAI . ":{$kolom}{$akhir}")
                ->getAlignment()->setHorizontal(Alignment::HORIZONTAL_LEFT)->setWrapText(true);
        }

        return $akhir;
    }

    /** Pengaturan cetak: A4 tegak, muat satu lebar, judul kolom diulang. */
    private function aturCetak(Worksheet $ws, int $terakhir, string $tanggalCetak): void
    {
        $ps = $ws->getPageSetup();
        $ps->setOrientation(PageSetup::ORIENTATION_PORTRAIT);
        $ps->setPaperSize(PageSetup::PAPERSIZE_A4);
        $ps->setFitToWidth(1);
        $ps->setFitToHeight(0);
        $ps->setHorizontalCentered(true);
        $ps->setPrintArea('A1:' . self::KOLOM_AKHIR . $terakhir);
        $ps->setRowsToRepeatAtTopByStartAndEnd(self::BARIS_HEADER, self::BARIS_HEADER);
        $ps->setFitToPage(true);

        $ws->getPageMargins()->setLeft(0.315)->setRight(0.315)->setTop(0.709)->setBottom(0.433)
            ->setHeader(0.3)->setFooter(0.2);

        $font = '&"' . self::FONT . ',Regular"&8';
        $ws->getHeaderFooter()->setOddFooter("&L{$font}Dicetak: {$tanggalCetak}&R{$font}Halaman &P dari &N");
    }
}
