<x-layouts.app title="Notifications & Dispatch Alerts" subtitle="Monitor SLA breaches, urgent complaints, approvals, and message field technicians">
    <x-slot:headerActions>
        @if ($notifications->isNotEmpty())
            <form method="POST" action="{{ route('admin.notifications.read-all') }}" data-notification-read-all-form>
                @csrf
                <x-ui.button type="submit" variant="outline" size="sm" icon="check-check">Mark All Read</x-ui.button>
            </form>
        @endif
    </x-slot:headerActions>

    <div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
        <div class="lg:col-span-2 space-y-4" id="nw-notifications-page-container" data-notifications-page>
            @if ($notifications->isEmpty())
                <x-ui.empty-state icon="bell" title="No Admin Notifications" description="System alerts for urgent complaints, technician registrations, escalations, and SLA breaches appear here." />
            @else
                <x-ui.card :padding="false">
                    <div class="divide-y divide-slate-100" data-notifications-list>
                        @foreach ($notifications as $notification)
                            @php
                                $targetUrl = \App\Http\Controllers\Web\NotificationFeedController::resolveTargetUrlForUser(auth()->user(), (array) $notification->data);
                            @endphp
                            <div
                                data-notification-row="{{ $notification->id }}"
                                data-unread="{{ $notification->read_at === null ? '1' : '0' }}"
                                data-read-url="{{ route('notifications.ajax.read', $notification->id) }}"
                                @if ($targetUrl) data-target-url="{{ $targetUrl }}" @endif
                                @class([
                                    'px-5 py-4 flex items-start justify-between gap-4 transition-colors',
                                    'bg-brand-50/40' => $notification->read_at === null,
                                    'cursor-pointer hover:bg-slate-50/80' => (bool) $targetUrl,
                                ])
                            >
                                <div class="min-w-0 flex-1">
                                    <div class="flex items-center gap-2">
                                        <p class="text-sm font-semibold text-navy-900">{{ $notification->data['title'] ?? class_basename($notification->type) }}</p>
                                        @if ($notification->read_at === null)
                                            <span data-unread-pill><x-ui.badge variant="primary" dot>Unread</x-ui.badge></span>
                                        @endif
                                        @if (!empty($notification->data['event_type']))
                                            <x-ui.badge variant="neutral" size="sm">{{ $notification->data['event_type'] }}</x-ui.badge>
                                        @endif
                                    </div>
                                    <p class="text-xs text-slate-600 mt-1">{{ $notification->data['message'] ?? '' }}</p>
                                    <p class="text-[11px] text-slate-400 mt-1">
                                        {{ $notification->created_at?->timezone(config('app.timezone'))->format('d M Y, h:i A') }}
                                        @if ($targetUrl)
                                            <span class="ml-2 font-medium text-brand-600">Open &rarr;</span>
                                        @endif
                                    </p>
                                </div>
                                @if ($notification->read_at === null)
                                    <form method="POST" action="{{ route('admin.notifications.read', $notification->id) }}" data-notification-read-form="{{ $notification->id }}">
                                        @csrf
                                        @method('PATCH')
                                        <x-ui.button type="submit" size="xs" variant="outline" icon="check">Mark Read</x-ui.button>
                                    </form>
                                @endif
                            </div>
                        @endforeach
                    </div>
                </x-ui.card>

                <div class="mt-4">{{ $notifications->links() }}</div>
            @endif
        </div>

        <div>
            <x-ui.card title="Send Admin Message to Technicians" subtitle="Dispatches push (FCM), in-app, and optional email alerts">
                <form method="POST" action="{{ route('admin.notifications.send-message') }}" data-admin-broadcast-form class="space-y-4">
                    @csrf
                    <div>
                        <label class="block text-sm font-medium text-navy-900 mb-1.5">Recipients <span class="text-rose-500">*</span></label>
                        <select name="technician_ids[]" multiple required size="5" class="block w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-xs text-slate-900 focus:border-brand-500 focus:outline-none">
                            @foreach ($technicians as $tech)
                                <option value="{{ $tech->id }}">{{ $tech->user?->name }} ({{ $tech->employee_code }})</option>
                            @endforeach
                        </select>
                    </div>
                    <x-ui.input label="Subject" name="subject" placeholder="e.g. Emergency Dispatch Briefing" required />
                    <x-ui.textarea label="Message" name="body" rows="4" placeholder="Enter operational notice for field technicians..." required />
                    <label class="inline-flex items-center gap-2 text-xs text-slate-700">
                        <input type="checkbox" name="send_email" value="1" class="rounded border-slate-300 text-brand-600">
                        <span>Also send email copy</span>
                    </label>
                    <x-ui.button type="submit" variant="primary" icon="send" class="w-full justify-center">Send Broadcast</x-ui.button>
                </form>
            </x-ui.card>
        </div>
    </div>
</x-layouts.app>
