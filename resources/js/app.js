import Chart from 'chart.js/auto';
import Alpine from 'alpinejs';
import { rppForm } from './rpp-form';
import './guru-navigation';
import { initDiniyyahScoreEditor } from './diniyyah-score-editor';
import { initDiniyyahLiveLedger } from './diniyyah-live-ledger';
import { liveUsers } from './live-users';

window.Chart = Chart;
window.Alpine = Alpine;
Alpine.data('liveUsers', liveUsers);
Alpine.data('rppForm', rppForm);
Alpine.start();

function syncChartTheme() {
    const styles = getComputedStyle(document.documentElement);
    const color = styles.getPropertyValue('--ui-muted').trim();
    const line = styles.getPropertyValue('--ui-line').trim();
    const surface = styles.getPropertyValue('--ui-surface').trim();
    const heading = styles.getPropertyValue('--ui-heading').trim();
    Chart.defaults.font.family = styles.getPropertyValue('--font-outfit').trim() || 'Outfit, sans-serif';
    Chart.defaults.font.size = 12;
    Chart.defaults.font.lineHeight = 1.5;
    Chart.defaults.color = color;
    Chart.defaults.borderColor = line;
    Object.assign(Chart.defaults.plugins.tooltip, { backgroundColor: surface, titleColor: heading, bodyColor: color, borderColor: line, borderWidth: 1 });

    Object.values(Chart.instances).forEach((chart) => {
        Object.values(chart.options.scales ?? {}).forEach((scale) => {
            if (scale.ticks) scale.ticks.color = color;
            if (scale.grid) scale.grid.color = line;
        });
        if (chart.options.plugins?.legend?.labels) chart.options.plugins.legend.labels.color = color;
        if (chart.options.plugins?.tooltip) Object.assign(chart.options.plugins.tooltip, { backgroundColor: surface, titleColor: heading, bodyColor: color, borderColor: line });
        chart.update('none');
    });
}

syncChartTheme();
// Canvas labels drawn before the local variable font loads need one redraw.
document.fonts?.ready.then(syncChartTheme);
window.addEventListener('gq-theme-changed', syncChartTheme);

const getCsrfToken = () => document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') ?? '';

function initTheme() {
    const root = document.documentElement;
    const storageKey = root.dataset.themeStorageKey ?? 'ruang-gq-theme-guest';
    let mode = root.classList.contains('dark') ? 'dark' : 'light';

    try {
        const savedMode = window.localStorage.getItem(storageKey);
        if (savedMode === 'light' || savedMode === 'dark') mode = savedMode;
        root.classList.toggle('dark', mode === 'dark');
    } catch (_) {}

    const persistAndNotify = () => {
        mode = root.classList.contains('dark') ? 'dark' : 'light';

        try {
            window.localStorage.setItem(storageKey, mode);
        } catch (_) {}

        document.querySelectorAll('[data-theme-toggle]').forEach((button) => {
            button.setAttribute('aria-pressed', String(mode === 'dark'));
            button.dataset.currentTheme = mode;
        });

        window.dispatchEvent(new CustomEvent('gq-theme-changed', { detail: { theme: mode } }));
    };

    document.querySelectorAll('[data-theme-toggle]').forEach((button) => {
        button.addEventListener('click', () => {
            root.classList.toggle('dark');
            persistAndNotify();
        });
    });

    new MutationObserver(() => {
        const currentMode = root.classList.contains('dark') ? 'dark' : 'light';
        if (currentMode !== mode) persistAndNotify();
    }).observe(root, { attributes: true, attributeFilter: ['class'] });

    persistAndNotify();
}

const PWA_INSTALL_SNOOZE_KEY = 'gq-edu-install-dismissed-until';
const PWA_INSTALLED_KEY = 'gq-edu-installed';
const PWA_INSTALL_SNOOZE_MS = 24 * 60 * 60 * 1000;

function isPwaStandalone() {
    return window.matchMedia?.('(display-mode: standalone)')?.matches
        || window.matchMedia?.('(display-mode: fullscreen)')?.matches
        || window.navigator.standalone === true
        || document.referrer.startsWith('android-app://');
}

