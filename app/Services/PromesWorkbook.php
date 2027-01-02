<?php

namespace App\Services;

use App\Models\DiniyyahPromes;
use Illuminate\Validation\ValidationException;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Cell\DataValidation;
use PhpOffice\PhpSpreadsheet\Reader\Xlsx as Reader;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Conditional;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Style\Protection;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;
use ZipArchive;

final class PromesWorkbook
{
    private function stamp(DiniyyahPromes $plan, string $format = 'P1'): string
    {
        return "GQ-$format-".hash('sha256', json_encode([$plan->getKey(), $plan->teacher_id, $plan->version,
            $plan->academic_term_id, $plan->subject_id, $plan->mustawa, $plan->calendar], JSON_THROW_ON_ERROR));
    }

    public function create(DiniyyahPromes $plan, string $subject, string $semester): Spreadsheet
    {
        $book = new Spreadsheet;
        $s = $book->getActiveSheet()->setTitle('Promes');
        $col = fn ($i) => Coordinate::stringFromColumnIndex(3 + $i);
        $end = $col(count($plan->calendar) - 1);
        $put = fn ($key, $text) => $s->setCellValueExplicit($key, (string) $text, DataType::TYPE_STRING);
        $band = function ($range, $color, $text = '17384C') use ($s) {
            $style = $s->getStyle($range);
            $style->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB($color);
            $style->getFont()->getColor()->setRGB($text);
        };
        $input = function ($range) use ($s, $band) {
            $band($range, 'FFF2B9');
            $s->getStyle($range)->getProtection()->setLocked(Protection::PROTECTION_UNPROTECTED);
        };
        foreach (['A' => 28, 'B' => 65] as $c => $width) {
            $s->getColumnDimension($c)->setWidth($width);
        }
        $s->getDefaultRowDimension()->setRowHeight(24);
        $s->getStyle("A1:{$end}10")->getAlignment()->setVertical('center')->setWrapText(true);
        foreach ([1 => "TABEL RANCANGAN PROGRAM SEMESTER $semester", 2 => "KELOMPOK TAHFIDZ GRIYA QUR’AN TUNAS ILMU PURBALINGGA",
            3 => 'Isi BAB dan materi di sel kuning. Ketik X pada pekan yang dipilih.',
            8 => 'Isi = pekan tanpa X dan materi. Lengkapi sel merah. Baris cadangan boleh kosong.'] as $r => $title) {
            $s->mergeCells("A$r:".($r <= 2 ? $end : 'B').$r);
            $put("A$r", $title);
            $s->getRowDimension($r)->setRowHeight(34);
        }
        $band("A1:{$end}2", '12394A', 'FFFFFF');
        $s->getStyle('A1')->getFont()->setSize(16)->setBold(true);
        foreach ([4 => ['Mata pelajaran', $subject], 5 => ['Kelas', 'Mustawa '.$plan->mustawa],
            6 => ['JP per pekan (1 atau 2)', $plan->jp ?: 1], 7 => ['Tujuan pembelajaran', $plan->goal]] as $r => [$name,$value]) {
            $put("A$r", $name);
            $put("B$r", $value);
            if ($r !== 6) {
                $s->mergeCells("B$r:C$r");
            }
        }
        // Excel cannot auto-fit merged cells. Allow for wrapping and manual line breaks.
        $lines = 0;
        foreach (preg_split('/\R/u', (string) $plan->goal) as $line) {
            $lines += max(1, (int) ceil(mb_strwidth($line) / 48));
        }
        $s->getRowDimension(7)->setRowHeight(min(409, max(144, 18 * $lines + 12)));
        $s->getStyle('B7:C7')->getAlignment()->setVertical('top')->setWrapText(true);
        $put('A7', "Tujuan pembelajaran\n\nAlt + Enter untuk baris baru.\nMaks. 3.000 karakter.\nTarik batas bawah baris 7 jika teks terpotong.");
        $input('B6');
        $input('B7:C7');
        $s->getCell('B6')->getDataValidation()->setType(DataValidation::TYPE_LIST)->setFormula1('"1,2"')
            ->setShowDropDown(true)->setShowErrorMessage(true)->setError('Pilih 1 atau 2 JP.');
        $rows = PromesMatrix::sheetRows($plan);
        $last = count($rows) + 10;
        $columns = PromesMatrix::columns($plan->calendar);
        $spans = PromesMatrix::spans($rows);
        foreach (['A'=>'Pokok materi / BAB', 'B'=>'Materi'] as $c=>$label) {
            $s->mergeCells("{$c}9:{$c}10");
            $put($c.'9', $label);
        }
        $band("A9:{$end}10", '12E6C4');
        $s->getStyle("A9:{$end}10")->getFont()->setBold(true);
        $s->getStyle("A9:{$end}10")->getAlignment()->setHorizontal('center');
        $s->getStyle("A9:$end$last")->getBorders()->getAllBorders()->setBorderStyle('thin')
            ->getColor()->setRGB('68847E');
        $s->getStyle("A11:B$last")->getAlignment()->setVertical('center')->setWrapText(true);
        $s->getStyle("C11:$end$last")->getAlignment()->setVertical('center')->setHorizontal('center');
        $input("A11:B$last");
        foreach ($spans as $start => $length) {
            $r = 11 + $start;
            if ($length > 1) {
                $s->mergeCells("A$r:A".($r+$length-1));
            }
            $put("A$r", $rows[$start]['chapter'] ?? '');
        }
        foreach ($rows as $j => $line) {
            $r = 11 + $j;
            $put("B$r", $line['material'] ?? '');
            $s->getRowDimension($r)->setRowHeight(30);
            foreach ($line['slots'] ?? [] as $i) {
                $put($col($i).$r, 'X');
            }
        }
        $months = [];
        foreach ($columns as $i => $column) {
            $c = $col($i);
            $months[$column['month']][] = $c;
            $s->getColumnDimension($c)->setWidth($column['event'] ? 9 : 6);
            $put($c.'10', $column['number']);
            $range = $c.'11:'.$c.$last;
            if ($column['event']) {
                $s->mergeCells($range);
                $put($c.'11', $column['event']);
                $band($range, $column['exam'] ? 'FFEE55' : 'D3D9D8');
                $s->getStyle($c.'11')->getAlignment()->setTextRotation(90);
            } else {
                $band($range, 'F7FFFD', '006457');
                $s->getStyle($range)->getProtection()->setLocked(Protection::PROTECTION_UNPROTECTED);
                $s->getStyle($range)->getFont()->setBold(true);
            }
        }
        foreach ($months as $month => $cols) {
            if (count($cols) > 1) {
                $s->mergeCells($cols[0].'9:'.end($cols).'9');
            }
            $put($cols[0].'9', $month);
        }
        // Status cells are protected. The server independently checks the raw X marks.
        $warn = static function (string $range, string $formula) use ($s): void {
            $rule = new Conditional;
            $rule->setConditionType(Conditional::CONDITION_EXPRESSION)->addCondition($formula);
            $rule->getStyle()->getFill()->setFillType(Fill::FILL_SOLID)->getEndColor()->setRGB('FFD5CE');
            $rule->getStyle()->getFont()->getColor()->setRGB('922C1F');
            $s->getStyle($range)->setConditionalStyles([$rule]);
        };
        foreach ($spans as $start => $length) {
            $r = 11 + $start;
            $bottom = $r + $length - 1;
            $warn("A$r", 'OR(AND(LEN(TRIM(A'.$r.'))=0,COUNTA(B'.$r.':B'.$bottom.')>0),AND(LEN(TRIM(A'.$r.'))>0,COUNTA(B'.$r.':B'.$bottom.')=0))');
        }
        $warn("B11:B$last", 'OR(AND(LEN(TRIM(B11))>0,COUNTIF(C11:'.$end.'11,"X")=0),AND(LEN(TRIM(B11))=0,COUNTIF(C11:'.$end.'11,"X")>0))');
        $warn('B7', 'LEN(TRIM(B7))=0');
        foreach ($columns as $i => $column) {
            if ($column['event']) {
                continue;
            }
            $c = $col($i);
            $range = $c.'11:'.$c.$last;
            $s->setCellValue($c.'8', '=IF(COUNTIFS('.$range.',"X",B11:B'.$last.',"<>")>0,"OK","Isi")');
            $s->getStyle($c.'8')->getAlignment()->setHorizontal('center');
            $warn($c.'8', $c.'8="Isi"');
            $warn($range, 'AND('.$c.'11<>"",UPPER('.$c.'11)<>"X")');
        }
        $put('D3', $this->stamp($plan, 'P2'));
        $s->getStyle('D3')->getNumberFormat()->setFormatCode(';;;');
        $s->freezePane('C11');
        $s->getPageSetup()->setPrintArea("A1:$end$last");
        $s->getProtection()->setSheet(true)->setFormatRows(false);
        $s->getPageSetup()->setOrientation('landscape')->setFitToWidth(1)->setFitToHeight(1);

        return $book;
    }

