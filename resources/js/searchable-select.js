const activeInstances = new WeakMap();
let currentlyOpen = null;
let globalObserversReady = false;

const selectValueDesc = Object.getOwnPropertyDescriptor(HTMLSelectElement.prototype, 'value');
const selectIndexDesc = Object.getOwnPropertyDescriptor(HTMLSelectElement.prototype, 'selectedIndex');
const optionSelectedDesc = Object.getOwnPropertyDescriptor(HTMLOptionElement.prototype, 'selected');

const CHEVRON_SVG = `<svg class="w-4 h-4 text-slate-400 shrink-0 transition-transform duration-150" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m6 9 6 6 6-6"/></svg>`;
const SEARCH_SVG = `<svg class="w-3.5 h-3.5 text-slate-400 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="11" cy="11" r="8"/><path d="m21 21-4.3-4.3"/></svg>`;
const CHECK_SVG = `<svg class="w-3.5 h-3.5 text-brand-600 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M20 6 9 17l-5-5"/></svg>`;
const CLEAR_SVG = `<svg class="w-3.5 h-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M18 6 6 18"/><path d="m6 6 12 12"/></svg>`;

function getPlaceholderText(select) {
    if (select.dataset.placeholder) {
        return select.dataset.placeholder;
    }

    if (!select.multiple) {
        const emptyOpt = Array.from(select.options).find((opt) => opt.value === '');
        if (emptyOpt) {
            return emptyOpt.textContent.trim();
        }
        return 'Select an option...';
    }

    return 'Select options...';
}

function matchesQuery(text, query) {
    const trimmed = query.trim().toLowerCase();
    if (!trimmed) return true;
    const haystack = text.toLowerCase();
    return trimmed.split(/\s+/).every((token) => haystack.includes(token));
}

function isPlaceholderLike(option) {
    if (!option || option.value !== '') return false;
    const text = option.textContent.trim();
    return /^(select|choose)\b/i.test(text);
}

class SearchableSelect {
    constructor(select) {
        this.select = select;
        this.isOpen = false;
        this.activeIndex = -1;
        this.query = '';
        this.syncQueued = false;
        this.handlingInvalid = false;
        this.hasValidationError = false;
        this.instrumentedOptions = new WeakSet();
        this.renderedOptionButtons = [];

        this.isMultiple = select.multiple;
        this.isCompact = select.classList.contains('text-xs') || select.classList.contains('py-1.5');
        this.isSmallY = select.classList.contains('py-1.5');
        this.isFullWidth = select.classList.contains('w-full') || select.classList.contains('block');
        this.initialHasError = select.classList.contains('border-rose-400') || select.getAttribute('aria-invalid') === 'true';

        this.buildTrigger();
        this.buildPanel();
        this.attachNativeHooks();
        this.bindEvents();
        this.syncUI();
    }

    buildTrigger() {
        this.root = document.createElement('div');
        this.root.className = this.isFullWidth
            ? 'ss-root relative w-full'
            : 'ss-root relative inline-block min-w-[180px]';
        this.root.dataset.ssRoot = 'true';

        if (this.isMultiple) {
            this.trigger = document.createElement('div');
            this.trigger.setAttribute('role', 'combobox');
            this.trigger.tabIndex = 0;
        } else {
            this.trigger = document.createElement('button');
            this.trigger.type = 'button';
            this.trigger.setAttribute('role', 'combobox');
        }

        this.trigger.setAttribute('aria-haspopup', 'listbox');
        this.trigger.setAttribute('aria-expanded', 'false');

        this.valueContainer = document.createElement('span');
        this.valueContainer.className = this.isMultiple
            ? 'flex flex-wrap items-center gap-1 flex-1 min-w-0'
            : 'truncate flex-1 text-left';

        this.chevronWrap = document.createElement('span');
        this.chevronWrap.className = 'inline-flex items-center shrink-0';
        this.chevronWrap.innerHTML = CHEVRON_SVG;
        this.chevronIcon = this.chevronWrap.firstElementChild;

        this.trigger.appendChild(this.valueContainer);
        this.trigger.appendChild(this.chevronWrap);
        this.root.appendChild(this.trigger);

        this.select.classList.add('ss-native-select');
        this.select.tabIndex = -1;
        this.select.setAttribute('aria-hidden', 'true');
        this.select.insertAdjacentElement('afterend', this.root);

        this.applyTriggerClasses();
    }