function readPwaInstallSnooze() {
    try {
        return Number(window.localStorage.getItem(PWA_INSTALL_SNOOZE_KEY) ?? 0);
    } catch (_) {
        return 0;
    }
}

function writePwaInstallSnooze() {
    try {
        window.localStorage.setItem(PWA_INSTALL_SNOOZE_KEY, String(Date.now() + PWA_INSTALL_SNOOZE_MS));
    } catch (_) {
        // Private browsing can deny localStorage; the popup remains closable for this view.
    }
}

function clearPwaInstallSnooze() {
    try {
        window.localStorage.removeItem(PWA_INSTALL_SNOOZE_KEY);
    } catch (_) {}
}

function wasPwaInstalled() {
    try {
        return window.localStorage.getItem(PWA_INSTALLED_KEY) === '1';
    } catch (_) {
        return false;
    }
}

function rememberPwaInstalled() {
    try {
        window.localStorage.setItem(PWA_INSTALLED_KEY, '1');
    } catch (_) {}
}

function initPwaInstallPrompt() {
    const root = document.querySelector('[data-pwa-install-root]');
    if (!root || isPwaStandalone() || wasPwaInstalled()) return;

    const dialog = root.querySelector('[data-pwa-install-dialog]');
    const installAction = root.querySelector('[data-pwa-install-action]');
    const description = root.querySelector('[data-pwa-install-description]');
    const fallback = root.querySelector('[data-pwa-install-fallback]');
    const closeButtons = [...root.querySelectorAll('[data-pwa-install-close]')];
    const defaultDescription = description?.textContent?.trim() ?? '';
    const snoozed = () => readPwaInstallSnooze() > Date.now();
    let deferredPrompt = null;
    let fallbackTimer = null;

    const focusable = () => [...dialog?.querySelectorAll(
        'button:not([disabled]), a[href], [tabindex]:not([tabindex="-1"])',
    ) ?? []];

    const hide = () => {
        root.hidden = true;
    };

    const show = (isFallback = false) => {
        if (snoozed() || isPwaStandalone()) return;

        root.hidden = false;
        if (fallback) fallback.hidden = !isFallback;
        if (installAction) installAction.hidden = isFallback;
        if (description && isFallback) {
            description.textContent = 'Browser ini belum menampilkan tombol instalasi otomatis. Anda tetap dapat memasang GQ Edu dari menu browser.';
        } else if (description) {
            description.textContent = defaultDescription;
        }
        window.requestAnimationFrame(() => (focusable()[0] ?? dialog)?.focus());
    };

    const close = () => {
        writePwaInstallSnooze();
        hide();
    };

    closeButtons.forEach((button) => button.addEventListener('click', close));

    dialog?.addEventListener('keydown', (event) => {
        if (event.key === 'Escape') {
            event.preventDefault();
            close();
            return;
        }
        if (event.key !== 'Tab') return;

        const elements = focusable();
        if (!elements.length) {
            event.preventDefault();
            dialog.focus();
            return;
        }
        const first = elements[0];
        const last = elements[elements.length - 1];
        if (event.shiftKey && document.activeElement === first) {
            event.preventDefault();
            last.focus();
        } else if (!event.shiftKey && document.activeElement === last) {
            event.preventDefault();
            first.focus();
        }
    });

    installAction?.addEventListener('click', async () => {
        if (!deferredPrompt) {
            show(true);
            return;
        }

        installAction.disabled = true;
        try {
            await deferredPrompt.prompt();
            const choice = await deferredPrompt.userChoice;
            deferredPrompt = null;
            if (choice?.outcome !== 'accepted') close();
            else hide();
        } catch (_) {
            show(true);
        } finally {
            installAction.disabled = false;
        }
    });

    window.addEventListener('beforeinstallprompt', (event) => {
        event.preventDefault();
        deferredPrompt = event;
        if (fallbackTimer) window.clearTimeout(fallbackTimer);
        show(false);
    }, { once: false });

    window.addEventListener('appinstalled', () => {
        deferredPrompt = null;
        rememberPwaInstalled();
        clearPwaInstallSnooze();
        hide();
    }, { once: false });

    // Safari and browsers without beforeinstallprompt still receive a useful
    // install explanation instead of a dead button.
    if (!snoozed()) {
        fallbackTimer = window.setTimeout(() => {
            if (!deferredPrompt) show(true);
        }, 1200);
    }
}

