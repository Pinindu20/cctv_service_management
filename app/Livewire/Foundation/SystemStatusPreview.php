<?php

namespace App\Livewire\Foundation;

use Illuminate\View\View;
use Livewire\Component;

class SystemStatusPreview extends Component
{
    public string $filter = 'all';

    public string $viewState = 'ready';

    public function setFilter(string $filter): void
    {
        $this->filter = $filter;
    }

    public function setViewState(string $state): void
    {
        $this->viewState = $state;
    }

    public function render(): View
    {
        $checks = [
            ['name' => 'MySQL Database Connection', 'detail' => config('database.default').' / '.config('database.connections.mysql.database'), 'status' => 'operational', 'group' => 'core'],
            ['name' => 'Application Timezone', 'detail' => config('app.timezone').' (Tracking stored in UTC)', 'status' => 'operational', 'group' => 'core'],
            ['name' => 'Sanctum & Spatie RBAC', 'detail' => 'Sanctum v4 + Spatie Permission v6 configured', 'status' => 'operational', 'group' => 'auth'],
            ['name' => 'Public & Private Storage', 'detail' => 'Private disk unexposed; public linked to storage/', 'status' => 'operational', 'group' => 'storage'],
            ['name' => 'Queue & Notification Channels', 'detail' => 'Database queue (after_commit) + Mail/Database/FCM channel ready', 'status' => 'operational', 'group' => 'async'],
        ];

        $filtered = $this->filter === 'all'
            ? $checks
            : array_values(array_filter($checks, fn (array $item) => $item['group'] === $this->filter));

        return view('livewire.foundation.system-status-preview', [
            'checks' => $filtered,
        ]);
    }
}
