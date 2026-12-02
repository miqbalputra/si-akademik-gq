const content = document.querySelector('[data-pkbm-content]');
const statusMessage = document.querySelector('[data-pkbm-status]');
let refreshing = false;

async function refreshGrades() {
    if (!content || refreshing || document.hidden) return;
    refreshing = true;

    try {
        const response = await fetch(window.location.href, { cache: 'no-store' });
        if (response.redirected) {
            content.hidden = true;
            window.location.replace(response.url);
            return;
        }
        if ([403, 404, 419].includes(response.status)) {
            content.hidden = true;
            window.location.reload();
            return;
        }
        if (!response.ok) throw new Error('Could not refresh grades');

        const page = new DOMParser().parseFromString(await response.text(), 'text/html');
        const updatedContent = page.querySelector('[data-pkbm-content]');
        if (!updatedContent) {
            content.hidden = true;
            window.location.reload();
            return;
        }

        if (content.innerHTML !== updatedContent.innerHTML) {
            const previous = [...content.querySelectorAll('.table-scroll, a')];
            const focused = previous.indexOf(document.activeElement);
            const scrollPositions = previous.map((element) => element.scrollLeft);
            content.replaceChildren(...updatedContent.childNodes);
            const current = [...content.querySelectorAll('.table-scroll, a')];
            current.forEach((element, index) => {
                if (element.classList.contains('table-scroll')) element.scrollLeft = scrollPositions[index] ?? 0;
            });
            current[focused]?.focus({ preventScroll: true });
        }
        statusMessage.textContent = '';
    } catch {
        statusMessage.textContent = 'Pembaruan tertunda. Portal akan mencoba lagi saat koneksi tersedia.';
    } finally {
        refreshing = false;
    }
}

window.setInterval(refreshGrades, 30_000);
document.addEventListener('visibilitychange', refreshGrades);
window.addEventListener('pagehide', () => { if (content) content.hidden = true; });
window.addEventListener('pageshow', (event) => { if (event.persisted) window.location.reload(); });
