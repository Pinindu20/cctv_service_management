@props([
    'title' => null,
    'subtitle' => null,
])

@php
    $user = auth()->user();
    $roleEnum = $user?->roleEnum();
    $unreadNotificationCount = $user ? $user->unreadNotifications()->count() : 0;
    $openJobsCount = $user
        ? (\App\Http\Controllers\Web\NotificationFeedController::openJobsCountForUser($user) ?? 0)
        : 0;
    $initialNotifications = $user
        ? \App\Http\Controllers\Web\NotificationFeedController::recentForUser($user)
        : [];
    $notificationsIndexRoute = match (true) {
        $user?->isAdmin() => route('admin.notifications.index'),
        $user?->isCustomer() => route('customer.notifications.index'),
        $user?->isTechnician() => route('technician.notifications.index'),
        default => null,
    };

    $route = request()->route();
    $routeName = (string) ($route?->getName() ?? '');
    $pageScope = match (true) {
        str_ends_with($routeName, '.dashboard') => 'dashboard',
        str_contains($routeName, '.complaints.') => 'complaints',
        str_contains($routeName, '.appointments.') => 'appointments',
        str_contains($routeName, '.billing.') => 'billing',
        str_contains($routeName, '.visits.') => 'visits',
        str_contains($routeName, '.reports.') => 'reports',
        str_contains($routeName, '.users.') => 'users',
        str_contains($routeName, '.customers.') => 'customers',
        str_contains($routeName, '.technicians.') => 'technicians',
        str_contains($routeName, '.worksites.') => 'worksites',
        str_contains($routeName, '.assets.') => 'assets',
        str_contains($routeName, '.availability.') => 'availability',
        str_contains($routeName, '.feedback.') => 'feedback',
        str_contains($routeName, '.tracking.') => 'tracking',
        str_contains($routeName, '.analytics.') => 'analytics',
        str_contains($routeName, '.categories.') => 'categories',
        str_contains($routeName, '.materials.') => 'materials',
        str_contains($routeName, '.expenses.') => 'expenses',
        str_contains($routeName, '.company.') => 'settings',
        str_contains($routeName, '.districts.') => 'districts',
        str_contains($routeName, '.positions.') => 'positions',
        default => '',
    };
    $entityParam = $route?->parameter('complaint')
        ?? $route?->parameter('visit')
        ?? $route?->parameter('report')
        ?? $route?->parameter('customer')
        ?? $route?->parameter('technician')
        ?? $route?->parameter('worksite')
        ?? $route?->parameter('asset');
    $pageEntityId = $entityParam instanceof \Illuminate\Database\Eloquent\Model
        ? (string) $entityParam->getKey()
        : (is_scalar($entityParam) ? (string) $entityParam : '');
    $pageIsForm = (str_ends_with($routeName, '.create') || str_ends_with($routeName, '.edit')) ? '1' : '0';
    $pageLivewire = $routeName === 'admin.dashboard' ? 'admin.dashboard' : '';

    $adminNavGroups = [
        [
            'heading' => 'Operations',
            'items' => [
                ['label' => 'Dashboard', 'icon' => 'layout-dashboard', 'href' => route('admin.dashboard'), 'active' => request()->routeIs('admin.dashboard')],
                ['label' => 'Customers', 'icon' => 'users', 'href' => route('admin.customers.index'), 'active' => request()->routeIs('admin.customers.*')],
                ['label' => 'Worksites', 'icon' => 'map-pin', 'href' => route('admin.worksites.index'), 'active' => request()->routeIs('admin.worksites.*')],
                ['label' => 'Technicians', 'icon' => 'hard-hat', 'href' => route('admin.technicians.index'), 'active' => request()->routeIs('admin.technicians.*')],
                ['label' => 'Complaints', 'icon' => 'ticket', 'href' => route('admin.complaints.index'), 'active' => request()->routeIs('admin.complaints.*')],
                ['label' => 'Appointments', 'icon' => 'calendar-clock', 'href' => route('admin.appointments.index'), 'active' => request()->routeIs('admin.appointments.*')],
                ['label' => 'Live Tracking', 'icon' => 'map-pinned', 'href' => route('admin.tracking.index'), 'active' => request()->routeIs('admin.tracking.*')],
            ],
        ],
        [
            'heading' => 'Master Data',
            'items' => [
                ['label' => 'Service Categories', 'icon' => 'layers', 'href' => route('admin.categories.index'), 'active' => request()->routeIs('admin.categories.*')],
                ['label' => 'Technician Positions', 'icon' => 'award', 'href' => route('admin.positions.index'), 'active' => request()->routeIs('admin.positions.*')],
                ['label' => 'Districts & Towns', 'icon' => 'map', 'href' => route('admin.districts.index'), 'active' => request()->routeIs('admin.districts.*')],
                ['label' => 'Equipment & Assets', 'icon' => 'cctv', 'href' => route('admin.assets.index'), 'active' => request()->routeIs('admin.assets.*')],
                ['label' => 'Materials', 'icon' => 'package', 'href' => route('admin.materials.index'), 'active' => request()->routeIs('admin.materials.*')],
                ['label' => 'Expenses', 'icon' => 'receipt', 'href' => route('admin.expenses.index'), 'active' => request()->routeIs('admin.expenses.*')],
            ],
        ],
        [
            'heading' => 'Reports & System',
            'items' => [
                ['label' => 'Maintenance Reports', 'icon' => 'clipboard-check', 'href' => route('admin.reports.index'), 'active' => request()->routeIs('admin.reports.*')],
                ['label' => 'Analytics', 'icon' => 'bar-chart-3', 'href' => route('admin.analytics.index'), 'active' => request()->routeIs('admin.analytics.*')],
                ['label' => 'Notifications', 'icon' => 'bell', 'href' => route('admin.notifications.index'), 'active' => request()->routeIs('admin.notifications.*'), 'is_notifications' => true, 'badge' => $unreadNotificationCount],
                ['label' => 'Settings', 'icon' => 'settings', 'href' => route('admin.company.edit'), 'active' => request()->routeIs('admin.company.*')],
            ],
        ],
    ];
