<dialog id="tasmi-notice" class="m-auto rounded-2xl bg-surface text-heading p-6 shadow-lg">
    <h2 class="font-semibold">Pengajuan Tasmi'</h2>
    <p class="my-4"></p>
    <a class="text-success-ink font-semibold" href="{{ route('guru.tasmi.index') }}">Lihat antrean</a>
    <button type="button" class="ml-4 text-muted">Tunda 30 menit</button>
</dialog>
<script>
(() => {
    const modal = document.getElementById('tasmi-notice');
    const key = 'tasmi:{{ $portalUser->id }}:';
    modal.querySelector('button').onclick = () => modal.close();
    modal.onclose = () => localStorage.setItem(key + modal.dataset.latest, Date.now() + 1800000);
    async function refresh() {
        if (document.hidden || document.querySelector('dialog[open]')) return;
        try {
            const response = await fetch(@json(route('guru.tasmi.notice')), {headers: {Accept: 'application/json'}});
            if (!response.ok) return;
            const {count, latest} = await response.json();
            if (!count || latest <= @json($seenThrough ?? 0) || Number(localStorage.getItem(key + latest)) > Date.now()) return;
            modal.dataset.latest = latest;
            modal.querySelector('p').textContent = count + ' pengajuan menunggu ujian.';
            modal.showModal();
        } catch {}
    }
    refresh();
    setInterval(refresh, 30000);
})();
</script>
