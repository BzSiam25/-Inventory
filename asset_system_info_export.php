<?php

use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

function write_asset_system_info_excel(array $columns, array $rows, string $target): void {
    $book = new Spreadsheet();
    $sheet = $book->getActiveSheet();
    $sheet->setTitle('System Info');
    $headers = array_values($columns);
    $lastColumn = Coordinate::stringFromColumnIndex(count($headers));
    $lastRow = count($rows) + 1;
    $sheet->freezePane('B2');
    $sheet->setAutoFilter('A1:' . $lastColumn . $lastRow);
    $sheet->getStyle('A1:' . $lastColumn . '1')->applyFromArray([
        'font' => ['bold' => true, 'color' => ['rgb' => 'FFFFFF']],
        'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => '163253']],
    ]);
    foreach ($headers as $index => $label) {
        $cell = Coordinate::stringFromColumnIndex($index + 1);
        $sheet->setCellValueExplicit($cell . '1', $label, DataType::TYPE_STRING);
        $sheet->getColumnDimension($cell)->setWidth(max(16, min(46, mb_strlen($label) + 5)));
    }
    foreach ($rows as $rowIndex => $values) {
        foreach ($values as $index => $value) {
            if ($value !== '') {
                $cell = Coordinate::stringFromColumnIndex($index + 1) . ($rowIndex + 2);
                $sheet->setCellValueExplicit($cell, $value, DataType::TYPE_STRING);
            }
        }
    }
    $sheet->getStyle('A1:' . $lastColumn . $lastRow)->getAlignment()->setWrapText(true)->setVertical('top');
    (new Xlsx($book))->save($target);
    $book->disconnectWorksheets();
}

function build_asset_system_info_pdf(array $columns, array $rows, string $mode): string {
    $h = static fn(string $value): string => htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    $labels = array_values($columns);
    $baseColumns = array_values(array_intersect(array_keys($labels), ['asset_tag', 'company', 'category', 'model']));
    $detailColumns = array_values(array_diff(array_keys($labels), $baseColumns));
    // Repeat the asset identifiers when many custom columns require more than one table.
    $groups = array_chunk($detailColumns, 8) ?: [[]];

    $pdf = new TCPDF('L', 'mm', $detailColumns ? 'A3' : 'A4', true, 'UTF-8');
    $pdf->SetTitle('System Info - ' . $mode);
    $pdf->setPrintHeader(false);
    $pdf->setPrintFooter(false);
    $pdf->SetMargins(12, 11, 12);
    $pdf->SetAutoPageBreak(true, 11);

    foreach ($groups as $groupIndex => $group) {
        $pdf->AddPage();
        $pdf->SetFont('dejavusans', 'B', 15);
        $pdf->Cell(0, 8, 'System Info - ' . $mode, 0, 1);
        $pdf->SetFont('dejavusans', '', 9);
        $caption = number_format(count($rows)) . ' records';
        if (count($groups) > 1) {
            $caption .= ' | Column group ' . ($groupIndex + 1) . ' of ' . count($groups);
        }
        $pdf->Cell(0, 6, $caption, 0, 1);
        $pdf->Ln(2);
        $pdf->SetFont('dejavusans', '', 8);

        $indices = array_merge($baseColumns, $group);
        $width = 100 / count($indices);
        $html = '<table cellpadding="4" border="1"><thead><tr style="background-color:#163253;color:#ffffff;font-weight:bold">';
        foreach ($indices as $index) {
            $html .= '<th width="' . $width . '%">' . $h($labels[$index]) . '</th>';
        }
        $html .= '</tr></thead><tbody>';
        foreach ($rows as $rowIndex => $row) {
            $color = $rowIndex % 2 ? '#f2f6fc' : '#ffffff';
            $html .= '<tr nobr="true" style="background-color:' . $color . '">';
            foreach ($indices as $index) {
                $value = $row[$index] ?? '';
                $html .= '<td width="' . $width . '%">' . ($value === '' ? '&nbsp;' : nl2br($h($value), false)) . '</td>';
            }
            $html .= '</tr>';
        }
        if (!$rows) {
            $html .= '<tr><td colspan="' . count($indices) . '">No assets match these filters.</td></tr>';
        }
        $pdf->writeHTML($html . '</tbody></table>', false, false, false, false, '');
    }

    return $pdf->Output('', 'S');
}
