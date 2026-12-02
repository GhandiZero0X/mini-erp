<?php

namespace App\Libraries;

use App\Models\MasterLogHistoryModel;
use DateTimeImmutable;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Chart\Chart;
use PhpOffice\PhpSpreadsheet\Chart\DataSeries;
use PhpOffice\PhpSpreadsheet\Chart\DataSeriesValues;
use PhpOffice\PhpSpreadsheet\Chart\Layout;
use PhpOffice\PhpSpreadsheet\Chart\Legend;
use PhpOffice\PhpSpreadsheet\Chart\PlotArea;
use PhpOffice\PhpSpreadsheet\Chart\Title;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Worksheet\PageSetup;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

/**
 * Pembuat file Excel untuk Riwayat Data Master, Transaksi & Autentikasi.
 *
 * Setiap workbook berisi dua sheet:
 *   1. "Riwayat Log" : daftar catatan audit trail sesuai filter aktif.
 *   2. "Grafik"      : ringkasan agregat + grafik native Excel.
 */
class MasterLogWorkbook
{
    private const BRAND   = '4338CA';
    private const BORDER  = 'DFE3EE';
    private const ZEBRA   = 'F6F7FF';
    private const INK     = '1F2433';
    private const MUTED   = '6B7287';
    private const INTEGER = '#,##0';

    private const MONTHS = [1 => 'Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des'];

    /** [warna huruf, warna latar] per aksi. */
    private const ACTION_STYLE = [
        'Dibuat'  => ['15803D', 'DCFCE7'],
        'Diubah'  => ['B45309', 'FEF3C7'],
        'Dihapus' => ['B91C1C', 'FEE2E2'],
    ];

    private const PALETTE = ['4338CA', '0EA5C6', '0F8A5C', 'F59E0B', '6D4AED', 'DC2626', '64748B', 'DB2777'];

    /**
     * @param list<array<string,mixed>> $rows baris hasil MasterLogHistoryModel::search()
     */
    public function build(array $rows, array $filter, string $printedBy): Spreadsheet
    {
        $wb = new Spreadsheet();
        $wb->getProperties()
            ->setCreator('Mini ERP - PT Nusantara Distribusi')
            ->setTitle('Riwayat Data Master & Transaksi')
            ->setSubject('Audit Trail Log');
        $wb->getDefaultStyle()->getFont()->setName('Calibri')->setSize(11)->getColor()->setRGB(self::INK);

        $ws = $wb->getActiveSheet();
        $ws->setTitle('Riwayat Log');

        $cols = [
            ['key' => 'no',           'label' => 'No.',         'width' => 7,  'type' => 'center'],
            ['key' => 'waktu',        'label' => 'Waktu',       'width' => 20, 'type' => 'center'],
            ['key' => 'pengguna',     'label' => 'Pengguna',    'width' => 24, 'type' => 'text'],
            ['key' => 'aksi',         'label' => 'Aksi',        'width' => 13, 'type' => 'action'],
            ['key' => 'jenis',        'label' => 'Jenis Data',  'width' => 18, 'type' => 'text'],
            ['key' => 'data',         'label' => 'Data / Label','width' => 30, 'type' => 'text'],
            ['key' => 'id_data',      'label' => 'ID',          'width' => 9,  'type' => 'center'],
            ['key' => 'atribut',      'label' => 'Atribut',     'width' => 22, 'type' => 'wrap'],
            ['key' => 'record_lama',  'label' => 'Record Lama', 'width' => 34, 'type' => 'wrap'],
            ['key' => 'record_baru',  'label' => 'Record Baru', 'width' => 34, 'type' => 'wrap'],
            ['key' => 'sumber',       'label' => 'Sumber',      'width' => 13, 'type' => 'center'],
        ];
        $lastCol = Coordinate::stringFromColumnIndex(count($cols));

        $this->banner($ws, $filter, $printedBy, $lastCol, count($rows));
        [$first, $end] = $this->table($ws, $cols, $rows, 6);
        $this->finishSheet($ws, $lastCol, $first, $end);

        // Sheet 2: Ringkasan & Grafik
        $graph = $wb->createSheet();
        $graph->setTitle('Grafik');
        $this->graphBanner($graph, $filter);

        if ($rows !== []) {
            $this->graphBlocks($graph, [
                [
                    'title'   => 'Komposisi Catatan berdasarkan Aksi',
                    'headers' => ['Aksi', 'Jumlah'],
                    'formats' => [null, 'int'],
                    'rows'    => $this->groupByKey($rows, static fn ($r) => MasterLogHistoryModel::ACTIONS[$r['action']] ?? (string) $r['action']),
                    'chart'   => [
                        'type'         => 'pie',
                        'title'        => 'Proporsi Aksi Perubahan',
                        'series'       => [[1, null]],
                        'point_colors' => ['15803D', 'B45309', 'B91C1C'],
                    ],
                ],
                [
                    'title'   => 'Jumlah Catatan per Jenis Data',
                    'headers' => ['Jenis Data', 'Jumlah'],
                    'formats' => [null, 'int'],
                    'rows'    => $this->groupByKey($rows, static fn ($r) => (string) ($r['entity_name'] ?? $r['entity_type']), true),
                    'chart'   => [
                        'type'    => 'col',
                        'title'   => 'Aktivitas Log per Jenis Data',
                        'y_title' => 'Jumlah Catatan',
                        'series'  => [[1, self::BRAND]],
                        'format'  => self::INTEGER,
                        'legend'  => false,
                    ],
                ],
                [
                    'title'   => 'Jumlah Catatan per Pengguna',
                    'headers' => ['Pengguna', 'Jumlah'],
                    'formats' => [null, 'int'],
                    'rows'    => $this->groupByKey($rows, static fn ($r) => (string) ($r['changed_by_name'] ?? ('Pengguna #' . $r['changed_by'])), true),
                    'chart'   => [
                        'type'    => 'col',
                        'title'   => 'Aktivitas Log per Pengguna',
                        'y_title' => 'Jumlah Catatan',
                        'series'  => [[1, '0EA5C6']],
                        'format'  => self::INTEGER,
                        'legend'  => false,
                    ],
                ],
            ]);
        }

        $wb->setActiveSheetIndex(0);

        return $wb;
    }

