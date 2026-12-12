function dispatchToast(variant, title, message) {
    window.dispatchEvent(new CustomEvent('toast', {
        detail: { variant, title, message },
    }));
}

function setSubmittingState(form, submitter, isLoading) {
    const btn = submitter && form.contains(submitter)
        ? submitter
        : form.querySelector('button[type="submit"], input[type="submit"]');

    if (!btn) return () => {};

    if (isLoading) {
        const prevDisabled = btn.disabled;
        const prevOpacity = btn.style.opacity;
        btn.disabled = true;
        btn.style.opacity = '0.7';
        btn.setAttribute('aria-busy', 'true');

        return () => {
            if (document.body.contains(btn)) {
                btn.disabled = prevDisabled;
                btn.style.opacity = prevOpacity;
                btn.removeAttribute('aria-busy');
            }
        };
    }

    return () => {};
}

function emitToastsFromDocument(doc) {
    let emitted = false;
    const toasterEl = doc.querySelector('[data-ajax-toasts]');
    if (toasterEl?.dataset?.ajaxToasts) {
        try {
            const list = JSON.parse(toasterEl.dataset.ajaxToasts);
            if (Array.isArray(list)) {
                list.forEach((item, idx) => {
                    if (!item?.message) return;
                    emitted = true;
                    setTimeout(() => {
                        dispatchToast(item.variant || 'info', item.title || 'Notice', item.message);
                    }, idx * 100);
                });
            }
        } catch {
            // Ignore malformed toast payload
        }
    }

    const mainEl = doc.getElementById('nw-main-content');
    if (!emitted && mainEl?.dataset?.ajaxHasErrors === '1') {
        dispatchToast('danger', 'Validation Error', 'Please review the highlighted fields and try again.');
    }
}

function syncSidebarActiveState(doc) {
    const currentNav = document.querySelector('aside nav');
    const nextNav = doc.querySelector('aside nav');
    if (!currentNav || !nextNav) return;

    const nextLinks = new Map();
    nextNav.querySelectorAll('a[href]').forEach((a) => {
        nextLinks.set(a.getAttribute('href'), a.className);
    });

    currentNav.querySelectorAll('a[href]').forEach((a) => {
        const nextClass = nextLinks.get(a.getAttribute('href'));
        if (nextClass) {
            a.className = nextClass;
        }
    });
}

function syncHeaderTitle(doc) {
    const currentHeaderTitle = document.querySelector('header h1')?.parentElement;
    const nextHeaderTitle = doc.querySelector('header h1')?.parentElement;
    if (currentHeaderTitle && nextHeaderTitle) {
        currentHeaderTitle.innerHTML = nextHeaderTitle.innerHTML;
    }
}

function swapMainAndHeader(doc, targetUrl, options = {}) {
    const currentMain = document.getElementById('nw-main-content');
    const nextMain = doc.getElementById('nw-main-content');
    if (!currentMain || !nextMain) {
        window.location.href = targetUrl;
        return;
    }

    const currentPath = window.location.pathname;
    const nextPath = new URL(targetUrl, window.location.origin).pathname;
    const samePath = currentPath === nextPath;
    const prevScrollY = window.scrollY;

    const preservedNodes = new Map();
    if (samePath) {
        currentMain.querySelectorAll('[data-ajax-preserve][id]').forEach((el) => {
            preservedNodes.set(el.id, el);
        });
    }

    currentMain.innerHTML = nextMain.innerHTML;
    currentMain.dataset.ajaxHasErrors = nextMain.dataset.ajaxHasErrors || '0';
    currentMain.dataset.pageScope = nextMain.dataset.pageScope || '';
    currentMain.dataset.pageEntityId = nextMain.dataset.pageEntityId || '';
    currentMain.dataset.pageIsForm = nextMain.dataset.pageIsForm || '0';
    currentMain.dataset.pageLivewire = nextMain.dataset.pageLivewire || '';

    if (samePath && preservedNodes.size > 0) {
        preservedNodes.forEach((oldNode, id) => {
            const placeholder = currentMain.querySelector(`#${CSS.escape(id)}`);
            if (placeholder && placeholder.parentNode) {
                placeholder.parentNode.replaceChild(oldNode, placeholder);
            }
        });
    }

    const currentHeaderActions = document.getElementById('nw-header-actions');
    const nextHeaderActions = doc.getElementById('nw-header-actions');
    if (currentHeaderActions && nextHeaderActions) {
        currentHeaderActions.innerHTML = nextHeaderActions.innerHTML;
    }

    syncHeaderTitle(doc);
    syncSidebarActiveState(doc);

    if (doc.title) {
        document.title = doc.title;
    }

    if (!options.skipHistory && targetUrl && targetUrl !== window.location.href) {
        window.history.pushState({ nwAjax: true }, '', targetUrl);
    }

    if (options.preserveScroll || samePath) {
        window.scrollTo({ top: prevScrollY, behavior: 'instant' });
    } else {
        window.scrollTo({ top: 0, behavior: 'instant' });
    }

    window.renderLucideIcons?.();
    window.initSearchableSelects?.(currentMain);
    window.initWorksiteMapPickers?.();
    window.initLiveTrackingMaps?.();
    window.dispatchEvent(new CustomEvent('nw:page-swapped', { detail: { url: targetUrl } }));
}

