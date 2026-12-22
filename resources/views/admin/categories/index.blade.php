<x-layouts.app title="Complaint Categories & Service Types" subtitle="Dynamically manage CCTV and network complaint categories, SLA hours, and service types">
    <div class="grid grid-cols-1 xl:grid-cols-3 gap-6">
        {{-- Left Column: Create Category + Create Service Type --}}
        <div class="space-y-6">
            <x-ui.card title="Add Complaint Category">
                <form method="POST" action="{{ route('admin.categories.store') }}" class="space-y-4">
                    @csrf
                    <x-ui.input label="Category Name" name="name" placeholder="e.g. Access Control" required />
                    <x-ui.textarea label="Description" name="description" rows="2" placeholder="Brief scope of issues covered..." />
                    <x-ui.input label="Sort Order" name="sort_order" type="number" min="0" :value="old('sort_order', $nextSortOrder)" />
                    <x-ui.button type="submit" variant="primary" icon="plus" class="w-full justify-center">Create Category</x-ui.button>
                </form>
            </x-ui.card>

            <x-ui.card title="Add Service Type">
                <form method="POST" action="{{ route('admin.service-types.store') }}" class="space-y-4">
                    @csrf
                    <x-ui.select
                        label="Category"
                        name="category_id"
                        :options="$categories->pluck('name', 'id')->all()"
                        placeholder="Select category..."
                        required
                    />
                    <x-ui.input label="Service Type Name" name="name" placeholder="e.g. Camera Not Working" required />
                    <div class="grid grid-cols-2 gap-3">
                        <x-ui.input label="Est. Duration (min)" name="estimated_duration_minutes" type="number" min="15" :value="old('estimated_duration_minutes')" placeholder="Optional" />
                        <x-ui.input label="Default SLA (hrs)" name="default_sla_hours" type="number" min="1" :value="old('default_sla_hours')" placeholder="Optional" />
                    </div>
                    <x-ui.button type="submit" variant="secondary" icon="layers" class="w-full justify-center">Add Service Type</x-ui.button>
                </form>
            </x-ui.card>
        </div>

        {{-- Right Column: Categories & Nested Service Types --}}
        <div class="xl:col-span-2 space-y-5">
            @forelse ($categories as $category)
                <x-ui.card x-data="{ editingCat: false, expanded: false }">
                    <div class="flex flex-wrap items-start justify-between gap-4 pb-4 border-b border-slate-100">
                        <div>
                            <div class="flex items-center gap-2.5">
                                <h3 class="text-base font-bold text-navy-900">{{ $category->name }}</h3>
                                <x-ui.badge :variant="$category->is_active ? 'success' : 'neutral'" dot>
                                    {{ $category->is_active ? 'Active' : 'Inactive' }}
                                </x-ui.badge>
                                <span class="text-xs text-slate-400 font-mono">{{ $category->slug }}</span>
                            </div>
                            @if ($category->description)
                                <p class="text-xs text-slate-600 mt-1">{{ $category->description }}</p>
                            @endif
                            <p class="text-[11px] text-slate-400 mt-1">{{ $category->complaints_count }} complaint(s) logged under this category</p>
                        </div>

                        <div class="flex items-center gap-2">
                            <x-ui.button type="button" size="xs" variant="outline" icon="pencil" x-on:click="editingCat = !editingCat">
                                Edit
                            </x-ui.button>

                            <form method="POST" action="{{ route('admin.categories.toggle', $category) }}">
                                @csrf
                                @method('PATCH')
                                <x-ui.button type="submit" size="xs" variant="outline">
                                    {{ $category->is_active ? 'Deactivate' : 'Activate' }}
                                </x-ui.button>
                            </form>

                            @if ($category->complaints_count === 0 && $category->serviceTypes->isEmpty())
                                <form method="POST" action="{{ route('admin.categories.destroy', $category) }}" onsubmit="return confirm('Delete this category?');">
                                    @csrf
                                    @method('DELETE')
                                    <x-ui.button type="submit" size="xs" variant="danger" icon="trash-2">Delete</x-ui.button>
                                </form>
                            @endif
                        </div>
                    </div>

                    <form
                        x-show="editingCat"
                        x-cloak
                        method="POST"
                        action="{{ route('admin.categories.update', $category) }}"
                        class="mt-4 p-3.5 rounded-lg bg-slate-50 border border-slate-200 grid grid-cols-1 sm:grid-cols-3 gap-3"
                    >
                        @csrf
                        @method('PUT')
                        <x-ui.input label="Name" name="name" :value="$category->name" required />
                        <x-ui.input label="Sort Order" name="sort_order" type="number" min="0" :value="$category->sort_order" />
                        <x-ui.input label="Description" name="description" :value="$category->description" />
                        <div class="sm:col-span-3 flex justify-end gap-2">
                            <x-ui.button type="button" size="xs" variant="outline" x-on:click="editingCat = false">Cancel</x-ui.button>
                            <x-ui.button type="submit" size="xs" variant="primary">Save Category</x-ui.button>
                        </div>
                    </form>

                    <div class="mt-4">
                        <button
                            type="button"
                            x-on:click="expanded = !expanded"
                            :aria-expanded="expanded.toString()"
                            class="w-full flex items-center justify-between gap-3 rounded-lg px-2.5 py-2 -mx-2.5 hover:bg-slate-50 transition-colors cursor-pointer"
                        >
                            <span class="text-xs font-semibold uppercase tracking-wider text-slate-600">
                                Service Types ({{ $category->serviceTypes->count() }})
                            </span>
                            <x-ui.icon
                                name="chevron-down"
                                class="w-4 h-4 text-slate-500 transition-transform duration-200"
                                x-bind:class="expanded ? 'rotate-180' : ''"
                            />
                        </button>

                        <div x-show="expanded" x-cloak class="mt-3 space-y-2">
                            @forelse ($category->serviceTypes as $serviceType)
                                @php
                                    $serviceMeta = collect([
                                        $serviceType->estimated_duration_minutes !== null ? 'Est. '.$serviceType->estimated_duration_minutes.' mins' : null,
                                        $serviceType->default_sla_hours !== null ? 'Default SLA '.$serviceType->default_sla_hours.'h' : null,
                                        $serviceType->complaints_count.' ticket(s)',
                                    ])->filter()->implode(' · ');
                                @endphp
                                <div x-data="{ editingType: false }" class="rounded-lg border border-slate-200/80 bg-slate-50/70 px-3.5 py-2.5">
                                    <div class="flex flex-wrap items-center justify-between gap-3">
                                        <div>
                                            <div class="flex items-center gap-2">
                                                <span class="text-sm font-medium text-navy-900">{{ $serviceType->name }}</span>
                                                <x-ui.badge :variant="$serviceType->is_active ? 'success' : 'neutral'" size="sm">
                                                    {{ $serviceType->is_active ? 'Active' : 'Inactive' }}
                                                </x-ui.badge>
                                            </div>
                                            <p class="text-xs text-slate-500 mt-0.5">{{ $serviceMeta !== '' ? $serviceMeta : '—' }}</p>
                                        </div>

                                        <div class="flex items-center gap-2">
                                            <x-ui.button type="button" size="xs" variant="outline" icon="pencil" x-on:click="editingType = !editingType">
                                                Edit
                                            </x-ui.button>
                                            <form method="POST" action="{{ route('admin.service-types.toggle', $serviceType) }}">
                                                @csrf
                                                @method('PATCH')
                                                <x-ui.button type="submit" size="xs" variant="outline">
                                                    {{ $serviceType->is_active ? 'Disable' : 'Enable' }}
                                                </x-ui.button>
                                            </form>
                                            @if ($serviceType->complaints_count === 0)
                                                <form method="POST" action="{{ route('admin.service-types.destroy', $serviceType) }}" onsubmit="return confirm('Delete this service type?');">
                                                    @csrf
                                                    @method('DELETE')
                                                    <x-ui.button type="submit" size="xs" variant="danger" icon="trash-2">Remove</x-ui.button>
                                                </form>
                                            @endif
                                        </div>
                                    </div>

                                    <form
                                        x-show="editingType"
                                        x-cloak
                                        method="POST"
                                        action="{{ route('admin.service-types.update', $serviceType) }}"
                                        class="mt-3 pt-3 border-t border-slate-200 grid grid-cols-1 sm:grid-cols-4 gap-2.5"
                                    >
                                        @csrf
                                        @method('PUT')
                                        <input type="hidden" name="category_id" value="{{ $category->id }}">
                                        <div class="sm:col-span-2">
                                            <x-ui.input label="Service Type Name" name="name" :value="$serviceType->name" required />
                                        </div>
                                        <x-ui.input label="Duration (min)" name="estimated_duration_minutes" type="number" min="15" :value="$serviceType->estimated_duration_minutes" placeholder="Optional" />
                                        <x-ui.input label="SLA (hrs)" name="default_sla_hours" type="number" min="1" :value="$serviceType->default_sla_hours" placeholder="Optional" />
                                        <div class="sm:col-span-4 flex justify-end gap-2">
                                            <x-ui.button type="button" size="xs" variant="outline" x-on:click="editingType = false">Cancel</x-ui.button>
                                            <x-ui.button type="submit" size="xs" variant="primary">Save Service Type</x-ui.button>
                                        </div>
                                    </form>
                                </div>
                            @empty
                                <p class="text-xs text-slate-500 italic py-2">No service types configured yet under {{ $category->name }}.</p>
                            @endforelse
                        </div>
                    </div>
                </x-ui.card>
            @empty
                <x-ui.empty-state icon="layers" title="No Categories Found" description="Create your first CCTV or Network complaint category using the form on the left." />
            @endforelse
        </div>
    </div>
</x-layouts.app>