function registerPwaServiceWorker() {
    if (!('serviceWorker' in navigator)) return;

    window.addEventListener('load', () => {
        navigator.serviceWorker.register('/sw.js', { scope: '/' }).catch(() => {});
    }, { once: true });
}

function initLearningMap() {
    const root = document.querySelector('[data-learning-map]');
    if (!root) return;

    const buttons = [...root.querySelectorAll('[data-learning-map-step]')];
    const title = root.querySelector('[data-learning-title]');
    const copy = root.querySelector('[data-learning-copy]');
    const label = root.querySelector('[data-learning-label]');
    const cta = root.querySelector('[data-learning-cta]');
    const notes = root.querySelectorAll('[data-learning-note]');

    const selectStage = (button, moveFocus = false) => {
        buttons.forEach((candidate) => candidate.setAttribute('aria-pressed', String(candidate === button)));

        if (label) label.textContent = button.dataset.label ?? '';
        if (title) title.textContent = button.dataset.title ?? '';
        if (copy) copy.textContent = button.dataset.copy ?? '';
        if (cta) {
            cta.textContent = button.dataset.cta ?? 'Masuk ke portal';
            cta.href = button.dataset.href ?? '/login';
        }

        const values = (button.dataset.notes ?? '').split('|');
        notes.forEach((note, index) => {
            const value = note.querySelector('strong');
            if (value && values[index]) value.textContent = values[index];
        });

        if (moveFocus) button.focus();
    };

    buttons.forEach((button, index) => {
        button.addEventListener('click', () => selectStage(button));
        button.addEventListener('keydown', (event) => {
            if (!['ArrowDown', 'ArrowRight', 'ArrowUp', 'ArrowLeft', 'Home', 'End'].includes(event.key)) return;
            event.preventDefault();
            let next = index;
            if (event.key === 'Home') next = 0;
            if (event.key === 'End') next = buttons.length - 1;
            if (event.key === 'ArrowDown' || event.key === 'ArrowRight') next = (index + 1) % buttons.length;
            if (event.key === 'ArrowUp' || event.key === 'ArrowLeft') next = (index - 1 + buttons.length) % buttons.length;
            selectStage(buttons[next], true);
        });
    });

    const selected = buttons.find((button) => button.getAttribute('aria-pressed') === 'true') ?? buttons[0];
    if (selected) selectStage(selected);
}

function initScrollSpy() {
    const links = [...document.querySelectorAll('[data-scroll-link]')];
    if (!links.length || !('IntersectionObserver' in window)) return;

    const sections = links
        .map((link) => document.querySelector(link.getAttribute('href')))
        .filter(Boolean);

    const observer = new IntersectionObserver((entries) => {
        const visible = entries
            .filter((entry) => entry.isIntersecting)
            .sort((a, b) => b.intersectionRatio - a.intersectionRatio)[0];
        if (!visible) return;

        links.forEach((link) => {
            const current = link.getAttribute('href') === `#${visible.target.id}`;
            link.toggleAttribute('aria-current', current);
        });
    }, { rootMargin: '-24% 0px -62% 0px', threshold: [0.1, 0.35, 0.65] });

    sections.forEach((section) => observer.observe(section));
}

function initPortalMenu() {
    document.querySelectorAll('[data-portal-menu]').forEach((menu) => {
        const summary = menu.querySelector('summary');
        const panel = menu.querySelector('[role="dialog"], [role="menu"]');

        menu.addEventListener('toggle', () => {
            summary?.setAttribute('aria-expanded', String(menu.open));
            if (!menu.open) return;

            document.querySelectorAll('[data-portal-menu]').forEach((otherMenu) => {
                if (otherMenu !== menu && otherMenu.open) otherMenu.open = false;
            });

            window.requestAnimationFrame(() => {
                panel?.querySelector('a, button, input, select, textarea, [tabindex]:not([tabindex="-1"])')?.focus();
            });
        });

        menu.addEventListener('keydown', (event) => {
            if (event.key !== 'Escape' || !menu.open) return;
            event.preventDefault();
            menu.open = false;
            summary?.focus();
        });

        document.addEventListener('click', (event) => {
            if (menu.open && !menu.contains(event.target)) menu.open = false;
        });
    });
}