    applyTriggerClasses() {
        const sizeClass = this.isCompact
            ? (this.isSmallY ? 'px-3 py-1.5 text-xs' : 'px-3 py-2 text-xs')
            : 'px-3.5 py-2 text-sm';

        const hasErr = this.initialHasError || this.hasValidationError;
        const borderClass = hasErr
            ? 'border-rose-400 focus:border-rose-500 focus:ring-rose-500/20'
            : 'border-slate-300 focus:border-brand-500 focus:ring-brand-500/20';

        const disabled = this.select.disabled;
        const stateClass = disabled
            ? 'bg-slate-100 text-slate-400 cursor-not-allowed'
            : 'bg-white text-slate-900 cursor-pointer hover:border-slate-400';

        const layoutClass = this.isMultiple
            ? 'min-h-[38px] items-center'
            : 'items-center';

        this.trigger.className = `ss-trigger w-full flex ${layoutClass} justify-between gap-2 rounded-lg border shadow-2xs transition-colors focus:outline-none focus:ring-2 ${sizeClass} ${borderClass} ${stateClass}`;

        if (!this.isMultiple) {
            this.trigger.disabled = disabled;
        } else {
            this.trigger.setAttribute('aria-disabled', disabled ? 'true' : 'false');
            this.trigger.tabIndex = disabled ? -1 : 0;
        }
    }

    buildPanel() {
        this.panel = document.createElement('div');
        this.panel.className = 'ss-panel fixed z-[100] bg-white rounded-xl border border-slate-200 shadow-xl ring-1 ring-slate-950/5 overflow-hidden flex flex-col';
        this.panel.dataset.ssPanel = 'true';

        // Sticky search header
        const searchBar = document.createElement('div');
        searchBar.className = 'p-2 border-b border-slate-100 bg-slate-50/80 flex items-center gap-2 shrink-0';

        const searchIconWrap = document.createElement('span');
        searchIconWrap.className = 'inline-flex items-center shrink-0';
        searchIconWrap.innerHTML = SEARCH_SVG;

        this.searchInput = document.createElement('input');
        this.searchInput.type = 'text';
        this.searchInput.autocomplete = 'off';
        this.searchInput.spellcheck = false;
        this.searchInput.placeholder = 'Search...';
        this.searchInput.setAttribute('aria-label', 'Search options');
        this.searchInput.className = `w-full bg-transparent text-slate-900 placeholder:text-slate-400 focus:outline-none ${this.isCompact ? 'text-xs' : 'text-sm'}`;

        this.clearSearchBtn = document.createElement('button');
        this.clearSearchBtn.type = 'button';
        this.clearSearchBtn.className = 'hidden p-0.5 rounded text-slate-400 hover:text-slate-600 cursor-pointer shrink-0';
        this.clearSearchBtn.setAttribute('aria-label', 'Clear search');
        this.clearSearchBtn.innerHTML = CLEAR_SVG;

        searchBar.appendChild(searchIconWrap);
        searchBar.appendChild(this.searchInput);
        searchBar.appendChild(this.clearSearchBtn);

        this.listbox = document.createElement('div');
        this.listbox.setAttribute('role', 'listbox');
        if (this.isMultiple) {
            this.listbox.setAttribute('aria-multiselectable', 'true');
        }
        this.listbox.className = 'overflow-y-auto py-1 divide-y divide-slate-50/0';
        this.listbox.style.maxHeight = '15rem';

        this.panel.appendChild(searchBar);
        this.panel.appendChild(this.listbox);

        if (this.isMultiple) {
            this.multiFooter = document.createElement('div');
            this.multiFooter.className = 'px-3 py-1.5 border-t border-slate-100 bg-slate-50/80 flex items-center justify-between gap-2 text-[11px] text-slate-500 shrink-0';

            this.multiCountLabel = document.createElement('span');

            const actions = document.createElement('div');
            actions.className = 'flex items-center gap-2.5';

            this.selectAllBtn = document.createElement('button');
            this.selectAllBtn.type = 'button';
            this.selectAllBtn.textContent = 'Select visible';
            this.selectAllBtn.className = 'font-medium text-brand-600 hover:text-brand-700 cursor-pointer';

            this.clearAllBtn = document.createElement('button');
            this.clearAllBtn.type = 'button';
            this.clearAllBtn.textContent = 'Clear all';
            this.clearAllBtn.className = 'font-medium text-slate-500 hover:text-slate-700 cursor-pointer';

            actions.appendChild(this.selectAllBtn);
            actions.appendChild(this.clearAllBtn);

            this.multiFooter.appendChild(this.multiCountLabel);
            this.multiFooter.appendChild(actions);
            this.panel.appendChild(this.multiFooter);
        }
    }

