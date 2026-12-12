export function liveUsers(url, initialSnapshot, refreshSeconds) {
    return {
        snapshot: initialSnapshot,
        filter: 'all',
        failed: false,
        refreshing: false,
        timer: null,
        onVisible: null,

        get visibleUsers() {
            return this.filter === 'teachers'
                ? this.snapshot.users.filter((user) => user.is_teacher)
                : this.snapshot.users;
        },

        init() {
            if (!this.snapshot.enabled) return;

            this.onVisible = () => {
                if (!document.hidden) this.refresh();
            };
            document.addEventListener('visibilitychange', this.onVisible);
            this.timer = setInterval(this.onVisible, refreshSeconds * 1000);
        },

        destroy() {
            clearInterval(this.timer);
            document.removeEventListener('visibilitychange', this.onVisible);
        },

        async refresh() {
            if (!this.snapshot.enabled || this.refreshing) return;
            this.refreshing = true;

            try {
                const response = await fetch(url, {
                    headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                    cache: 'no-store',
                    signal: AbortSignal.timeout(8_000),
                });
                if (!response.ok) throw new Error('Live User refresh failed');
                this.snapshot = await response.json();
                this.failed = false;
                if (!this.snapshot.enabled) this.destroy();
            } catch {
                this.failed = true;
            } finally {
                this.refreshing = false;
            }
        },
    };
}
