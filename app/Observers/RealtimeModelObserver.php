<?php

namespace App\Observers;

use App\Models\CompanyDetail;
use App\Models\Complaint;
use App\Models\ComplaintAppointmentProposal;
use App\Models\ComplaintAssignment;
use App\Models\ComplaintAttachment;
use App\Models\ComplaintCategory;
use App\Models\ComplaintComment;
use App\Models\ComplaintFeedback;
use App\Models\ComplaintServiceType;
use App\Models\Customer;
use App\Models\CustomerAsset;
use App\Models\CustomerContact;
use App\Models\CustomerInvoice;
use App\Models\CustomerInvoicePayment;
use App\Models\CustomerWorksite;
use App\Models\District;
use App\Models\Expense;
use App\Models\Material;
use App\Models\ServiceReport;
use App\Models\ServiceReportAttachment;
use App\Models\ServiceReportExpense;
use App\Models\ServiceReportMaterial;
use App\Models\ServiceVisit;
use App\Models\Technician;
use App\Models\TechnicianAvailability;
use App\Models\TechnicianLeave;
use App\Models\TechnicianPosition;
use App\Models\TechnicianServiceArea;
use App\Models\TechnicianSpecialAvailability;
use App\Models\Town;
use App\Models\User;
use App\Services\RealtimeBroadcastService;
use Illuminate\Database\Eloquent\Model;

class RealtimeModelObserver
{
    public function __construct(
        private readonly RealtimeBroadcastService $broadcaster,
    ) {}

    public function created(Model $model): void
    {
        $this->dispatch($model, 'created');
    }

    public function updated(Model $model): void
    {
        $this->dispatch($model, 'updated');
    }

    public function deleted(Model $model): void
    {
        $this->dispatch($model, 'deleted');
    }

    private function dispatch(Model $model, string $action): void
    {
        $descriptor = $this->describe($model, $action);
        if ($descriptor === null) {
            return;
        }

        $this->broadcaster->queueBroadcast(
            $descriptor['domain'],
            $action,
            $descriptor['scopes'],
            $descriptor['entities'],
            $descriptor['channels'],
        );
    }

