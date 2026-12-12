<?php

namespace App\Services;

use Barryvdh\DomPDF\Facade\Pdf;
use Barryvdh\DomPDF\PDF as PdfDocument;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

class GradeReadinessExport
{
    private const WIDTH = 1200;

    private const MARGIN = 58;

    private const BODY_LIMIT = 1060;

    public function tables(array $report): array
    {
        $issues = $report['byTopic']->flatten(1);
        $students = $report['students']->sort(SORT_NATURAL | SORT_FLAG_CASE);
        $personalRows = $students->map(function ($name, $id) use ($issues, $report): array {
            $relevant = $issues->filter(fn ($issue) => $issue['students'] === [] || isset($issue['students'][$id]));
            $personal = $relevant->filter(fn ($issue) => isset($issue['students'][$id]));
            $diniyyah = $report['subjects'] !== [] && $personal->where('group', 'Diniyyah')->isEmpty();
            $tahfidz = $personal->where('group', 'Tahfidz')->isEmpty();
            $rapor = $report['locked'] && $relevant->whereIn('group', ['Rapor', 'Leger', 'Data kelas'])->isEmpty();
            $details = $this->taskLines($personal, withItem: true, withStudents: false);
            if (! $details && (! $diniyyah || ! $tahfidz || ! $rapor)) {
                $details = ['Lihat tindak lanjut tingkat kelas di bawah.'];
            }

            return [$name, $diniyyah, $tahfidz, $rapor, $details];
        })->values()->all();

        $diniyyah = $report['byTopic']->get('Diniyyah', collect());
        $subjectRows = collect($report['subjects'])->merge($diniyyah->pluck('item'))->unique()->values()
            ->map(fn ($item) => $this->checkRow($item, $diniyyah->where('item', $item), $students->isNotEmpty()))->all();

        $tahfidz = $report['byTopic']->get('Tahfidz', collect());
        $fieldLabels = collect(ClassGradeReadinessReport::TAHFIDZ_FIELDS)->values();
        $tahfidzRows = $fieldLabels->merge($tahfidz->pluck('item'))->unique()->values()->map(function ($item) use ($tahfidz, $students, $fieldLabels): array {
            $related = [$item];
            if ($fieldLabels->contains($item)) {
                $related[] = $fieldLabels->take(2)->contains($item) ? 'Sumber nilai UAS' : 'Sumber rekap semester';
            }

            return $this->checkRow($item, $tahfidz->whereIn('item', $related), $students->isNotEmpty());
        })->all();
        if ($tahfidz->whereIn('item', ['Pemeriksaan nilai', 'Pengiriman nilai', 'Validasi nilai'])->isEmpty()) {
            $tahfidzRows[] = ['Pemeriksaan Tahfidz', $students->isNotEmpty() && $tahfidz->isEmpty(),
                $tahfidz->isEmpty() ? [] : ['Selesaikan tindak lanjut Tahfidz di atas.']];
        }

        $classRows = $report['byTopic']->only(['Data kelas', 'Leger', 'Rapor'])->flatMap(
            fn ($group) => $group->groupBy('item')->map(fn ($tasks, $item) => $this->checkRow($item, $tasks))->values()
        )->values()->all();
        if ($report['byTopic']->get('Data kelas', collect())->where('item', 'Wali kelas')->isEmpty()) {
            array_unshift($classRows, ['Wali kelas', true, [$report['homeroomNames']]]);
        }
        if (! $report['byTopic']->has('Leger')) {
            $classRows[] = ['Leger', $report['locked'], $report['locked'] ? [] : ['Periksa dan kunci leger setelah nilai lengkap.']];
        }
        $rankingReady = $report['ranking'] === 'Peringkat pada leger terkunci';
        $classRows[] = ['Peringkat kelas', $rankingReady, [$report['ranking']]];
        if (! $report['locked'] || ! $report['byTopic']->has('Rapor')) {
            $classRows[] = ['Kesiapan cetak rapor', $report['locked'] && ! $report['byTopic']->has('Leger'),
                $report['locked'] ? [] : ['Menunggu leger terkunci.']];
        }

        $tables = [[
            'title' => 'Per nama santri',
            'headings' => ['Nama santri', 'Diniyyah', 'Tahfidz', 'Rapor', 'Yang perlu dilengkapi'],
            'widths' => [238, 104, 104, 92, 546],
            'rows' => $personalRows ?: [['Belum ada santri aktif', false, false, false, ['Periksa daftar santri kelas.']]],
        ]];
        foreach (['Per mapel Diniyyah' => $subjectRows, 'Per komponen Tahfidz' => $tahfidzRows, 'Leger dan rapor' => $classRows] as $title => $rows) {
            $tables[] = ['title' => $title, 'headings' => ['Bagian', 'Status', 'Santri dan tindak lanjut'],
                'widths' => [275, 95, 714], 'rows' => $rows];
        }

        return $tables;
    }