function createNotificationElement(notification, readUrlTemplate, csrf) {
    const item = document.createElement('a');
    item.className = 'notification-item';
    item.href = notification.link_url || '#';
    item.dataset.notificationId = notification.id;

    const severity = {
        success: ['✓', 'bg-success-soft text-success-ink'],
        warning: ['!', 'bg-warning-soft text-warning-ink'],
        danger: ['!', 'bg-danger-soft text-danger-ink'],
        info: ['i', 'bg-info-soft text-info-ink'],
    }[notification.severity] ?? ['i', 'bg-surface-muted text-body'];

    const icon = document.createElement('span');
    icon.className = `flex h-8 w-8 shrink-0 items-center justify-center rounded-lg text-theme-xs font-medium ${severity[1]}`;
    icon.textContent = severity[0];

    const content = document.createElement('span');
    content.className = 'min-w-0 flex-1';
    const heading = document.createElement('span');
    heading.className = 'block text-theme-sm font-medium text-ink';
    heading.textContent = `${notification.title ?? 'Notifikasi'}${notification.batch_count > 1 ? ` ×${notification.batch_count}` : ''}`;
    const body = document.createElement('span');
    body.className = 'mt-1 block line-clamp-2 text-theme-sm text-muted';
    body.textContent = notification.body ?? '';
    const timestamp = document.createElement('span');
    timestamp.className = 'mt-1 block text-theme-xs text-muted';
    timestamp.textContent = notification.created_at ?? '';
    content.append(heading, body, timestamp);
    item.append(icon, content);

    if (notification.status === 'unread') {
        const unread = document.createElement('span');
        unread.className = 'mt-1 h-2 w-2 shrink-0 rounded-full bg-neon';
        unread.setAttribute('aria-label', 'Belum dibaca');
        item.append(unread);
    }

    item.addEventListener('click', () => {
        if (!notification.id) return;
        fetch(readUrlTemplate.replace('__ID__', notification.id), {
            method: 'POST',
            headers: { 'X-CSRF-TOKEN': csrf, Accept: 'application/json' },
        }).catch(() => {});
    });

    return item;
}

