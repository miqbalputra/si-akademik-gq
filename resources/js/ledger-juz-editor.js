export function initJuzEditor() {
    const dialog = document.querySelector('[data-juz-dialog]');
    if (!dialog) return;

    const form = dialog.querySelector('form');
    const text = form.elements.namedItem('text');
    const error = dialog.querySelector('[data-juz-error]');
    const restore = dialog.querySelector('[data-juz-restore]');
    const status = document.querySelector('[data-juz-status]');
    let button;
    let saving = false;

    document.querySelectorAll('[data-juz-edit]').forEach(trigger => {
        trigger.addEventListener('click', () => {
            button = trigger;
            status.textContent = '';
            error.hidden = true;
            form.elements.namedItem('enrollment_id').value = button.dataset.juzEdit;
            dialog.querySelector('[data-juz-student]').textContent = button.dataset.student;
            dialog.querySelector('[data-juz-original]').textContent = button.dataset.original;
            text.value = button.parentElement.querySelector('[data-juz-text]').textContent;
            restore.hidden = text.value === button.dataset.original;
            dialog.showModal();
        });
    });
    restore.addEventListener('click', () => {
        text.value = button.dataset.original;
        text.focus();
    });
    dialog.querySelector('[data-juz-cancel]').addEventListener('click', () => dialog.close());
    dialog.addEventListener('cancel', event => { if (saving) event.preventDefault(); });
    form.addEventListener('submit', async event => {
        event.preventDefault();
        if (saving) return;
        saving = true;
        error.hidden = true;
        const data = new FormData(form);
        if (text.value === button.dataset.original && !restore.hidden) data.set('restore', '1');
        form.querySelectorAll('button').forEach(b => b.disabled = true);
        text.readOnly = true;
        try {
            const response = await fetch(form.action, {
                method: 'POST', headers: { Accept: 'application/json' }, body: data, signal: AbortSignal.timeout(20000),
            });
            const result = await response.json();
            if (!response.ok || !result.version || !result.text) {
                error.textContent = result.errors?.text?.[0] || result.errors?.grade_input?.[0]
                    || (response.status === 409 ? result.message : 'Gagal menyimpan. Muat ulang dan periksa akses Anda.');
                error.hidden = false;
                return;
            }
            button.parentElement.querySelector('[data-juz-text]').textContent = result.text;
            document.querySelectorAll('input[name="review_version"]').forEach(field => field.value = result.version);
            const draft = document.querySelector('[data-draft-changes]');
            if (draft) {
                const url = new URL(draft.dataset.draftChanges);
                url.searchParams.set('version', result.version);
                draft.dataset.draftChanges = url.toString();
            }
            button.textContent = result.text === button.dataset.original ? 'Edit' : 'Edit ✓';
            status.textContent = 'Juz tersimpan untuk ' + button.dataset.student + '.';
            dialog.close();
        } catch {
            error.textContent = 'Penyimpanan belum terkonfirmasi. Periksa koneksi dan coba lagi.';
            error.hidden = false;
        } finally {
            saving = false;
            form.querySelectorAll('button').forEach(b => b.disabled = false);
            text.readOnly = false;
        }
    });
}
