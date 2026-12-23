<?php

namespace App\Services;

use Illuminate\Validation\ValidationException;
use RuntimeException;

final class TasmiCertificatePdf
{
    // Reserved in each single-page master. Constant stream length preserves
    // the PDF cross-reference table and every original image and font.
    private const MARKER = "%TASMI-FIELDS\n";
    private const CAPACITY = 32768;

    public function render(string $template, array $values): string
    {
        if (! preg_match('/^[15]-putr[ai]$/D', $template)) {
            throw new RuntimeException('Template piagam tidak tersedia.');
        }
        $base = dirname(__DIR__, 2).'/resources/tasmi/'.$template;
        $pdf = file_get_contents($base.'.pdf');
        $layout = json_decode(file_get_contents($base.'.json'), true, flags: JSON_THROW_ON_ERROR);
        $content = "q\n0 g\n";
        foreach ($layout['fields'] as $key => $field) {
            $value = trim($values[$key] ?? '');
            if ($value === '') {
                throw ValidationException::withMessages(['certificate' => "Data piagam belum lengkap ($key)."]);
            }
            if ($key === 'name' && $layout['ligatures']) {
                $value = strtr($value, $layout['ligatures']);
            }
            $content .= $this->line($field, $layout['glyphs'][$field['font']], $value, $key);
        }
        $content .= "Q\n";
        $slot = self::MARKER.str_repeat(' ', self::CAPACITY);
        $offset = strpos($pdf, $slot);
        if ($offset === false || strlen($content) > self::CAPACITY) {
            throw new RuntimeException('Ruang isian PDF tidak sesuai.');
        }

        return substr_replace($pdf, str_pad($content, self::CAPACITY), $offset + strlen(self::MARKER), self::CAPACITY);
    }

    private function line(array $field, array $glyphs, string $value, string $key): string
    {
        $chars = mb_str_split(preg_replace('/\s+/u', ' ', $value));
        $width = 0;
        foreach ($chars as $char) {
            if (! isset($glyphs[$char])) {
                throw ValidationException::withMessages(['certificate' => "Karakter “{$char}” belum tersedia di font piagam."]);
            }
            $width += $glyphs[$char][2];
        }

        // Word's PDF export positions ligatures separately. Reuse measured
        // advances where available, otherwise centre using embedded widths.
        $metricKey = count($chars).'-'.$width;
        if (! in_array($key, ['name', 'examiner'], true)) {
            $metricKey .= '-'.$glyphs[end($chars)][1];
        }
        $metrics = $field['metrics'][$metricKey] ?? null;
        $runs = '';
        $font = null;
        foreach ($chars as $i => $char) {
            [$family, $code] = $glyphs[$char];
            if ($i && isset($metrics['positions'][$i])) {
                $runs .= "] TJ\n1 0 0 -1 ".$metrics['positions'][$i]." ".$field['y']." Tm\n[";
            }
            if ($family !== $font) {
                $runs .= ($font ? "] TJ\n" : '')."/{$family} {$field['size']} Tf\n[";
                $font = $family;
            }
            $adjust = $metrics['spacing'][$i] ?? 0;
            $runs .= "<{$code}>{$adjust}";
            $width -= $adjust;
        }
        $units = $field['size'] / 1000;
        $scale = $metrics ? 1 : min(1, $field['limit'] / ($width * $units));
        $x = $metrics['positions'][0] ?? $field['x'];
        if ($key === 'name' && ! $metrics) {
            $x += ($field['advance'] - $width * $scale) * $units / 2;
        }

        $clip = $metrics['clip'] ?? '';

        return "q\n".$clip.sprintf("BT\n0 Tr\n%.8F 0 0 -1 %.6F %.6F Tm\n%s] TJ\nET\nQ\n", $scale, $x, $field['y'], $runs);
    }
}
