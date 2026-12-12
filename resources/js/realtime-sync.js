const REFRESH_DEBOUNCE_MS = 350;

const SCOPE_ENTITY_KEYS = {
    complaints: 'complaint_id',
    visits: 'visit_id',
    reports: 'report_id',
    customers: 'customer_id',
    technicians: 'technician_id',
    worksites: 'worksite_id',
    assets: 'asset_id',
};

function isEditableElement(el) {
    if (!el || !(el instanceof HTMLElement)) return false;
    if (el.isContentEditable) return true;
    const tag = el.tagName;
    return tag === 'INPUT' || tag === 'TEXTAREA' || tag === 'SELECT';
}

function isModalCurrentlyOpen() {
    const modals = document.querySelectorAll('[role="dialog"], [x-data*="open"]');
    for (const el of modals) {
        if (el.id === 'nw-live-bell-root') continue;
        const alpineData = el._x_dataStack?.[0];
        if (alpineData && alpineData.open === true) {
            return true;
        }
    }
    return false;
}

function matchesCurrentPage(payload) {
    const mainEl = document.getElementById('nw-main-content');
    if (!mainEl) return { match: false, isLivewireDashboard: false };

    if (mainEl.dataset.pageIsForm === '1') {
        return { match: false, isLivewireDashboard: false };
    }

    const pageScope = mainEl.dataset.pageScope || '';
    if (!pageScope) {
        return { match: false, isLivewireDashboard: false };
    }

    const scopes = Array.isArray(payload?.scopes) ? payload.scopes : [];
    if (!scopes.includes(pageScope)) {
        return { match: false, isLivewireDashboard: false };
    }

    const pageEntityId = mainEl.dataset.pageEntityId || '';
    const entityKey = SCOPE_ENTITY_KEYS[pageScope];
    if (pageEntityId && entityKey && payload?.entities && payload.entities[entityKey] !== undefined && payload.entities[entityKey] !== null) {
        if (String(payload.entities[entityKey]) !== String(pageEntityId)) {
            return { match: false, isLivewireDashboard: false };
        }
    }

    return {
        match: true,
        isLivewireDashboard: mainEl.dataset.pageLivewire === 'admin.dashboard',
    };
}

function initRealtimePortalSync() {
    const userId = document.body?.dataset?.userId;
    const userRole = document.body?.dataset?.userRole || '';
    if (!userId || !window.Echo) return;

    let hasDirtyForm = false;
    let pendingRefresh = null;
    let debounceTimer = null;

    const executeRefresh = (isLivewireDashboard) => {
        if (isLivewireDashboard && window.Livewire?.dispatch) {
            window.Livewire.dispatch('reverb-dashboard-refresh');
            return;
        }
        window.nwAjaxRefreshCurrentPage?.();
    };

    const isUserBusy = () => {
        const mainEl = document.getElementById('nw-main-content');
        if (hasDirtyForm) return true;
        if (mainEl && isEditableElement(document.activeElement) && mainEl.contains(document.activeElement)) {
            return true;
        }
        return isModalCurrentlyOpen();
    };

    const scheduleRefresh = (isLivewireDashboard) => {
        if (debounceTimer) {
            clearTimeout(debounceTimer);
        }

        debounceTimer = setTimeout(() => {
            debounceTimer = null;
            if (isUserBusy()) {
                pendingRefresh = { isLivewireDashboard };
                return;
            }
            pendingRefresh = null;
            executeRefresh(isLivewireDashboard);
        }, REFRESH_DEBOUNCE_MS);
    };

    const flushPendingIfIdle = () => {
        if (!pendingRefresh || isUserBusy()) return;
        const next = pendingRefresh;
        pendingRefresh = null;
        scheduleRefresh(next.isLivewireDashboard);
    };

    const handleStateChanged = (payload) => {
        const result = matchesCurrentPage(payload);
        if (!result.match) return;
        scheduleRefresh(result.isLivewireDashboard);
    };

    document.addEventListener('input', (e) => {
        const mainEl = document.getElementById('nw-main-content');
        if (mainEl && e.target instanceof Node && mainEl.contains(e.target) && isEditableElement(e.target)) {
            hasDirtyForm = true;
        }
    });

    document.addEventListener('change', (e) => {
        const mainEl = document.getElementById('nw-main-content');
        if (mainEl && e.target instanceof Node && mainEl.contains(e.target) && isEditableElement(e.target)) {
            hasDirtyForm = true;
        }
    });

    document.addEventListener('focusout', () => {
        setTimeout(flushPendingIfIdle, 150);
    });

    document.addEventListener('submit', () => {
        hasDirtyForm = false;
        pendingRefresh = null;
    }, true);

    window.addEventListener('nw:page-swapped', () => {
        hasDirtyForm = false;
        pendingRefresh = null;
    });

    window.Echo.private(`App.Models.User.${userId}`)
        .listen('.portal.state.changed', handleStateChanged);

    if (userRole === 'admin') {
        window.Echo.private('admin.updates')
            .listen('.portal.state.changed', handleStateChanged);
    } else if (userRole === 'technician') {
        window.Echo.private('technicians.updates')
            .listen('.portal.state.changed', handleStateChanged);
    }
}

document.addEventListener('DOMContentLoaded', initRealtimePortalSync);
