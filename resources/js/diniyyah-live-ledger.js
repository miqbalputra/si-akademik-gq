import { initJuzEditor } from './ledger-juz-editor';

function watchDraftChanges(status) {
    const normal = status.textContent;
    let busy = false;

    async function check() {
        if (busy || document.hidden || document.querySelector('dialog[open]')) return;
        busy = true;
        try {
            const response = await fetch(status.dataset.draftChanges, {
                cache: 'no-store', headers: { Accept: 'application/json' }, signal: AbortSignal.timeout(12000),
            });
            if (!response.ok) throw new Error('Draft unavailable');
            const { changed } = await response.json();
            if (changed && !document.hidden && !document.querySelector('dialog[open]')) {
                status.textContent = 'Ada perubahan. Memuat rekap terbaru…';
                window.location.reload();
                return;
            }
            if (status.textContent !== normal) status.textContent = normal;
        } catch {
            status.textContent = 'Pembaruan otomatis tertunda. Periksa koneksi atau muat ulang halaman.';
        } finally {
            busy = false;
        }
    }

    window.setInterval(check, 20000);
    document.addEventListener('visibilitychange', check);
    window.addEventListener('pageshow', event => { if (event.persisted) check(); });
}

export function initDiniyyahLiveLedger() {
    initJuzEditor();
    const draft = document.querySelector('[data-draft-changes]');
    if (draft) watchDraftChanges(draft);

    const wrapper = document.querySelector('[data-diniyyah-live-url]');
    if (!wrapper) return;

    const shown = new Set();
    const actions = document.querySelector('[data-diniyyah-report-actions]');
    let loading = false;

    function showRevision() {
        const panel = wrapper.querySelector('[data-diniyyah-live-panel]');
        const revision = panel?.dataset.revision;
        if (revision && !shown.has(revision) && !document.querySelector('dialog[open]')) {
            panel.querySelector('[data-diniyyah-revision-dialog]')?.showModal();
            shown.add(revision);
        }
    }

    wrapper.addEventListener('click', event => {
        if (event.target.closest('[data-diniyyah-lock-issue]')) {
            wrapper.querySelector('[data-diniyyah-lock-dialog]')?.showModal();
        }
    });
    if (wrapper.querySelector('[data-show-lock-issue]')) {
        wrapper.querySelector('[data-diniyyah-lock-dialog]')?.showModal();
    } else {
        showRevision();
    }

    async function refresh() {
        const current = wrapper.querySelector('[data-diniyyah-live-panel]');
        if (loading || document.hidden || !current || wrapper.querySelector('dialog[open]')) return;
        loading = true;
        try {
            const response = await fetch(wrapper.dataset.diniyyahLiveUrl, { headers: { Accept: 'text/html' }, cache: 'no-store' });
            if (!response.ok || document.querySelector('dialog[open]')) return;
            const partial = document.createElement('template');
            partial.innerHTML = await response.text();
            const next = partial.content.querySelector('[data-diniyyah-live-panel]');
            if (!next || document.querySelector('dialog[open]')) return;
            // Keep the main ledger action in sync with the independently refreshed scores.
            if (current.dataset.ledgerState && next.dataset.ledgerState && current.dataset.ledgerState !== next.dataset.ledgerState) {
                window.location.reload();
                return;
            }
            const pending = next.hasAttribute('data-revision-pending');
            if (actions?.hidden && !pending) {
                window.location.reload();
                return;
            }
            if (actions) actions.hidden = pending;
            const previousScores = current.querySelector('[data-diniyyah-live-scores]');
            const nextScores = next.querySelector('[data-diniyyah-live-scores]');
            const focusOnSummary = document.activeElement === previousScores?.querySelector('summary');
            if (previousScores && nextScores) nextScores.open = previousScores.open;
            if ((!wrapper.contains(document.activeElement) || focusOnSummary) && current.outerHTML !== next.outerHTML) {
                const tableScroll = previousScores?.querySelector('[tabindex="0"]')?.scrollLeft ?? 0;
                current.replaceWith(next);
                if (nextScores) nextScores.querySelector('[tabindex="0"]').scrollLeft = tableScroll;
                if (focusOnSummary) nextScores?.querySelector('summary')?.focus({ preventScroll: true });
            }
            showRevision();
        } catch {
            // Keep the last visible grades until the next refresh succeeds.
        } finally {
            loading = false;
        }
    }

    window.setInterval(refresh, 8000);
    document.addEventListener('visibilitychange', refresh);
}