    attachNativeHooks() {
        const self = this;

        if (selectValueDesc) {
            Object.defineProperty(this.select, 'value', {
                configurable: true,
                get() {
                    return selectValueDesc.get.call(this);
                },
                set(val) {
                    selectValueDesc.set.call(this, val);
                    self.scheduleSync();
                },
            });
        }

        if (selectIndexDesc) {
            Object.defineProperty(this.select, 'selectedIndex', {
                configurable: true,
                get() {
                    return selectIndexDesc.get.call(this);
                },
                set(idx) {
                    selectIndexDesc.set.call(this, idx);
                    self.scheduleSync();
                },
            });
        }

        this.instrumentAllOptions();

        this.observer = new MutationObserver((mutations) => {
            let needsInstrument = false;
            for (const m of mutations) {
                if (m.type === 'childList' && m.addedNodes.length > 0) {
                    needsInstrument = true;
                    break;
                }
            }
            if (needsInstrument) {
                this.instrumentAllOptions();
            }
            this.scheduleSync();
        });

        this.observer.observe(this.select, {
            childList: true,
            subtree: true,
            characterData: true,
            attributes: true,
            attributeFilter: ['disabled', 'hidden', 'selected', 'label', 'value', 'class', 'multiple', 'aria-invalid'],
        });
    }

    instrumentAllOptions() {
        if (!optionSelectedDesc) return;
        const self = this;
        Array.from(this.select.options).forEach((option) => {
            if (this.instrumentedOptions.has(option)) return;
            this.instrumentedOptions.add(option);

            Object.defineProperty(option, 'selected', {
                configurable: true,
                get() {
                    return optionSelectedDesc.get.call(this);
                },
                set(val) {
                    optionSelectedDesc.set.call(this, val);
                    self.scheduleSync();
                },
            });
        });
    }

