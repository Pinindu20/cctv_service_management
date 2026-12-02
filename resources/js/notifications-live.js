const POLL_INTERVAL_MS = 10000;
const SEEN_STORAGE_KEY = 'nw_seen_notification_ids';

function dispatchToast(variant, title, message) {
    window.dispatchEvent(new CustomEvent('toast', {
        detail: { variant, title, message },
    }));
}

function getSeenIds() {
    try {
        const raw = sessionStorage.getItem(SEEN_STORAGE_KEY);
        const parsed = raw ? JSON.parse(raw) : null;
        return Array.isArray(parsed) ? new Set(parsed) : null;
    } catch {
        return null;
    }
}

function saveSeenIds(ids) {
    try {
        sessionStorage.setItem(SEEN_STORAGE_KEY, JSON.stringify(Array.from(ids).slice(0, 50)));
    } catch {
        // Ignore storage quota errors
    }
}

function updateUnreadBadges(count) {
    const safeCount = Math.max(0, Number(count) || 0);
    document.querySelectorAll('[data-unread-badge]').forEach((badge) => {
        badge.textContent = String(safeCount);
        badge.classList.toggle('hidden', safeCount <= 0);
    });

    const bellMarkAll = document.querySelector('[data-bell-mark-all]');
    if (bellMarkAll) {
        bellMarkAll.classList.toggle('hidden', safeCount <= 0);
    }
}

function updateOpenJobsBadges(count) {
    if (count === null || count === undefined) return;
    const safeCount = Math.max(0, Number(count) || 0);
    document.querySelectorAll('[data-open-jobs-badge]').forEach((badge) => {
        badge.textContent = String(safeCount);
        badge.classList.toggle('hidden', safeCount <= 0);
    });
}

function markRowAsReadInDom(notificationId) {
    const row = document.querySelector(`[data-notification-row="${CSS.escape(notificationId)}"]`);
    if (!row) return;

    row.dataset.unread = '0';
    row.classList.remove('bg-brand-50/40');
    row.querySelector('[data-unread-pill]')?.remove();
    row.querySelector('[data-notification-read-form]')?.remove();
}

function markAllRowsAsReadInDom() {
    document.querySelectorAll('[data-notification-row]').forEach((row) => {
        row.dataset.unread = '0';
        row.classList.remove('bg-brand-50/40');
        row.querySelector('[data-unread-pill]')?.remove();
        row.querySelector('[data-notification-read-form]')?.remove();
    });
}

async function markReadAndNavigate(id, readUrl, targetUrl, isUnread) {
    if (isUnread && readUrl) {
        try {
            const response = await window.axios.patch(readUrl, {}, {
                headers: { Accept: 'application/json' },
            });
            updateUnreadBadges(response?.data?.unread_count ?? 0);
            markRowAsReadInDom(id);
        } catch {
            // Continue navigation even if mark-read request fails transiently
        }
    }

    const bellRoot = document.getElementById('nw-live-bell-root');
    if (bellRoot?._x_dataStack?.[0]) {
        bellRoot._x_dataStack[0].open = false;
    }

    if (targetUrl) {
        if (typeof window.nwAjaxNavigate === 'function') {
            await window.nwAjaxNavigate(targetUrl);
        } else {
            window.location.href = targetUrl;
        }
    }
}

