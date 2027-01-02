<?php

namespace App\Services;

use App\Models\DiniyyahPromes;
use Illuminate\Validation\ValidationException;

final class PromesMatrix
{
    public const MIN_ROWS = 31;

    public static function columns(array $calendar): array
    {
        $columns = [];
        foreach ($calendar as $i => $week) {
            [$month, $number] = explode(' · ', $week['label'], 2);
            if (str_contains($number, '/')) {
                [$month, $number] = [substr($number, 3), $month];
            }
            $columns[$i] = [
                'month' => $month,
                'number' => str_replace('–', '-', ltrim($number, 'P')),
                'event' => $week['event'],
                'exam' => str_starts_with($week['event'] ?? '', 'Murajaah')
                    || str_starts_with($week['event'] ?? '', 'UAS')
                    || str_starts_with($week['event'] ?? '', 'Pembahasan'),
            ];
        }

        return $columns;
    }

    // Keep calendar indices unchanged. Old plans are converted for display only.
    public static function rows(DiniyyahPromes $plan): array
    {
        $data = $plan->weeks ?? [];
        if (isset($data['_matrix'])) {
            return $data['_matrix'];
        }
        return self::fromWeeks($plan->calendar, $data);
    }

    public static function fromWeeks(array $calendar, array $data): array
    {
        $rows = [];
        $previous = '';
        foreach ($calendar as $i => $week) {
            if ($week['event']) {
                continue;
            }
            $chapter = $data[$i]['chapter'] ?? '';
            $material = $data[$i]['material'] ?? '';
            $rows[] = [
                'chapter' => $chapter !== $previous || in_array(count($rows), [8,16,23]) ? $chapter : '',
                'material' => $material,
                'slots' => $chapter !== '' || $material !== '' ? [$i] : [],
            ];
            $previous = $chapter;
        }
        return array_pad($rows, self::MIN_ROWS, ['chapter'=>'', 'material'=>'', 'slots'=>[]]);
    }

    // Preserve explicit group boundaries, including an unfinished BAB in a draft.
    public static function editorRows(array $rows, bool $fromSheet = false): array
    {
        if (!$fromSheet && isset($rows[0]['start'])) {
            return $rows;
        }
        $result = [];
        foreach (self::spans($rows) as $offset => $length) {
            $chapter = trim($rows[$offset]['chapter'] ?? '');
            $first = true;
            foreach (array_slice($rows, $offset, $length) as $row) {
                if (blank($row['material'] ?? null) && empty($row['slots'])) {
                    continue;
                }
                $result[] = ['start'=>$first, 'chapter'=>$first ? $chapter : '',
                    'material'=>$row['material'] ?? '', 'slots'=>$row['slots'] ?? []];
                $first = false;
            }
            if ($first && $chapter !== '') {
                $result[] = ['start'=>true, 'chapter'=>$chapter, 'material'=>'', 'slots'=>[]];
            }
        }
        return $result ?: [['start'=>true, 'chapter'=>'', 'material'=>'', 'slots'=>[]]];
    }

    // Excel keeps four ready-to-fill blocks. Grow each independently for larger drafts.
    public static function sheetRows(DiniyyahPromes $plan): array
    {
        $rows = self::rows($plan);
        if (!isset($rows[0]['start'])) {
            return $rows;
        }
        $blocks = [];
        foreach (self::spans($rows) as $offset => $length) {
            $blocks[] = array_slice($rows, $offset, $length);
        }
        $result = [];
        $capacity = [8, 8, 7, 8];
        for ($i = 0; $i < max(count($blocks), count($capacity)); $i++) {
            $block = $blocks[$i] ?? [];
            $size = max(count($block), $capacity[$i] ?? 1);
            for ($j = 0; $j < $size; $j++) {
                $result[] = $block[$j] ?? ['start'=>$j === 0, 'chapter'=>'', 'material'=>'', 'slots'=>[]];
            }
        }
        return $result;
    }

    public static function spans(array $rows): array
    {
        $starts = isset($rows[0]['start']) ? [0] : array_filter([0,8,16,23], fn ($i) => isset($rows[$i]));
        foreach ($rows as $i => $line) {
            if (($line['start'] ?? false) || filled($line['chapter'] ?? null)) {
                $starts[] = $i;
            }
        }
        $starts = array_unique($starts);
        sort($starts);
        $spans = [];
        foreach ($starts as $j => $first) {
            $spans[$first] = ($starts[$j+1] ?? count($rows)) - $first;
        }
        return $spans;
    }

    public static function project(array $calendar, array $rows, bool $submit): array
    {
        $weeks = [];
        foreach ($calendar as $i => $week) {
            if (!$week['event']) {
                $weeks[$i] = ['chapter'=>[], 'material'=>[]];
            }
        }
        $spans = self::spans($rows);
        $problems = $missing = [];
        $group = 0;
        foreach ($rows as $j => $line) {
            if (isset($spans[$j])) {
                $group++;
                $chapter = trim($line['chapter'] ?? '');
            }
            $material = trim($line['material'] ?? '');
            $slots = $line['slots'] ?? [];
            $number = $j + 1;
            if ($material === '' && !$slots && !isset($line['start']) && empty($line['chapter'])) {
                continue;
            }
            if ($chapter === '') {
                $problems["bab$group"] = "Isi nama BAB $group.";
            }
            if ($material === '') {
                $problems[] = "Isi materi $number atau hapus barisnya.";
            } elseif (!$slots) {
                $problems[] = "Pilih pekan untuk materi $number.";
            }
            foreach ($slots as $i) {
                if (!isset($weeks[$i])) {
                    throw ValidationException::withMessages(['matrix'=>"Pekan pada baris materi $number tidak tersedia."]);
                }
                if ($chapter !== '' && $material !== '') {
                    $weeks[$i]['chapter'][] = $chapter;
                    $weeks[$i]['material'][] = $material;
                }
            }
        }
        foreach ($weeks as $i => &$row) {
            if (!$row['material']) {
                $missing[] = $calendar[$i]['label'];
            }
            $row['chapter'] = implode(' / ', array_unique($row['chapter']));
            $row['material'] = implode(' • ', $row['material']);
        }
        unset($row);
        if ($missing) {
            $problems[] = 'Lengkapi pekan berikut dengan materi dan tanda X — '.implode(', ', $missing).'.';
        }
        if ($submit && $problems) {
            throw ValidationException::withMessages(['matrix'=>implode(' ', $problems)]);
        }
        return $weeks;
    }
}