    bindEvents() {
        this.trigger.addEventListener('click', (e) => {
            if (this.select.disabled) return;
            if (e.target.closest('[data-ss-chip-remove]')) return;
            e.preventDefault();
            this.toggle();
        });

        this.trigger.addEventListener('keydown', (e) => {
            if (this.select.disabled) return;

            if (e.key === 'Enter' || e.key === ' ' || e.key === 'ArrowDown' || e.key === 'ArrowUp') {
                e.preventDefault();
                this.open();
                return;
            }

            if (e.key.length === 1 && !e.ctrlKey && !e.metaKey && !e.altKey) {
                e.preventDefault();
                this.open(e.key);
            }
        });

        this.searchInput.addEventListener('input', () => {
            this.query = this.searchInput.value;
            this.clearSearchBtn.classList.toggle('hidden', this.query.length === 0);
            this.activeIndex = 0;
            this.renderOptions();
            this.positionPanel();
        });

        this.searchInput.addEventListener('keydown', (e) => {
            if (e.key === 'ArrowDown') {
                e.preventDefault();
                this.moveActive(1);
            } else if (e.key === 'ArrowUp') {
                e.preventDefault();
                this.moveActive(-1);
            } else if (e.key === 'Home') {
                e.preventDefault();
                this.setActiveIndex(0);
            } else if (e.key === 'End') {
                e.preventDefault();
                this.setActiveIndex(this.renderedOptionButtons.length - 1);
            } else if (e.key === 'Enter') {
                e.preventDefault();
                const targetBtn = this.renderedOptionButtons[this.activeIndex];
                if (targetBtn && !targetBtn.disabled) {
                    targetBtn.click();
                }
            } else if (e.key === 'Escape') {
                e.preventDefault();
                this.close(true);
            } else if (e.key === 'Tab') {
                this.close(false);
            }
        });

        this.clearSearchBtn.addEventListener('click', () => {
            this.query = '';
            this.searchInput.value = '';
            this.clearSearchBtn.classList.add('hidden');
            this.activeIndex = 0;
            this.renderOptions();
            this.searchInput.focus();
            this.positionPanel();
        });

        if (this.isMultiple) {
            this.selectAllBtn.addEventListener('click', () => {
                let changed = false;
                this.renderedOptionButtons.forEach((btn) => {
                    const opt = btn._ssOption;
                    if (opt && !opt.disabled && !opt.selected) {
                        opt.selected = true;
                        changed = true;
                    }
                });
                if (changed) {
                    this.emitChange();
                }
                this.syncUI();
                this.searchInput.focus();
            });

            this.clearAllBtn.addEventListener('click', () => {
                let changed = false;
                Array.from(this.select.options).forEach((opt) => {
                    if (opt.selected) {
                        opt.selected = false;
                        changed = true;
                    }
                });
                if (changed) {
                    this.emitChange();
                }
                this.syncUI();
                this.searchInput.focus();
            });
        }

        this.select.addEventListener('change', () => {
            this.hasValidationError = false;
            this.scheduleSync();
        });

        this.select.addEventListener('input', () => {
            this.scheduleSync();
        });

        this.select.addEventListener('focus', () => {
            if (!this.handlingInvalid && !this.select.disabled) {
                this.trigger.focus();
            }
        });

        this.select.addEventListener('invalid', () => {
            this.handlingInvalid = true;
            this.hasValidationError = true;
            this.applyTriggerClasses();
            requestAnimationFrame(() => {
                this.handlingInvalid = false;
            });
        });

        if (this.select.form) {
            this.select.form.addEventListener('reset', () => {
                requestAnimationFrame(() => this.syncUI());
            });
        }

        this.onDocPointerDown = (e) => {
            if (!this.isOpen) return;
            if (this.root.contains(e.target) || this.panel.contains(e.target)) return;
            this.close(false);
        };

        this.onWindowScrollOrResize = (e) => {
            if (!this.isOpen) return;
            if (e?.type === 'scroll' && this.panel.contains(e.target)) return;
            this.positionPanel();
        };
    }

    scheduleSync() {
        if (this.syncQueued) return;
        this.syncQueued = true;
        requestAnimationFrame(() => {
            this.syncQueued = false;
            if (!document.body.contains(this.select)) {
                this.destroy();
                return;
            }
            this.syncUI();
        });
    }

    syncUI() {
        this.initialHasError = this.select.classList.contains('border-rose-400') || this.select.getAttribute('aria-invalid') === 'true';
        if (this.select.value) {
            this.hasValidationError = false;
        }
        this.applyTriggerClasses();
        this.renderTriggerValue();

        if (this.isOpen) {
            this.renderOptions();
            this.positionPanel();
        }
    }

    renderTriggerValue() {
        this.valueContainer.innerHTML = '';

        if (this.isMultiple) {
            const selectedOpts = Array.from(this.select.selectedOptions).filter((opt) => !opt.hidden);
            if (selectedOpts.length === 0) {
                const ph = document.createElement('span');
                ph.className = 'text-slate-400 truncate';
                ph.textContent = getPlaceholderText(this.select);
                this.valueContainer.appendChild(ph);
            } else {
                selectedOpts.forEach((opt) => {
                    const chip = document.createElement('span');
                    chip.className = 'inline-flex items-center gap-1 rounded-md bg-brand-50 border border-brand-200 px-2 py-0.5 text-xs font-medium text-brand-700 max-w-full';

                    const label = document.createElement('span');
                    label.className = 'truncate';
                    label.textContent = opt.textContent.trim();

                    const removeBtn = document.createElement('button');
                    removeBtn.type = 'button';
                    removeBtn.dataset.ssChipRemove = 'true';
                    removeBtn.className = 'text-brand-500 hover:text-brand-900 leading-none font-bold cursor-pointer';
                    removeBtn.setAttribute('aria-label', `Remove ${label.textContent}`);
                    removeBtn.textContent = '×';
                    removeBtn.addEventListener('click', (e) => {
                        e.stopPropagation();
                        if (this.select.disabled) return;
                        opt.selected = false;
                        this.emitChange();
                        this.syncUI();
                    });

                    chip.appendChild(label);
                    chip.appendChild(removeBtn);
                    this.valueContainer.appendChild(chip);
                });
            }

            if (this.multiCountLabel) {
                this.multiCountLabel.textContent = `${selectedOpts.length} selected`;
            }
            return;
        }

        const selectedOpt = this.select.selectedOptions[0] || this.select.options[this.select.selectedIndex] || null;
        if (selectedOpt && !selectedOpt.hidden) {
            const text = selectedOpt.textContent.trim();
            this.valueContainer.textContent = text;
            this.valueContainer.className = isPlaceholderLike(selectedOpt)
                ? 'truncate flex-1 text-left text-slate-400'
                : 'truncate flex-1 text-left';
        } else {
            this.valueContainer.textContent = getPlaceholderText(this.select);
            this.valueContainer.className = 'truncate flex-1 text-left text-slate-400';
        }
    }

