<x-layouts.portal title="{{ $halaqah->name }} — Input Pekanan" portalLabel="Portal Guru" breadcrumb="Input Tahfidz Pekanan">
    <x-slot name="navLinks">
        <a href="{{ route('guru.tahfidz.uas', $halaqah) }}" class="btn btn-outline btn-sm hover:bg-surface-muted transition-colors text-theme-sm font-medium">Mode UAS</a>
        <a href="{{ route('guru.tahfidz.index') }}" class="btn btn-outline btn-sm hidden sm:inline-flex hover:bg-surface-muted transition-colors text-theme-sm font-medium">
            Daftar Halaqah
        </a>
    </x-slot>

    <!-- Header Section -->
    <header class="animate-fade-in-up mb-8 rounded-2xl glass-card p-6 sm:p-8 relative overflow-hidden">
        <div class="absolute -right-10 -top-10 w-40 h-40 bg-warning-400 rounded-full mix-blend-multiply filter blur-3xl opacity-20"></div>
        <div class="absolute -left-10 -bottom-10 w-40 h-40 bg-warning-400 rounded-full mix-blend-multiply filter blur-3xl opacity-20"></div>
        <div class="relative flex items-start justify-between gap-4 flex-wrap z-10">
            <div>
                <div class="inline-flex items-center gap-1.5 bg-gradient-to-r from-warning-soft-strong to-warning-soft-strong text-warning-ink rounded-full px-3 py-1 mb-3 shadow-sm border border-warning-line text-theme-xs font-medium">
                    Rekap Pekanan
                </div>
                <h1 class="text-heading mb-1 ui-page-title">{{ $halaqah->name }}</h1>
                <p class="text-theme-sm font-normal text-muted flex items-center gap-2">
                    <svg class="w-4 h-4 text-soft" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M16 7a4 4 0 11-8 0 4 4 0 018 0zM12 14a7 7 0 00-7 7h14a7 7 0 00-7-7z" /></svg>
                    {{ $halaqah->teacher?->name }} &middot; {{ $halaqah->academicTerm?->name }}
                </p>
            </div>
        </div>
    </header>

    @include('guru.partials.grade-input-closed')

    @if (session('status'))
        <div class="mb-6 bg-success-soft border border-success-line rounded-2xl p-4 text-theme-sm font-medium text-success-ink flex items-center gap-3 shadow-sm animate-fade-in-up">
            <div class="flex-shrink-0 w-8 h-8 flex items-center justify-center bg-success-soft-strong rounded-full text-success-ink">
                <svg class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M9 12.75 11.25 15 15 9.75M21 12a9 9 0 1 1-18 0 9 9 0 0 1 18 0Z" /></svg>
            </div>
            {{ session('status') }}
        </div>
    @endif

        {{-- Month Selector (Modern Pills) --}}
        <div class="flex flex-wrap gap-2 mb-6 animate-fade-in-up" style="animation-delay:50ms;">
            @foreach ($availableMonths as $month)
                <a href="?month={{ $month['number'] }}" 
                   class="px-5 py-2.5 rounded-xl font-medium text-theme-sm transition-all duration-300 transform hover:-translate-y-0.5 {{ $selectedMonth === $month['number'] ? 'bg-gradient-to-r from-warning-500 to-warning-500 text-white shadow-lg shadow-warning-500/30 border-transparent' : 'bg-surface text-muted border border-line hover:border-warning-line hover:text-warning-ink hover:shadow-md' }}">
                    {{ $month['label'] }}
                </a>
            @endforeach
        </div>

        @if ($monthWeeks->isEmpty())
            <div class="rounded-2xl border-2 border-dashed border-line bg-surface/50 p-12 text-center flex flex-col items-center justify-center animate-fade-in-up" style="animation-delay:100ms;">
                <div class="w-16 h-16 bg-surface-muted rounded-2xl flex items-center justify-center mb-4 text-soft">
                    <svg class="w-8 h-8" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M6.75 3v2.25M17.25 3v2.25M3 18.75V7.5a2.25 2.25 0 0 1 2.25-2.25h13.5A2.25 2.25 0 0 1 21 7.5v11.25m-18 0A2.25 2.25 0 0 0 5.25 21h13.5A2.25 2.25 0 0 0 21 18.75m-18 0v-7.5A2.25 2.25 0 0 1 5.25 9h13.5A2.25 2.25 0 0 1 21 11.25v7.5" /></svg>
                </div>
                <p class="text-theme-sm font-normal text-muted">Belum ada pekan untuk bulan ini. PJ Tahfidz perlu mengatur pekan terlebih dahulu.</p>
            </div>
        @else
            {{-- Score Table --}}
            <div class="rounded-2xl glass-card border border-line shadow-xl shadow-gray-200/40 overflow-hidden mb-6 animate-fade-in-up" style="animation-delay:100ms;">
                {{-- Table header info --}}
                <div class="px-6 py-4 border-b border-line bg-surface-subtle/50 flex items-center gap-3">
                    <div class="flex items-center justify-center w-8 h-8 rounded-full bg-warning-soft-strong text-warning-ink">
                        <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M11.25 11.25l.041-.02a.75.75 0 0 1 1.063.852l-.708 2.836a.75.75 0 0 0 1.063.853l.041-.021M21 12a9 9 0 1 1-18 0 9 9 0 0 1 18 0Zm-9-3.75h.008v.008H12V8.25Z" /></svg>
                    </div>
                    <span class="text-theme-xs font-normal text-body">{{ $gradeInputOpen ? 'Klik kotak pada tiap pekan untuk mengisi surah, jumlah sabaq, nilai, dan catatan hafalan santri.' : 'Rekap nilai dan setoran hafalan yang tersimpan' }}</span>
                </div>
                
                <div class="overflow-x-auto w-full pb-2">
                    <table class="w-full text-theme-sm text-left">
                        <thead>
                            <tr class="bg-surface-subtle/80 border-b-2 border-line">
                                <th class="hidden sm:table-cell px-5 py-4 text-soft sticky left-0 z-20 bg-surface-subtle/90 backdrop-blur-sm border-r border-line w-16 text-theme-xs font-medium">No</th>
                                <th class="px-5 py-4 text-soft sticky left-0 sm:left-16 z-20 bg-surface-subtle/90 backdrop-blur-sm border-r border-line min-w-[150px] sm:min-w-[200px] shadow-[4px_0_12px_rgba(0,0,0,0.02)] text-theme-xs font-medium">Nama Santri</th>
                                @foreach ($monthWeeks as $week)
                                    <th class="px-4 py-4 text-center text-muted min-w-[180px] border-r border-line last:border-r-0 text-theme-xs font-medium">
                                        <div class="inline-flex flex-col items-center">
                                            <span class="text-warning-ink">{{ $week->date_label ?? 'Pekan '.$week->week_number }}</span>
                                            @if ($gradeInputOpen)
                                                <span class="text-theme-xs text-soft mt-0.5 font-normal">Ketuk untuk isi</span>
                                            @endif
                                        </div>
                                    </th>
                                @endforeach
                                <th class="px-5 py-4 text-center text-warning-ink bg-warning-soft/90 border-l border-warning-line min-w-[120px] text-theme-xs font-medium">
                                    Rekap<br>Bulan Ini
                                </th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-line">
                            @foreach ($members as $member)
                                <tr class="group hover:bg-surface-subtle/50 transition-colors {{ $loop->even ? 'bg-surface-subtle/30' : 'bg-surface' }}">
                                    <td class="hidden sm:table-cell px-5 py-4 text-soft sticky left-0 z-10 bg-inherit border-r border-line text-theme-sm">{{ $loop->iteration }}</td>
                                    <td class="px-5 py-4 font-medium text-heading sticky left-0 sm:left-16 z-10 bg-inherit border-r border-line shadow-[4px_0_12px_rgba(0,0,0,0.02)] group-hover:text-warning-ink transition-colors">
                                        {{ $member->student->name }}
                                    </td>
                                    @foreach ($monthWeeks as $week)
                                        @php $score = $scores->get($member->id.'-'.$week->id); @endphp
                                        @unless ($gradeInputOpen)
                                            <td class="space-y-1 border-r border-line p-2 text-center">
                                                @if ($score)
                                                    @if (filled($score->surah_ayat)) <p>{{ $score->surah_ayat }}</p> @endif
                                                    @if (filled($score->sabaq_amount)) <p>{{ $score->sabaq_amount }}</p> @endif
                                                    @if ($score->score !== null) <p>Nilai {{ $score->score }}</p> @endif
                                                    @if (filled($score->notes)) <p class="text-muted">{{ $score->notes }}</p> @endif
                                                @else
                                                    —
                                                @endif
                                            </td>
                                            @continue
                                        @endunless
                                        <td class="p-2 border-r border-line last:border-r-0" x-data="tahfidzCell('{{ addslashes($score?->surah_ayat) }}', '{{ addslashes($score?->sabaq_amount) }}', '{{ $score?->score }}', '{{ addslashes($score?->notes) }}', '{{ $score?->category ?? 'sabaq' }}', '{{ $member->id }}', '{{ $week->id }}', '{{ route('guru.tahfidz.update-single', $halaqah) }}')">
                                            
                                            <!-- Clickable Summary Box -->
                                            <div @click="showModal = true" class="relative group/box cursor-pointer h-full min-h-[70px] w-full rounded-2xl border-2 flex flex-col items-center justify-center p-2 text-center transition-all duration-300"
                                                 :class="hasData ? 'border-warning-line bg-warning-soft/40 hover:bg-warning-soft-strong/60 hover:border-warning-400 hover:shadow-md' : 'border-dashed border-line bg-surface-subtle/50 hover:border-warning-line hover:bg-warning-soft/30 text-soft'">
                                                
                                                <div x-html="summaryHtml" class="w-full flex flex-col items-center justify-center gap-1"></div>
                                                <div class="mt-2 flex items-center gap-1" @click.stop>
                                                    <select x-model="category" class="h-8 min-w-0 rounded-lg border border-line bg-surface px-1 text-body text-theme-sm font-normal" aria-label="Jenis setoran">
                                                        <option value="sabaq">Sabaq</option>
                                                        <option value="murojaah">Murojaah</option>
                                                    </select>
                                                    <input x-model="score" type="number" min="0" max="100" inputmode="numeric" placeholder="Nilai" :disabled="category === 'murojaah'" class="h-8 w-14 rounded-lg border border-line bg-surface px-1 text-center text-body disabled:bg-surface-muted text-theme-sm font-normal" aria-label="Nilai cepat">
                                                    <button type="button" @click="quickSave()" class="flex h-8 w-8 items-center justify-center rounded-lg bg-gray-950 text-white text-theme-sm font-medium" aria-label="Simpan input cepat">✓</button>
                                                </div>
                                                <p x-show="!showModal && validationError" x-text="validationError" class="mt-2 text-theme-xs text-danger-ink" role="alert"></p>
                                                
                                                <!-- Loading Indicator -->
                                                <div x-show="isSaving" class="absolute top-2 right-2 text-warning-500 bg-warning-soft-strong p-1 rounded-full shadow-sm">
                                                    <svg class="animate-spin h-3 w-3" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24">
                                                        <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                                                        <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z"></path>
                                                    </svg>
                                                </div>
                                                
                                                <!-- Success Indicator -->
                                                <div x-show="saveSuccess" class="absolute top-2 right-2 text-success-500 bg-success-soft-strong p-1 rounded-full shadow-sm" x-transition.opacity>
                                                    <svg class="h-3 w-3" fill="none" viewBox="0 0 24 24" stroke-width="3" stroke="currentColor">
                                                        <path stroke-linecap="round" stroke-linejoin="round" d="m4.5 12.75 6 6 9-13.5" />
                                                    </svg>
                                                </div>
                                            </div>
                                            
                                            <!-- Modern Modal -->
                                            <template x-teleport="body">
                                                <div x-show="showModal" style="display:none;" class="fixed inset-0 z-[100] flex items-center justify-center p-4 sm:p-6" x-transition.opacity>
                                                    <!-- Backdrop -->
                                                    <div class="absolute inset-0 bg-gray-900/40 backdrop-blur-sm transition-opacity" @click="cancelAndClose()"></div>
                                                    
                                                    <!-- Modal Content -->
                                                    <div class="relative bg-surface rounded-[24px] w-full max-w-lg shadow-2xl overflow-hidden flex flex-col max-h-full"
                                                         x-show="showModal" 
                                                         x-transition:enter="transition ease-out duration-300"
                                                         x-transition:enter-start="opacity-0 translate-y-8 scale-95"
                                                         x-transition:enter-end="opacity-100 translate-y-0 scale-100"
                                                         x-transition:leave="transition ease-in duration-200"
                                                         x-transition:leave-start="opacity-100 translate-y-0 scale-100"
                                                         x-transition:leave-end="opacity-0 translate-y-8 scale-95">
                                                        
                                                        <div class="px-6 py-5 border-b border-line bg-surface-subtle/80 flex justify-between items-center sticky top-0 z-10 backdrop-blur-md">
                                                            <div>
                                                                <h3 class="text-heading ui-card-title">Input Hafalan Pekanan</h3>
                                                                <p class="text-theme-xs font-normal text-muted mt-1">{{ $member->student->name }} &middot; <span class="text-warning-ink">{{ $week->date_label ?? 'Pekan '.$week->week_number }}</span></p>
                                                            </div>
                                                            <button type="button" @click="cancelAndClose()" class="p-2 bg-surface rounded-full text-soft hover:text-body hover:bg-surface-muted transition-colors shadow-sm border border-line">
                                                                <svg class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke-width="2.5" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M6 18 18 6M6 6l12 12" /></svg>
                                                            </button>
                                                        </div>
                                                        
                                                        <div class="p-6 space-y-6 overflow-y-auto">
                                                            <div x-show="validationError" x-text="validationError" class="inline-feedback inline-feedback-error" role="alert"></div>
                                                            <div class="space-y-1.5">
                                                                <label class="text-muted ui-form-label">Jenis Setoran</label>
                                                                <select x-model="category" class="w-full rounded-xl border border-line bg-surface px-4 py-2.5 text-body focus:border-warning-500 focus:outline-none focus:ring-2 focus:ring-warning-500/20 text-theme-sm font-normal">
                                                                    <option value="sabaq">Sabaq — Hafalan baru</option>
                                                                    <option value="murojaah">Murojaah — Pengulangan</option>
                                                                </select>
                                                            </div>
                                                            <!-- Dari -->
                                                            <div class="grid grid-cols-3 gap-4 bg-surface-subtle p-4 rounded-2xl border border-line">
                                                                <div class="col-span-2 space-y-1.5">
                                                                    <label class="text-muted ui-form-label">Mulai Surat <span class="text-danger-500">*</span></label>
                                                                    <select class="w-full px-4 py-2.5 bg-surface border border-line rounded-xl text-body focus:outline-none focus:ring-2 focus:ring-warning-500/20 focus:border-warning-500 transition-all shadow-sm text-theme-sm font-normal" x-model="startSurah">
                                                                        <option value="">- Pilih Surah -</option>
                                                                        <option value="-">- (Murojaah / Kosong)</option>
                                                                        <template x-for="surah in quranSurahs" :key="surah">
                                                                            <option :value="surah" x-text="surah" :selected="startSurah === surah"></option>
                                                                        </template>
                                                                    </select>
                                                                </div>
                                                                    <div class="space-y-1.5">
                                                                        <label class="text-muted ui-form-label">Ayat <span class="text-danger-500">*</span></label>
                                                                        <input type="text" class="w-full px-4 py-2.5 bg-surface border border-line rounded-xl text-body focus:outline-none focus:ring-2 focus:ring-warning-500/20 focus:border-warning-500 transition-all shadow-sm disabled:opacity-50 disabled:bg-surface-muted text-theme-sm font-normal" x-model="startAyat" x-on:input="startAyat = startAyat.replace(/[^0-9]/g, '')" :disabled="startSurah === '-'" placeholder="Mis: 1">
                                                                    </div>
                                                            </div>
                                                            
                                                            <!-- Sampai -->
                                                            <div class="grid grid-cols-3 gap-4 bg-surface-subtle p-4 rounded-2xl border border-line">
                                                                <div class="col-span-2 space-y-1.5">
                                                                    <label class="text-muted ui-form-label">Sampai Surat <span class="text-danger-500">*</span></label>
                                                                    <select class="w-full px-4 py-2.5 bg-surface border border-line rounded-xl text-body focus:outline-none focus:ring-2 focus:ring-warning-500/20 focus:border-warning-500 transition-all shadow-sm text-theme-sm font-normal" x-model="endSurah">
                                                                        <option value="">- Pilih Surah -</option>
                                                                        <option value="-">- (Murojaah / Kosong)</option>
                                                                        <template x-for="surah in quranSurahs" :key="surah">
                                                                            <option :value="surah" x-text="surah" :selected="endSurah === surah"></option>
                                                                        </template>
                                                                    </select>
                                                                </div>
                                                                    <div class="space-y-1.5">
                                                                        <label class="text-muted ui-form-label">Ayat <span class="text-danger-500">*</span></label>
                                                                        <input type="text" class="w-full px-4 py-2.5 bg-surface border border-line rounded-xl text-body focus:outline-none focus:ring-2 focus:ring-warning-500/20 focus:border-warning-500 transition-all shadow-sm disabled:opacity-50 disabled:bg-surface-muted text-theme-sm font-normal" x-model="endAyat" x-on:input="endAyat = endAyat.replace(/[^0-9]/g, '')" :disabled="endSurah === '-'" placeholder="Mis: 5">
                                                                    </div>
                                                            </div>
                                                            
                                                            <!-- Sabaq & Nilai -->
                                                            <div class="grid grid-cols-2 gap-4">
                                                                <div class="space-y-1.5">
                                                                    <label class="text-muted ui-form-label">Jml Sabaq (Baris) <span class="text-danger-500">*</span></label>
                                                                    <div class="relative">
                                                                        <input type="number" min="1" inputmode="numeric" class="w-full px-4 py-2.5 bg-surface border border-line rounded-xl text-body focus:outline-none focus:ring-2 focus:ring-warning-500/20 focus:border-warning-500 transition-all shadow-sm disabled:opacity-50 disabled:bg-surface-muted text-theme-sm font-normal" x-model="baris" placeholder="Mis: 18" :disabled="category === 'murojaah'">
                                                                        <div class="absolute -bottom-5 left-2 text-theme-xs font-normal text-warning-ink" x-text="formattedSabaq"></div>
                                                                    </div>
                                                                </div>
                                                                    <div class="space-y-1.5">
                                                                        <label class="text-muted ui-form-label">Nilai (1-100) <span class="text-danger-500">*</span></label>
                                                                        <input type="text" class="w-full px-4 py-2.5 bg-surface border border-line rounded-xl text-body focus:outline-none focus:ring-2 focus:ring-warning-500/20 focus:border-warning-500 transition-all shadow-sm disabled:opacity-50 disabled:bg-surface-muted text-theme-sm font-normal" x-model="score" x-on:input="score = score.replace(/[^0-9]/g, '')" :disabled="category === 'murojaah'" placeholder="Mis: 85">
                                                                    </div>
                                                            </div>
                                                            
                                                            <!-- Catatan -->
                                                            <div class="space-y-1.5 pt-2">
                                                                <label class="text-muted ui-form-label">Catatan Evaluasi (Opsional)</label>
                                                                <input type="text" class="w-full px-4 py-2.5 bg-surface border border-line rounded-xl text-body focus:outline-none focus:ring-2 focus:ring-warning-500/20 focus:border-warning-500 transition-all shadow-sm text-theme-sm font-normal" x-model="notes" placeholder="Tuliskan evaluasi hafalan santri...">
                                                            </div>
                                                        </div>
                                                        <div class="px-6 py-4 border-t border-line bg-surface-subtle/80 flex justify-between items-center mt-auto gap-2">
                                                            <button type="button" @click="clearForm()" class="px-4 py-2 bg-danger-soft text-danger-ink rounded-xl hover:bg-danger-soft-strong transition-colors text-theme-sm font-medium">Kosongkan</button>
                                                            <div class="flex gap-2">
                                                                <button type="button" @click="cancelAndClose()" class="px-4 py-2.5 bg-surface text-body border border-line rounded-xl hover:bg-surface-subtle transition-colors text-theme-sm font-medium">Batal</button>
                                                                <button type="button" @click="closeAndSave()" class="px-6 py-2.5 bg-gray-900 text-white rounded-xl hover:bg-gray-800 transition-colors shadow-md shadow-gray-900/20 text-theme-sm font-medium">
                                                                    Simpan
                                                                </button>
                                                            </div>
                                                        </div>
                                                    </div>
                                                </div>
                                            </template>
                                        </td>
                                    @endforeach
                                    
                                    <td class="px-3 py-4 text-center bg-warning-soft/40 border-l border-warning-line">
                                        @php $recap = $monthlyRecaps->get($member->id); @endphp
                                        @if($recap && ($recap->average_score !== null || $recap->sabaq_monthly_baris > 0))
                                            <div class="flex flex-col items-center justify-center gap-1">
                                                <div class="text-theme-xs font-normal text-warning-ink/70 uppercase">Rata-rata</div>
                                                <div class="text-theme-sm font-medium text-warning-ink">{{ $recap->average_score ?? '-' }}</div>
                                                <div class="text-warning-ink mt-1 bg-warning-soft-strong/50 px-2 py-0.5 rounded-full border border-warning-line/50 text-theme-xs font-medium">{{ $recap->sabaq_monthly ?? '0 Baris' }}</div>
                                            </div>
                                        @else
                                            <div class="text-theme-xs font-normal text-warning-ink/30">-</div>
                                        @endif
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </div>

            <div class="sticky-action-bar mb-10 flex items-center justify-between gap-3 p-4 sm:p-5">
                <div><p class="text-theme-sm font-medium text-heading">Simpan otomatis aktif</p><p class="mt-1 text-theme-xs font-normal text-muted">Perubahan tersimpan setelah Anda menekan tombol simpan pada tiap kotak.</p></div>
                <span class="status-badge status-badge-success text-theme-xs font-medium">Tersinkron</span>
            </div>
        @endif

    @push('scripts')
    <script>
        const quranSurahs = [
            "Al-Fatihah", "Al-Baqarah", "Ali 'Imran", "An-Nisa'", "Al-Ma'idah", "Al-An'am", "Al-A'raf", "Al-Anfal", "At-Taubah", "Yunus", "Hud", "Yusuf", "Ar-Ra'd", "Ibrahim", "Al-Hijr", "An-Nahl", "Al-Isra'", "Al-Kahf", "Maryam", "Taha", "Al-Anbiya'", "Al-Hajj", "Al-Mu'minun", "An-Nur", "Al-Furqan", "Asy-Syu'ara'", "An-Naml", "Al-Qasas", "Al-'Ankabut", "Ar-Rum", "Luqman", "As-Sajdah", "Al-Ahzab", "Saba'", "Fatir", "Yasin", "As-Saffat", "Sad", "Az-Zumar", "Gafir", "Fussilat", "Asy-Syura", "Az-Zukhruf", "Ad-Dukhan", "Al-Jasiyah", "Al-Ahqaf", "Muhammad", "Al-Fath", "Al-Hujurat", "Qaf", "Az-Zariyat", "At-Tur", "An-Najm", "Al-Qamar", "Ar-Rahman", "Al-Waqi'ah", "Al-Hadid", "Al-Mujadalah", "Al-Hasyr", "Al-Mumtahanah", "As-Saff", "Al-Jumu'ah", "Al-Munafiqun", "At-Tagabun", "At-Talaq", "At-Tahrim", "Al-Mulk", "Al-Qalam", "Al-Haqqah", "Al-Ma'arij", "Nuh", "Al-Jinn", "Al-Muzzammil", "Al-Muddassir", "Al-Qiyamah", "Al-Insan", "Al-Mursalat", "An-Naba'", "An-Nazi'at", "'Abasa", "At-Takwir", "Al-Infitar", "Al-Mutaffifin", "Al-Insyiqaq", "Al-Buruj", "At-Tariq", "Al-A'la", "Al-Gasyiyah", "Al-Fajr", "Al-Balad", "Asy-Syams", "Al-Lail", "Ad-Duha", "Asy-Syarh", "At-Tin", "Al-'Alaq", "Al-Qadr", "Al-Bayyinah", "Az-Zalzalah", "Al-'Adiyat", "Al-Qari'ah", "At-Takasur", "Al-'Asr", "Al-Humazah", "Al-Fil", "Quraisy", "Al-Ma'un", "Al-Kausar", "Al-Kafirun", "An-Nasr", "Al-Lahab", "Al-Ikhlas", "Al-Falaq", "An-Naas"
        ];

        document.addEventListener('alpine:init', () => {
            Alpine.data('tahfidzCell', (initialSurahAyat, initialSabaqAmount, initialScore, initialNotes, initialCategory, memberId, weekId, updateUrl) => {
                let sSurah = '', sAyat = '', eSurah = '', eAyat = '';
                let normalizedCategory = (initialCategory || '').toLowerCase();
                if (!['sabaq', 'murojaah'].includes(normalizedCategory)) {
                    normalizedCategory = initialSabaqAmount && initialSabaqAmount.toLowerCase() === 'murojaah' ? 'murojaah' : 'sabaq';
                }
                
                // Parser
                if (initialSurahAyat) {
                        if (initialSurahAyat === '-') {
                            sSurah = '-'; sAyat = '';
                            eSurah = '-'; eAyat = '';
                        } else {
                        let parts = initialSurahAyat.split(' - ');
                        let startParts = parts[0].split(':');
                        sSurah = startParts[0].trim();
                        sAyat = startParts[1] ? startParts[1].trim() : '';
                        
                        if (parts.length > 1) {
                            let endParts = parts[1].split(':');
                            eSurah = endParts[0].trim();
                            eAyat = endParts[1] ? endParts[1].trim() : '';
                        }
                    }
                }
                
                if (sSurah && sSurah !== '-' && !quranSurahs.includes(sSurah)) sSurah = '';
                if (eSurah && eSurah !== '-' && !quranSurahs.includes(eSurah)) eSurah = '';

                let parsedScore = initialScore ? Math.round(parseFloat(initialScore)).toString() : '';
                if (normalizedCategory === 'murojaah' || (initialSabaqAmount && initialSabaqAmount.toLowerCase() === 'murojaah')) {
                    parsedScore = '-';
                }

                return {
                    showModal: false,
                    isSaving: false,
                    saveSuccess: false,
                    validationError: '',
                    startSurah: sSurah,
                    startAyat: sAyat,
                    endSurah: eSurah,
                    endAyat: eAyat,
                    baris: initialSabaqAmount ? initialSabaqAmount.replace(/[^0-9]/g, '') : '',
                    score: parsedScore,
                    notes: initialNotes || '',
                    category: normalizedCategory,
                    memberId: memberId,
                    weekId: weekId,
                    updateUrl: updateUrl,
                    _originalData: '',
                    
                    init() {
                        this._originalData = this.currentDataString();
                        
                        this.$watch('startSurah', value => {
                            if (value === '-') this.startAyat = '';
                        });
                        this.$watch('endSurah', value => {
                            if (value === '-') this.endAyat = '';
                        });
                        this.$watch('category', value => {
                            if (value === 'murojaah') {
                                this.baris = '';
                                this.score = '-';
                            } else if (this.score === '-') {
                                this.score = '';
                            }
                        });
                    },
                    
                    cancelAndClose() {
                        this.validationError = '';
                        this.revertToOriginal();
                        this.showModal = false;
                    },

                    revertToOriginal() {
                        let orig = JSON.parse(this._originalData);
                        
                        let initialSurahAyat = orig.surah_ayat;
                        if (initialSurahAyat) {
                            if (initialSurahAyat === '-') {
                                this.startSurah = '-'; this.startAyat = '';
                                this.endSurah = '-'; this.endAyat = '';
                            } else {
                                let parts = initialSurahAyat.split(' - ');
                                let startParts = parts[0].split(':');
                                this.startSurah = startParts[0].trim();
                                this.startAyat = startParts[1] ? startParts[1].trim() : '';
                                
                                if (parts.length > 1) {
                                    let endParts = parts[1].split(':');
                                    this.endSurah = endParts[0].trim();
                                    this.endAyat = endParts[1] ? endParts[1].trim() : '';
                                } else {
                                    this.endSurah = ''; this.endAyat = '';
                                }
                            }
                        } else {
                            this.startSurah = ''; this.startAyat = '';
                            this.endSurah = ''; this.endAyat = '';
                        }
                        
                        if (this.startSurah && this.startSurah !== '-' && !quranSurahs.includes(this.startSurah)) this.startSurah = '';
                        if (this.endSurah && this.endSurah !== '-' && !quranSurahs.includes(this.endSurah)) this.endSurah = '';

                        this.category = (orig.category || (orig.sabaq_amount && orig.sabaq_amount.toLowerCase() === 'murojaah' ? 'murojaah' : 'sabaq')).toLowerCase();
                        this.baris = orig.sabaq_amount ? orig.sabaq_amount.replace(/[^0-9]/g, '') : '';
                        if (this.category === 'murojaah') this.baris = '';
                        
                        this.score = orig.score ? Math.round(parseFloat(orig.score)).toString() : '';
                        if (this.category === 'murojaah') this.score = '-';
                        
                        this.notes = orig.notes || '';
                    },

                    closeAndSave() {
                        this.validationError = '';
                        if (this.currentDataString() === this._originalData) {
                            this.showModal = false;
                            return;
                        }

                        const isEmpty = !this.startSurah && !this.startAyat && !this.endSurah && !this.endAyat && !this.baris && (this.score === '' || this.score === null) && !this.notes;
                        
                        if (!isEmpty) {
                            if (!this.startSurah) { this.validationError = 'Nama Surat Dari wajib diisi.'; return; }
                            if (this.startSurah !== '-' && !this.startAyat) { this.validationError = 'Dari Ayat wajib diisi dengan angka.'; return; }
                            if (!this.endSurah) { this.validationError = "Nama Surat Sampai wajib diisi (pilih '-' jika kosong)."; return; }
                            if (this.endSurah !== '-' && !this.endAyat) { this.validationError = 'Sampai Ayat wajib diisi dengan angka.'; return; }
                            if (this.category === 'sabaq' && !this.baris) { this.validationError = 'Jumlah Sabaq wajib diisi.'; return; }
                            if (this.category === 'sabaq' && (this.score === '' || this.score === null)) { this.validationError = 'Nilai wajib diisi.'; return; }
                        }
                        
                        this.autoSave();
                    },

                    quickSave() {
                        this.validationError = '';
                        this.autoSave();
                    },
                    
                    currentDataString() {
                        return JSON.stringify({
                            surah_ayat: this.combinedSurahAyat,
                            sabaq_amount: this.formattedSabaq,
                            score: this.score,
                            notes: this.notes,
                            category: this.category
                        });
                    },
                    
                    clearForm() {
                        this.startSurah = ''; this.startAyat = '';
                        this.endSurah = ''; this.endAyat = '';
                        this.baris = ''; this.score = ''; this.notes = ''; this.category = 'sabaq';
                    },
                    
                    async autoSave() {
                        this.isSaving = true;
                        this.saveSuccess = false;
                        this.validationError = '';
                        
                        try {
                            const submitScore = this.category === 'murojaah' ? null : this.score;
                            
                            const response = await fetch(this.updateUrl, {
                                method: 'PUT',
                                headers: {
                                    'Content-Type': 'application/json',
                                    'Accept': 'application/json',
                                    'X-Requested-With': 'XMLHttpRequest',
                                    'X-CSRF-TOKEN': document.querySelector('input[name="_token"]').value
                                },
                                body: JSON.stringify({
                                    week_id: this.weekId,
                                    member_id: this.memberId,
                                    surah_ayat: this.combinedSurahAyat,
                                    sabaq_amount: this.formattedSabaq,
                                    score: submitScore,
                                    notes: this.notes,
                                    category: this.category
                                })
                            });
                            
                            if (response.ok) {
                                this.saveSuccess = true;
                                this._originalData = this.currentDataString();
                                setTimeout(() => this.saveSuccess = false, 3000);
                            } else {
                                const data = await response.json().catch(() => ({}));
                                this.validationError = data.errors?.grade_input?.[0] || 'Gagal menyimpan. Periksa isian lalu coba lagi.';
                            }
                        } catch (error) {
                            console.error(error);
                            this.validationError = 'Koneksi bermasalah. Coba lagi.';
                        } finally {
                            this.isSaving = false;
                        }
                    },
                    
                    get hasData() {
                        return this.startSurah || this.baris || this.score || this.notes;
                    },

                    get combinedSurahAyat() {
                        if (this.startSurah === '-' && this.endSurah === '-') return '-';
                        if (!this.startSurah) return '';
                        let combined = this.startSurah;
                        if (this.startAyat) combined += ':' + this.startAyat;
                        if (this.endSurah && this.endSurah !== '-') {
                            combined += ' - ' + this.endSurah;
                            if (this.endAyat) combined += ':' + this.endAyat;
                        }
                        return combined;
                    },

                    get formattedSabaq() {
                        if (this.category === 'murojaah') return 'Murojaah';
                        if (!this.baris) return '';
                        let b = parseInt(this.baris);
                        if (isNaN(b) || b <= 0) return this.baris;
                        let hal = Math.floor(b / 15);
                        let sisa = b % 15;
                        let str = [];
                        if (hal > 0) str.push(hal + ' Halaman');
                        if (sisa > 0) str.push(sisa + ' Baris');
                        return str.join(' ');
                    },

                    get summaryHtml() {
                        if (!this.hasData) {
                            return `
                                <div class="text-soft group-hover/box:text-warning-400 transition-colors flex flex-col items-center">
                                    <svg class="w-5 h-5 mb-1 opacity-50 group-hover/box:opacity-100" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4" /></svg>
                                    <span class="text-theme-xs font-normal">Isi Data</span>
                                </div>
                            `;
                        }
                        
                        let parts = [];
                        if (this.combinedSurahAyat) {
                            parts.push(`<span class="font-normal text-heading text-theme-xs break-words max-w-[150px] line-clamp-2">${this.combinedSurahAyat}</span>`);
                        }
                        if (this.formattedSabaq) {
                            parts.push(`<span class="text-warning-ink font-normal text-theme-xs uppercase">${this.formattedSabaq}</span>`);
                        }
                        if (this.score) {
                            parts.push(`<span class="inline-block mt-1 bg-gradient-to-r from-warning-soft-strong to-warning-soft-strong text-warning-ink px-2 py-0.5 rounded border border-warning-line text-theme-xs font-normal shadow-sm">Nilai: ${this.score}</span>`);
                        }
                        return parts.join('');
                    }
                }
            })
        });
    </script>
    @endpush
</x-layouts.portal>