function renderBellList(items, onMarkRead, onTouchNotification) {
    const listEl = document.getElementById('nw-bell-list');
    if (!listEl) return;

    listEl.innerHTML = '';

    if (!Array.isArray(items) || items.length === 0) {
        const empty = document.createElement('div');
        empty.className = 'px-4 py-6 text-center text-xs text-slate-400';
        empty.textContent = 'No notifications yet.';
        listEl.appendChild(empty);
        return;
    }

    const fallbackIndexUrl = document.body?.dataset?.notificationsIndexUrl || null;

    items.slice(0, 10).forEach((item) => {
        const destination = item.target_url || fallbackIndexUrl;
        const row = document.createElement('div');
        row.className = `px-4 py-3 flex items-start justify-between gap-3 transition-colors ${
            item.is_unread ? 'bg-brand-50/50 hover:bg-brand-50/80' : 'bg-white hover:bg-slate-50/80'
        } ${destination ? 'cursor-pointer' : ''}`;

        const content = document.createElement('div');
        content.className = 'min-w-0 flex-1';

        const header = document.createElement('div');
        header.className = 'flex items-center gap-1.5';

        if (item.is_unread) {
            const dot = document.createElement('span');
            dot.className = 'w-2 h-2 rounded-full bg-brand-600 shrink-0';
            header.appendChild(dot);
        }

        const titleEl = document.createElement('p');
        titleEl.className = `text-xs font-semibold truncate ${destination ? 'text-navy-900 group-hover:text-brand-600' : 'text-navy-900'}`;
        titleEl.textContent = item.title || 'Notification';
        header.appendChild(titleEl);

        const msg = document.createElement('p');
        msg.className = 'text-[11px] text-slate-600 mt-0.5 line-clamp-2';
        msg.textContent = item.message || '';

        const time = document.createElement('p');
        time.className = 'text-[10px] text-slate-400 mt-1';
        time.textContent = item.created_at_human || item.created_at_formatted || '';

        content.appendChild(header);
        if (item.message) content.appendChild(msg);
        content.appendChild(time);

        row.appendChild(content);

        if (destination) {
            row.addEventListener('click', (e) => {
                if (e.target.closest('[data-bell-read-only]')) return;
                e.preventDefault();
                onTouchNotification(item.id, item.read_url, destination, item.is_unread);
            });
        }

        if (item.is_unread && item.read_url) {
            const btn = document.createElement('button');
            btn.type = 'button';
            btn.dataset.bellReadOnly = 'true';
            btn.className = 'shrink-0 px-2 py-1 rounded-md border border-slate-200 bg-white text-[11px] font-medium text-slate-600 hover:text-brand-700 hover:border-brand-300 cursor-pointer';
            btn.textContent = 'Read';
            btn.addEventListener('click', (e) => {
                e.stopPropagation();
                onMarkRead(item.id, item.read_url, btn);
            });
            row.appendChild(btn);
        }

        listEl.appendChild(row);
    });
}

async function syncNotificationsPageContainerIfNeeded(items) {
    const container = document.getElementById('nw-notifications-page-container');
    if (!container) return;

    const params = new URLSearchParams(window.location.search);
    const page = Number(params.get('page') || '1');
    if (page > 1) return;

    const currentIds = new Set(
        Array.from(container.querySelectorAll('[data-notification-row]')).map((el) => el.dataset.notificationRow)
    );

    const hasNewRow = items.some((item) => !currentIds.has(String(item.id)));
    if (!hasNewRow) return;

    try {
        const res = await fetch(window.location.href, {
            headers: { 'X-Requested-With': 'XMLHttpRequest', Accept: 'text/html' },
            credentials: 'same-origin',
        });
        if (!res.ok) return;

        const html = await res.text();
        const doc = new DOMParser().parseFromString(html, 'text/html');
        const nextContainer = doc.getElementById('nw-notifications-page-container');
        if (nextContainer) {
            container.innerHTML = nextContainer.innerHTML;
        }
        const nextHeaderActions = doc.getElementById('nw-header-actions');
        const curHeaderActions = document.getElementById('nw-header-actions');
        if (nextHeaderActions && curHeaderActions) {
            curHeaderActions.innerHTML = nextHeaderActions.innerHTML;
        }
        window.renderLucideIcons?.();
    } catch {
        // Silent retry on next poll
    }
}

