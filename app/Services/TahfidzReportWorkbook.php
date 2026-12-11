<?php

namespace App\Services;

use App\Models\AcademicTerm;
use App\Models\ClassroomTerm;
use App\Models\TahfidzReportEntry;
use Illuminate\Support\Collection;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Color;
use PhpOffice\PhpSpreadsheet\Style\Fill;

class TahfidzReportWorkbook
{
    private const SHEET = 'Nilai Tahfidz';

    private const HEADER_ROW = 4;

    public function create(AcademicTerm $term, ?ClassroomTerm $classroom, Collection $enrollments, array $states): Spreadsheet
    {
        $workbook = new Spreadsheet;
        $sheet = $workbook->getActiveSheet()->setTitle(self::SHEET);
        $sheet->mergeCells('A1:I1')->mergeCells('A2:I2');
        $sheet->setCellValueExplicit(
            'A1',
            implode(' · ', array_filter(['Laporan Nilai Tahfidz Rapor', $term->academicYear?->name, $term->name,
                $classroom?->name ?? ($term->usesTeacherTahfidzSelection() ? 'Semua Santri Pilihan' : 'Semua Anggota Halaqoh')])),
            DataType::TYPE_STRING
        );
        $sheet->setCellValue('A2', $enrollments->count().' santri · Kolom kosong berarti isian belum tersedia. Tanda - berarti ujian tidak diadakan.');
        $sheet->fromArray(['NIS', 'Nama Santri', 'Kelas', ...array_values(TahfidzReportWorkflow::FIELDS), 'Status Nilai'], null, 'A'.self::HEADER_ROW);

        $row = self::HEADER_ROW;
        foreach ($enrollments as $enrollment) {
            $row++;
            $sheet->setCellValueExplicit('A'.$row, (string) $enrollment->student->nis, DataType::TYPE_STRING);
            $sheet->setCellValueExplicit('B'.$row, $enrollment->student->name, DataType::TYPE_STRING);
            $sheet->setCellValueExplicit('C'.$row, $enrollment->classroomTerm->name, DataType::TYPE_STRING);
            $state = $states[$enrollment->id];
            $values = $state['values'];
            if (filled($values['tahfidz_juz'])) {
                $sheet->setCellValueExplicit('D'.$row, $values['tahfidz_juz'], DataType::TYPE_STRING);
            }
            foreach (['E' => 'tahfidz_uas', 'F' => 'tahfidz_sabaq', 'G' => 'tahfidz_sabqi', 'H' => 'tahfidz_manzil'] as $column => $field) {
                if ($values[$field] === TahfidzReportEntry::NOT_ASSESSED) {
                    $sheet->setCellValueExplicit($column.$row, $values[$field], DataType::TYPE_STRING);
                } elseif (filled($values[$field])) {
                    $sheet->setCellValueExplicit($column.$row, (float) $values[$field], DataType::TYPE_NUMERIC);
                }
            }
            $sheet->setCellValue('I'.$row, TahfidzReportSources::STATUS_LABELS[$state['status']] ?? 'Tersimpan');
        }

        foreach (['A' => 15, 'B' => 32, 'C' => 23, 'D' => 42, 'E' => 23, 'F' => 12, 'G' => 12, 'H' => 12, 'I' => 28] as $column => $width) {
            $sheet->getColumnDimension($column)->setWidth($width);
        }
        $sheet->getStyle('A1:I1')->getFont()->setBold(true)->setSize(14);
        $sheet->getRowDimension(1)->setRowHeight(24);
        $sheet->getRowDimension(self::HEADER_ROW)->setRowHeight(22);
        $header = $sheet->getStyle('A'.self::HEADER_ROW.':I'.self::HEADER_ROW);
        $header->getFont()->setBold(true)->setColor(new Color(Color::COLOR_WHITE));
        $header->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB('155E52');
        if ($row > self::HEADER_ROW) {
            $first = self::HEADER_ROW + 1;
            $sheet->getStyle("D{$first}:D{$row}")->getAlignment()->setWrapText(true);
            $sheet->getStyle("E{$first}:H{$row}")->getNumberFormat()->setFormatCode('0.00');
            $sheet->setAutoFilter('A'.self::HEADER_ROW.':I'.$row);
        }
        $sheet->freezePane('D'.(self::HEADER_ROW + 1));

        return $workbook;
    }
}
