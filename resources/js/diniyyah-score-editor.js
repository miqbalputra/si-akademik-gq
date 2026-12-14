export const scoreValue = value => value === '' || value == null ? null : Number(value).toFixed(2);

const scoreError = 'Masukkan nilai 0–100 dengan maksimal dua angka desimal.';

// One serialized queue for autosave and the explicit Save button. A response never
// replaces text typed while that request was in flight.
export class ScoreSaveQueue {
    constructor(send, onSaved = () => {}) {
        this.send = send;
        this.onSaved = onSaved;
        this.entries = new Map();
        this.running = null;
    }

    track(key, value, original, valid, ids) {
        const entry = this.entries.get(key) ?? { original: scoreValue(original), ...ids };
        Object.assign(entry, { value: scoreValue(value), valid });
        this.entries.set(key, entry);
    }

    get dirty() { return [...this.entries.values()].some(e => !e.valid || e.value !== e.original); }

    flush() {
        if (!this.running) this.running = this.drain().finally(() => { this.running = null; });
        return this.running;
    }

    async drain() {
        while (true) {
            const changes = [...this.entries.values()].filter(e => e.valid && e.value !== e.original).slice(0, 100)
                .map(e => ({ enrollment_id: e.enrollment_id, component_id: e.component_id, score: e.value, original: e.original }));
            if (!changes.length) return;
            const result = await this.send(changes);
            for (const cell of result.saved) {
                const entry = this.entries.get(`${cell.enrollment_id}-${cell.component_id}`);
                if (entry) entry.original = scoreValue(cell.score);
            }
            this.onSaved(result);
        }
    }
}