async function syncTechnicianQueueIfNeeded(prevOpenCount, nextOpenCount) {
    if (nextOpenCount === null || nextOpenCount === undefined) return;
    if (prevOpenCount === null || prevOpenCount === nextOpenCount) return;

    const queueEl = document.getElementById('nw-technician-queue');
    if (!queueEl) return;

    try {
        const res = await fetch(window.location.href, {
            headers: { 'X-Requested-With': 'XMLHttpRequest', Accept: 'text/html' },
            credentials: 'same-origin',
        });
        if (!res.ok) return;

        const html = await res.text();
        const doc = new DOMParser().parseFromString(html, 'text/html');
        const nextQueue = doc.getElementById('nw-technician-queue');
        if (nextQueue) {
            queueEl.innerHTML = nextQueue.innerHTML;
            window.renderLucideIcons?.();
        }
    } catch {
        // Keep current DOM on transient network issue
    }
}

function initLiveNotifications() {
    const feedUrl = document.body?.dataset?.notificationsFeedUrl;
    const readAllUrl = document.body?.dataset?.notificationsReadAllUrl;
    if (!feedUrl) return;

    let latestItems = [];
    let isFetching = false;
    let lastOpenJobsCount = null;

    const initialBadge = document.querySelector('[data-open-jobs-badge]');
    if (initialBadge) {
        lastOpenJobsCount = Number(initialBadge.textContent.trim() || '0');
    }

    const markSingleRead = async (id, url, triggerBtn = null) => {
        if (triggerBtn) triggerBtn.disabled = true;
        try {
            const response = await window.axios.patch(url, {}, {
                headers: { Accept: 'application/json' },
            });
            const data = response?.data || {};
            updateUnreadBadges(data.unread_count ?? 0);
            markRowAsReadInDom(id);
            latestItems = latestItems.map((item) => (
                String(item.id) === String(id) ? { ...item, is_unread: false } : item
            ));
            renderBellList(latestItems, markSingleRead, touchNotification);
            dispatchToast('success', 'Success', data.message || 'Notification marked as read.');
        } catch {
            if (triggerBtn) triggerBtn.disabled = false;
            dispatchToast('danger', 'Error', 'Unable to mark notification as read.');
        }
    };

    const touchNotification = async (id, readUrl, targetUrl, isUnread) => {
        latestItems = latestItems.map((item) => (
            String(item.id) === String(id) ? { ...item, is_unread: false } : item
        ));
        await markReadAndNavigate(id, readUrl, targetUrl, isUnread);
        renderBellList(latestItems, markSingleRead, touchNotification);
    };

    const markAllRead = async (url = readAllUrl, triggerBtn = null) => {
        if (!url) return;
        if (triggerBtn) triggerBtn.disabled = true;
        try {
            const response = await window.axios.post(url, {}, {
                headers: { Accept: 'application/json' },
            });
            const data = response?.data || {};
            updateUnreadBadges(0);
            markAllRowsAsReadInDom();
            latestItems = latestItems.map((item) => ({ ...item, is_unread: false }));
            renderBellList(latestItems, markSingleRead, touchNotification);
            dispatchToast('success', 'Success', data.message || 'All notifications marked as read.');
        } catch {
            if (triggerBtn) triggerBtn.disabled = false;
            dispatchToast('danger', 'Error', 'Unable to mark all notifications as read.');
        }
    };

    const refresh = async () => {
        if (isFetching) return;
        isFetching = true;
        try {
            const response = await window.axios.get(feedUrl, {
                headers: { Accept: 'application/json' },
            });
            const data = response?.data;
            if (!data) return;

            const items = Array.isArray(data.notifications) ? data.notifications : [];
            latestItems = items;
            updateUnreadBadges(data.unread_count ?? 0);

            if (data.open_jobs_count !== null && data.open_jobs_count !== undefined) {
                const prevCount = lastOpenJobsCount;
                lastOpenJobsCount = Number(data.open_jobs_count);
                updateOpenJobsBadges(lastOpenJobsCount);
                await syncTechnicianQueueIfNeeded(prevCount, lastOpenJobsCount);
            }

            renderBellList(items, markSingleRead, touchNotification);

            const seen = getSeenIds();
            const incomingIds = new Set(items.map((item) => String(item.id)));

            if (seen === null) {
                saveSeenIds(incomingIds);
            } else {
                const newlyArrivedUnread = items.filter(
                    (item) => item.is_unread && !seen.has(String(item.id))
                );
                if (newlyArrivedUnread.length > 0) {
                    newlyArrivedUnread.slice(0, 3).forEach((item) => {
                        dispatchToast('info', item.title || 'New Notification', item.message || 'You have a new update.');
                    });
                    newlyArrivedUnread.forEach((item) => seen.add(String(item.id)));
                    saveSeenIds(seen);
                }
            }

            await syncNotificationsPageContainerIfNeeded(items);
        } catch {
            // Keep polling quietly on transient errors
        } finally {
            isFetching = false;
        }
    };

    window.nwNotifications = {
        refresh,
        markSingleRead,
        markAllRead,
    };

    // Header Bell "Mark all read"
    document.addEventListener('click', (e) => {
        const bellMarkAll = e.target.closest('[data-bell-mark-all]');
        if (bellMarkAll) {
            e.preventDefault();
            markAllRead(readAllUrl, bellMarkAll);
            return;
        }

        // Clicking a notification row on any Notifications Index page marks read + navigates
        const row = e.target.closest('[data-notification-row][data-target-url]');
        if (row && !e.target.closest('[data-notification-read-form], button, a')) {
            const targetUrl = row.dataset.targetUrl;
            const id = row.dataset.notificationRow;
            const readUrl = row.dataset.readUrl;
            const isUnread = row.dataset.unread === '1';
            if (targetUrl) {
                e.preventDefault();
                touchNotification(id, readUrl, targetUrl, isUnread);
            }
        }
    });

    // Delegated AJAX handlers for Notifications index pages (Admin, Customer, Technician)
    document.addEventListener('submit', async (e) => {
        const readForm = e.target.closest('[data-notification-read-form]');
        if (readForm) {
            e.preventDefault();
            e.stopImmediatePropagation();
            const id = readForm.dataset.notificationReadForm;
            const btn = readForm.querySelector('button[type="submit"]');
            await markSingleRead(id, readForm.action, btn);
            return;
        }

        const readAllForm = e.target.closest('[data-notification-read-all-form]');
        if (readAllForm) {
            e.preventDefault();
            e.stopImmediatePropagation();
            const btn = readAllForm.querySelector('button[type="submit"]');
            await markAllRead(readAllForm.action, btn);
            if (btn) btn.disabled = false;
            return;
        }

        const broadcastForm = e.target.closest('[data-admin-broadcast-form]');
        if (broadcastForm) {
            e.preventDefault();
            e.stopImmediatePropagation();
            const btn = broadcastForm.querySelector('button[type="submit"]');
            const originalHtml = btn ? btn.innerHTML : '';
            if (btn) {
                btn.disabled = true;
                btn.textContent = 'Sending...';
            }

            try {
                const formData = new FormData(broadcastForm);
                const response = await window.axios.post(broadcastForm.action, formData, {
                    headers: { Accept: 'application/json' },
                });
                broadcastForm.reset();
                window.initSearchableSelects?.(broadcastForm);
                dispatchToast('success', 'Broadcast Sent', response?.data?.message || 'Message dispatched.');
                refresh();
            } catch (err) {
                const errors = err?.response?.data?.errors;
                const firstErr = errors ? Object.values(errors).flat()[0] : null;
                dispatchToast('danger', 'Failed to Send', firstErr || err?.response?.data?.message || 'Please check the form fields.');
            } finally {
                if (btn) {
                    btn.disabled = false;
                    btn.innerHTML = originalHtml;
                }
            }
        }
    }, true);

    refresh();

    setInterval(() => {
        if (!document.hidden) {
            refresh();
        }
    }, POLL_INTERVAL_MS);

    document.addEventListener('visibilitychange', () => {
        if (!document.hidden) {
            refresh();
        }
    });
}

document.addEventListener('DOMContentLoaded', initLiveNotifications);