    private function error(string $message): never
    {
        throw ValidationException::withMessages(['template' => $message]);
    }

    private function read(Worksheet $s, string $cell, int $limit = 1000): string
    {
        $v = $s->getCell($cell);
        if ($v->isFormula() || $v->getDataType() === DataType::TYPE_ERROR) {
            $this->error("Sel $cell harus berisi nilai biasa, tanpa rumus atau galat Excel.");
        }
        $text = trim((string) $v->getValue());
        if (mb_strlen($text) > $limit) {
            $this->error("Sel $cell maksimal $limit karakter.");
        }

        return $text;
    }

    private function readMatrix(Worksheet $s, DiniyyahPromes $plan): array
    {
        $base = PromesMatrix::sheetRows($plan);
        $columns = PromesMatrix::columns($plan->calendar);
        $spans = PromesMatrix::spans($base);
        if ($s->getHighestDataRow() > count($base)+10 ||
            Coordinate::columnIndexFromString($s->getHighestDataColumn()) > count($columns)+2) {
            $this->error('Ada isian di luar tabel. Gunakan template asli.');
        }
        $previous = null;
        foreach ($columns as $i => $column) {
            $c = Coordinate::stringFromColumnIndex(3+$i);
            $month = $column['month'];
            if ($this->read($s, $c.'9') !== ($month === $previous ? '' : $month)
                || $this->read($s, $c.'10') !== $column['number']) {
                $this->error("Kalender kolom $c berubah. Gunakan template asli.");
            }
            $previous = $month;
        }
        $matrix = [];
        foreach ($base as $j => $unused) {
            $r = 11 + $j;
            $chapter = $this->read($s, "A$r");
            if (!isset($spans[$j]) && $chapter !== '') {
                $this->error("Sel A$r berada di dalam blok BAB. Gunakan awal blok.");
            }
            $material = $this->read($s, "B$r");
            $slots = [];
            foreach ($columns as $i => $column) {
                $cell = Coordinate::stringFromColumnIndex(3+$i).$r;
                $value = $this->read($s, $cell);
                if ($column['event']) {
                    if ($value !== ($j === 0 ? $column['event'] : '')) {
                        $this->error("Sel $cell adalah pekan kegiatan dan tidak boleh diubah.");
                    }
                } elseif (strtoupper($value) === 'X') {
                    $slots[] = $i;
                } elseif ($value !== '') {
                    $this->error("Sel $cell hanya boleh berisi X atau kosong.");
                }
            }
            $matrix[] = (isset($base[0]['start']) ? ['start'=>isset($spans[$j])] : []) + compact('chapter','material','slots');
        }
        return $matrix;
    }