    /**
     * Map an observed model mutation to affected portal scopes, entity IDs, and private channels.
     *
     * @return array{domain: string, scopes: list<string>, entities: array<string, mixed>, channels: list<string>}|null
     */
    private function describe(Model $model, string $action): ?array
    {
        if ($model instanceof Complaint) {
            $channels = ['admin.updates'];
            $this->pushUserChannel($channels, $this->customerUserId($model->customer_id, $model));
            $this->pushUserChannel($channels, $this->activeAssignedTechnicianUserId($model));

            if ($action !== 'updated' || $model->wasChanged(['is_open_for_acceptance', 'current_status'])) {
                $channels[] = 'technicians.updates';
            }

            return [
                'domain' => 'complaint',
                'scopes' => ['dashboard', 'complaints', 'appointments', 'feedback', 'analytics'],
                'entities' => [
                    'complaint_id' => $model->id,
                    'customer_id' => $model->customer_id,
                ],
                'channels' => $channels,
            ];
        }

        if ($model instanceof ComplaintAssignment) {
            $complaint = $model->complaint;
            $channels = ['admin.updates', 'technicians.updates'];
            $this->pushUserChannel($channels, $this->customerUserId($complaint?->customer_id, $complaint));
            $this->pushUserChannel($channels, $this->technicianUserId($model->technician_id, $model->technician));

            return [
                'domain' => 'assignment',
                'scopes' => ['dashboard', 'complaints', 'appointments', 'technicians', 'tracking', 'analytics'],
                'entities' => [
                    'complaint_id' => $model->complaint_id,
                    'technician_id' => $model->technician_id,
                ],
                'channels' => $channels,
            ];
        }

        if ($model instanceof ComplaintAppointmentProposal) {
            $complaint = $model->complaint;
            $channels = ['admin.updates'];
            $this->pushUserChannel($channels, $this->customerUserId($complaint?->customer_id, $complaint));
            $this->pushUserChannel($channels, $this->technicianUserId($model->technician_id, $model->technician));

            return [
                'domain' => 'appointment_proposal',
                'scopes' => ['dashboard', 'complaints', 'appointments'],
                'entities' => [
                    'complaint_id' => $model->complaint_id,
                    'technician_id' => $model->technician_id,
                ],
                'channels' => $channels,
            ];
        }

        if ($model instanceof ComplaintComment) {
            $complaint = $model->complaint;
            $channels = ['admin.updates'];
            $this->pushUserChannel($channels, $this->activeAssignedTechnicianUserId($complaint));

            if (! $model->is_internal) {
                $this->pushUserChannel($channels, $this->customerUserId($complaint?->customer_id, $complaint));
            }

            return [
                'domain' => 'complaint_comment',
                'scopes' => ['complaints'],
                'entities' => ['complaint_id' => $model->complaint_id],
                'channels' => $channels,
            ];
        }

        if ($model instanceof ComplaintAttachment) {
            $complaint = $model->complaint;
            $channels = ['admin.updates'];
            $this->pushUserChannel($channels, $this->customerUserId($complaint?->customer_id, $complaint));
            $this->pushUserChannel($channels, $this->activeAssignedTechnicianUserId($complaint));

            return [
                'domain' => 'complaint_attachment',
                'scopes' => ['complaints'],
                'entities' => ['complaint_id' => $model->complaint_id],
                'channels' => $channels,
            ];
        }

        if ($model instanceof ComplaintFeedback) {
            $complaint = $model->complaint;
            $channels = ['admin.updates'];
            $this->pushUserChannel($channels, $this->customerUserId($model->customer_id, $complaint));
            $this->pushUserChannel($channels, $this->activeAssignedTechnicianUserId($complaint));

            return [
                'domain' => 'feedback',
                'scopes' => ['dashboard', 'complaints', 'feedback', 'customers', 'technicians', 'analytics'],
                'entities' => [
                    'complaint_id' => $model->complaint_id,
                    'customer_id' => $model->customer_id,
                ],
                'channels' => $channels,
            ];
        }

        if ($model instanceof ServiceVisit) {
            $complaint = $model->complaint;
            $channels = ['admin.updates'];
            $this->pushUserChannel($channels, $this->customerUserId($complaint?->customer_id, $complaint));
            $this->pushUserChannel($channels, $this->technicianUserId($model->technician_id, $model->technician));

            return [
                'domain' => 'service_visit',
                'scopes' => ['dashboard', 'complaints', 'appointments', 'visits', 'reports', 'tracking', 'feedback', 'analytics'],
                'entities' => [
                    'visit_id' => $model->id,
                    'complaint_id' => $model->complaint_id,
                    'technician_id' => $model->technician_id,
                ],
                'channels' => $channels,
            ];
        }

        if ($model instanceof ServiceReport) {
            $visit = $model->serviceVisit;
            $complaint = $visit?->complaint;
            $channels = ['admin.updates'];
            $this->pushUserChannel($channels, $this->customerUserId($complaint?->customer_id, $complaint));
            $this->pushUserChannel($channels, $this->technicianUserId($model->technician_id ?? $visit?->technician_id, $model->technician ?? $visit?->technician));

            return [
                'domain' => 'service_report',
                'scopes' => ['dashboard', 'complaints', 'visits', 'reports', 'analytics'],
                'entities' => [
                    'report_id' => $model->id,
                    'visit_id' => $model->service_visit_id,
                    'complaint_id' => $visit?->complaint_id,
                ],
                'channels' => $channels,
            ];
        }

        if ($model instanceof ServiceReportAttachment || $model instanceof ServiceReportMaterial || $model instanceof ServiceReportExpense) {
            $visit = $model->serviceVisit ?? $model->serviceReport?->serviceVisit;
            $complaint = $visit?->complaint;
            $channels = ['admin.updates'];
            $this->pushUserChannel($channels, $this->customerUserId($complaint?->customer_id, $complaint));
            $this->pushUserChannel($channels, $this->technicianUserId($visit?->technician_id, $visit?->technician));

            return [
                'domain' => 'service_report',
                'scopes' => ['visits', 'reports', 'complaints'],
                'entities' => [
                    'report_id' => $model->service_report_id,
                    'visit_id' => $model->service_visit_id ?? $visit?->id,
                    'complaint_id' => $visit?->complaint_id,
                ],
                'channels' => $channels,
            ];
        }

        if ($model instanceof Technician) {
            $channels = ['admin.updates'];
            $this->pushUserChannel($channels, $model->user_id);

            return [
                'domain' => 'technician',
                'scopes' => ['dashboard', 'users', 'technicians', 'tracking', 'appointments', 'complaints'],
                'entities' => ['technician_id' => $model->id],
                'channels' => $channels,
            ];
        }

        if (
            $model instanceof TechnicianLeave
            || $model instanceof TechnicianAvailability
            || $model instanceof TechnicianSpecialAvailability
            || $model instanceof TechnicianServiceArea
        ) {
            $channels = ['admin.updates'];
            $this->pushUserChannel($channels, $this->technicianUserId($model->technician_id, $model->technician));

            return [
                'domain' => 'technician_availability',
                'scopes' => ['dashboard', 'technicians', 'availability', 'appointments'],
                'entities' => ['technician_id' => $model->technician_id],
                'channels' => $channels,
            ];
        }

        if ($model instanceof CustomerInvoice || $model instanceof CustomerInvoicePayment) {
            $channels = ['admin.updates', 'technicians.updates'];
            $this->pushUserChannel($channels, $this->customerUserId($model->customer_id));

            return [
                'domain' => 'customer_invoice',
                'scopes' => ['customers', 'reports', 'dashboard'],
                'entities' => [
                    'customer_id' => $model->customer_id,
                    'invoice_id' => $model instanceof CustomerInvoice ? $model->id : $model->customer_invoice_id,
                ],
                'channels' => $channels,
            ];
        }

        if ($model instanceof Customer) {
            $channels = ['admin.updates', 'technicians.updates'];
            $this->pushUserChannel($channels, $model->user_id);

            return [
                'domain' => 'customer',
                'scopes' => ['dashboard', 'users', 'customers'],
                'entities' => ['customer_id' => $model->id],
                'channels' => $channels,
            ];
        }

        if ($model instanceof CustomerWorksite) {
            $channels = ['admin.updates'];
            $this->pushUserChannel($channels, $this->customerUserId($model->customer_id));

            return [
                'domain' => 'worksite',
                'scopes' => ['dashboard', 'worksites', 'customers', 'assets'],
                'entities' => [
                    'worksite_id' => $model->id,
                    'customer_id' => $model->customer_id,
                ],
                'channels' => $channels,
            ];
        }

        if ($model instanceof CustomerContact) {
            $worksite = $model->worksite;
            $channels = ['admin.updates'];
            $this->pushUserChannel($channels, $this->customerUserId($worksite?->customer_id));

            return [
                'domain' => 'worksite_contact',
                'scopes' => ['worksites', 'customers'],
                'entities' => [
                    'worksite_id' => $model->worksite_id,
                    'customer_id' => $worksite?->customer_id,
                ],
                'channels' => $channels,
            ];
        }

        if ($model instanceof CustomerAsset) {
            $worksite = $model->worksite;
            $channels = ['admin.updates'];
            $this->pushUserChannel($channels, $this->customerUserId($worksite?->customer_id));

            return [
                'domain' => 'asset',
                'scopes' => ['dashboard', 'assets', 'worksites', 'customers'],
                'entities' => [
                    'asset_id' => $model->id,
                    'worksite_id' => $model->worksite_id,
                    'customer_id' => $worksite?->customer_id,
                ],
                'channels' => $channels,
            ];
        }

        if ($model instanceof User) {
            if (
                $action === 'updated'
                && ! $model->wasChanged([
                    'is_active',
                    'name',
                    'email',
                    'phone',
                    'primary_role_id',
                    'deactivated_at',
                    'deactivation_reason',
                ])
            ) {
                return null;
            }

            $channels = ['admin.updates'];
            $this->pushUserChannel($channels, $model->id);

            return [
                'domain' => 'user',
                'scopes' => ['dashboard', 'users', 'customers', 'technicians'],
                'entities' => ['user_id' => $model->id],
                'channels' => $channels,
            ];
        }

        if (
            $model instanceof ComplaintCategory
            || $model instanceof ComplaintServiceType
            || $model instanceof District
            || $model instanceof Town
            || $model instanceof TechnicianPosition
        ) {
            if (app()->runningInConsole()) {
                return null;
            }

            return [
                'domain' => 'master_data',
                'scopes' => ['categories', 'districts', 'positions', 'dashboard'],
                'entities' => ['record_id' => $model->getKey()],
                'channels' => ['admin.updates'],
            ];
        }

        if ($model instanceof Material) {
            if (app()->runningInConsole()) {
                return null;
            }

            return [
                'domain' => 'material',
                'scopes' => ['materials', 'visits', 'dashboard'],
                'entities' => ['material_id' => $model->id],
                'channels' => ['admin.updates', 'technicians.updates'],
            ];
        }

        if ($model instanceof Expense) {
            if (app()->runningInConsole()) {
                return null;
            }

            return [
                'domain' => 'expense',
                'scopes' => ['expenses', 'visits', 'dashboard'],
                'entities' => ['expense_id' => $model->id],
                'channels' => ['admin.updates', 'technicians.updates'],
            ];
        }

        if ($model instanceof CompanyDetail) {
            if (app()->runningInConsole()) {
                return null;
            }

            return [
                'domain' => 'company_detail',
                'scopes' => ['settings', 'dashboard'],
                'entities' => ['company_id' => $model->id],
                'channels' => ['admin.updates'],
            ];
        }

        return null;
    }

