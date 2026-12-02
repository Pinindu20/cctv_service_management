<x-layouts.app title="Notifications" subtitle="Job assignments, customer appointment updates, and admin notices">
    <x-slot:headerActions>
        @if ($notifications->isNotEmpty())
            <form method="POST" action="{{ route('technician.notifications.read-all') }}" data-notification-read-all-form>
                @csrf
                <x-ui.button type="submit" variant="outline" size="sm" icon="check-check">Mark All Read</x-ui.button>
            </form>
        @endif
    </x-slot:headerActions>

    <div id="nw-notifications-page-container" data-notifications-page>
    @if ($notifications->isEmpty())
        <x-ui.empty-state icon="bell" title="No Notifications" description="Assignments, customer schedule confirmations, and admin notices appear here." />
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
                            <form method="POST" action="{{ route('technician.notifications.read', $notification->id) }}" data-notification-read-form="{{ $notification->id }}">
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
</x-layouts.app>
