<?php

namespace App\Services;

use App\Models\Rpp;
use Symfony\Component\Process\ExecutableFinder;
use Symfony\Component\Process\Process;

final class RppDocumentRenderer
{
    public function data(Rpp $rpp): array
    {
        $subject = $rpp->classSubject;
        $term = $subject?->classroomTerm?->academicTerm;
        $url = $subject?->rppPromes?->url;
        if ($rpp->promes_slot) {
            $url = route('guru.promes.index');
        }

        // Mirror the fields supplied by Project RPP's export route.
        return [
            'mapelNama' => (string) $subject?->subject?->name,
            'kelasNama' => (string) $subject?->classroomTerm?->name,
            'semester' => ucfirst($term?->semester ?: ($term?->name ?? '')),
            'tahunAjaran' => $term?->academicYear?->name,
            'namaUstadz' => (string) $rpp->teacher?->name,
            'namaKepalaSekolah' => config('report-cards.principal_name'),
            'tempat' => 'Purbalingga',
            'promesUrl' => in_array(parse_url($url ?? '', PHP_URL_SCHEME), ['http', 'https'], true) ? $url : null,
            'materi' => (string) $rpp->materi,
            'alokasiWaktu' => (string) $rpp->alokasi_waktu,
            'tujuanPembelajaran' => (string) $rpp->tujuan_pembelajaran,
            'tanggalPengesahan' => $rpp->tanggal_pengesahan?->format('Y-m-d') ?? '',
            'pertemuan' => $rpp->meetings->map(fn ($meeting) => [
                'urutan' => $meeting->urutan,
                'isiKegiatan' => (string) $meeting->isi_kegiatan,
            ])->values()->all(),
            'penilaian' => $rpp->assessment?->only(['pengetahuan', 'keterampilan', 'sikap']),
        ];
    }

    public function render(array $data, string $type): string
    {
        $finder = new ExecutableFinder();
        $browser = config('rpp.chromium_binary') ?: $finder->find('chromium-browser') ?: $finder->find('chromium');
        if (! $browser && PHP_OS_FAMILY === 'Windows') {
            $browser = 'C:/Program Files/Google/Chrome/Application/chrome.exe';
        }
        $process = new Process(['node', resource_path('rpp/render.js'), $type, $browser ?: 'chromium']);
        $process->setInput(json_encode($data, JSON_THROW_ON_ERROR))->setTimeout(55)->mustRun();

        return $process->getOutput();
    }
}