async function ajaxNavigate(url, options = {}) {
    if (!url) return;

    try {
        const response = await fetch(url, {
            method: 'GET',
            headers: {
                'X-Requested-With': 'XMLHttpRequest',
                Accept: 'text/html, application/xhtml+xml',
            },
            credentials: 'same-origin',
        });

        const finalUrl = response.url || url;
        const finalPath = new URL(finalUrl, window.location.origin).pathname;
        if (finalPath === '/login' || !response.ok) {
            window.location.href = finalUrl;
            return;
        }

        const contentType = response.headers.get('content-type') || '';
        if (!contentType.includes('text/html')) {
            window.location.href = finalUrl;
            return;
        }

        const html = await response.text();
        const doc = new DOMParser().parseFromString(html, 'text/html');
        swapMainAndHeader(doc, finalUrl, options);
        emitToastsFromDocument(doc);
    } catch {
        window.location.href = url;
    }
}

window.nwAjaxNavigate = ajaxNavigate;

let isSilentRefreshInFlight = false;

async function ajaxRefreshCurrentPage() {
    if (isSilentRefreshInFlight) return;
    isSilentRefreshInFlight = true;

    try {
        const response = await fetch(window.location.href, {
            method: 'GET',
            headers: {
                'X-Requested-With': 'XMLHttpRequest',
                Accept: 'text/html, application/xhtml+xml',
            },
            credentials: 'same-origin',
        });

        const finalUrl = response.url || window.location.href;
        const finalPath = new URL(finalUrl, window.location.origin).pathname;
        if (finalPath === '/login' || !response.ok) {
            return;
        }

        const contentType = response.headers.get('content-type') || '';
        if (!contentType.includes('text/html')) {
            return;
        }

        const html = await response.text();
        const doc = new DOMParser().parseFromString(html, 'text/html');
        swapMainAndHeader(doc, finalUrl, { skipHistory: true, preserveScroll: true });
    } catch {
        // Ignore transient network errors on background WebSocket refresh
    } finally {
        isSilentRefreshInFlight = false;
    }
}

window.nwAjaxRefreshCurrentPage = ajaxRefreshCurrentPage;

function shouldInterceptPostForm(form, event) {
    if (event.defaultPrevented) return false;
    if (!form || form.dataset.noAjax !== undefined) return false;

    const mainEl = document.getElementById('nw-main-content');
    const headerActionsEl = document.getElementById('nw-header-actions');
    if (!mainEl?.contains(form) && !headerActionsEl?.contains(form)) return false;

    const attrNames = form.getAttributeNames();
    if (attrNames.some((n) => n.startsWith('wire:') || n.startsWith('x-on:submit'))) return false;
    if (
        form.hasAttribute('data-notification-read-form') ||
        form.hasAttribute('data-notification-read-all-form') ||
        form.hasAttribute('data-admin-broadcast-form')
    ) {
        return false;
    }

    const method = (form.getAttribute('method') || 'GET').toUpperCase();
    return method !== 'GET';
}

