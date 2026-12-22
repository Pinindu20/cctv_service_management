@props([
    'initial' => null,
])

<div
    x-data="{
        open: false,
        docType: '',
        title: '',
        number: '',
        previewUrl: '',
        downloadUrl: '',
        canEdit: false,
        canCreateInvoice: false,
        createInvoiceUrl: '',
        shareStatus: '',
        sharing: false,
        init() {
            const initial = @js($initial);
            if (initial && initial.preview_url) {
                this.openWith(initial);
            }
        },
        openWith(detail) {
            if (!detail || !detail.preview_url) return;
            this.docType = detail.type || '';
            this.title = detail.label || 'Document';
            this.number = detail.number || '';
            this.previewUrl = detail.preview_url;
            this.downloadUrl = detail.download_url || detail.preview_url;
            this.canEdit = Boolean(detail.can_edit);
            this.canCreateInvoice = Boolean(detail.can_create_invoice && detail.create_invoice_url);
            this.createInvoiceUrl = detail.create_invoice_url || '';
            this.shareStatus = '';
            this.open = true;
        },
        async sharePdf() {
            if (this.sharing || !this.downloadUrl) return;
            this.sharing = true;
            this.shareStatus = '';
            const filename = (this.number || this.title || 'document').replace(/[^A-Za-z0-9._-]/g, '_') + '.pdf';
            try {
                if (navigator.share) {
                    const res = await fetch(this.downloadUrl, { credentials: 'same-origin' });
                    if (res.ok) {
                        const blob = await res.blob();
                        const file = new File([blob], filename, { type: 'application/pdf' });
                        if (navigator.canShare && navigator.canShare({ files: [file] })) {
                            await navigator.share({
                                title: `${this.title} ${this.number}`.trim(),
                                files: [file],
                            });
                            this.shareStatus = 'Shared successfully.';
                            return;
                        }
                    }
                    await navigator.share({
                        title: `${this.title} ${this.number}`.trim(),
                        url: this.downloadUrl,
                    });
                    this.shareStatus = 'Link shared successfully.';
                    return;
                }
                if (navigator.clipboard && navigator.clipboard.writeText) {
                    await navigator.clipboard.writeText(this.downloadUrl);
                    this.shareStatus = 'Download link copied to clipboard.';
                    return;
                }
                window.open(this.downloadUrl, '_blank');
            } catch (err) {
                if (err && err.name !== 'AbortError') {
                    this.shareStatus = 'Unable to share directly — use Download instead.';
                }
            } finally {
                this.sharing = false;
            }
        }
    }"
    x-on:open-billing-pdf.window="openWith($event.detail)"
    x-on:keydown.escape.window="open = false"
    x-effect="document.body.classList.toggle('overflow-hidden', open)"
    x-show="open"
    x-cloak
    class="fixed inset-0 z-50 flex flex-col w-screen h-screen bg-white"
    style="width: 100vw; height: 100vh;"
    role="dialog"
    aria-modal="true"
>
    <div class="shrink-0 px-5 py-3.5 border-b border-slate-200 flex flex-wrap items-center justify-between gap-3 bg-white">
        <div>
            <h3 class="text-base font-semibold text-navy-950">
                <span x-text="title"></span>
                <span x-show="number" class="font-mono text-sm text-brand-700 ml-1" x-text="'(' + number + ')'"></span>
            </h3>
            <p class="text-xs text-slate-500">Preview, download, or share the generated PDF document.</p>
        </div>
        <div class="flex flex-wrap items-center gap-2">
            <template x-if="canEdit">
                <button
                    type="button"
                    x-on:click="open = false; $dispatch('open-edit-billing-modal', { reopen_preview_type: docType })"
                    class="inline-flex items-center gap-1.5 rounded-lg border border-brand-200 bg-brand-50 px-3 py-1.5 text-xs font-semibold text-brand-700 hover:bg-brand-100 transition-colors cursor-pointer"
                >
                    <x-ui.icon name="pencil" class="w-3.5 h-3.5" />
                    Edit Items
                </button>
            </template>
            <template x-if="canCreateInvoice">
                <form method="POST" :action="createInvoiceUrl" class="inline">
                    @csrf
                    <input type="hidden" name="type" value="invoice">
                    <button
                        type="submit"
                        class="inline-flex items-center gap-1.5 rounded-lg bg-emerald-600 px-3 py-1.5 text-xs font-semibold text-white hover:bg-emerald-700 transition-colors cursor-pointer"
                    >
                        <x-ui.icon name="receipt" class="w-3.5 h-3.5" />
                        Create Invoice
                    </button>
                </form>
            </template>
            <a
                :href="downloadUrl"
                class="inline-flex items-center gap-1.5 rounded-lg bg-brand-600 px-3 py-1.5 text-xs font-semibold text-white hover:bg-brand-700 transition-colors"
            >
                <x-ui.icon name="download" class="w-3.5 h-3.5" />
                Download PDF
            </a>
            <button
                type="button"
                x-on:click="sharePdf()"
                :disabled="sharing"
                class="inline-flex items-center gap-1.5 rounded-lg border border-slate-300 bg-white px-3 py-1.5 text-xs font-semibold text-navy-900 hover:bg-slate-50 transition-colors cursor-pointer disabled:opacity-60"
            >
                <x-ui.icon name="share-2" class="w-3.5 h-3.5" />
                <span x-text="sharing ? 'Preparing...' : 'Share'"></span>
            </button>
            <button
                type="button"
                x-on:click="open = false"
                class="rounded-lg p-1.5 text-slate-400 hover:text-slate-600 hover:bg-slate-100 cursor-pointer"
                aria-label="Close preview"
            >
                <x-ui.icon name="x" class="w-5 h-5" />
            </button>
        </div>
    </div>

    <div x-show="shareStatus" x-cloak class="shrink-0 px-5 py-2 bg-brand-50 text-brand-800 text-xs border-b border-brand-100" x-text="shareStatus"></div>

    <div class="flex-1 min-h-0 p-2 sm:p-3 bg-slate-100 flex flex-col">
        <iframe
            x-show="previewUrl"
            :src="previewUrl"
            title="PDF Document Preview"
            class="w-full flex-1 rounded-lg border border-slate-200 bg-white"
            style="width: 100%; height: 100%; min-height: 0;"
        ></iframe>
    </div>
</div>
