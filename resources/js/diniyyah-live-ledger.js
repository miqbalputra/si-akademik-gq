export function initDiniyyahLiveLedger() {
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
            if (!response.ok || wrapper.querySelector('dialog[open]')) return;
            const partial = document.createElement('template');
            partial.innerHTML = await response.text();
            const next = partial.content.querySelector('[data-diniyyah-live-panel]');
            if (!next || wrapper.querySelector('dialog[open]')) return;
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