    renderOptions() {
        this.listbox.innerHTML = '';
        this.renderedOptionButtons = [];

        const itemSizeClass = this.isCompact ? 'text-xs px-3 py-1.5' : 'text-sm px-3 py-2';
        let currentIdx = 0;
        let selectedIdx = -1;

        const appendOption = (opt, container) => {
            if (opt.hidden) return;
            const text = opt.textContent.trim();
            if (!matchesQuery(text, this.query)) return;

            const idx = currentIdx++;
            const isSelected = opt.selected;
            if (isSelected && selectedIdx === -1) {
                selectedIdx = idx;
            }

            const btn = document.createElement('button');
            btn.type = 'button';
            btn.setAttribute('role', 'option');
            btn.setAttribute('aria-selected', isSelected ? 'true' : 'false');
            btn.disabled = opt.disabled;
            btn._ssOption = opt;
            btn._ssIndex = idx;

            btn.className = `w-full text-left flex items-center justify-between gap-2 transition-colors ${itemSizeClass} ${
                opt.disabled
                    ? 'opacity-50 cursor-not-allowed text-slate-400'
                    : isSelected
                        ? 'bg-brand-50 text-brand-700 font-medium cursor-pointer'
                        : 'text-slate-700 hover:bg-slate-100 cursor-pointer'
            }`;

            const leftWrap = document.createElement('span');
            leftWrap.className = 'flex items-center gap-2 min-w-0 flex-1';

            if (this.isMultiple) {
                const box = document.createElement('span');
                box.className = `w-4 h-4 rounded border flex items-center justify-center shrink-0 transition-colors ${
                    isSelected
                        ? 'bg-brand-600 border-brand-600 text-white'
                        : 'border-slate-300 bg-white'
                }`;
                if (isSelected) {
                    box.innerHTML = `<svg class="w-3 h-3" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="round" stroke-linejoin="round"><path d="M20 6 9 17l-5-5"/></svg>`;
                }
                leftWrap.appendChild(box);
            }

            const label = document.createElement('span');
            label.className = `truncate ${isPlaceholderLike(opt) ? 'text-slate-400' : ''}`;
            label.textContent = text;
            leftWrap.appendChild(label);

            btn.appendChild(leftWrap);

            if (!this.isMultiple && isSelected) {
                const checkWrap = document.createElement('span');
                checkWrap.className = 'inline-flex items-center shrink-0';
                checkWrap.innerHTML = CHECK_SVG;
                btn.appendChild(checkWrap);
            }

            btn.addEventListener('mouseenter', () => {
                this.setActiveIndex(idx, false);
            });

            btn.addEventListener('click', () => {
                if (opt.disabled) return;
                this.chooseOption(opt);
            });

            container.appendChild(btn);
            this.renderedOptionButtons.push(btn);
        };

        Array.from(this.select.children).forEach((child) => {
            if (child.tagName === 'OPTION') {
                appendOption(child, this.listbox);
            } else if (child.tagName === 'OPTGROUP' && !child.hidden) {
                const groupContainer = document.createElement('div');
                const beforeCount = this.renderedOptionButtons.length;

                const header = document.createElement('div');
                header.className = 'px-3 pt-2 pb-1 text-[11px] font-semibold uppercase tracking-wider text-slate-400';
                header.textContent = child.label || '';
                groupContainer.appendChild(header);

                Array.from(child.children).forEach((opt) => {
                    if (opt.tagName === 'OPTION') {
                        appendOption(opt, groupContainer);
                    }
                });

                if (this.renderedOptionButtons.length > beforeCount) {
                    this.listbox.appendChild(groupContainer);
                }
            }
        });

        if (this.renderedOptionButtons.length === 0) {
            const empty = document.createElement('div');
            empty.className = 'px-3 py-4 text-center text-xs text-slate-400';
            empty.textContent = 'No matching options found';
            this.listbox.appendChild(empty);
            this.activeIndex = -1;
        } else {
            const nextIdx = this.query.trim() === '' && selectedIdx !== -1
                ? selectedIdx
                : Math.min(Math.max(this.activeIndex, 0), this.renderedOptionButtons.length - 1);
            this.setActiveIndex(nextIdx, false);
        }

        if (this.isMultiple && this.multiCountLabel) {
            const count = Array.from(this.select.selectedOptions).filter((o) => !o.hidden).length;
            this.multiCountLabel.textContent = `${count} selected`;
        }
    }

