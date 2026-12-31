<x-layouts.portal title="Revisi rapor arsip" portalLabel="Portal Manajemen" breadcrumb="Rapor arsip">
    <div class="mx-auto max-w-4xl space-y-5">
        <h1 class="ui-page-title">Revisi rapor · {{ $card->academicTerm->kkm_label }}</h1>
        <p>{{ $print['classroom_name'] }} · {{ $print['student_name'] }} · Versi {{ $history->first()->version ?? 0 }}</p>
        <p>Perubahan hanya berlaku untuk cetak ulang rapor ini. Data induk, leger, rata-rata kelas dan rapor santri lain tetap. Periksa peringkat jika nilai berubah. Rapor tidak diterbitkan ke wali santri.</p>
        <a class="btn" href="{{ route('admin.archive.print',$card) }}" target="_blank" rel="noopener">Lihat cetakan terbaru</a>
        @if(session('saved'))<p role="status">Revisi tersimpan. Rapor tetap terkunci.</p>@endif
        @if($errors->any())<ul role="alert">@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>@endif
        <form class="rounded-2xl border border-line bg-surface p-5 space-y-5" method="POST" action="{{ route('admin.archive.update',$card) }}">
            @csrf @method('PUT')
            <input type="hidden" name="version" value="{{ old('version',$history->first()->version ?? 0) }}">
            <div class="grid gap-4 md:grid-cols-2">
                @foreach($fields as $key => [$label,$rule])
                    <label class="ui-field"><span>{{ $label }}</span>
                        <input class="form-input" name="values[{{ str_replace('.','][',$key) }}]" value="{{ old('values.'.$key,data_get($print,$key)) }}" @required(str_starts_with($rule,'required'))>
                    </label>
                @endforeach
            </div>
            <label class="ui-field"><span>Alasan revisi</span><textarea class="form-input" name="reason" required minlength="10" maxlength="1000">{{ old('reason') }}</textarea></label>
            <button type="submit" class="btn btn-primary">Simpan versi baru</button>
        </form>
        <h2 class="ui-card-title">Riwayat revisi</h2>
        @forelse($history as $item)
            <p>Versi {{ $item->version }} · {{ $item->created_at }} · {{ $item->name }} · {{ $item->reason }}</p>
        @empty
            <p>Belum ada revisi. Cetakan memakai rapor asli.</p>
        @endforelse
    </div>
</x-layouts.portal>
