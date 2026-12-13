<dialog data-juz-dialog aria-labelledby="juz-title" class="m-auto w-11/12 max-w-lg rounded-2xl border border-line bg-surface p-5 text-heading shadow-xl backdrop:bg-black/50">
    <form action="{{ route('diniyyah.ledger.juz', $snapshot) }}" method="POST" class="space-y-4">
        @csrf
        @method('PUT')
        <input type="hidden" name="review_version" value="{{ $snapshot->reviewVersion() }}">
        <input type="hidden" name="enrollment_id">
        <div>
            <h3 id="juz-title" class="ui-card-title">Edit Juz UAS Tahfidz</h3>
            <p data-juz-student class="mt-1 font-semibold text-brand-ink"></p>
        </div>
        <p class="text-theme-sm text-muted">Koreksi berlaku di leger dan rapor yang akan dibuat. Nilai dan data asli guru Tahfidz tetap tersimpan.</p>
        <div class="text-theme-sm">
            <p class="text-muted">Teks asli guru Tahfidz</p>
            <p data-juz-original class="break-words"></p>
            <button type="button" data-juz-restore class="mt-1 text-brand-ink underline">Kembalikan ke teks asli</button>
        </div>
        <label class="ui-field">
            <span>Teks yang akan dicetak</span>
            <textarea class="form-input w-full" rows="3" name="text" required maxlength="255" autofocus aria-describedby="juz-example"></textarea>
        </label>
        <p id="juz-example" class="text-theme-sm text-muted">Contoh penulisan<br>Juz 30, 29, 28 &amp; 27 (Al Hadid - An Najm)</p>
        <p role="alert" class="text-theme-sm text-danger-ink" data-juz-error hidden></p>
        <div class="flex flex-wrap justify-end gap-2">
            <button type="button" class="btn btn-outline" data-juz-cancel>Batal</button>
            <button type="submit" class="btn btn-primary">Simpan koreksi</button>
        </div>
    </form>
</dialog>
