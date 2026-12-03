<?php

namespace App\Services;

use App\Models\AcademicTerm;
use App\Models\ClassroomTerm;
use Illuminate\Support\Collection;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Color;
use PhpOffice\PhpSpreadsheet\Style\Fill;

class TahfidzReportWorkbook
{
    private const SHEET = 'Nilai Tahfidz';

    private const HEADER_ROW = 4;

    public function create(AcademicTerm $term, ?ClassroomTerm $classroom, Collection $enrollments): Spreadsheet
    {
        $workbook = new Spreadsheet;
        $sheet = $workbook->getActiveSheet()->setTitle(self::SHEET);
        $sheet->mergeCells('A1:H1')->mergeCells('A2:H2')->mergeCells('A3:H3');
        $sheet->setCellValueExplicit(
            'A1',
            implode(' · ', array_filter(['Nilai Tahfidz Rapor', $term->academicYear?->name, $term->name,
                $classroom?->name ?? ($term->usesTeacherTahfidzSelection() ? 'Semua Santri Pilihan' : 'Semua Anggota Halaqoh')])),
            DataType::TYPE_STRING
        );
        $sheet->setCellValue('A2', 'Gunakan kolom kuning untuk catatan nilai Anda.');
        $sheet->setCellValue('A3', 'Simpan nilai rapor dari menu Nilai Tahfidz Rapor di Portal Guru.');
        $sheet->fromArray(['NIS', 'Nama Santri', 'Kelas', ...array_values(TahfidzReportWorkflow::FIELDS)], null, 'A'.self::HEADER_ROW);

        $row = self::HEADER_ROW;
        foreach ($enrollments as $enrollment) {
            $row++;
            $sheet->setCellValueExplicit('A'.$row, (string) $enrollment->student->nis, DataType::TYPE_STRING);
            $sheet->setCellValueExplicit('B'.$row, $enrollment->student->name, DataType::TYPE_STRING);
            $sheet->setCellValueExplicit('C'.$row, $enrollment->classroomTerm->name, DataType::TYPE_STRING);
        }

        foreach (['A' => 15, 'B' => 32, 'C' => 23, 'D' => 22, 'E' => 22, 'F' => 12, 'G' => 12, 'H' => 12] as $column => $width) {
            $sheet->getColumnDimension($column)->setWidth($width);
        }
        $sheet->getStyle('A1:H1')->getFont()->setBold(true)->setSize(14);
        $sheet->getRowDimension(1)->setRowHeight(24);
        $sheet->getRowDimension(self::HEADER_ROW)->setRowHeight(22);
        $header = $sheet->getStyle('A'.self::HEADER_ROW.':H'.self::HEADER_ROW);
        $header->getFont()->setBold(true)->setColor(new Color(Color::COLOR_WHITE));
        $header->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB('155E52');
        if ($row > self::HEADER_ROW) {
            $first = self::HEADER_ROW + 1;
            $sheet->getStyle("D{$first}:H{$row}")->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB('FFF4CE');
            foreach (['A', 'D'] as $textColumn) {
                $sheet->getStyle("{$textColumn}{$first}:{$textColumn}{$row}")->getNumberFormat()->setFormatCode('@');
            }
            $sheet->setAutoFilter('A'.self::HEADER_ROW.':H'.$row);
        }
        $sheet->freezePane('D'.(self::HEADER_ROW + 1));

        return $workbook;
    }
}