function initNotifications() {
    document.querySelectorAll('[data-notification-root]').forEach((root) => {
        const toggle = root.querySelector('[data-notification-toggle]');
        const panel = root.querySelector('[data-notification-panel]');
        const list = root.querySelector('[data-notification-list]');
        const markAll = root.querySelector('[data-notification-mark-all]');
        const badges = [...document.querySelectorAll('[data-notification-badge]')];
        const feedUrl = root.dataset.feedUrl;
        const readUrlTemplate = root.dataset.readUrlTemplate;
        const markAllUrl = root.dataset.markAllUrl;
        const csrf = getCsrfToken();
        const seenVersions = new Map();
        let notificationFeedInitialized = false;

        if (!toggle || !panel || !list || !feedUrl || !readUrlTemplate || !markAllUrl) return;

        const updateBadges = (count) => {
            badges.forEach((badge) => {
                badge.textContent = count > 99 ? '99+' : String(count);
                badge.classList.toggle('hidden', count < 1);
            });
        };

        const showGradeToast = (notification) => {
            let host = document.querySelector('[data-notification-toast-host]');
            if (!host) {
                host = document.createElement('div');
                host.dataset.notificationToastHost = '';
                host.setAttribute('role', 'status');
                host.setAttribute('aria-live', 'polite');
                host.style.cssText = 'position:fixed;top:5.25rem;right:1rem;z-index:1000;display:flex;flex-direction:column;gap:.75rem;width:min(24rem,calc(100vw - 2rem));';
                document.body.append(host);
            }

            const toast = document.createElement('section');
            toast.className = 'notification-dropdown p-4';
            toast.setAttribute('aria-label', notification.title || 'Pembaruan nilai');
            toast.style.position = 'relative';
            toast.style.width = '100%';

            const header = document.createElement('div');
            header.className = 'flex items-start justify-between gap-3';
            const title = document.createElement('p');
            title.className = 'text-theme-sm font-semibold text-heading';
            title.textContent = `${notification.title || 'Nilai diperbarui'}${notification.batch_count > 1 ? ` ×${notification.batch_count}` : ''}`;
            const dismiss = document.createElement('button');
            dismiss.type = 'button';
            dismiss.className = 'text-theme-xs text-muted underline';
            dismiss.textContent = 'Tutup';
            dismiss.setAttribute('aria-label', 'Tutup pemberitahuan nilai');
            dismiss.addEventListener('click', () => toast.remove());
            header.append(title, dismiss);

            const body = document.createElement('p');
            body.className = 'mt-2 text-theme-sm text-muted';
            body.textContent = notification.body || 'Nilai terbaru sudah tersedia di legger.';
            toast.append(header, body);

            if (notification.link_url) {
                const link = document.createElement('a');
                link.href = notification.link_url;
                link.className = 'mt-3 inline-flex text-theme-sm font-medium text-brand-ink underline dark:text-brand-300';
                link.textContent = 'Buka legger terbaru';
                link.addEventListener('click', () => {
                    if (notification.id) {
                        fetch(readUrlTemplate.replace('__ID__', notification.id), {
                            method: 'POST',
                            headers: { 'X-CSRF-TOKEN': csrf, Accept: 'application/json' },
                        }).catch(() => {});
                    }
                });
                toast.append(link);
            }

            host.prepend(toast);
            while (host.children.length > 3) host.lastElementChild?.remove();
            window.setTimeout(() => toast.remove(), 10000);
        };

        const render = (notifications) => {
            list.replaceChildren();
            if (!notifications.length) {
                const empty = document.createElement('p');
                empty.className = 'px-5 py-8 text-center text-theme-sm text-muted';
                empty.textContent = 'Tidak ada notifikasi baru.';
                list.append(empty);
                return;
            }
            notifications.forEach((notification) => list.append(createNotificationElement(notification, readUrlTemplate, csrf)));
        };

        const poll = async () => {
            try {
                const response = await fetch(feedUrl, { headers: { Accept: 'application/json' } });
                if (!response.ok) return;
                const payload = await response.json();
                updateBadges(payload.unread_count ?? 0);
                const notifications = payload.notifications ?? [];
                if (notificationFeedInitialized) {
                    const gradeUpdates = notifications.filter((notification) => {
                        if (!['diniyyah_score_updated', 'diniyyah_ledger_revision'].includes(notification.type)
                            || notification.status !== 'unread') return false;
                        const previousVersion = seenVersions.get(notification.id);
                        return previousVersion === undefined || (notification.batch_count ?? 1) > previousVersion;
                    });
                    if (gradeUpdates.length) showGradeToast(gradeUpdates[0]);
                }
                notifications.forEach((notification) => seenVersions.set(notification.id, notification.batch_count ?? 1));
                notificationFeedInitialized = true;
                render(notifications);
            } catch (_) {
                // The notification control remains usable if a transient request fails.
            }
        };

        const close = () => {
            panel.hidden = true;
            toggle.setAttribute('aria-expanded', 'false');
        };

        toggle.addEventListener('click', () => {
            const isOpen = !panel.hidden;
            panel.hidden = isOpen;
            toggle.setAttribute('aria-expanded', String(!isOpen));
            if (!isOpen) poll();
        });
        document.addEventListener('click', (event) => {
            if (!root.contains(event.target)) close();
        });
        document.addEventListener('keydown', (event) => {
            if (event.key === 'Escape' && !panel.hidden) {
                close();
                toggle.focus();
            }
        });
        markAll?.addEventListener('click', async () => {
            try {
                await fetch(markAllUrl, { method: 'POST', headers: { 'X-CSRF-TOKEN': csrf, Accept: 'application/json' } });
                await poll();
            } catch (_) {}
        });

        poll();
        window.setInterval(poll, 30000);
    });
}

