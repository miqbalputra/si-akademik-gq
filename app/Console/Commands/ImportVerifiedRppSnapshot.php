<?php

namespace App\Console\Commands;

use App\Models\DiniyyahTeacherAssignment;
use App\Models\Rpp;
use App\Models\RppImportRecord;
use App\Models\RppPromes;
use App\Models\RppSyncMapping;
use App\Services\RppSyncService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class ImportVerifiedRppSnapshot extends Command
{
    protected $signature = 'rpp:import-verified {directory} {--database=} {--apply}';

    protected $description = 'Validasi batch RPP terverifikasi. Tanpa --apply seluruh transaksi dibatalkan.';

    public function handle(RppSyncService $sync): int
    {
        $connection = DB::connection();
        if ($connection->getDriverName() !== 'pgsql'
            || ! $this->option('database')
            || $connection->selectOne('select current_database() as db')->db !== $this->option('database')) {
            throw new RuntimeException('Nama database PostgreSQL harus disebut secara eksplisit dan sesuai koneksi.');
        }
        $dir = $this->argument('directory');
        $this->verifyFiles($dir);
        $rows = [];
        foreach (file($dir.'/transfer.tsv', FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $line) {
            [$type, $hex] = explode("\t", $line, 2);
            $row = json_decode(hex2bin($hex), true, flags: JSON_THROW_ON_ERROR);
            if (empty($row['id']) || isset($rows[$type][$row['id']])) {
                throw new RuntimeException('ID kosong atau duplikat.');
            }
            $rows[$type][$row['id']] = $row;
        }

        $links = [];
        foreach ($this->csv($dir.'/verified/assignments.csv') as $link) {
            if (count($link) !== 9 || $link[8] !== 't' || isset($links[$link[0]])) {
                throw new RuntimeException('Pemetaan tidak unik atau username tidak cocok.');
            }
            $links[$link[0]] = $link;
        }
        if (! $links || array_diff_key($links, $rows['rpp']) || array_diff_key($rows['rpp'], $links)) {
            throw new RuntimeException('Daftar penugasan berbeda dari sumber.');
        }

        $connection->beginTransaction();
        try {
            $connection->statement('SET TRANSACTION ISOLATION LEVEL REPEATABLE READ');
            $connection->statement("SET LOCAL lock_timeout = '5s'");
            $connection->statement('LOCK TABLE rpps, rpp_sync_mappings, rpp_import_records, rpp_promes IN SHARE ROW EXCLUSIVE MODE');
            $identity = $connection->selectOne(<<<'SQL'
SELECT encode(sha256(convert_to(string_agg(v, chr(10) order by v collate "C"),'UTF8')),'hex') AS fingerprint FROM (
SELECT jsonb_build_array('teacher',t.id,t.user_id,u.username,t.name)::text AS v FROM teachers t LEFT JOIN users u ON u.id=t.user_id
UNION ALL SELECT jsonb_build_array('assignment',id,teacher_id,diniyyah_class_subject_id)::text FROM diniyyah_teacher_assignments
UNION ALL SELECT jsonb_build_array('subject',s.id,s.subject_id,s.classroom_term_id,m.name,c.name,c.academic_term_id)::text FROM diniyyah_class_subjects s JOIN diniyyah_subjects m ON m.id=s.subject_id JOIN classroom_terms c ON c.id=s.classroom_term_id
) d
SQL);
            if ($identity->fingerprint !== '94c36b09ae8ff3388aba1c2d4969caf15c515d241ff0ecc5281d5f938bfe3968') {
                throw new RuntimeException('Identitas guru atau pemetaan berubah. Verifikasi ulang sebelum impor.');
            }
            $stats = ['manual' => 0, 'skip_pdf' => 0, 'existing' => 0, 'archive' => 0, 'unmapped_archive' => 0];
            foreach ($this->csv($dir.'/verified/sync.csv') as [$type, $source, $target]) {
                if (! in_array($type, ['teacher', 'class_subject'], true) || ! ctype_digit($target)) {
                    throw new RuntimeException('Jenis atau ID pemetaan tidak valid.');
                }
                $mapping = RppSyncMapping::firstOrCreate(['mapping_type' => $type, 'source_id' => $source], ['target_id' => $target]);
                if ((string) $mapping->target_id !== $target) {
                    throw new RuntimeException('Pemetaan yang ada berbeda.');
                }
            }
            $children = [];
            foreach (['rpp_pertemuan', 'rpp_penilaian', 'rpp_file', 'rpp_export'] as $type) {
                foreach ($rows[$type] ?? [] as $child) {
                    if (! isset($links[$child['rppId']])) {
                        throw new RuntimeException('Data anak tanpa RPP.');
                    }
                    $children[$child['rppId']][$type][] = $child;
                }
            }
            foreach ($rows['rpp'] as $id => $doc) {
                [, $guru, $mapel, $kelas, $teacher, $subject, $assignment] = $links[$id];
                if ([$guru, $mapel, $kelas] !== [$doc['guruId'], $doc['mapelId'], $doc['kelasId']]
                    || ! RppSyncMapping::where(['mapping_type' => 'teacher', 'source_id' => $guru, 'target_id' => $teacher])->exists()
                    || ! RppSyncMapping::where(['mapping_type' => 'class_subject', 'source_id' => $mapel.'|'.$kelas, 'target_id' => $subject])->exists()
                    || ! DiniyyahTeacherAssignment::whereKey($assignment)->where(['teacher_id' => $teacher, 'diniyyah_class_subject_id' => $subject])->exists()) {
                    throw new RuntimeException('Penugasan berbeda dari hasil verifikasi.');
                }
                $parts = $children[$id] ?? [];
                $key = ['source' => 'rpp-next', 'source_type' => 'rpp', 'source_id' => $id];
                $record = RppImportRecord::where($key)->first();
                $hash = hash('sha256', json_encode([$doc, $parts, $links[$id]], JSON_THROW_ON_ERROR));
                $existing = Rpp::withTrashed()->where('legacy_source_id', $id)->first();
                if ($record || $existing) {
                    if (($record?->details['sha256'] ?? '') !== $hash || $record->rpp_id != $existing?->id
                        || (! $existing && $record->status !== 'skipped_pdf')) {
                        throw new RuntimeException('Snapshot berbeda atau data tujuan tidak lengkap.');
                    }
                    $stats['existing']++;

                    continue;
                }
                if ($doc['metodeInput'] === 'UPLOAD') {
                    RppImportRecord::create($key + ['status' => 'skipped_pdf', 'details' => ['sha256' => $hash, 'rpp' => $doc, 'metadata' => $parts, 'assignment_id' => $assignment]]);
                    $stats['skip_pdf']++;

                    continue;
                }
                if ($doc['metodeInput'] !== 'MANUAL' || ! empty($parts['rpp_file']) || count($parts['rpp_penilaian'] ?? []) !== 1) {
                    throw new RuntimeException('Jenis atau kelengkapan RPP perlu diperiksa.');
                }
                $rpp = new Rpp([
                    'teacher_id' => $teacher, 'diniyyah_class_subject_id' => $subject, 'diniyyah_teacher_assignment_id' => $assignment,
                    'materi' => $doc['materi'], 'no_rpp' => $doc['noRpp'], 'alokasi_waktu' => $doc['alokasiWaktu'],
                    'tujuan_pembelajaran' => $doc['tujuanPembelajaran'], 'tanggal_pengesahan' => $doc['tanggalPengesahan'],
                    'input_method' => 'manual', 'ai_assisted' => (bool) $doc['dibuatDenganAI'],
                    'legacy_source_id' => $id, 'legacy_status' => $doc['status'], 'legacy_metadata' => ['source' => 'rpp-next', 'original' => $doc],
                    'source_updated_at' => $doc['updatedAt'],
                ]);
                $rpp->forceFill(['created_at' => $doc['createdAt'], 'updated_at' => $doc['updatedAt'], 'deleted_at' => $doc['deletedAt']])->save();
                foreach ($parts['rpp_pertemuan'] ?? [] as $meeting) {
                    $rpp->meetings()->create(['urutan' => $meeting['urutan'], 'isi_kegiatan' => $meeting['isiKegiatan'], 'tanggal_kbm' => $meeting['tanggal']]);
                }
                $rpp->assessment()->create(array_intersect_key($parts['rpp_penilaian'][0], array_flip(['pengetahuan', 'keterampilan', 'sikap'])));
                RppImportRecord::create($key + ['status' => 'imported', 'rpp_id' => $rpp->id, 'details' => ['sha256' => $hash, 'metadata' => $parts]]);
                $stats['manual']++;
            }
            foreach ($rows['promes'] ?? [] as $plan) {
                // Old links are references only. Never manufacture approval in diniyyah_promes.
                $cs = $sync->classSubjectFor($rows['mapels'][$plan['mapelId']], $rows['kelas'][$plan['kelasId']]);
                $key = ['source' => 'rpp-next', 'source_type' => 'promes', 'source_id' => $plan['id']];
                $record = RppImportRecord::firstOrCreate($key, ['status' => 'archived', 'details' => $plan]);
                if ($record->details != $plan) {
                    throw new RuntimeException('Isi arsip Promes berubah.');
                }
                if (! $cs || $plan['deletedAt'] || ! in_array(parse_url($plan['url'], PHP_URL_SCHEME), ['http', 'https'], true)) {
                    $stats['unmapped_archive']++;

                    continue;
                }
                $ref = RppPromes::withTrashed()->firstOrCreate(['diniyyah_class_subject_id' => $cs->id], [
                    'legacy_source_id' => $plan['id'], 'url' => $plan['url'], 'source_updated_at' => $plan['updatedAt'],
                ]);
                if ($ref->legacy_source_id !== $plan['id'] || $ref->url !== $plan['url']) {
                    throw new RuntimeException('Promes lama berbeda. Tidak ditimpa.');
                }
                $stats['archive']++;
            }

            $this->verifyFiles($dir);
            if ($stats['unmapped_archive'] || $stats['archive'] !== 37
                || ! in_array([$stats['manual'], $stats['skip_pdf'], $stats['existing']], [[87, 19, 0], [0, 0, 106]], true)
                || Rpp::withTrashed()->whereIn('legacy_source_id', array_keys($links))->count() !== 87) {
                throw new RuntimeException('Isi batch berbeda atau tidak lengkap. Impor dibatalkan.');
            }
            if ($this->option('apply')) {
                $connection->commit();
            } else {
                $connection->rollBack();
            }
        } catch (\Throwable $error) {
            $connection->rollBack();
            throw $error;
        }
        $stats['committed'] = (bool) $this->option('apply');
        $this->line(json_encode($stats, JSON_THROW_ON_ERROR));

        return self::SUCCESS;
    }

    private function verifyFiles(string $dir): void
    {
        // Only the reviewed batch is permitted, including the explicit list of skipped PDFs.
        $hashes = [];
        foreach (['transfer.tsv', 'verified/assignments.csv', 'verified/sync.csv'] as $path) {
            $hashes[] = hash_file('sha256', $dir.'/'.$path);
        }
        if (! hash_equals('54799366f0e7211e4391c287ffa5c423c939aa19c1306b68e676a2894740e355', hash('sha256', implode(':', $hashes)))) {
            throw new RuntimeException('Berkas berbeda dari batch yang sudah diperiksa.');
        }
    }

    private function csv(string $path): \Generator
    {
        $file = fopen($path, 'rb');
        try {
            fgetcsv($file, escape: '');
            while (($row = fgetcsv($file, escape: '')) !== false) {
                yield $row;
            }
        } finally {
            fclose($file);
        }
    }
}
