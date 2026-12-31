<?php

namespace App\Services;

use App\Models\ReportCard;
use App\Models\TahfidzReportEntry;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

class ArchiveReportCorrection
{
    public function latest(ReportCard $card): ?object
    {
        return DB::table('archive_report_corrections')->where('report_card_id', $card->id)->latest('version')->first();
    }

    public function fields(array $print): array
    {
        $fields = [
            'student_name' => ['Nama santri', 'required|string|max:150'],
            'student_nis' => ['NIS', 'required|string|max:50'],
            'rank' => ['Peringkat', 'nullable|integer|min:1|max:999'],
        ];
        foreach (['subjects', 'practice'] as $section) {
            foreach ($print[$section] as $i => $line) {
                $fields["$section.$i.score"] = [$line['name'], 'required|numeric|between:0,100'];
            }
        }
        foreach (['tahfidz_juz' => 'Juz', 'tahfidz_uas' => 'UAS', 'tahfidz_sabaq' => 'Sabaq', 'tahfidz_sabqi' => 'Sabqi', 'tahfidz_manzil' => 'Manzil'] as $key => $label) {
            $fields["tahfidz.$key"] = ["Tahfidz · $label", $key === 'tahfidz_juz' ? 'required|string|max:120' : 'required|regex:/^(?:-|100(?:\.0+)?|[0-9]{1,2}(?:\.[0-9]+)?)$/'];
        }
        foreach (['sick_count' => 'Sakit', 'permission_count' => 'Izin', 'absent_count' => 'Tanpa keterangan'] as $key => $label) {
            $fields["attendance.$key"] = [$label, 'required|integer|min:0|max:366'];
        }

        return $fields;
    }

    public function save(ReportCard $report, User $actor, array $input): void
    {
        abort_unless($actor->hasRole('admin'), 403);
        DB::transaction(function () use ($report, $actor, $input) {
            $card = ReportCard::lockForUpdate()->findOrFail($report->id);
            abort_unless($card->academicTerm->archived_at && $card->status === 'locked' && ! $card->published_at, 403);
            $latest = $this->latest($card);
            $print = app(ReportCardPrintService::class)->data($card);
            abort_unless($print, 409);
            $rules = ['version' => 'required|integer', 'reason' => 'required|string|min:10|max:1000'];
            foreach ($this->fields($print) as $key => [$label,$rule]) {
                $rules["values.$key"] = str_contains($rule, 'regex:') ? explode('|', $rule, 2) : $rule;
            }
            $rank = data_get($input, 'values.rank');
            if (is_numeric($rank) && (float) $rank === (float) (int) $rank) {
                $input['values']['rank'] = (int) $rank;
            }
            $valid = Validator::make($input, $rules)->validate();
            $version = (int) ($latest->version ?? 0);
            if ((int) $valid['version'] !== $version) {
                throw ValidationException::withMessages(['reason' => 'Rapor sudah direvisi. Muat ulang sebelum menyimpan.']);
            }
            foreach ($this->fields($print) as $key => [$label,$rule]) {
                $value = data_get($valid['values'], $key);
                if (str_ends_with($key, '.score')) {
                    if ((float) data_get($print, $key) === (float) $value) {
                        continue;
                    }
                    data_set($print, $key.'_raw', (float) $value);
                    $value = round((float) $value, 1);
                }
                data_set($print, $key, $value);
            }
            $print['tahfidz'] = TahfidzReportEntry::normalizeDaily($print['tahfidz']);
            $print['subject_average'] = round(collect($print['subjects'])->avg(fn ($line) => $line['score_raw'] ?? $line['score']) ?? 0, 2);
            $page = app(ReportCardTemplateRenderer::class)->page($print);
            if ($page['missing']) {
                throw ValidationException::withMessages(['reason' => implode(', ', $page['missing'])]);
            }
            DB::table('archive_report_corrections')->insert([
                'report_card_id' => $card->id, 'admin_id' => $actor->id, 'version' => $version + 1,
                'reason' => $valid['reason'], 'created_at' => now(), 'print_data' => json_encode($print, JSON_THROW_ON_ERROR),
            ]);
        });
    }
}
