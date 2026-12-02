<?php

namespace App\Http\Controllers\Web\Admin;

use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

class ModulePlaceholderController extends Controller
{
    private const MODULES = [
        'worksites' => ['title' => 'Customer Worksites', 'icon' => 'map-pin', 'phase' => 'Customer & Worksite Module', 'description' => 'Company-wide worksite directory, site contacts, and GPS coordinates.'],
        'complaints' => ['title' => 'Complaints', 'icon' => 'ticket', 'phase' => 'Complaint Management Module', 'description' => 'Complaint intake, triage, priority SLA tracking, and technician assignment.'],
        'appointments' => ['title' => 'Appointments', 'icon' => 'calendar-clock', 'phase' => 'Scheduling & Dispatch Module', 'description' => 'Appointment proposals (up to 3 attempts), slot conflict detection, and visit calendar.'],
        'live-tracking' => ['title' => 'Live Tracking', 'icon' => 'map-pinned', 'phase' => 'Technician Tracking Module', 'description' => 'Real-time technician GPS map, session routes, and nearest-technician dispatch.'],
        'service-categories' => ['title' => 'Service Categories', 'icon' => 'layers', 'phase' => 'Catalog Configuration Module', 'description' => 'Manage complaint categories, service types, estimated durations, and priority SLAs.'],
        'technician-positions' => ['title' => 'Technician Positions', 'icon' => 'award', 'phase' => 'Workforce Master Data', 'description' => 'Configure technician grades, skill tiers, and qualification levels.'],
        'districts-towns' => ['title' => 'Districts & Towns', 'icon' => 'map', 'phase' => 'Geographic Master Data', 'description' => 'Manage operational districts, towns, postal codes, and technician service territories.'],
        'equipment-assets' => ['title' => 'Equipment & Assets', 'icon' => 'cctv', 'phase' => 'Asset Registry Module', 'description' => 'Track installed cameras, NVRs, switches, warranties, and asset maintenance histories.'],
        'maintenance-reports' => ['title' => 'Maintenance Reports', 'icon' => 'clipboard-check', 'phase' => 'Field Service Reports Module', 'description' => 'Review completed service reports, materials consumed, photos, and customer signatures.'],
        'analytics' => ['title' => 'Analytics', 'icon' => 'bar-chart-3', 'phase' => 'Reporting & KPIs Module', 'description' => 'SLA compliance rates, average resolution times, and technician productivity metrics.'],
        'notifications' => ['title' => 'Notifications', 'icon' => 'bell', 'phase' => 'Notification Center Module', 'description' => 'Broadcast announcements, system alerts, and multi-channel notification logs.'],
        'settings' => ['title' => 'Settings', 'icon' => 'settings', 'phase' => 'System Settings Module', 'description' => 'Configure company defaults, scheduling limits, tracking retention, and notification channels.'],
    ];

    public function __invoke(string $module): View|RedirectResponse
    {
        if ($module === 'equipment-assets') {
            return redirect()->route('admin.assets.index');
        }

        abort_unless(array_key_exists($module, self::MODULES), 404);

        return view('admin.module-placeholder', [
            'moduleKey' => $module,
            'module' => self::MODULES[$module],
        ]);
    }
}
