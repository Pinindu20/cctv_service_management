<?php

namespace App\Livewire\Admin;

use App\Models\Technician;
use App\Services\AdminDashboardService;
use App\Services\UserManagementService;
use Illuminate\View\View;
use Livewire\Attributes\On;
use Livewire\Component;

class DashboardOverview extends Component
{
    public int $chartMonths = 6;

    public function setChartMonths(int $months, AdminDashboardService $dashboardService): void
    {
        $this->chartMonths = in_array($months, [3, 6, 12], true) ? $months : 6;
        $this->dispatch('admin-charts-updated', charts: $dashboardService->getChartData($this->chartMonths));
    }

    #[On('reverb-dashboard-refresh')]
    public function refreshDashboard(AdminDashboardService $dashboardService): void
    {
        $this->dispatch('admin-charts-updated', charts: $dashboardService->getChartData($this->chartMonths));
    }

    public function approveTechnician(int $technicianId, UserManagementService $userManagementService, AdminDashboardService $dashboardService): void
    {
        $technician = Technician::query()->findOrFail($technicianId);
        $this->authorize('approve', $technician);

        $userManagementService->approveTechnician($technician, auth()->user());
        session()->flash('dashboard_notice', "Technician {$technician->user->name} approved.");

        $this->dispatch('admin-charts-updated', charts: $dashboardService->getChartData($this->chartMonths));
    }

    public function render(AdminDashboardService $dashboardService): View
    {
        return view('livewire.admin.dashboard-overview', [
            'stats' => $dashboardService->getStatistics(),
            'charts' => $dashboardService->getChartData($this->chartMonths),
            'sections' => $dashboardService->getSections(),
        ]);
    }
}