    private function checkRow(string $item, Collection $issues, bool $available = true): array
    {
        return [$item, $available && $issues->isEmpty(), $this->taskLines($issues) ?: ($available ? [] : ['Belum ada santri aktif.'])];
    }

    private function taskLines(Collection $issues, bool $withItem = false, bool $withStudents = true): array
    {
        return $issues->map(function ($issue) use ($withItem, $withStudents): string {
            $line = ($withItem ? $issue['item'].': ' : '').$issue['action'];
            $line .= $issue['owner'] ? ' ('.$issue['owner'].')' : '';

            return $withStudents && $issue['students'] ? $line.' Santri: '.implode(', ', $issue['students']).'.' : $line;
        })->unique()->values()->all();
    }

    public function pdf(array $report, array $tables): PdfDocument
    {
        $pdf = Pdf::loadView('admin.class-grade-readiness.pdf', compact('report', 'tables'))->setPaper('a4', 'portrait');
        $pdf->render();
        $document = $pdf->getDomPDF();
        $canvas = $document->getCanvas();
        $font = $document->getFontMetrics()->getFont('DejaVu Sans');
        $y = $canvas->get_height() - 29;
        $color = [0.26, 0.34, 0.32];
        $canvas->page_text(37, $y, 'Ruang GQ | '.Str::limit($report['classroomName'], 60), $font, 8, $color);
        $canvas->page_text($canvas->get_width() - 123, $y, 'Halaman {PAGE_NUM} dari {PAGE_COUNT}', $font, 8, $color);

        return $pdf;
    }

    public function supportsJpg(): bool
    {
        return function_exists('imagejpeg') && function_exists('imagettftext') && function_exists('imagettfbbox')
            && is_file($this->font(true)) && is_file($this->font(false));
    }

    public function jpgPages(array $tables): array
    {
        if (! $this->supportsJpg()) {
            return [];
        }
        $pages = [];
        $current = [];
        $height = 0;
        foreach ($tables as $table) {
            $needsHeader = true;
            foreach ($table['rows'] as $row) {
                $cells = array_map(function ($value, $width): array {
                    if (is_bool($value)) {
                        return [$value];
                    }

                    return $this->wrap((array) $value ?: ['-'], $width - 20);
                }, $row, $table['widths']);
                $lines = max(array_map('count', $cells));
                for ($offset = 0; $offset < $lines; $offset += 13) {
                    $rowHeight = max(38, 12 + 24 * min(13, $lines - $offset));
                    if ($height + $rowHeight + ($needsHeader ? 86 : 0) > self::BODY_LIMIT) {
                        $pages[] = ['blocks' => $current, 'height' => $height];
                        $current = [];
                        $height = 0;
                        $needsHeader = true;
                    }
                    if ($needsHeader) {
                        $current[] = ['type' => 'title', 'value' => $table['title'], 'height' => 46];
                        $current[] = ['type' => 'header', 'cells' => $table['headings'], 'widths' => $table['widths'], 'height' => 40];
                        $height += 86;
                        $needsHeader = false;
                    }
                    $current[] = ['type' => 'row', 'cells' => array_map(fn ($cell) => array_slice($cell, $offset, 13), $cells),
                        'widths' => $table['widths'], 'height' => $rowHeight];
                    $height += $rowHeight;
                }
            }
        }
        if ($current) {
            $pages[] = ['blocks' => $current, 'height' => $height];
        }

        return $pages;
    }