    public function preview(DiniyyahPromes $plan, string $file): array
    {
        $zip = new ZipArchive;
        if ($zip->open($file) !== true) {
            $this->error('Gunakan berkas .xlsx dari tombol Unduh template.');
        }
        $size = 0;
        try {
            if ($zip->numFiles > 150) {
                $this->error('Berkas terlalu kompleks. Gunakan template asli.');
            }
            for ($n = 0; $n < $zip->numFiles; $n++) {
                $entry = $zip->statIndex($n);
                $size += $entry['size'];
                if ($size > 8000000 || preg_match('~vbaProject|externalLinks|embeddings~i', $entry['name'])) {
                    $this->error('Gunakan template asli tanpa makro, tautan eksternal, atau lampiran.');
                }
            }
        } finally {
            $zip->close();
        }
        try {
            $reader = (new Reader)->setReadDataOnly(true)->setReadEmptyCells(false);
            $info = $reader->listWorksheetInfo($file);
            if (count($info) !== 1 || $info[0]['totalRows'] > max(100, count(PromesMatrix::sheetRows($plan))+10) || $info[0]['totalColumns'] > 100) {
                $this->error('Struktur lembar berubah. Gunakan satu lembar Promes dari aplikasi.');
            }
            $book = $reader->load($file);
        } catch (ValidationException $e) {
            throw $e;
        } catch (\Throwable) {
            $this->error('Excel tidak dapat dibaca. Unduh template baru dan salin isian Anda.');
        }
        try {
            $s = $book->getSheet(0);
            $v2 = $this->read($s, 'D3') === $this->stamp($plan, 'P2');
            if ($s->getTitle() !== 'Promes' || (!$v2 && $this->read($s, 'D1') !== $this->stamp($plan))) {
                $this->error('Template berbeda penugasan atau draf telah berubah. Unduh ulang template terbaru.');
            }
            $jp = $this->read($s, 'B6');
            if (! in_array($jp, ['1', '2'], true)) {
                $this->error('Pilih 1 atau 2 JP di sel B6.');
            }
            $goal = $this->read($s, 'B7', 3000);
            if ($v2) {
                $matrix = $this->readMatrix($s, $plan);
                $weeks = PromesMatrix::project($plan->calendar, $matrix, false);
                return compact('jp','goal','matrix','weeks');
            }
            $weeks = [];
            $r = 11;
            foreach ($plan->calendar as $i => $w) {
                if ($w['event']) {
                    continue;
                }
                if ($this->read($s, "C$r") !== $w['label']) {
                    $this->error("Pekan pada baris $r berubah. Gunakan urutan asli.");
                }
                $weeks[$i] = ['chapter' => $this->read($s, "A$r"), 'material' => $this->read($s, "B$r")];
                $r++;
            }
            if ($s->getHighestDataRow() >= $r) {
                $this->error('Ada baris tambahan di luar kalender. Gunakan baris kuning saja.');
            }

            $matrix = PromesMatrix::fromWeeks($plan->calendar, $weeks);
            return compact('jp', 'goal', 'weeks', 'matrix');
        } finally {
            $book->disconnectWorksheets();
        }
    }
}
