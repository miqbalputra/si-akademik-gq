<?php

namespace App\Services;

use Dompdf\Canvas;
use Dompdf\Dompdf;
use DomainException;

class ReportFolderLabels
{
    private const MM = 72 / 25.4;
    private const WIDTH = 85 * self::MM;
    private const HEIGHT = 40 * self::MM;

    /** @param list<array{student_name: string, student_nis: string}> $students */
    public function pdf(array $students): string
    {
        $source = $this->fontPath();
        $cache = storage_path('framework/cache/report-label-fonts');
        if (! is_dir($cache) && ! @mkdir($cache, 0775, true) && ! is_dir($cache)) {
            throw new DomainException('Folder font label rapor tidak dapat dibuat.');
        }
        $pdf = new Dompdf([
            'defaultPaperSize' => [0, 0, 216 * self::MM, 330 * self::MM],
            'fontHeightRatio' => 1,
            'fontDir' => $cache,
            'fontCache' => $cache,
            'chroot' => [dirname($source)],
        ]);
        $canvas = $pdf->getCanvas();
        $metrics = $pdf->getFontMetrics();
        $family = 'Times New Roman';
        if (! $metrics->registerFont(['family' => $family, 'weight' => 'bold', 'style' => 'normal'], $source)) {
            throw new DomainException('Times New Roman Bold tidak dapat dimuat untuk label rapor.');
        }
        $font = $metrics->getFont($family, 'bold');
        $left = ($canvas->get_width() - 2 * self::WIDTH) / 2;
        $top = ($canvas->get_height() - 8 * self::HEIGHT) / 2;

        foreach (array_chunk($students, 16) as $page => $labels) {
            if ($page > 0) {
                $canvas->new_page();
            }
            foreach ($labels as $i => $student) {
                $x = $left + ($i % 2) * self::WIDTH;
                $y = $top + intdiv($i, 2) * self::HEIGHT;
                $this->guides($canvas, $x, $y, $i);
                $this->identity($canvas, $font, $x + self::WIDTH / 2, $y + self::HEIGHT / 2, $student);
            }
        }

        return $canvas->output();
    }

    private function guides(Canvas $canvas, float $x, float $y, int $index): void
    {
        // Draw shared edges only once so the inner cuts stay as faint as the outer ones.
        $grey = [0.81, 0.81, 0.81];
        $right = $x + self::WIDTH;
        $bottom = $y + self::HEIGHT;
        if ($index < 2) {
            $canvas->line($x, $y, $right, $y, $grey, 0.35);
        }
        if ($index % 2 === 0) {
            $canvas->line($x, $y, $x, $bottom, $grey, 0.35);
        }
        $canvas->line($right, $y, $right, $bottom, $grey, 0.35);
        $canvas->line($x, $bottom, $right, $bottom, $grey, 0.35);
    }

    private function fontPath(): string
    {
        foreach ([
            resource_path('fonts/timesbd.ttf'),
            'C:/Windows/Fonts/timesbd.ttf',
            '/usr/local/share/fonts/timesbd.ttf',
            '/usr/share/fonts/truetype/msttcorefonts/Times_New_Roman_Bold.ttf',
            '/usr/share/fonts/truetype/msttcorefonts/timesbd.ttf',
        ] as $file) {
            if (is_readable($file)) {
                return $file;
            }
        }

        throw new DomainException('Times New Roman Bold belum terpasang di server. Hubungi Admin.');
    }

    private function identity(Canvas $canvas, string $font, float $cx, float $cy, array $student): void
    {
        $name = mb_strtoupper(trim($student['student_name']));
        $lines = $this->nameLines($canvas, $font, $name);
        // Baselines measured from the centre of the original 85 x 40 mm label.
        $step = min(6.8, 22 / max(1, count($lines) - 1));
        $offset = count($lines) === 1 ? 2.5 : 2.4 + (count($lines) - 1) * $step / 2;
        $baseline = $cy - $offset * self::MM;
        foreach ($lines as $line) {
            $this->centered($canvas, $font, $cx, $baseline, $line, 16.5);
            $baseline += $step * self::MM;
        }
        $this->centered($canvas, $font, $cx, $baseline + (9 - $step) * self::MM, 'NIS : '.$student['student_nis'], 14);
    }

    private function nameLines(Canvas $canvas, string $font, string $name): array
    {
        $words = preg_split('/\s+/u', $name);
        if ($this->fits($canvas, $font, $name)) {
            return [$name];
        }

        // Balance two lines, preferring a shorter first line on near ties.
        $best = null;
        $score = PHP_INT_MAX;
        for ($i = 1; $i < count($words); $i++) {
            $first = implode(' ', array_slice($words, 0, $i));
            $second = implode(' ', array_slice($words, $i));
            $difference = abs(mb_strlen($first) + 1 - mb_strlen($second));
            if ($difference < $score && $this->fits($canvas, $font, $first) && $this->fits($canvas, $font, $second)) {
                $best = [$first, $second];
                $score = $difference;
            }
        }
        if ($best) {
            return $best;
        }

        $lines = [];
        while ($words) {
            $line = array_shift($words);
            while ($words) {
                $candidate = $line.' '.$words[0];
                if (! $this->fits($canvas, $font, $candidate)) {
                    break;
                }
                $line = $candidate;
                array_shift($words);
            }
            $lines[] = $line;
        }

        return $lines;
    }

    private function fits(Canvas $canvas, string $font, string $line): bool
    {
        return mb_strlen($line) <= 17 && $canvas->get_text_width($line, $font, 16.5) <= 72 * self::MM;
    }

    private function centered(Canvas $canvas, string $font, float $cx, float $baseline, string $text, float $size): void
    {
        $width = $canvas->get_text_width($text, $font, $size);
        $max = self::WIDTH - 10 * self::MM;
        if ($width > $max) {
            $size *= $max / $width;
            $width = $max;
        }
        $canvas->text($cx - $width / 2, $baseline - $canvas->get_font_height($font, $size), $text, $font, $size);
    }
}
