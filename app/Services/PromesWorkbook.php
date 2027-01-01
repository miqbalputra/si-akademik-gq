<?php

namespace App\Services;

use App\Models\DiniyyahPromes;
use Illuminate\Validation\ValidationException;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Cell\DataValidation;
use PhpOffice\PhpSpreadsheet\Reader\Xlsx as Reader;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Style\Protection;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;
use ZipArchive;

final class PromesWorkbook
{
    private function stamp(DiniyyahPromes $plan): string
    {
        return 'GQ-P1-'.hash('sha256', json_encode([$plan->getKey(), $plan->teacher_id, $plan->version,
            $plan->academic_term_id, $plan->subject_id, $plan->mustawa, $plan->calendar], JSON_THROW_ON_ERROR));
    }

    public function create(DiniyyahPromes $plan, string $subject, string $semester): Spreadsheet
    {
        $book = new Spreadsheet;
        $s = $book->getActiveSheet()->setTitle('Promes');
        $col = fn ($i) => Coordinate::stringFromColumnIndex(4 + $i);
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
        foreach (['A' => 28, 'B' => 42, 'C' => 22] as $c => $width) {
            $s->getColumnDimension($c)->setWidth($width);
        }
        $s->getDefaultRowDimension()->setRowHeight(24);
        $s->getStyle("A1:{$end}10")->getAlignment()->setVertical('center')->setWrapText(true);
        foreach ([1 => 'PROGRAM SEMESTER  •  DINIYYAH', 2 => "Griya Qur’an  /  $semester",
            3 => 'Isi sel kuning saja. Setiap baris mewakili satu pekan efektif. Tanda X sudah diisi otomatis.',
            8 => 'Contoh bab: Thaharah. Materi: Tata cara wudhu. Simpan sebagai .xlsx lalu unggah untuk ditinjau.'] as $r => $title) {
            $s->mergeCells("A$r:C$r");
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
        foreach (['A' => 'Pokok materi / BAB', 'B' => 'Materi', 'C' => 'Pekan efektif'] as $c => $v) {
            $s->mergeCells("{$c}9:{$c}10");
            $put($c.'9', $v);
        }
        $band("A9:{$end}10", '006C61', 'FFFFFF');
        $s->getStyle("A9:{$end}10")->getAlignment()->setHorizontal('center');
        $months = [];
        $r = 11;
        foreach ($plan->calendar as $i => $w) {
            $c = $col($i);
            [$month,$week] = explode(' · ', $w['label'], 2);
            if (str_contains($week, '/')) {
                [$month,$week] = [substr($week, 3), $month];
            }
            $months[$month][] = $c;
            $s->getColumnDimension($c)->setWidth(7);
            $put($c.'10', $week);
            if ($w['event']) {
                continue;
            }
            $band("C$r:$end$r", $r % 2 ? 'ECF4F2' : 'F6F8FB');
            $input("A$r:B$r");
            $put("A$r", $plan->weeks[$i]['chapter'] ?? '');
            $put("B$r", $plan->weeks[$i]['material'] ?? '');
            $put("C$r", $w['label']);
            $put($c.$r, 'X');
            $band($c.$r, '007466', 'FFFFFF');
            $s->getStyle("A$r:$end$r")->getAlignment()->setWrapText(true)->setVertical('center');
            $s->getRowDimension($r)->setRowHeight(48);
            $r++;
        }
        foreach ($months as $month => $cols) {
            if (count($cols) > 1) {
                $s->mergeCells($cols[0].'9:'.end($cols).'9');
            }
            $put($cols[0].'9', $month);
        }
        $s->getRowDimension(9)->setRowHeight(42);
        $last = $r - 1;
        $s->getStyle("C11:$end$last")->getAlignment()->setHorizontal('center');
        foreach ($plan->calendar as $i => $w) {
            if (! $w['event']) {
                continue;
            }
            $c = $col($i);
            $s->mergeCells($c.'11:'.$c.$last);
            $put($c.'11', $w['event']);
            $band($c.'11:'.$c.$last, 'DCE4EC');
            $s->getStyle($c.'11')->getAlignment()->setTextRotation(90)->setVertical('center');
        }
        $put('D1', $this->stamp($plan));
        $s->getStyle('D1')->getFont()->getColor()->setRGB('12394A');
        $s->freezePane('B1');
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
            if (count($info) !== 1 || $info[0]['totalRows'] > 100 || $info[0]['totalColumns'] > 100) {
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
            if ($s->getTitle() !== 'Promes' || $this->read($s, 'D1') !== $this->stamp($plan)) {
                $this->error('Template berbeda penugasan atau draf telah berubah. Unduh ulang template terbaru.');
            }
            $jp = $this->read($s, 'B6');
            if (! in_array($jp, ['1', '2'], true)) {
                $this->error('Pilih 1 atau 2 JP di sel B6.');
            }
            $goal = $this->read($s, 'B7', 3000);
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

            return compact('jp', 'goal', 'weeks');
        } finally {
            $book->disconnectWorksheets();
        }
    }
}