@endphp

<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" class="h-full bg-slate-50">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">

    <title>{{ $title ? $title.' — ' : '' }}{{ config('app.name') }}</title>

    <link rel="preconnect" href="https://fonts.bunny.net">
    <link href="https://fonts.bunny.net/css?family=plus-jakarta-sans:400,500,600,700|jetbrains-mono:400,500" rel="stylesheet" />

    @vite(['resources/css/app.css', 'resources/js/app.js'])
    @livewireStyles
</head>
<body
    class="h-full text-slate-800 antialiased"
    @if ($user)
        data-user-id="{{ $user->id }}"
        data-user-role="{{ $roleEnum?->value ?? '' }}"
        data-notifications-read-all-url="{{ route('notifications.ajax.read-all') }}"
        data-notifications-index-url="{{ $notificationsIndexRoute }}"
    @endif
>
    @if ($user)
        <script type="application/json" id="nw-initial-notifications">@json($initialNotifications)</script>
    @endif
    <div
        x-data="{
            sidebarOpen: false,
            sidebarCollapsed: localStorage.getItem('nw_sidebar_collapsed') === 'true',
            toggleCollapse() {
                this.sidebarCollapsed = !this.sidebarCollapsed;
                localStorage.setItem('nw_sidebar_collapsed', this.sidebarCollapsed);
            }
        }"
        class="min-h-screen flex bg-slate-50"
    >
        {{-- Mobile Sidebar Backdrop --}}
        <div
            x-show="sidebarOpen"
            x-cloak
            x-transition.opacity
            x-on:click="sidebarOpen = false"
            class="fixed inset-0 z-40 bg-navy-950/60 backdrop-blur-xs lg:hidden"
        ></div>

        {{-- Navy Collapsible Sidebar --}}
        <aside
            :class="[
                sidebarOpen ? 'translate-x-0' : '-translate-x-full',
                sidebarCollapsed ? 'lg:w-20' : 'lg:w-68'
            ]"
            class="fixed inset-y-0 left-0 z-50 w-68 bg-navy-950 text-slate-200 flex flex-col transition-all duration-200 ease-out lg:translate-x-0 lg:static lg:shrink-0 border-r border-navy-800/80"
        >
            {{-- Brand Header --}}
            <div class="h-16 px-4 flex items-center justify-between border-b border-navy-800/80">
                <a href="{{ $user ? route($user->dashboardRouteName()) : route('home') }}" class="flex items-center gap-3 min-w-0">
                    <div class="w-9 h-9 rounded-xl bg-brand-600 text-white flex items-center justify-center shrink-0 shadow-sm shadow-brand-950/50">
                        <x-ui.icon name="shield-check" class="w-5 h-5" />
                    </div>
                    <div class="leading-tight truncate" x-show="!sidebarCollapsed" x-transition.opacity>
                        <span class="block text-sm font-bold tracking-tight text-white">NetWatch Ops</span>
                        <span class="block text-[11px] text-slate-400">CCTV &amp; Network Service</span>
                    </div>
                </a>

                <button
                    type="button"
                    x-on:click="sidebarOpen = false"
                    class="lg:hidden p-1.5 rounded-lg text-slate-400 hover:text-white hover:bg-navy-800 cursor-pointer"
                    aria-label="Close sidebar"
                >
                    <x-ui.icon name="x" class="w-4 h-4" />
                </button>

                <button
                    type="button"
                    x-on:click="toggleCollapse()"
                    class="hidden lg:inline-flex p-1.5 rounded-lg text-slate-400 hover:text-white hover:bg-navy-800 cursor-pointer"
                    :title="sidebarCollapsed ? 'Expand sidebar' : 'Collapse sidebar'"
                    aria-label="Toggle sidebar width"
                >
                    <x-ui.icon name="panel-left-close" class="w-4 h-4" x-show="!sidebarCollapsed" />
                    <x-ui.icon name="panel-left-open" class="w-4 h-4" x-show="sidebarCollapsed" x-cloak />
                </button>
            </div>

            {{-- Sidebar Navigation --}}
            <nav class="flex-1 overflow-y-auto px-3 py-4 space-y-5">
                @if ($user?->isAdmin())
                    @foreach ($adminNavGroups as $group)
                        <div>
                            <p
                                x-show="!sidebarCollapsed"
                                class="px-3 text-[11px] font-semibold uppercase tracking-wider text-slate-400 mb-1.5"
                            >
                                {{ $group['heading'] }}
                            </p>
                            <div class="space-y-0.5">
                                @foreach ($group['items'] as $item)
                                    <a
                                        href="{{ $item['href'] }}"
                                        title="{{ $item['label'] }}"
                                        @class([
                                            'flex items-center justify-between gap-3 px-3 py-2 rounded-lg text-sm font-medium transition-colors',
                                            'bg-brand-600 text-white shadow-xs' => $item['active'],
                                            'text-slate-300 hover:bg-navy-900 hover:text-white' => ! $item['active'],
                                        ])
                                        :class="sidebarCollapsed ? 'lg:justify-center lg:px-2' : ''"
                                    >
                                        <span class="flex items-center gap-3 min-w-0">
                                            <x-ui.icon :name="$item['icon']" class="w-4 h-4 shrink-0" />
                                            <span x-show="!sidebarCollapsed" class="truncate">{{ $item['label'] }}</span>
                                        </span>
                                        @if (!empty($item['is_notifications']))
                                            <span
                                                data-unread-badge
                                                x-show="!sidebarCollapsed"
                                                @class([
                                                    'px-2 py-0.5 text-[11px] rounded-full bg-brand-500 text-white font-semibold',
                                                    'hidden' => ($item['badge'] ?? 0) <= 0,
                                                ])
                                            >{{ $item['badge'] ?? 0 }}</span>
                                        @endif
                                    </a>
                                @endforeach
                            </div>
                        </div>
                    @endforeach
                @elseif ($user?->isCustomer())
                    @php
                        $customerNav = [
                            ['label' => 'Dashboard', 'icon' => 'layout-dashboard', 'href' => route('customer.dashboard'), 'active' => request()->routeIs('customer.dashboard')],
                            ['label' => 'Worksites', 'icon' => 'building-2', 'href' => route('customer.worksites.index'), 'active' => request()->routeIs('customer.worksites.*')],
                            ['label' => 'Submit Complaint', 'icon' => 'plus-circle', 'href' => route('customer.complaints.create'), 'active' => request()->routeIs('customer.complaints.create')],
                            ['label' => 'Complaint History', 'icon' => 'ticket', 'href' => route('customer.complaints.index'), 'active' => request()->routeIs('customer.complaints.*') && ! request()->routeIs('customer.complaints.create')],
                            ['label' => 'Appointment History', 'icon' => 'calendar-clock', 'href' => route('customer.appointments.index'), 'active' => request()->routeIs('customer.appointments.*')],
                            ['label' => 'Billing', 'icon' => 'receipt', 'href' => route('customer.billing.index'), 'active' => request()->routeIs('customer.billing.*')],
                            ['label' => 'Notifications', 'icon' => 'bell', 'href' => route('customer.notifications.index'), 'active' => request()->routeIs('customer.notifications.*'), 'is_notifications' => true, 'badge' => $unreadNotificationCount],
                            ['label' => 'Feedback', 'icon' => 'message-square-heart', 'href' => route('customer.feedback.index'), 'active' => request()->routeIs('customer.feedback.*')],
                        ];
                    @endphp
                    <div>
                        <p x-show="!sidebarCollapsed" class="px-3 text-[11px] font-semibold uppercase tracking-wider text-slate-400 mb-1.5">Customer Portal</p>
                        <div class="space-y-0.5">
                            @foreach ($customerNav as $item)
                                <a
                                    href="{{ $item['href'] }}"
                                    title="{{ $item['label'] }}"
                                    @class([
                                        'flex items-center justify-between gap-3 px-3 py-2 rounded-lg text-sm font-medium transition-colors',
                                        'bg-brand-600 text-white shadow-xs' => $item['active'],
                                        'text-slate-300 hover:bg-navy-900 hover:text-white' => ! $item['active'],
                                    ])
                                    :class="sidebarCollapsed ? 'lg:justify-center lg:px-2' : ''"
                                >
                                    <span class="flex items-center gap-3 min-w-0">
                                        <x-ui.icon :name="$item['icon']" class="w-4 h-4 shrink-0" />
                                        <span x-show="!sidebarCollapsed" class="truncate">{{ $item['label'] }}</span>
                                    </span>
                                    @if (!empty($item['is_notifications']))
                                        <span
                                            data-unread-badge
                                            x-show="!sidebarCollapsed"
                                            @class([
                                                'px-2 py-0.5 text-[11px] rounded-full bg-brand-500 text-white font-semibold',
                                                'hidden' => ($item['badge'] ?? 0) <= 0,
                                            ])
                                        >{{ $item['badge'] ?? 0 }}</span>
                                    @endif
                                </a>
                            @endforeach
                        </div>
                    </div>
                @elseif ($user?->isTechnician())
                    <div>
                        <p x-show="!sidebarCollapsed" class="px-3 text-[11px] font-semibold uppercase tracking-wider text-slate-400 mb-1.5">Technician Portal</p>
                        <div class="space-y-1">
                            <a href="{{ route('technician.dashboard') }}" @class([
                                'flex items-center gap-3 px-3 py-2.5 rounded-lg text-sm font-medium transition-colors',
                                'bg-brand-600 text-white shadow-xs' => request()->routeIs('technician.dashboard'),
                                'text-slate-300 hover:bg-navy-900 hover:text-white' => ! request()->routeIs('technician.dashboard'),
                            ])>
                                <x-ui.icon name="hard-hat" class="w-4 h-4 shrink-0" />
                                <span x-show="!sidebarCollapsed">Field Dashboard</span>
                            </a>
                            <a href="{{ route('technician.complaints.index') }}" @class([
                                'flex items-center justify-between gap-3 px-3 py-2.5 rounded-lg text-sm font-medium transition-colors',
                                'bg-brand-600 text-white shadow-xs' => request()->routeIs('technician.complaints.*'),
                                'text-slate-300 hover:bg-navy-900 hover:text-white' => ! request()->routeIs('technician.complaints.*'),
                            ])>
                                <span class="flex items-center gap-3 min-w-0">
                                    <x-ui.icon name="ticket" class="w-4 h-4 shrink-0" />
                                    <span x-show="!sidebarCollapsed">Assigned &amp; Open Jobs</span>
                                </span>
                                <span
                                    data-open-jobs-badge
                                    x-show="!sidebarCollapsed"
                                    @class([
                                        'px-2 py-0.5 text-[11px] rounded-full bg-emerald-500 text-white font-semibold',
                                        'hidden' => $openJobsCount <= 0,
                                    ])
                                >{{ $openJobsCount }}</span>
                            </a>
                            <a href="{{ route('technician.appointments.index') }}" @class([
                                'flex items-center gap-3 px-3 py-2.5 rounded-lg text-sm font-medium transition-colors',
                                'bg-brand-600 text-white shadow-xs' => request()->routeIs('technician.appointments.*'),
                                'text-slate-300 hover:bg-navy-900 hover:text-white' => ! request()->routeIs('technician.appointments.*'),
                            ])>
                                <x-ui.icon name="calendar-clock" class="w-4 h-4 shrink-0" />
                                <span x-show="!sidebarCollapsed">Appointments</span>
                            </a>
                            @if ($user->technicianProfile?->isApproved())
                                <a href="{{ route('technician.customers.index') }}" @class([
                                    'flex items-center gap-3 px-3 py-2.5 rounded-lg text-sm font-medium transition-colors',
                                    'bg-brand-600 text-white shadow-xs' => request()->routeIs('technician.customers.*'),
                                    'text-slate-300 hover:bg-navy-900 hover:text-white' => ! request()->routeIs('technician.customers.*'),
                                ])>
                                    <x-ui.icon name="users" class="w-4 h-4 shrink-0" />
                                    <span x-show="!sidebarCollapsed">Customers</span>
                                </a>
                                <a href="{{ route('technician.materials.index') }}" @class([
                                    'flex items-center gap-3 px-3 py-2.5 rounded-lg text-sm font-medium transition-colors',
                                    'bg-brand-600 text-white shadow-xs' => request()->routeIs('technician.materials.*'),
                                    'text-slate-300 hover:bg-navy-900 hover:text-white' => ! request()->routeIs('technician.materials.*'),
                                ])>
                                    <x-ui.icon name="package" class="w-4 h-4 shrink-0" />
                                    <span x-show="!sidebarCollapsed">Materials</span>
                                </a>
                                <a href="{{ route('technician.billing.index') }}" @class([
                                    'flex items-center gap-3 px-3 py-2.5 rounded-lg text-sm font-medium transition-colors',
                                    'bg-brand-600 text-white shadow-xs' => request()->routeIs('technician.billing.*'),
                                    'text-slate-300 hover:bg-navy-900 hover:text-white' => ! request()->routeIs('technician.billing.*'),
                                ])>
                                    <x-ui.icon name="receipt" class="w-4 h-4 shrink-0" />
                                    <span x-show="!sidebarCollapsed">Direct Billing</span>
                                </a>
                            @endif
                            <a href="{{ route('technician.notifications.index') }}" @class([
                                'flex items-center justify-between gap-3 px-3 py-2.5 rounded-lg text-sm font-medium transition-colors',
                                'bg-brand-600 text-white shadow-xs' => request()->routeIs('technician.notifications.*'),
                                'text-slate-300 hover:bg-navy-900 hover:text-white' => ! request()->routeIs('technician.notifications.*'),
                            ])>
                                <span class="flex items-center gap-3 min-w-0">
                                    <x-ui.icon name="bell" class="w-4 h-4 shrink-0" />
                                    <span x-show="!sidebarCollapsed">Notifications</span>
                                </span>
                                <span
                                    data-unread-badge
                                    x-show="!sidebarCollapsed"
                                    @class([
                                        'px-2 py-0.5 text-[11px] rounded-full bg-brand-500 text-white font-semibold',
                                        'hidden' => $unreadNotificationCount <= 0,
                                    ])
                                >{{ $unreadNotificationCount }}</span>
                            </a>
                            <a href="{{ route('technician.availability.index') }}" @class([
                                'flex items-center gap-3 px-3 py-2.5 rounded-lg text-sm font-medium transition-colors',
                                'bg-brand-600 text-white shadow-xs' => request()->routeIs('technician.availability.*'),
                                'text-slate-300 hover:bg-navy-900 hover:text-white' => ! request()->routeIs('technician.availability.*'),
                            ])>
                                <x-ui.icon name="calendar-days" class="w-4 h-4 shrink-0" />
                                <span x-show="!sidebarCollapsed">Availability &amp; Leave</span>
                            </a>
                        </div>
                    </div>
                @endif

                <div>
                    <p x-show="!sidebarCollapsed" class="px-3 text-[11px] font-semibold uppercase tracking-wider text-slate-400 mb-1.5">Account</p>
                    <div class="space-y-0.5">
                        <a href="{{ route('profile.edit') }}" title="Profile & Security" @class([
                            'flex items-center gap-3 px-3 py-2 rounded-lg text-sm font-medium transition-colors',
                            'bg-brand-600 text-white shadow-xs' => request()->routeIs('profile.*'),
                            'text-slate-300 hover:bg-navy-900 hover:text-white' => ! request()->routeIs('profile.*'),
                        ]) :class="sidebarCollapsed ? 'lg:justify-center lg:px-2' : ''">
                            <x-ui.icon name="user-cog" class="w-4 h-4" />
                            <span x-show="!sidebarCollapsed">Profile &amp; Security</span>
                        </a>
                        @if ($user?->isAdmin())
                            <a href="{{ route('admin.users.index') }}" title="All Accounts" @class([
                                'flex items-center gap-3 px-3 py-2 rounded-lg text-sm font-medium transition-colors',
                                'bg-brand-600 text-white shadow-xs' => request()->routeIs('admin.users.*') && ! request()->query('role'),
                                'text-slate-300 hover:bg-navy-900 hover:text-white' => ! (request()->routeIs('admin.users.*') && ! request()->query('role')),
                            ]) :class="sidebarCollapsed ? 'lg:justify-center lg:px-2' : ''">
                                <x-ui.icon name="shield" class="w-4 h-4" />
                                <span x-show="!sidebarCollapsed">User Directory</span>
                            </a>
                        @endif
                    </div>
                </div>
            </nav>

            {{-- Sidebar Footer --}}
            @if ($user)
                <div class="p-3.5 border-t border-navy-800/80 bg-navy-900/60 space-y-2.5">
                    <div class="flex items-center gap-3" :class="sidebarCollapsed ? 'lg:justify-center' : ''">
                        <div class="w-9 h-9 rounded-full bg-brand-600/20 text-brand-300 border border-brand-500/30 flex items-center justify-center text-xs font-bold shrink-0">
                            {{ strtoupper(substr($user->name, 0, 2)) }}
                        </div>
                        <div class="min-w-0 flex-1" x-show="!sidebarCollapsed">
                            <p class="text-xs font-semibold text-white truncate">{{ $user->name }}</p>
                            <p class="text-[11px] text-slate-400 truncate">{{ $roleEnum?->label() ?? 'User' }}</p>
                        </div>
                    </div>
                    <form method="POST" action="{{ route('logout') }}">
                        @csrf
                        <button type="submit" title="Sign Out" class="w-full flex items-center justify-center gap-2 px-3 py-1.5 rounded-lg text-xs font-medium text-slate-300 bg-navy-800/80 hover:bg-navy-800 hover:text-white transition-colors cursor-pointer">
                            <x-ui.icon name="log-out" class="w-3.5 h-3.5 shrink-0" />
                            <span x-show="!sidebarCollapsed">Sign Out</span>
                        </button>
                    </form>
                </div>
            @endif
        </aside>

        {{-- Main Content Shell --}}
        <div class="flex-1 flex flex-col min-w-0">
            {{-- Top Sticky Header --}}
            <header class="sticky top-0 z-30 h-16 bg-white/95 backdrop-blur border-b border-slate-200/80 px-4 sm:px-6 lg:px-8 flex items-center justify-between gap-4">
                <div class="flex items-center gap-3 min-w-0">
                    <button
                        type="button"
                        x-on:click="sidebarOpen = true"
                        class="lg:hidden p-2 rounded-lg text-slate-600 hover:bg-slate-100 cursor-pointer"
                        aria-label="Open navigation"
                    >
                        <x-ui.icon name="menu" class="w-5 h-5" />
                    </button>

                    <div class="min-w-0">
                        <h1 class="text-base sm:text-lg font-bold text-navy-950 truncate">
                            {{ $title ?? 'Dashboard' }}
                        </h1>
                        @if ($subtitle)
                            <p class="text-xs text-slate-500 truncate hidden sm:block">{{ $subtitle }}</p>
                        @endif
                    </div>
                </div>

                <div class="flex items-center gap-2.5 sm:gap-3">
                    <div class="hidden md:flex items-center gap-1.5 px-2.5 py-1 rounded-full bg-slate-100 text-slate-600 text-xs font-medium">
                        <x-ui.icon name="clock" class="w-3.5 h-3.5 text-brand-600" />
                        <span>{{ config('app.timezone') }}</span>
                    </div>

                    @if ($user)
                        {{-- Live Notification Bell & Popover --}}
                        <div class="relative" id="nw-live-bell-root" x-data="{ open: false }" x-on:keydown.escape.window="open = false" x-on:click.outside="open = false">
                            <button
                                type="button"
                                x-on:click="open = !open"
                                class="relative inline-flex items-center justify-center w-9 h-9 rounded-lg border border-slate-200 bg-white text-slate-600 hover:text-navy-950 hover:bg-slate-50 transition-colors cursor-pointer"
                                aria-label="Notifications"
                                title="Live Notifications"
                            >
                                <x-ui.icon name="bell" class="w-4 h-4" />
                                <span
                                    data-unread-badge
                                    @class([
                                        'absolute -top-1.5 -right-1.5 min-w-[18px] h-[18px] px-1 rounded-full bg-rose-600 text-white text-[10px] font-bold flex items-center justify-center shadow-xs',
                                        'hidden' => $unreadNotificationCount <= 0,
                                    ])
                                >{{ $unreadNotificationCount }}</span>
                            </button>

                            <div
                                x-show="open"
                                x-cloak
                                x-transition
                                class="absolute right-0 mt-2 w-80 sm:w-96 rounded-xl border border-slate-200 bg-white shadow-2xl ring-1 ring-slate-950/5 overflow-hidden z-50"
                            >
                                <div class="px-4 py-3 border-b border-slate-100 bg-slate-50/70 flex items-center justify-between gap-2">
                                    <div class="flex items-center gap-2">
                                        <span class="text-xs font-bold text-navy-950">Notifications</span>
                                        <span
                                            data-unread-badge
                                            @class([
                                                'px-1.5 py-0.5 rounded-full bg-brand-100 text-brand-700 text-[10px] font-bold',
                                                'hidden' => $unreadNotificationCount <= 0,
                                            ])
                                        >{{ $unreadNotificationCount }}</span>
                                    </div>
                                    <button
                                        type="button"
                                        data-bell-mark-all
                                        @class([
                                            'text-[11px] font-semibold text-brand-600 hover:text-brand-700 cursor-pointer',
                                            'hidden' => $unreadNotificationCount <= 0,
                                        ])
                                    >
                                        Mark all read
                                    </button>
                                </div>

                                <div id="nw-bell-list" class="max-h-80 overflow-y-auto divide-y divide-slate-100">
                                    <div class="px-4 py-6 text-center text-xs text-slate-400">Loading notifications...</div>
                                </div>

                                @if ($notificationsIndexRoute)
                                    <div class="px-4 py-2.5 border-t border-slate-100 bg-slate-50/70 text-center">
                                        <a href="{{ $notificationsIndexRoute }}" class="text-xs font-semibold text-brand-600 hover:text-brand-700">
                                            View All Notifications &rarr;
                                        </a>
                                    </div>
                                @endif
                            </div>
                        </div>
                    @endif

                    @if ($roleEnum)
                        <x-ui.badge variant="primary">{{ $roleEnum->label() }}</x-ui.badge>
                    @endif

                    <div id="nw-header-actions" data-ajax-links class="flex items-center gap-2">
                        @isset($headerActions)
                            {{ $headerActions }}
                        @endisset
                    </div>
                </div>
            </header>

            {{-- Toaster Notifications --}}
            <x-ui.toaster />

            {{-- Page Body --}}
            <main
                id="nw-main-content"
                data-ajax-has-errors="{{ $errors->any() ? '1' : '0' }}"
                data-page-scope="{{ $pageScope }}"
                data-page-entity-id="{{ $pageEntityId }}"
                data-page-is-form="{{ $pageIsForm }}"
                data-page-livewire="{{ $pageLivewire }}"
                class="flex-1 px-4 sm:px-6 lg:px-8 py-6 max-w-7xl w-full mx-auto"
            >
                {{ $slot ?? '' }}
                @yield('content')
            </main>
        </div>
    </div>

    @livewireScripts
</body>
</html>