    setActiveIndex(index, scrollIntoView = true) {
        if (this.renderedOptionButtons.length === 0) {
            this.activeIndex = -1;
            return;
        }

        const clamped = Math.max(0, Math.min(index, this.renderedOptionButtons.length - 1));
        this.activeIndex = clamped;

        this.renderedOptionButtons.forEach((btn, i) => {
            const isSelected = btn.getAttribute('aria-selected') === 'true';
            if (i === clamped && !btn.disabled) {
                if (!isSelected) {
                    btn.classList.add('bg-slate-100', 'text-navy-950');
                } else {
                    btn.classList.add('ring-1', 'ring-inset', 'ring-brand-300');
                }
                if (scrollIntoView) {
                    btn.scrollIntoView({ block: 'nearest' });
                }
            } else {
                btn.classList.remove('bg-slate-100', 'text-navy-950', 'ring-1', 'ring-inset', 'ring-brand-300');
            }
        });
    }

    moveActive(delta) {
        const len = this.renderedOptionButtons.length;
        if (len === 0) return;

        let next = this.activeIndex;
        for (let step = 0; step < len; step++) {
            next = (next + delta + len) % len;
            if (!this.renderedOptionButtons[next].disabled) {
                this.setActiveIndex(next, true);
                return;
            }
        }
    }

    chooseOption(option) {
        if (this.isMultiple) {
            option.selected = !option.selected;
            this.emitChange();
            this.syncUI();
            this.searchInput.focus();
            return;
        }

        const previousValue = this.select.value;
        this.select.value = option.value;
        option.selected = true;
        this.hasValidationError = false;

        if (previousValue !== option.value) {
            this.emitChange();
        }
        this.close(true);
        this.syncUI();
    }

    emitChange() {
        this.select.dispatchEvent(new Event('input', { bubbles: true }));
        this.select.dispatchEvent(new Event('change', { bubbles: true }));
    }

    toggle() {
        if (this.isOpen) {
            this.close(true);
        } else {
            this.open();
        }
    }

    open(initialQuery = '') {
        if (this.select.disabled) return;
        if (currentlyOpen && currentlyOpen !== this) {
            currentlyOpen.close(false);
        }

        this.isOpen = true;
        currentlyOpen = this;
        this.query = initialQuery;
        this.searchInput.value = initialQuery;
        this.clearSearchBtn.classList.toggle('hidden', initialQuery.length === 0);
        this.activeIndex = -1;

        this.trigger.setAttribute('aria-expanded', 'true');
        this.chevronIcon.classList.add('rotate-180');

        this.renderOptions();
        if (!document.body.contains(this.panel)) {
            document.body.appendChild(this.panel);
        }
        this.positionPanel();

        document.addEventListener('pointerdown', this.onDocPointerDown, true);
        window.addEventListener('scroll', this.onWindowScrollOrResize, true);
        window.addEventListener('resize', this.onWindowScrollOrResize);

        requestAnimationFrame(() => {
            this.searchInput.focus();
            if (initialQuery) {
                const len = this.searchInput.value.length;
                this.searchInput.setSelectionRange(len, len);
            }
            const activeBtn = this.renderedOptionButtons[this.activeIndex];
            if (activeBtn) {
                activeBtn.scrollIntoView({ block: 'nearest' });
            }
        });
    }

