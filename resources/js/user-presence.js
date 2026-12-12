const settings = document.querySelector('meta[name="gq-presence"]');

if (settings) {
    let pending = false;
    let stopped = false;

    async function heartbeat() {
        if (pending || stopped || !navigator.onLine) return;
        pending = true;

        try {
            const response = await fetch(settings.content, {
                method: 'POST',
                headers: {
                    Accept: 'application/json',
                    'X-CSRF-TOKEN': settings.dataset.csrf,
                    'X-Requested-With': 'XMLHttpRequest',
                },
                signal: AbortSignal.timeout(10_000),
            });
            if (response.status === 401 || response.status === 419 || response.headers.get('X-Live-User-Enabled') === '0') {
                stopped = true;
                clearInterval(timer);
            }
        } catch {
            // The next signal can restore presence after a network interruption.
        } finally {
            pending = false;
        }
    }

    const timer = setInterval(heartbeat, Number(settings.dataset.interval) * 1000);
    window.addEventListener('online', heartbeat);
    window.addEventListener('pageshow', (event) => {
        if (event.persisted) heartbeat();
    });
    document.addEventListener('visibilitychange', () => {
        if (!document.hidden) heartbeat();
    });
    heartbeat();
}