function shouldInterceptGetForm(form, event) {
    if (event.defaultPrevented) return false;
    if (!form || form.dataset.noAjax !== undefined) return false;
    const method = (form.getAttribute('method') || 'GET').toUpperCase();
    if (method !== 'GET') return false;

    return form.hasAttribute('data-ajax-get') || Boolean(form.closest('[data-ajax-links]'));
}

function shouldInterceptLink(link, event) {
    if (!link) return false;
    if (event.defaultPrevented || event.button !== 0) return false;
    if (event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) return false;
    if (link.hasAttribute('download') || link.dataset.noAjax !== undefined) return false;
    if (link.target && link.target !== '_self') return false;

    const href = link.getAttribute('href');
    if (!href || href.startsWith('#') || href.startsWith('javascript:') || href.startsWith('mailto:') || href.startsWith('tel:')) {
        return false;
    }

    let url;
    try {
        url = new URL(href, window.location.origin);
    } catch {
        return false;
    }

    if (url.origin !== window.location.origin) return false;
    if (/\/(pdf|download|export|photos)\b/i.test(url.pathname)) return false;

    return Boolean(link.closest('[data-ajax-links]'));
}

function initAjaxActions() {
    document.addEventListener('submit', async (event) => {
        const form = event.target;
        if (!(form instanceof HTMLFormElement)) return;

        if (shouldInterceptGetForm(form, event)) {
            event.preventDefault();
            const actionUrl = new URL(form.getAttribute('action') || window.location.href, window.location.origin);
            const params = new URLSearchParams(new FormData(form));
            actionUrl.search = params.toString();

            const restoreBtn = setSubmittingState(form, event.submitter, true);
            try {
                await ajaxNavigate(actionUrl.toString());
            } finally {
                restoreBtn();
            }
            return;
        }

        if (!shouldInterceptPostForm(form, event)) return;

        event.preventDefault();

        const restoreBtn = setSubmittingState(form, event.submitter, true);

        try {
            const formData = new FormData(form);
            if (event.submitter?.name) {
                formData.append(event.submitter.name, event.submitter.value || '');
            }

            const headers = {
                'X-Requested-With': 'XMLHttpRequest',
                Accept: 'text/html, application/xhtml+xml, application/json',
            };
            const socketId = window.Echo?.socketId?.();
            if (socketId) {
                headers['X-Socket-ID'] = socketId;
            }

            const response = await fetch(form.action, {
                method: 'POST',
                body: formData,
                headers,
                credentials: 'same-origin',
            });

            if (response.status === 419) {
                window.location.reload();
                return;
            }

            const finalUrl = response.url || window.location.href;
            const finalPath = new URL(finalUrl, window.location.origin).pathname;
            if (finalPath === '/login') {
                window.location.href = finalUrl;
                return;
            }

            const contentType = response.headers.get('content-type') || '';

            if (contentType.includes('application/json')) {
                const json = await response.json();
                if (!response.ok) {
                    const firstErr = json?.errors ? Object.values(json.errors).flat()[0] : null;
                    dispatchToast('danger', 'Error', firstErr || json?.message || 'Action failed.');
                    return;
                }
                dispatchToast('success', 'Success', json?.message || 'Action completed.');
                return;
            }

            if (!contentType.includes('text/html')) {
                window.location.href = finalUrl;
                return;
            }

            const html = await response.text();
            const doc = new DOMParser().parseFromString(html, 'text/html');

            swapMainAndHeader(doc, finalUrl);
            emitToastsFromDocument(doc);
        } catch {
            dispatchToast('danger', 'Network Error', 'Unable to complete the request. Please try again.');
        } finally {
            restoreBtn();
        }
    });

    document.addEventListener('click', (event) => {
        const link = event.target.closest('a[href]');
        if (!shouldInterceptLink(link, event)) return;

        event.preventDefault();
        ajaxNavigate(link.href);
    });

    window.addEventListener('popstate', async (event) => {
        if (!event.state?.nwAjax) return;
        await ajaxNavigate(window.location.href, { skipHistory: true });
    });
}

document.addEventListener('DOMContentLoaded', initAjaxActions);