    /**
     * @param  list<string>  $channels
     */
    private function pushUserChannel(array &$channels, ?int $userId): void
    {
        if ($userId !== null && $userId > 0) {
            $channels[] = "App.Models.User.{$userId}";
        }
    }

    private function customerUserId(?int $customerId, ?Complaint $complaint = null): ?int
    {
        if ($complaint !== null && $complaint->relationLoaded('customer')) {
            return $complaint->customer?->user_id;
        }

        if ($customerId === null) {
            return null;
        }

        return Customer::query()->whereKey($customerId)->value('user_id');
    }

    private function technicianUserId(?int $technicianId, ?Technician $technician = null): ?int
    {
        if ($technician !== null) {
            return $technician->user_id;
        }

        if ($technicianId === null) {
            return null;
        }

        return Technician::query()->whereKey($technicianId)->value('user_id');
    }

    private function activeAssignedTechnicianUserId(?Complaint $complaint): ?int
    {
        if ($complaint === null) {
            return null;
        }

        $assignment = $complaint->relationLoaded('activeAssignment')
            ? $complaint->activeAssignment
            : $complaint->activeAssignment()->with('technician')->first();

        if ($assignment === null) {
            return null;
        }

        return $this->technicianUserId($assignment->technician_id, $assignment->relationLoaded('technician') ? $assignment->technician : null);
    }
}
