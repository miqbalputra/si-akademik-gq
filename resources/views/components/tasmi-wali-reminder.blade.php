@props(['tasmiWaliReminder' => null])

@if(($tasmiWaliReminder['count'] ?? 0) > 0)
    <div data-tasmi-wali-reminder data-dismiss-url="{{ route('guru.tasmi-wali.reminder.dismiss') }}">
        <aside class="mb-5 flex flex-col gap-3 rounded-2xl border border-success-line bg-success-soft px-4 py-3 sm:flex-row sm:items-center sm:justify-between sm:px-5" role="status" data-tasmi-wali-banner>
            <p class="text-theme-sm text-school-800">
                <span class="font-semibold">{{ $tasmiWaliReminder['count'] }} hasil Tasmi' belum disetujui.</span> Periksa hasil santri di kelas Anda.
            </p>
            <a href="{{ route('guru.tasmi-wali.index') }}" class="btn btn-outline shrink-0 bg-surface text-theme-sm font-medium">Buka hasil Tasmi'</a>
        </aside>

        @if($tasmiWaliReminder['should_show_modal'])
            <dialog class="m-auto max-h-[calc(100dvh-2rem)] w-[calc(100%-2rem)] max-w-2xl flex-col overflow-hidden rounded-2xl border border-success-line bg-surface shadow-2xl backdrop:bg-gray-950/55 backdrop:backdrop-blur-sm open:flex" aria-labelledby="tasmi-wali-reminder-title" data-tasmi-wali-modal>
                <header class="shrink-0 border-b border-success-line bg-success-soft px-5 py-4 sm:px-7">
                    <h2 id="tasmi-wali-reminder-title" class="text-heading ui-modal-title" tabindex="-1" autofocus>{{ $tasmiWaliReminder['count'] }} hasil Tasmi' belum disetujui</h2>
                    <p class="mt-2 ui-modal-copy text-body">Periksa hasil dari PJ Tasmi', lalu setujui atau tuliskan alasan perbaikan. Menampilkan maksimal 10 hasil terbaru.</p>
                </header>

                <div class="min-h-0 overflow-y-auto overscroll-contain px-5 py-4 sm:px-7">
                    <ul class="space-y-3" aria-label="Hasil Tasmi' belum disetujui">
                        @foreach($tasmiWaliReminder['new_items'] as $item)
                            <li class="rounded-2xl border border-line bg-surface-subtle p-4">
                                <div class="flex flex-col gap-3 sm:flex-row sm:items-center">
                                    <div class="min-w-0 flex-1">
                                        <p class="text-theme-sm font-medium text-heading">{{ $item['student_name'] }}</p>
                                        <p class="mt-1 text-theme-xs text-muted">{{ $item['classroom_name'] }} · {{ $item['date_label'] }} · {{ $item['juz_label'] }}</p>
                                        <span class="mt-2 inline-flex rounded-full bg-success-soft-strong px-2 py-1 text-theme-xs font-medium text-success-ink">{{ $item['predicate_label'] }}</span>
                                        <p class="mt-2 text-theme-xs text-muted">{{ $item['status_label'] }}</p>
                                    </div>
                                    <a href="{{ $item['detail_url'] }}" class="btn btn-primary shrink-0 text-theme-sm font-medium">Lihat detail</a>
                                </div>
                            </li>
                        @endforeach
                    </ul>
                </div>

                <footer class="flex shrink-0 flex-col-reverse gap-2 border-t border-line px-5 py-4 sm:flex-row sm:justify-end sm:px-7">
                    <a href="{{ route('guru.tasmi-wali.index') }}" class="btn btn-outline text-theme-sm font-medium">Buka semua hasil</a>
                    <button type="button" class="btn btn-primary text-theme-sm font-medium" data-tasmi-wali-dismiss>Tutup sementara</button>
                </footer>
            </dialog>

            @push('scripts')
                <script>
                    document.addEventListener('DOMContentLoaded', function () {
                        const root = document.querySelector('[data-tasmi-wali-reminder]');
                        const modal = root.querySelector('[data-tasmi-wali-modal]');
                        if (typeof modal.showModal !== 'function') return;

                        const dismiss = async () => {
                            modal.close();
                            root.querySelector('[data-tasmi-wali-banner] a').focus();
                            const csrf = document.querySelector('meta[name="csrf-token"]')?.content;
                            // Closing remains usable if the preference request fails.
                            try {
                                await fetch(root.dataset.dismissUrl, {
                                    method: 'POST',
                                    headers: { 'X-CSRF-TOKEN': csrf, Accept: 'application/json' },
                                });
                            } catch (_) {}
                        };

                        root.querySelector('[data-tasmi-wali-dismiss]').addEventListener('click', dismiss);
                        modal.addEventListener('cancel', (event) => {
                            event.preventDefault();
                            dismiss();
                        });
                        modal.showModal();
                    });
                </script>
            @endpush
        @endif
    </div>
@endif