    public function jpg(array $report, array $pages, int $page): string
    {
        $layout = $pages[$page - 1];
        $height = 230 + $layout['height'];
        $image = imagecreatetruecolor(self::WIDTH, $height);
        $white = imagecolorallocate($image, 255, 255, 255);
        $ink = imagecolorallocate($image, 17, 34, 30);
        $green = imagecolorallocate($image, 10, 114, 67);
        $red = imagecolorallocate($image, 183, 32, 42);
        $light = imagecolorallocate($image, 235, 247, 241);
        $line = imagecolorallocate($image, 206, 222, 214);
        imagefill($image, 0, 0, $white);
        imagefilledrectangle($image, 0, 0, self::WIDTH, 153, $light);

        imagettftext($image, 27, 0, self::MARGIN, 52, $ink, $this->font(true), 'Checklist Kelengkapan Nilai dan Rapor');
        imagettftext($image, 16, 0, self::MARGIN, 87, $ink, $this->font(true),
            Str::limit($report['classroomName'].' / '.$report['term']->name.' '.$report['term']->academicYear?->name, 88));
        imagettftext($image, 12, 0, self::MARGIN, 113, $ink, $this->font(false),
            Str::limit('Wali kelas: '.$report['homeroomNames'].' | '.$report['generatedAt'], 110));
        $this->drawMark($image, self::MARGIN + 13, 135, true, $green, $red);
        imagettftext($image, 12, 0, self::MARGIN + 35, 140, $ink, $this->font(false), 'Lengkap');
        $this->drawMark($image, self::MARGIN + 131, 135, false, $green, $red);
        imagettftext($image, 12, 0, self::MARGIN + 154, 140, $ink, $this->font(false), 'Perlu ditindaklanjuti');

        $y = 166;
        foreach ($layout['blocks'] as $block) {
            if ($block['type'] === 'title') {
                imagettftext($image, 16, 0, self::MARGIN, $y + 31, $ink, $this->font(true), $block['value']);
                $y += $block['height'];

                continue;
            }
            $x = self::MARGIN;
            foreach ($block['cells'] as $index => $cell) {
                $width = $block['widths'][$index];
                if ($block['type'] === 'header') {
                    imagefilledrectangle($image, $x, $y, $x + $width, $y + $block['height'], $light);
                    imagettftext($image, 12, 0, $x + 10, $y + 25, $ink, $this->font(true), $cell);
                } elseif (isset($cell[0]) && is_bool($cell[0])) {
                    $this->drawMark($image, $x + intdiv($width, 2), $y + 17, $cell[0], $green, $red);
                } else {
                    foreach ($cell as $lineIndex => $text) {
                        imagettftext($image, 12, 0, $x + 10, $y + 23 + 24 * $lineIndex, $ink, $this->font(false), $text);
                    }
                }
                imagerectangle($image, $x, $y, $x + $width, $y + $block['height'], $line);
                $x += $width;
            }
            $y += $block['height'];
        }
        imagettftext($image, 12, 0, self::MARGIN, $height - 26, $ink, $this->font(false), 'Ruang GQ | Halaman '.$page.' dari '.count($pages));

        ob_start();
        try {
            imagejpeg($image, null, 92);

            return ob_get_contents();
        } finally {
            ob_end_clean();
        }
    }

    private function drawMark(\GdImage $image, int $x, int $y, bool $ok, int $green, int $red): void
    {
        imagesetthickness($image, 3);
        if ($ok) {
            imageline($image, $x - 8, $y, $x - 2, $y + 6, $green);
            imageline($image, $x - 2, $y + 6, $x + 9, $y - 7, $green);
        } else {
            imageline($image, $x - 7, $y - 7, $x + 7, $y + 7, $red);
            imageline($image, $x - 7, $y + 7, $x + 7, $y - 7, $red);
        }
        imagesetthickness($image, 1);
    }

    private function wrap(array $text, int $limit): array
    {
        $width = function (string $value): int {
            $box = imagettfbbox(12, 0, $this->font(false), $value);

            return $box[2] - $box[0];
        };
        $lines = [];
        foreach ($text as $paragraph) {
            $line = '';
            foreach (preg_split('/\s+/u', trim($paragraph), -1, PREG_SPLIT_NO_EMPTY) as $word) {
                $candidate = $line === '' ? $word : $line.' '.$word;
                if ($line !== '' && $width($candidate) > $limit) {
                    $lines[] = $line;
                    $line = $word;
                } else {
                    $line = $candidate;
                }
                if ($width($line) > $limit) {
                    $part = '';
                    foreach (mb_str_split($line) as $character) {
                        if ($width($part.$character) > $limit) {
                            $lines[] = $part;
                            $part = '';
                        }
                        $part .= $character;
                    }
                    $line = $part;
                }
            }
            if ($line !== '') {
                $lines[] = $line;
            }
        }

        return $lines;
    }

    private function font(bool $bold): string
    {
        return resource_path('fonts/NotoSans-'.($bold ? 'Bold' : 'Regular').'.ttf');
    }
}
