<?php

namespace App\Services;

use App\Models\TasmiRecord;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use setasign\Fpdi\PdfParser\StreamReader;

final class TasmiCertificateService
{
    public function __construct(
        private readonly TasmiService $calendar,
        private readonly TasmiCertificatePdf $pdf,
    ) {}

    public function download(Request $request, Builder $visible)
    {
        $input = $request->validate([
            'records' => ['required', 'array', 'min:1', 'max:20'],
            'records.*' => ['required', 'integer', 'distinct', 'min:1'],
            'issue_date' => ['required', 'date_format:Y-m-d'],
        ], ['records.required' => 'Pilih minimal satu piagam.']);

        $records = $visible->whereKey($input['records'])->get()->keyBy('id');
        abort_unless($records->count() === count($input['records']), 404);
        $issue = $this->calendar->hijriDateFor($input['issue_date']);
        if (! $issue) {
            throw ValidationException::withMessages(['issue_date' => 'Tanggal Hijriyah belum tersedia.']);
        }

        $batch = $records->count() > 1 ? new TasmiCertificateBatch('P', 'pt') : null;
        foreach ($input['records'] as $id) {
            $record = $records->get($id);
            abort_unless($record->canPrintCertificate(), 403);
            if ($input['issue_date'] < $record->exam_date->toDateString()) {
                throw ValidationException::withMessages(['issue_date' => 'Tanggal piagam tidak boleh mendahului ujian.']);
            }
            $page = $this->page($record, $issue);
            if ($batch) {
                $batch->setSourceFile(StreamReader::createByString($page));
                $template = $batch->importPage(1);
                $batch->AddPage();
                $batch->useTemplate($template, ['adjustPageSize' => true]);
            }
        }

        $filename = $batch ? 'Piagam-Tasmi' : 'Piagam-Tasmi-'.$record->id;

        return response($batch ? $batch->Output('S') : $page, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="'.$filename.'.pdf"',
            'Cache-Control' => 'private, no-store',
        ]);
    }

    private function page(TasmiRecord $record, string $issue): string
    {
        $group = $record->student->gender === 'female' ? 'putri' : 'putra';
        $date = $record->exam_date;
        $hijri = $record->hijri_date ?: $this->calendar->hijriDateFor($date->toDateString());
        $fields = [
            'name' => $record->student->name,
            'grade' => TasmiRecord::predicateLabel($record->predicate),
            'issue' => $issue,
        ];
        if ($record->exam_type === TasmiRecord::EXAM_TYPE_ONE_JUZ) {
            $term = $record->academicTerm;
            $year = $term->academicYear;
            $label = $year->hijri_label;
            if (! $label) {
                $start = $year->starts_at ?: $term->starts_at;
                $first = $this->calendar->hijriDateFor($start->toDateString());
                if (preg_match('/(\d{4}) H$/', (string) $first, $matches)) {
                    $label = $matches[1].' / '.($matches[1] + 1);
                }
            }

            return $this->pdf->render("1-$group", $fields + [
                'semester' => ucfirst($term->semester),
                'year' => preg_replace('/^(\d{4})\s*\/\s*(\d{4})\s*H?$/i', '$1 / $2', (string) $label),
                'exam' => $hijri,
                'juz' => (string) $record->juz_start,
            ]);
        }

        $juz = range($record->juz_start, $record->juz_end);
        $last = array_pop($juz);
        $class = $record->classroomTerm?->name ?: $record->classroomTerm?->classroom?->name;

        return $this->pdf->render("5-$group", $fields + [
            'class' => preg_replace('/^Mustawa\s+/iu', '', (string) $class),
            'examiner' => $record->examinerTeacher?->name,
            'exam' => $hijri ? $date->copy()->locale('id')->translatedFormat('l').', '.$hijri : null,
            'juz' => implode(', ', $juz).' & '.$last,
        ]);
    }
}
