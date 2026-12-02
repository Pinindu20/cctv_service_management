@php
    $initialToasts = [];

    if (session('success')) {
        $initialToasts[] = ['variant' => 'success', 'title' => 'Success', 'message' => (string) session('success')];
    }
    if (session('error')) {
        $initialToasts[] = ['variant' => 'danger', 'title' => 'Attention', 'message' => (string) session('error')];
    }
    if (session('warning')) {
        $initialToasts[] = ['variant' => 'warning', 'title' => 'Warning', 'message' => (string) session('warning')];
    }
    if (session('info')) {
        $initialToasts[] = ['variant' => 'info', 'title' => 'Notice', 'message' => (string) session('info')];
    }
    if (session('status')) {
        $initialToasts[] = ['variant' => 'info', 'title' => 'Status', 'message' => (string) session('status')];
    }
@endphp

<div
    x-data="{
        toasts: [],
        nextId: 1,
        init() {
            const initial = @js($initialToasts);
            initial.forEach((item, index) => {
                setTimeout(() => this.push(item), index * 120);
            });
        },
        push(payload) {
            if (!payload || !payload.message) return;
            const variant = payload.variant || 'info';
            const defaults = {
                success: 'Success',
                danger: 'Attention',
                error: 'Attention',
                warning: 'Warning',
                info: 'Notice',
            };
            const id = this.nextId++;
            const normalizedVariant = variant === 'error' ? 'danger' : variant;
            const toast = {
                id,
                variant: normalizedVariant,
                title: payload.title || defaults[normalizedVariant] || 'Notice',
                message: payload.message,
                visible: true,
                paused: false,
                duration: Number(payload.duration || 5000),
                timer: null,
            };
            this.toasts.push(toast);
            this.scheduleDismiss(toast);
        },
        scheduleDismiss(toast) {
            if (toast.timer) clearTimeout(toast.timer);
            toast.timer = setTimeout(() => {
                if (!toast.paused) {
                    this.dismiss(toast.id);
                }
            }, toast.duration);
        },
        pause(toast) {
            toast.paused = true;
            if (toast.timer) clearTimeout(toast.timer);
        },
        resume(toast) {
            toast.paused = false;
            this.scheduleDismiss(toast);
        },
        dismiss(id) {
            const target = this.toasts.find(t => t.id === id);
            if (!target) return;
            target.visible = false;
            if (target.timer) clearTimeout(target.timer);
            setTimeout(() => {
                this.toasts = this.toasts.filter(t => t.id !== id);
            }, 220);
        }
    }"
    x-on:toast.window="push($event.detail)"
    data-ajax-toasts="@json($initialToasts)"
    class="fixed top-4 right-4 z-50 flex flex-col gap-2.5 w-[calc(100vw-2rem)] max-w-sm pointer-events-none"
    aria-live="polite"
    aria-atomic="true"
>
    <template x-for="toast in toasts" :key="toast.id">
        <div
            x-show="toast.visible"
            x-transition:enter="transition ease-out duration-250"
            x-transition:enter-start="opacity-0 translate-y-2 sm:translate-y-0 sm:translate-x-4 scale-95"
            x-transition:enter-end="opacity-100 translate-y-0 sm:translate-x-0 scale-100"
            x-transition:leave="transition ease-in duration-200"
            x-transition:leave-start="opacity-100 translate-x-0 scale-100"
            x-transition:leave-end="opacity-0 translate-x-4 scale-95"
            x-on:mouseenter="pause(toast)"
            x-on:mouseleave="resume(toast)"
            role="alert"
            :class="{
                'border-emerald-200 ring-emerald-500/10': toast.variant === 'success',
                'border-rose-200 ring-rose-500/10': toast.variant === 'danger',
                'border-amber-200 ring-amber-500/10': toast.variant === 'warning',
                'border-brand-200 ring-brand-500/10': toast.variant === 'info',
            }"
            class="pointer-events-auto relative overflow-hidden rounded-xl border bg-white/95 backdrop-blur-md p-3.5 shadow-lg ring-1 flex items-start gap-3"
        >
            {{-- Variant Left Accent Bar --}}
            <span
                :class="{
                    'bg-emerald-500': toast.variant === 'success',
                    'bg-rose-500': toast.variant === 'danger',
                    'bg-amber-500': toast.variant === 'warning',
                    'bg-brand-600': toast.variant === 'info',
                }"
                class="absolute inset-y-0 left-0 w-1"
            ></span>

            {{-- Variant Icon Badge --}}
            <div
                :class="{
                    'bg-emerald-50 text-emerald-600': toast.variant === 'success',
                    'bg-rose-50 text-rose-600': toast.variant === 'danger',
                    'bg-amber-50 text-amber-600': toast.variant === 'warning',
                    'bg-brand-50 text-brand-600': toast.variant === 'info',
                }"
                class="w-8 h-8 rounded-lg flex items-center justify-center shrink-0 ml-1"
            >
                <svg x-show="toast.variant === 'success'" class="w-4.5 h-4.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><path d="m9 12 2 2 4-4"/></svg>
                <svg x-show="toast.variant === 'danger'" class="w-4.5 h-4.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><path d="m15 9-6 6"/><path d="m9 9 6 6"/></svg>
                <svg x-show="toast.variant === 'warning'" class="w-4.5 h-4.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="m21.73 18-8-14a2 2 0 0 0-3.48 0l-8 14A2 2 0 0 0 4 21h16a2 2 0 0 0 1.73-3"/><path d="M12 9v4"/><path d="M12 17h.01"/></svg>
                <svg x-show="toast.variant === 'info'" class="w-4.5 h-4.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><path d="M12 16v-4"/><path d="M12 8h.01"/></svg>
            </div>

            <div class="flex-1 min-w-0 pt-0.5">
                <p class="text-xs font-semibold text-navy-950" x-text="toast.title"></p>
                <p class="text-xs text-slate-600 mt-0.5 leading-relaxed break-words" x-text="toast.message"></p>
            </div>

            <button
                type="button"
                x-on:click="dismiss(toast.id)"
                class="p-1 rounded-md text-slate-400 hover:text-slate-700 hover:bg-slate-100 transition-colors cursor-pointer shrink-0"
                aria-label="Close notification"
            >
                <svg class="w-4 h-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M18 6 6 18"/><path d="m6 6 12 12"/></svg>
            </button>
        </div>
    </template>
</div>