function initJournalOverdueReminder() {
    document.querySelectorAll('[data-journal-overdue-reminder]').forEach((root) => {
        const modal = root.querySelector('[data-journal-overdue-modal]');
        const dialog = root.querySelector('[data-journal-overdue-dialog]');
        const banner = root.querySelector('[data-journal-overdue-banner]');
        const openButton = root.querySelector('[data-journal-overdue-open]');
        const snoozeButton = root.querySelector('[data-journal-overdue-snooze]');
        const error = root.querySelector('[data-journal-overdue-error]');
        const snoozedMessage = root.querySelector('[data-journal-overdue-snoozed]');
        const nextTime = root.querySelector('[data-journal-overdue-next-time]');
        const snoozeUrl = root.dataset.snoozeUrl;
        if (!modal || !dialog || !banner || !openButton || !snoozeButton || !snoozeUrl) return;

        const lockBackground = () => {
            document.body.classList.add('overflow-hidden');
            [...document.body.children]
                .filter((element) => element !== root && !element.hasAttribute('inert'))
                .forEach((element) => {
                    element.setAttribute('inert', '');
                    element.setAttribute('data-journal-overdue-inert', '');
                });
        };

        const unlockBackground = () => {
            document.body.classList.remove('overflow-hidden');
            [...document.body.children]
                .filter((element) => element.hasAttribute('data-journal-overdue-inert'))
                .forEach((element) => {
                    element.removeAttribute('inert');
                    element.removeAttribute('data-journal-overdue-inert');
                });
        };

        const focusable = () => [...dialog.querySelectorAll(
            'a[href], button:not([disabled]), input:not([disabled]), select:not([disabled]), textarea:not([disabled]), [tabindex]:not([tabindex="-1"])',
        )];

        const showModal = () => {
            banner.hidden = true;
            modal.hidden = false;
            lockBackground();

            window.requestAnimationFrame(() => {
                (focusable()[0] ?? dialog).focus();
            });
        };

        const showBanner = () => {
            modal.hidden = true;
            unlockBackground();
            banner.hidden = false;

            window.requestAnimationFrame(() => openButton.focus());
        };

        if (!modal.hidden) showModal();

        dialog.addEventListener('keydown', (event) => {
            if (event.key === 'Escape') {
                event.preventDefault();
                return;
            }

            if (event.key !== 'Tab') return;

            const elements = focusable();
            if (!elements.length) {
                event.preventDefault();
                dialog.focus();
                return;
            }

            const first = elements[0];
            const last = elements[elements.length - 1];
            if (event.shiftKey && document.activeElement === first) {
                event.preventDefault();
                last.focus();
            } else if (!event.shiftKey && document.activeElement === last) {
                event.preventDefault();
                first.focus();
            }
        });

        openButton.addEventListener('click', showModal);

        snoozeButton.addEventListener('click', async () => {
            snoozeButton.disabled = true;
            error?.classList.add('hidden');

            try {
                const response = await fetch(snoozeUrl, {
                    method: 'POST',
                    headers: {
                        'X-CSRF-TOKEN': getCsrfToken(),
                        Accept: 'application/json',
                    },
                });

                if (!response.ok) throw new Error('Gagal menyimpan penundaan pengingat.');

                const payload = await response.json();
                if (nextTime && snoozedMessage && payload.snoozed_until_label) {
                    nextTime.textContent = payload.snoozed_until_label;
                    snoozedMessage.hidden = false;
                }
                showBanner();
            } catch (_) {
                if (error) {
                    error.textContent = 'Penundaan belum tersimpan. Silakan coba lagi.';
                    error.classList.remove('hidden');
                }
            } finally {
                snoozeButton.disabled = false;
            }
        });
    });
}

function init() {
    initDiniyyahScoreEditor();
    initDiniyyahLiveLedger();
    initTheme();
    registerPwaServiceWorker();
    initPwaInstallPrompt();
    initLearningMap();
    initScrollSpy();
    initPortalMenu();
    initNotifications();
    initJournalOverdueReminder();
}

if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', init, { once: true });
} else {
    init();
}