    // ==================================================================
    // Sheet "Riwayat Log"
    // ==================================================================

    private function banner(Worksheet $ws, array $filter, string $printedBy, string $lastCol, int $totalRows): void
    {
        $this->text($ws, 'A1', 'Riwayat Data Master, Transaksi & Autentikasi');
        $ws->mergeCells("A1:{$lastCol}1");
        $ws->getStyle("A1:{$lastCol}1")->applyFromArray([
            'font'      => ['bold' => true, 'size' => 16, 'color' => ['rgb' => 'FFFFFF']],
            'fill'      => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => self::BRAND]],
            'alignment' => ['vertical' => Alignment::VERTICAL_CENTER, 'horizontal' => Alignment::HORIZONTAL_LEFT, 'indent' => 1],
        ]);
        $ws->getRowDimension(1)->setRowHeight(32);

        $periodStart = $filter['start'] !== '' ? self::dateLabel($filter['start']) : 'Awal';
        $periodEnd   = $filter['end'] !== '' ? self::dateLabel($filter['end']) : 'Sekarang';
        $metaParts   = ["Periode: {$periodStart} s.d. {$periodEnd}"];

        if ($filter['entity_type'] !== '') {
            $metaParts[] = 'Jenis: ' . (MasterLogHistoryModel::ENTITY_TYPES[$filter['entity_type']] ?? $filter['entity_type']);
        }
        if ($filter['action'] !== '') {
            $metaParts[] = 'Aksi: ' . (MasterLogHistoryModel::ACTIONS[$filter['action']] ?? $filter['action']);
        }
        if ($filter['source'] !== '') {
            $metaParts[] = 'Sumber: ' . (MasterLogHistoryModel::SOURCES[$filter['source']] ?? $filter['source']);
        }
        if ($filter['q'] !== '') {
            $metaParts[] = 'Kata kunci: "' . $filter['q'] . '"';
        }
        $metaParts[] = 'Total: ' . number_format($totalRows, 0, ',', '.') . ' catatan';

        $this->text($ws, 'A2', implode('   |   ', $metaParts));
        $ws->getStyle('A2')->getFont()->setBold(true);

        $this->text($ws, 'A3', 'Dicetak: ' . date('d') . ' ' . self::MONTHS[(int) date('n')] . ' ' . date('Y H:i') . ' oleh ' . $printedBy);
        $ws->getStyle('A3')->getFont()->setColor(self::rgb(self::MUTED))->setSize(10);
    }

    /**
     * @param list<array{key:string,label:string,width:int|float,type:string}> $cols
     * @param list<array<string,mixed>> $rows
     *
     * @return array{0:int,1:int} [baris data pertama, baris data terakhir]
     */
    private function table(Worksheet $ws, array $cols, array $rows, int $headerRow): array
    {
        $lastCol = Coordinate::stringFromColumnIndex(count($cols));

        foreach ($cols as $i => $c) {
            $letter = Coordinate::stringFromColumnIndex($i + 1);
            $this->text($ws, $letter . $headerRow, $c['label']);
            $ws->getColumnDimension($letter)->setWidth($c['width']);
        }
        $ws->getStyle("A{$headerRow}:{$lastCol}{$headerRow}")->applyFromArray([
            'font'      => ['bold' => true, 'color' => ['rgb' => 'FFFFFF']],
            'fill'      => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => self::INK]],
            'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER, 'vertical' => Alignment::VERTICAL_CENTER, 'wrapText' => true],
        ]);
        $ws->getRowDimension($headerRow)->setRowHeight(24);

        $first = $headerRow + 1;
        $r     = $headerRow;

        foreach ($rows as $idx => $row) {
            $r++;
            $changes  = $row['changes'] ?? [];
            $attrList = [];
            $oldList  = [];
            $newList  = [];

            if ($changes === []) {
                $attrList[] = '—';
                $oldList[]  = '—';
                $newList[]  = 'Tidak ada perubahan kolom bermakna';
            } else {
                foreach ($changes as $c) {
                    $attrList[] = (string) $c['label'];
                    $oldList[]  = $c['old'] ?? '—';
                    $newList[]  = $c['new'] ?? '—';
                }
            }

            $userDisplay = (string) ($row['changed_by_name'] ?? ('Pengguna #' . $row['changed_by']));
            if (! empty($row['changed_by_username'])) {
                $userDisplay .= ' (@' . $row['changed_by_username'] . ')';
            }

            $mapped = [
                'no'          => $idx + 1,
                'waktu'       => trim(($row['time_date'] ?? '') . ' ' . ($row['time_clock'] ?? '')),
                'pengguna'    => $userDisplay,
                'aksi'        => MasterLogHistoryModel::ACTIONS[$row['action']] ?? (string) $row['action'],
                'jenis'       => (string) ($row['entity_name'] ?? $row['entity_type']),
                'data'        => (string) ($row['entity_label'] ?? ''),
                'id_data'     => (int) ($row['entity_id'] ?? 0),
                'atribut'     => implode("\n", $attrList),
                'record_lama' => implode("\n", $oldList),
                'record_baru' => implode("\n", $newList),
                'sumber'      => MasterLogHistoryModel::SOURCES[$row['source']] ?? (string) $row['source'],
            ];

            foreach ($cols as $i => $c) {
                $coord = Coordinate::stringFromColumnIndex($i + 1) . $r;
                $val   = $mapped[$c['key']] ?? '';

                if (in_array($c['key'], ['no', 'id_data'], true)) {
                    $ws->setCellValue($coord, (int) $val);
                } else {
                    $this->text($ws, $coord, (string) $val);
                }
            }

            // Sesuaikan tinggi baris otomatis berdasarkan jumlah baris atribut
            $lineCount = max(1, count($attrList));
            $ws->getRowDimension($r)->setRowHeight(max(22, $lineCount * 16 + 6));
        }

        $last = max($first, $r);
        if ($rows === []) {
            return [$first, $headerRow];
        }

        foreach ($cols as $i => $c) {
            $letter = Coordinate::stringFromColumnIndex($i + 1);
            $range  = "{$letter}{$first}:{$letter}{$last}";
            $style  = $ws->getStyle($range);

            match ($c['type']) {
                'center', 'action' => $style->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER),
                'wrap'             => $style->getAlignment()->setWrapText(true),
                default            => $style->getAlignment()->setWrapText(true),
            };
        }

        $ws->getStyle("A{$first}:{$lastCol}{$last}")->applyFromArray([
            'borders'   => ['allBorders' => ['borderStyle' => Border::BORDER_THIN, 'color' => ['rgb' => self::BORDER]]],
            'alignment' => ['vertical' => Alignment::VERTICAL_TOP],
        ]);

        for ($x = $first + 1; $x <= $last; $x += 2) {
            $ws->getStyle("A{$x}:{$lastCol}{$x}")->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB(self::ZEBRA);
        }

        // Badge warna kolom Aksi (kolom D)
        for ($x = $first; $x <= $last; $x++) {
            $actLabel = (string) $ws->getCell('D' . $x)->getValue();
            [$fg, $bg] = self::ACTION_STYLE[$actLabel] ?? ['475569', 'E2E8F0'];
            $cell = $ws->getStyle('D' . $x);
            $cell->getFont()->setBold(true)->getColor()->setRGB($fg);
            $cell->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB($bg);
        }

        return [$first, $last];
    }

    private function finishSheet(Worksheet $ws, string $lastCol, int $first, int $end): void
    {
        $headerRow = $first - 1;
        $ws->freezePane('A' . $first);
        if ($end >= $first) {
            $ws->setAutoFilter("A{$headerRow}:{$lastCol}{$end}");
        }
        $ws->setShowGridlines(false);

        $setup = $ws->getPageSetup();
        $setup->setOrientation(PageSetup::ORIENTATION_LANDSCAPE)->setPaperSize(PageSetup::PAPERSIZE_A4);
        $setup->setFitToWidth(1)->setFitToHeight(0);
        $setup->setRowsToRepeatAtTopByStartAndEnd($headerRow, $headerRow);
        $ws->getPageMargins()->setTop(0.6)->setBottom(0.6)->setLeft(0.4)->setRight(0.4);
        $ws->getHeaderFooter()->setOddFooter('&L&8Mini ERP - PT Nusantara Distribusi&R&8Halaman &P dari &N');
    }

    // ==================================================================
    // Sheet "Grafik"
    // ==================================================================

    private function graphBanner(Worksheet $ws, array $filter): void
    {
        $this->text($ws, 'A1', 'Grafik Ringkasan Riwayat Log');
        $ws->mergeCells('A1:N1');
        $ws->getStyle('A1:N1')->applyFromArray([
            'font'      => ['bold' => true, 'size' => 16, 'color' => ['rgb' => 'FFFFFF']],
            'fill'      => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => self::BRAND]],
            'alignment' => ['vertical' => Alignment::VERTICAL_CENTER, 'indent' => 1],
        ]);
        $ws->getRowDimension(1)->setRowHeight(32);

        $periodStart = $filter['start'] !== '' ? self::dateLabel($filter['start']) : 'Awal';
        $periodEnd   = $filter['end'] !== '' ? self::dateLabel($filter['end']) : 'Sekarang';
        $this->text($ws, 'A2', "Periode: {$periodStart} s.d. {$periodEnd}   |   Grafik bersumber dari tabel ringkasan di sebelah kirinya.");
        $ws->getStyle('A2')->getFont()->setColor(self::rgb(self::MUTED))->setSize(10);
        $ws->setShowGridlines(false);

        $ws->getColumnDimension('A')->setWidth(28);
        $ws->getColumnDimension('B')->setWidth(15);
        $ws->getColumnDimension('C')->setWidth(3);
    }

    private function groupByKey(array $rows, callable $keyFn, bool $sortDesc = false): array
    {
        $agg = [];
        foreach ($rows as $r) {
            $k = $keyFn($r);
            $agg[$k] = ($agg[$k] ?? 0) + 1;
        }
        if ($sortDesc) {
            arsort($agg);
        }

        $out = [];
        foreach ($agg as $k => $count) {
            $out[] = [(string) $k, (int) $count];
        }

        return $out;
    }

    private function graphBlocks(Worksheet $ws, array $blocks): void
    {
        $row = 4;
        foreach ($blocks as $i => $b) {
            $n = count($b['rows']);
            if ($n === 0) {
                continue;
            }

            $this->text($ws, "A{$row}", $b['title']);
            $ws->getStyle("A{$row}")->getFont()->setBold(true)->setSize(12)->getColor()->setRGB(self::BRAND);

            $hr = $row + 1;
            foreach ($b['headers'] as $c => $h) {
                $this->text($ws, Coordinate::stringFromColumnIndex($c + 1) . $hr, $h);
            }
            $lastLetter = Coordinate::stringFromColumnIndex(count($b['headers']));
            $ws->getStyle("A{$hr}:{$lastLetter}{$hr}")->applyFromArray([
                'font'      => ['bold' => true, 'color' => ['rgb' => 'FFFFFF']],
                'fill'      => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => self::INK]],
                'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER, 'wrapText' => true],
            ]);

            $first = $hr + 1;
            $r     = $hr;
            foreach ($b['rows'] as $rowData) {
                $r++;
                foreach ($rowData as $c => $v) {
                    $coord = Coordinate::stringFromColumnIndex($c + 1) . $r;
                    if ($c === 0) {
                        $this->text($ws, $coord, (string) $v);
                    } else {
                        $ws->setCellValue($coord, $v);
                    }
                }
            }
            $last = $r;

            $ws->getStyle("B{$first}:B{$last}")->getNumberFormat()->setFormatCode(self::INTEGER);
            $ws->getStyle("A{$first}:{$lastLetter}{$last}")->applyFromArray([
                'borders' => ['allBorders' => ['borderStyle' => Border::BORDER_THIN, 'color' => ['rgb' => self::BORDER]]],
            ]);

            $height = 17;
            $this->addChart($ws, 'grafikLog' . ($i + 1), $b['chart'], $hr, $first, $last, 'D' . $row, 'L' . ($row + $height - 1));

            $row += max($height, $n + 4) + 1;
        }
    }

    private function addChart(Worksheet $ws, string $name, array $spec, int $headerRow, int $first, int $last, string $topLeft, string $bottomRight): void
    {
        $sheet = "'" . $ws->getTitle() . "'";
        $count = $last - $first + 1;
        $cat   = [new DataSeriesValues(DataSeriesValues::DATASERIES_TYPE_STRING, "{$sheet}!\$A\${$first}:\$A\${$last}", null, $count)];

        $labels = [];
        $values = [];
        foreach ($spec['series'] as [$colIdx, $color]) {
            $letter   = Coordinate::stringFromColumnIndex($colIdx + 1);
            $labels[] = new DataSeriesValues(DataSeriesValues::DATASERIES_TYPE_STRING, "{$sheet}!\${$letter}\${$headerRow}", null, 1);

            $v = new DataSeriesValues(DataSeriesValues::DATASERIES_TYPE_NUMBER, "{$sheet}!\${$letter}\${$first}:\${$letter}\${$last}", null, $count);
            if ($spec['type'] === 'pie') {
                $colors = $spec['point_colors'] ?? [];
                $v->setFillColor(array_map(
                    static fn ($k) => $colors[$k] ?? self::PALETTE[$k % count(self::PALETTE)],
                    range(0, $count - 1)
                ));
            } elseif ($color !== null) {
                $v->setFillColor($color);
            }
            $values[] = $v;
        }
        $order = range(0, count($values) - 1);

        if ($spec['type'] === 'pie') {
            $series = new DataSeries(DataSeries::TYPE_DONUTCHART, null, $order, $labels, $cat, $values);
            $layout = new Layout();
            $layout->setShowVal(false)->setShowCatName(false)->setShowPercent(true)->setShowLeaderLines(true);
            $plot   = new PlotArea($layout, [$series]);
            $legend = new Legend(Legend::POSITION_RIGHT, null, false);
            $chart  = new Chart($name, new Title($spec['title']), $legend, $plot, true, 'gap');
        } else {
            $series = new DataSeries(DataSeries::TYPE_BARCHART, DataSeries::GROUPING_CLUSTERED, $order, $labels, $cat, $values);
            $series->setPlotDirection(DataSeries::DIRECTION_COL);
            $plot   = new PlotArea(null, [$series]);
            $legend = ($spec['legend'] ?? true) ? new Legend(Legend::POSITION_BOTTOM, null, false) : null;
            $chart  = new Chart($name, new Title($spec['title']), $legend, $plot, true, 'gap', null, new Title($spec['y_title'] ?? ''));
            $chart->getChartAxisY()->setAxisNumberProperties($spec['format'] ?? self::INTEGER);
        }

        $chart->setTopLeftPosition($topLeft);
        $chart->setBottomRightPosition($bottomRight);
        $ws->addChart($chart);
    }

    private function text(Worksheet $ws, string $coord, string $value): void
    {
        $ws->setCellValueExplicit($coord, $value, DataType::TYPE_STRING);
    }

    private static function rgb(string $hex): \PhpOffice\PhpSpreadsheet\Style\Color
    {
        return new \PhpOffice\PhpSpreadsheet\Style\Color($hex);
    }

    private static function dateLabel(string $ymd): string
    {
        $d = new DateTimeImmutable($ymd);

        return $d->format('d') . ' ' . self::MONTHS[(int) $d->format('n')] . ' ' . $d->format('Y');
    }

    public static function toBinary(Spreadsheet $wb): string
    {
        $writer = IOFactory::createWriter($wb, 'Xlsx');
        $writer->setIncludeCharts(true);

        $tmp = tempnam(sys_get_temp_dir(), 'log');
        try {
            $writer->save($tmp);
            $data = file_get_contents($tmp);
        } finally {
            @unlink($tmp);
        }
        $wb->disconnectWorksheets();

        if ($data === false || $data === '') {
            throw new \RuntimeException('File Excel kosong setelah ditulis.');
        }

        return $data;
    }
}