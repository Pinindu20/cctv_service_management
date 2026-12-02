<x-layouts.app title="Submit Complaint" subtitle="Report a CCTV or network issue for dispatch across your worksites">
    <x-slot:headerActions>
        <x-ui.button :href="route('customer.complaints.index')" variant="outline" size="sm" icon="arrow-left">
            Back to Complaints
        </x-ui.button>
    </x-slot:headerActions>

    @if ($worksites->isEmpty())
        <x-ui.empty-state
            icon="building-2"
            title="Add a Worksite First"
            description="You need at least one active worksite registered on your account before submitting a service complaint."
        >
            <x-slot:action>
                <x-ui.button :href="route('customer.worksites.create')" variant="primary" icon="plus">Add Worksite</x-ui.button>
            </x-slot:action>
        </x-ui.empty-state>
    @else
        @php
            $worksiteAssetsMap = $worksites->mapWithKeys(fn ($site) => [
                $site->id => $site->assets->map(fn ($asset) => [
                    'id' => $asset->id,
                    'label' => trim($asset->asset_tag.' — '.$asset->asset_type.' '.$asset->brand.' '.$asset->model),
                ])->values(),
            ]);

            $categoryServiceMap = $categories->mapWithKeys(fn ($cat) => [
                $cat->id => $cat->serviceTypes->map(fn ($type) => [
                    'id' => $type->id,
                    'label' => $type->name.' (~'.$type->estimated_duration_minutes.'m)',
                ])->values(),
            ]);
        @endphp

        <x-ui.card title="New Service Complaint" subtitle="Provide clear issue details and optional photos, videos, or PDF diagnostics">
            <form
                method="POST"
                action="{{ route('customer.complaints.store') }}"
                enctype="multipart/form-data"
                x-data="{
                    worksiteAssets: @js($worksiteAssetsMap),
                    categoryTypes: @js($categoryServiceMap),
                    worksiteId: '{{ old('worksite_id', $worksites->first()?->id ?? '') }}',
                    assetId: '{{ old('asset_id', '') }}',
                    categoryId: '{{ old('category_id', $categories->first()?->id ?? '') }}',
                    serviceTypeId: '{{ old('service_type_id', '') }}',
                    get availableAssets() {
                        return this.worksiteAssets[this.worksiteId] || [];
                    },
                    get availableServiceTypes() {
                        return this.categoryTypes[this.categoryId] || [];
                    }
                }"
                class="space-y-5"
            >
                @csrf

                <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                    <div class="space-y-1.5">
                        <label for="worksite_id" class="block text-sm font-medium text-navy-900">Worksite <span class="text-rose-500">*</span></label>
                        <select
                            id="worksite_id"
                            name="worksite_id"
                            x-model="worksiteId"
                            x-on:change="assetId = ''"
                            required
                            class="block w-full rounded-lg border border-slate-300 bg-white px-3.5 py-2 text-sm text-slate-900 focus:border-brand-500 focus:outline-none focus:ring-2 focus:ring-brand-500/20"
                        >
                            <option value="">Select worksite...</option>
                            @foreach ($worksites as $site)
                                <option value="{{ $site->id }}">{{ $site->site_name }} ({{ $site->district?->name }} / {{ $site->town?->name }})</option>
                            @endforeach
                        </select>
                        @error('worksite_id')
                            <p class="text-xs text-rose-600">{{ $message }}</p>
                        @enderror
                    </div>

                    <div class="space-y-1.5">
                        <label for="asset_id" class="block text-sm font-medium text-navy-900">Related Equipment (Optional)</label>
                        <select
                            id="asset_id"
                            name="asset_id"
                            x-model="assetId"
                            class="block w-full rounded-lg border border-slate-300 bg-white px-3.5 py-2 text-sm text-slate-900 focus:border-brand-500 focus:outline-none focus:ring-2 focus:ring-brand-500/20"
                        >
                            <option value="">Not tied to a specific asset</option>
                            <template x-for="asset in availableAssets" :key="asset.id">
                                <option :value="asset.id" x-text="asset.label" :selected="String(asset.id) === String(assetId)"></option>
                            </template>
                        </select>
                        @error('asset_id')
                            <p class="text-xs text-rose-600">{{ $message }}</p>
                        @enderror
                    </div>

                    <div class="space-y-1.5">
                        <label for="category_id" class="block text-sm font-medium text-navy-900">Complaint Category <span class="text-rose-500">*</span></label>
                        <select
                            id="category_id"
                            name="category_id"
                            x-model="categoryId"
                            x-on:change="serviceTypeId = ''"
                            required
                            class="block w-full rounded-lg border border-slate-300 bg-white px-3.5 py-2 text-sm text-slate-900 focus:border-brand-500 focus:outline-none focus:ring-2 focus:ring-brand-500/20"
                        >
                            <option value="">Select category...</option>
                            @foreach ($categories as $category)
                                <option value="{{ $category->id }}">{{ $category->name }}</option>
                            @endforeach
                        </select>
                        @error('category_id')
                            <p class="text-xs text-rose-600">{{ $message }}</p>
                        @enderror
                    </div>

                    <div class="space-y-1.5">
                        <label for="service_type_id" class="block text-sm font-medium text-navy-900">Service Type <span class="text-rose-500">*</span></label>
                        <select
                            id="service_type_id"
                            name="service_type_id"
                            x-model="serviceTypeId"
                            required
                            class="block w-full rounded-lg border border-slate-300 bg-white px-3.5 py-2 text-sm text-slate-900 focus:border-brand-500 focus:outline-none focus:ring-2 focus:ring-brand-500/20"
                        >
                            <option value="">Select service type...</option>
                            <template x-for="stype in availableServiceTypes" :key="stype.id">
                                <option :value="stype.id" x-text="stype.label" :selected="String(stype.id) === String(serviceTypeId)"></option>
                            </template>
                        </select>
                        @error('service_type_id')
                            <p class="text-xs text-rose-600">{{ $message }}</p>
                        @enderror
                    </div>
                </div>

                <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                    <x-ui.select
                        label="Priority Level"
                        name="priority_id"
                        :options="$priorities->mapWithKeys(fn ($p) => [$p->id => ($p->name.' (Resolution SLA: '.$p->sla_resolution_hours.'h)')])->all()"
                        :selected="old('priority_id', $priorities->firstWhere('code', 'normal')?->id ?? $priorities->first()?->id)"
                        required
                    />

                    <x-ui.input
                        label="Complaint Title"
                        name="title"
                        :value="old('title')"
                        placeholder="e.g. Main gate IP camera showing No Video Signal"
                        required
                    />
                </div>

                <x-ui.textarea
                    label="Detailed Description"
                    name="description"
                    rows="4"
                    placeholder="Describe symptoms, error lights, NVR channel numbers, affected Wi-Fi areas, or access hours..."
                    required
                >{{ old('description') }}</x-ui.textarea>

                <div class="space-y-1.5">
                    <label for="attachments" class="block text-sm font-medium text-navy-900">Attachments (Optional — max 5 files, 10 MB each)</label>
                    <input
                        id="attachments"
                        type="file"
                        name="attachments[]"
                        multiple
                        accept=".jpg,.jpeg,.png,.webp,.pdf,.mp4,.mov"
                        class="block w-full text-sm text-slate-600 file:mr-4 file:py-2 file:px-4 file:rounded-lg file:border-0 file:text-xs file:font-semibold file:bg-brand-50 file:text-brand-700 hover:file:bg-brand-100"
                    >
                    <p class="text-xs text-slate-500">Supported formats: JPG, PNG, WEBP, PDF, MP4, MOV. Files are encrypted in private storage and accessible only to authorized parties.</p>
                    @error('attachments')
                        <p class="text-xs text-rose-600">{{ $message }}</p>
                    @enderror
                    @error('attachments.*')
                        <p class="text-xs text-rose-600">{{ $message }}</p>
                    @enderror
                </div>

                <div class="pt-2 flex flex-wrap items-center justify-between gap-4 border-t border-slate-100">
                    <label class="inline-flex items-center gap-2 text-xs text-slate-700">
                        <input type="checkbox" name="is_open_for_acceptance" value="1" @checked(old('is_open_for_acceptance', true)) class="rounded border-slate-300 text-brand-600 focus:ring-brand-500">
                        <span>Allow certified field technicians in your service zone to claim this ticket immediately</span>
                    </label>

                    <div class="flex items-center gap-3">
                        <x-ui.button :href="route('customer.complaints.index')" variant="outline">Cancel</x-ui.button>
                        <x-ui.button type="submit" variant="primary" icon="send">Submit Complaint</x-ui.button>
                    </div>
                </div>
            </form>
        </x-ui.card>
    @endif
</x-layouts.app>
