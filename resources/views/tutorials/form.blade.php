@php
    $retry = $errors->any() && old('mode') === ($editing ? 'edit' : 'add');
@endphp
<details class="rounded-2xl border border-line bg-surface p-4" @if($retry || !$selected) open @endif>
    <summary class="cursor-pointer font-semibold text-heading">{{ $editing ? 'Ubah atau hapus tutorial' : '+ Tambah tutorial' }}</summary>
    <p class="mt-3 text-theme-sm text-muted">Upload video ke Google Drive, beri penerima akses Pelihat, lalu pilih Bagikan → Salin link. Untuk video terbatas, pilih akses Terbatas di Drive dan bagikan hanya kepada penerima. Pengaturan portal tidak mengubah izin Drive.</p>
    @if($retry)
        <div role="alert" class="mt-3 text-danger-ink">@foreach($errors->all() as $error)<p>{{ $error }}</p>@endforeach</div>
    @endif
    <form class="mt-4 space-y-3" method="POST" action="{{ $editing ? route('admin.tutorials.update', $selected->id) : route('admin.tutorials.store') }}">
        @csrf
        @if($editing) @method('PUT') @endif
        <input type="hidden" name="mode" value="{{ $editing ? 'edit' : 'add' }}">
        <label class="ui-field">
            <span>Judul tutorial</span>
            <input class="form-input" name="title" required maxlength="120" placeholder="Cara mencetak rapor"
                   value="{{ $retry ? (is_string(old('title')) ? old('title') : '') : ($editing ? $selected->title : '') }}">
        </label>
        <label class="ui-field">
            <span>Tautan video Google Drive</span>
            <input class="form-input" name="drive_url" type="url" required maxlength="2048" placeholder="https://drive.google.com/file/d/…/view"
                   value="{{ $retry ? (is_string(old('drive_url')) ? old('drive_url') : '') : ($editing ? $selected->drive_url : '') }}">
        </label>
        @php
            $access = $retry ? old('audience') : ($editing ? $selected->audience : '');
            $checked = $retry ? (array) old('recipients', []) : ($editing ? $recipientIds : []);
        @endphp
        <fieldset class="space-y-3" x-data="{ audience: $el.dataset.access, search: '' }" data-access="{{ is_string($access) ? $access : '' }}">
            <label class="ui-field">
                <span>Hak akses di Portal Guru</span>
                <select class="form-input" name="audience" required x-model="audience">
                    <option value="">Pilih siapa yang boleh menonton</option>
                    @foreach($audiences as $key => $label)
                        <option value="{{ $key }}" @selected($access === $key)>{{ $label }}</option>
                    @endforeach
                </select>
            </label>
            <p x-show="audience === 'homeroom'" class="text-theme-sm text-muted">Mengikuti penugasan wali kelas yang berlaku hari ini pada semester aktif.</p>
            <div x-cloak x-show="audience === 'selected'" class="space-y-2">
                <input type="search" x-model="search" class="form-input" placeholder="Cari nama guru atau username" aria-label="Cari guru">
                <div class="max-h-60 overflow-y-auto rounded-xl border border-line p-3">
                    @forelse($teachers as $teacher)
                        <label class="flex items-center gap-3 p-2 text-theme-sm" x-show="$el.textContent.toLowerCase().includes(search.trim().toLowerCase())">
                            <input type="checkbox" name="recipients[]" value="{{ $teacher->id }}" :disabled="audience !== 'selected'" @checked(in_array($teacher->id, $checked))>
                            <span>{{ $teacher->name }} ({{ $teacher->username ?: '#'.$teacher->id }})</span>
                        </label>
                    @empty
                        <p class="text-muted">Belum ada akun guru.</p>
                    @endforelse
                </div>
            </div>
        </fieldset>
        <button class="btn btn-primary">{{ $editing ? 'Simpan perubahan' : 'Terbitkan tutorial' }}</button>
    </form>
    @if($editing)
        <form method="POST" class="mt-3" action="{{ route('admin.tutorials.destroy', $selected->id) }}" onsubmit="return confirm('Hapus tutorial ini dari portal? File di Google Drive tetap tersimpan.')">
            @csrf @method('DELETE')
            <button class="btn btn-danger">Hapus dari portal</button>
        </form>
    @endif
</details>