    positionPanel() {
        if (!this.isOpen) return;
        const rect = this.trigger.getBoundingClientRect();
        if (rect.width === 0 && rect.height === 0) {
            this.close(false);
            return;
        }

        const viewportH = window.innerHeight;
        const viewportW = window.innerWidth;
        const width = Math.min(Math.max(rect.width, 200), viewportW - 16);
        const left = Math.max(8, Math.min(rect.left, viewportW - width - 8));

        this.panel.style.width = `${width}px`;
        this.panel.style.left = `${left}px`;
        this.listbox.style.maxHeight = '15rem';

        const panelHeight = this.panel.offsetHeight || 280;
        const spaceBelow = viewportH - rect.bottom - 8;
        const spaceAbove = rect.top - 8;

        if (spaceBelow < Math.min(panelHeight, 220) && spaceAbove > spaceBelow) {
            const maxListH = Math.max(120, Math.min(240, spaceAbove - 56));
            this.listbox.style.maxHeight = `${maxListH}px`;
            const actualHeight = this.panel.offsetHeight;
            this.panel.style.top = `${Math.max(8, rect.top - actualHeight - 4)}px`;
        } else {
            const maxListH = Math.max(120, Math.min(240, spaceBelow - 56));
            this.listbox.style.maxHeight = `${maxListH}px`;
            this.panel.style.top = `${rect.bottom + 4}px`;
        }
    }

    close(returnFocus = false) {
        if (!this.isOpen) return;
        this.isOpen = false;
        if (currentlyOpen === this) {
            currentlyOpen = null;
        }

        this.trigger.setAttribute('aria-expanded', 'false');
        this.chevronIcon.classList.remove('rotate-180');

        if (this.panel.parentNode) {
            this.panel.parentNode.removeChild(this.panel);
        }

        document.removeEventListener('pointerdown', this.onDocPointerDown, true);
        window.removeEventListener('scroll', this.onWindowScrollOrResize, true);
        window.removeEventListener('resize', this.onWindowScrollOrResize);

        if (returnFocus && !this.select.disabled) {
            this.trigger.focus();
        }
    }

    destroy() {
        this.close(false);
        this.observer?.disconnect();
        this.root?.remove();
        activeInstances.delete(this.select);
    }
}

export function initSearchableSelects(root = document) {
    if (!root || typeof root.querySelectorAll !== 'function') return;

    const selects = root.matches?.('select')
        ? [root]
        : Array.from(root.querySelectorAll('select'));

    selects.forEach((select) => {
        if (select.dataset.searchable === 'false' || select.hasAttribute('data-no-search')) return;
        if (select.dataset.ssInitialized === 'true' && activeInstances.has(select)) {
            const existing = activeInstances.get(select);
            if (document.body.contains(existing.root)) {
                existing.scheduleSync();
                return;
            }
            existing.destroy();
            delete select.dataset.ssInitialized;
        }
        if (select.dataset.ssInitialized === 'true') return;

        select.dataset.ssInitialized = 'true';
        const instance = new SearchableSelect(select);
        activeInstances.set(select, instance);
    });
}

function setupGlobalObservers() {
    if (globalObserversReady || !document.body) return;
    globalObserversReady = true;

    const bodyObserver = new MutationObserver((mutations) => {
        for (const mutation of mutations) {
            for (const node of mutation.addedNodes) {
                if (node.nodeType !== Node.ELEMENT_NODE) continue;
                if (node.dataset?.ssRoot === 'true' || node.dataset?.ssPanel === 'true') continue;
                if (node.tagName === 'SELECT' || node.querySelector?.('select')) {
                    initSearchableSelects(node);
                }
            }
        }
    });

    bodyObserver.observe(document.body, { childList: true, subtree: true });
}

function bootSearchableSelects() {
    initSearchableSelects(document);
    setupGlobalObservers();
}

window.initSearchableSelects = initSearchableSelects;

document.addEventListener('DOMContentLoaded', bootSearchableSelects);
document.addEventListener('alpine:initialized', () => initSearchableSelects(document));
document.addEventListener('livewire:navigated', bootSearchableSelects);
document.addEventListener('livewire:init', () => {
    if (window.Livewire?.hook) {
        window.Livewire.hook('morph.updated', () => {
            requestAnimationFrame(() => initSearchableSelects(document));
        });
    }
});