export function initDiniyyahScoreEditor() {
    const accessUrl = document.querySelector('[data-revision-access]')?.dataset.revisionAccess;
    const locked = new Set([...document.querySelectorAll('[data-locked-set]')].map(el => el.dataset.lockedSet));
    if (accessUrl && locked.size) {
        let checking = false;
        const check = async () => {
            if (checking || document.hidden) return;
            checking = true;
            try {
                const response = await fetch(accessUrl, {
                    cache: 'no-store', headers: { Accept: 'application/json' }, signal: AbortSignal.timeout(10000),
                });
                if (!response.ok) return;
                const { editable } = await response.json();
                if (editable.some(id => locked.has(String(id)))) window.location.reload();
            } catch {
                // Keep the read-only page usable while offline.
            } finally {
                checking = false;
            }
        };
        document.addEventListener('visibilitychange', check);
        window.addEventListener('pageshow', event => { if (event.persisted) check(); });
        window.setInterval(check, 20000);
    }

    document.querySelectorAll('[data-score-editor]').forEach(root => {
        const form = root.querySelector('[data-score-form]');
        const rows = [...root.querySelectorAll('[data-student]')];
        const filter = root.querySelector('#student-filter');
        filter?.addEventListener('input', () => rows.forEach(row => { row.hidden = !row.dataset.student.includes(filter.value.trim().toLowerCase()); }));
        const examNameForm = root.querySelector('[data-exam-name-form]');
        const examNameDialog = root.querySelector('[data-exam-name-dialog]');
        const openExamName = root.querySelector('[data-exam-name-open]');
        const showExamNameDialog = () => {
            if (!examNameDialog.open) examNameDialog.showModal();
        };
        if (examNameForm && typeof examNameDialog?.showModal === 'function') {
            examNameDialog.querySelector('[data-exam-name-dialog-content]').append(examNameForm);
            openExamName.hidden = false;
            openExamName.addEventListener('click', showExamNameDialog);
            examNameDialog.addEventListener('close', () => openExamName.focus());
            showExamNameDialog();
        }
        if (root.dataset.canEdit !== '1') return;

        const status = root.querySelector('[data-save-status]');
        const error = root.querySelector('[data-save-error]');
        const saveButton = root.querySelector('[data-save-button]');
        const saveExamNameButton = examNameForm?.querySelector('button[type="submit"]');
        const addButtons = [...root.querySelectorAll('[data-add-component]')];
        const optionalComponents = root.querySelector('[data-optional-components]');
        const columnMessage = root.querySelector('[data-component-message]');
        const inputs = new Map([...root.querySelectorAll('input[data-score]')].map(input => [`${input.dataset.enrollmentId}-${input.dataset.componentId}`, input]));
        let timer, changingColumns = false, saving = false, blocked = false;
        const next = { ulangan: root.dataset.nextUlangan, tugas: root.dataset.nextTugas };

        function controls() {
            const busy = saving || changingColumns || blocked;
            saveButton.disabled = busy;
            if (saveExamNameButton) saveExamNameButton.disabled = queue.dirty || busy;
            addButtons.forEach(button => { button.disabled = busy; });
            optionalComponents?.querySelectorAll('[data-remove-component]').forEach(button => { button.disabled = busy; });
        }
        function showError(message) {
            error.textContent = message;
            error.hidden = false;
            status.textContent = 'Ada perubahan yang belum tersimpan.';
        }
        function showColumnMessage(message, failed = false) {
            columnMessage.textContent = message;
            columnMessage.classList.toggle('text-danger-ink', failed);
            columnMessage.classList.toggle('text-heading', !failed);
            columnMessage.hidden = false;
        }
        async function request(url, method, body) {
            const controller = new AbortController();
            const requestTimeout = setTimeout(() => controller.abort(), 20000);
            try {
                const response = await fetch(url, {
                    method, credentials: 'same-origin', signal: controller.signal,
                    headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content ?? '' },
                    body: JSON.stringify(body),
                });
                const data = await response.json().catch(() => ({}));
                if (!response.ok) {
                    if ([401, 403, 409, 419].includes(response.status)) blocked = true;
                    let message = Object.values(data.errors ?? {}).flat()[0] ?? data.message;
                    if ([401, 419].includes(response.status)) message = 'Sesi berakhir. Salin isian yang belum tersimpan, lalu masuk kembali.';
                    throw new Error(message || (method === 'PUT' ? 'Penyimpanan gagal. Periksa koneksi lalu klik Simpan Perubahan.' : 'Kolom gagal diubah. Coba lagi.'));
                }
                return data;
            } catch (exception) {
                if (exception.name === 'AbortError') throw new Error(method === 'PUT'
                    ? 'Koneksi lambat. Klik Simpan Perubahan untuk mencoba lagi; isian belum dibuang.'
                    : 'Koneksi lambat. Periksa koneksi lalu coba lagi.');
                throw exception;
            } finally { clearTimeout(requestTimeout); }
        }
        function progress(data) {
            root.querySelector('[data-filled-cells]').textContent = `${data.filled_cells}/${data.total_cells}`;
            root.querySelector('[data-complete-students]').textContent = `${data.complete_students}/${data.total_students}`;
            root.querySelector('[data-completion-percentage]').textContent = `${data.percentage}%`;
            const below = new Set(data.below_kkm_enrollment_ids ?? []);
            const kkm = data.kkm == null ? '' : new Intl.NumberFormat('id-ID', { maximumFractionDigits: 2 }).format(data.kkm);
            root.querySelector('[data-kkm-warning]').hidden = below.size === 0;
            root.querySelector('[data-kkm-save-warning]').hidden = below.size === 0;
            root.querySelector('[data-below-kkm-count]').textContent = below.size;
            root.querySelector('[data-warning-kkm]').textContent = kkm;
            rows.forEach(row => {
                const warning = below.has(Number(row.dataset.enrollmentId));
                row.querySelector('[data-row-kkm-warning]').hidden = !warning;
                row.querySelector('[data-row-kkm]').textContent = kkm;
                row.querySelector('[data-row-final-score]').classList.toggle('text-warning-ink', warning);
            });
        }
        const queue = new ScoreSaveQueue(changes => request(root.dataset.autosaveUrl, 'PUT', { changes }), data => {
            data.saved.forEach(cell => {
                const input = inputs.get(`${cell.enrollment_id}-${cell.component_id}`);
                if (input) input.dataset.saved = cell.score ?? '';
            });
            (data.rows ?? []).forEach(result => {
                const row = rows.find(row => Number(row.dataset.enrollmentId) === result.enrollment_id);
                if (!row) return;
                row.querySelector('[data-row-final-score]').textContent = result.final_score ?? '-';
                const badge = row.querySelector('[data-row-complete]');
                badge.textContent = result.complete ? 'Lengkap' : 'Belum';
                ['bg-success-soft', 'text-success-ink', 'border-success-line'].forEach(c => badge.classList.toggle(c, result.complete));
                ['bg-warning-soft', 'text-warning-ink', 'border-warning-line'].forEach(c => badge.classList.toggle(c, !result.complete));
            });
            progress(data.progress);
        });

        async function save(manual = false) {
            clearTimeout(timer);
            if (blocked) return false;
            if (manual && !form.reportValidity()) return false;
            saving = true;
            error.hidden = true;
            status.textContent = 'Menyimpan perubahan…';
            controls();
            try {
                await queue.flush();
                if (queue.dirty) {
                    showError(scoreError);
                    return false;
                }
                status.textContent = `Semua perubahan tersimpan · ${new Intl.DateTimeFormat('id-ID', { hour: '2-digit', minute: '2-digit', second: '2-digit' }).format(new Date())}`;
                return true;
            } catch (exception) {
                showError(exception.message === 'Failed to fetch' ? 'Koneksi terputus. Isian masih ada di halaman ini. Klik Simpan Perubahan untuk mencoba lagi.' : exception.message);
                return false;
            } finally {
                saving = false;
                controls();
            }
        }
        function scheduleSave() {
            clearTimeout(timer);
            if (!changingColumns) timer = setTimeout(() => save(), 800);
        }
        async function changeColumns(message, change) {
            if (changingColumns || saving || blocked) return;
            changingColumns = true;
            controls();
            let saved = false;
            try {
                saved = await save(true);
                if (!saved) {
                    showColumnMessage(error.hidden ? 'Periksa isian nilai sebelum mengubah kolom.' : error.textContent, true);
                    return;
                }
                showColumnMessage(message);
                await change();
            } catch (exception) {
                showColumnMessage(exception.message === 'Failed to fetch' ? 'Koneksi terputus. Periksa koneksi lalu coba lagi.' : exception.message, true);
            } finally {
                changingColumns = false;
                controls();
                if (saved && queue.dirty && !blocked) scheduleSave();
            }
        }
        form.addEventListener('input', event => {
            const input = event.target;
            if (!input.matches('input[data-score]') || input.readOnly || input.disabled) return;
            const key = `${input.dataset.enrollmentId}-${input.dataset.componentId}`;
            const value = input.value.replace(',', '.');
            const valid = value === input.dataset.saved || value === ''
                || (/^(?:[0-9]+(?:\.[0-9]{0,2})?|\.[0-9]{1,2})$/.test(value) && Number(value) <= 100);
            input.setCustomValidity(valid ? '' : scoreError);
            queue.track(key, value, input.dataset.saved, valid, { enrollment_id: Number(input.dataset.enrollmentId), component_id: Number(input.dataset.componentId) });
            if (!blocked && !valid) showError(scoreError);
            if (!blocked && valid) { error.hidden = true; status.textContent = 'Perubahan belum tersimpan…'; }
            controls();
            scheduleSave();
        });
        form.addEventListener('submit', event => { event.preventDefault(); if (!changingColumns) save(true); });
        window.addEventListener('beforeunload', event => {
            if (queue.dirty || saving || changingColumns) { event.preventDefault(); event.returnValue = ''; }
        });
        window.addEventListener('online', () => { if (queue.dirty && !changingColumns && !blocked) save(); });

        addButtons.forEach(button => button.addEventListener('click', () => {
            changeColumns('Menambah kolom…', async () => {
                const type = button.dataset.addComponent;
                const data = await request(root.dataset.componentUrl, 'POST', { type, expected_code: next[type] });
                const component = data.component;
                const following = data.order.slice(data.order.indexOf(component.id) + 1);
                const headingRow = form.querySelector('thead tr');
                if (!headingRow.querySelector(`[data-component-id="${component.id}"]`)) {
                    const heading = document.createElement('th');
                    heading.dataset.componentId = component.id;
                    heading.className = 'px-6 py-4 text-theme-xs font-medium';
                    heading.textContent = component.optional ? `${component.name} (tambahan opsional)` : component.name;
                    const nextCell = row => following.map(id => row.querySelector(`[data-component-id="${id}"]`)).find(Boolean);
                    headingRow.insertBefore(heading, nextCell(headingRow) ?? headingRow.querySelector('[data-result-heading]'));
                    rows.forEach(row => {
                        const cell = document.createElement('td');
                        cell.className = 'px-6 py-3';
                        Object.assign(cell.dataset, { componentId: component.id, label: component.name });
                        const input = root.querySelector('[data-score-input-template]').content.firstElementChild.cloneNode(true);
                        Object.assign(input.dataset, { saved: '', enrollmentId: row.dataset.enrollmentId, componentId: component.id });
                        input.name = `scores[${row.dataset.enrollmentId}][${component.id}]`;
                        input.setAttribute('aria-label', `${row.dataset.studentName} — ${component.name}`);
                        cell.append(input);
                        row.insertBefore(cell, nextCell(row) ?? row.querySelector('[data-row-result]'));
                        inputs.set(`${row.dataset.enrollmentId}-${component.id}`, input);
                    });
                }
                if (component.optional && !optionalComponents.querySelector(`[data-remove-component="${component.id}"]`)) {
                    const removeButton = root.querySelector('[data-remove-component-template]').content.firstElementChild.cloneNode(true);
                    Object.assign(removeButton.dataset, { removeComponent: component.id, componentName: component.name });
                    removeButton.textContent = `Hapus ${component.name}`;
                    const nextButton = following.map(id => optionalComponents.querySelector(`[data-remove-component="${id}"]`)).find(Boolean);
                    optionalComponents.insertBefore(removeButton, nextButton ?? null);
                }
                Object.assign(next, data.next);
                progress(data.progress);
                showColumnMessage(`${component.name} ditambahkan.`);
            });
        }));
        optionalComponents?.addEventListener('click', event => {
            const button = event.target.closest('[data-remove-component]');
            if (!button || button.disabled) return;
            const { removeComponent: id, componentName: name } = button.dataset;
            const columnInputs = [...form.querySelectorAll(`input[data-score][data-component-id="${id}"]`)];
            const hasValues = () => columnInputs.some(input => input.value !== '');
            const emptyMessage = `Kosongkan semua nilai di kolom ${name} sebelum menghapusnya.`;
            if (hasValues()) {
                showColumnMessage(emptyMessage, true);
                return;
            }
            changeColumns(`Menghapus ${name}…`, async () => {
                if (hasValues()) throw new Error(emptyMessage);
                columnInputs.forEach(input => { input.readOnly = true; });
                try {
                    const data = await request(`${root.dataset.componentUrl}/${id}`, 'DELETE');
                    columnInputs.forEach(input => {
                        const key = `${input.dataset.enrollmentId}-${id}`;
                        inputs.delete(key);
                        queue.entries.delete(key);
                    });
                    form.querySelectorAll(`th[data-component-id="${id}"], td[data-component-id="${id}"]`).forEach(cell => cell.remove());
                    button.remove();
                    Object.assign(next, data.next);
                    progress(data.progress);
                    showColumnMessage(`${name} dihapus.`);
                } finally {
                    columnInputs.forEach(input => { input.readOnly = false; });
                }
            });
        });
        // A failed traditional submission may have restored old() values. They
        // must remain dirty until this editor has confirmed them with the server.
        inputs.forEach(input => {
            if (!input.readOnly && !input.disabled && input.value !== input.dataset.saved) input.dispatchEvent(new Event('input', { bubbles: true }));
        });
        controls();
    });
}
