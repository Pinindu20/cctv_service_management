<?php

namespace App\Services;

use App\Enums\ComplaintStatus;
use App\Enums\CustomerType;
use App\Enums\ServiceVisitStatus;
use App\Enums\UserRole;
use App\Models\Customer;
use App\Models\ServiceReport;
use App\Models\User;
use Illuminate\Auth\Events\Registered;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Role;

class AdminCustomerService
{
    public function __construct(
        private readonly CodeGeneratorService $codeGenerator,
    ) {}

    public function createCustomer(array $data): Customer
    {
        $customer = DB::transaction(function () use ($data): Customer {
            $role = Role::query()->firstOrCreate([
                'name' => UserRole::Customer->value,
                'guard_name' => 'web',
            ]);

            $markVerified = (bool) ($data['mark_email_verified'] ?? true);

            $user = User::query()->create([
                'primary_role_id' => $role->id,
                'name' => $data['name'],
                'email' => $data['email'],
                'phone' => $data['phone'],
                'password' => $data['password'],
                'is_active' => (bool) ($data['is_active'] ?? true),
                'email_verified_at' => $markVerified ? now() : null,
            ]);

            $user->syncRoles([$role]);

            return Customer::query()->create([
                'user_id' => $user->id,
                'customer_code' => $this->codeGenerator->nextCustomerCode(),
                'customer_type' => $data['customer_type'] ?? CustomerType::Individual->value,
                'company_name' => $data['company_name'] ?? null,
                'billing_address' => $data['billing_address'] ?? null,
                'notes' => $data['notes'] ?? null,
            ])->load('user');
        });

        if (! $customer->user->hasVerifiedEmail()) {
            DB::afterCommit(static fn () => event(new Registered($customer->user)));
        }

        return $customer;
    }

    public function updateCustomer(Customer $customer, array $data): Customer
    {
        $emailChanged = array_key_exists('email', $data) && $data['email'] !== $customer->user->email;

        DB::transaction(function () use ($customer, $data, $emailChanged): void {
            $user = $customer->user;

            $user->fill([
                'name' => $data['name'] ?? $user->name,
                'email' => $data['email'] ?? $user->email,
                'phone' => $data['phone'] ?? $user->phone,
            ]);

            if ($emailChanged) {
                $user->email_verified_at = null;
            }

            $user->save();

            // customer_code is strictly immutable and never updated here.
            $customer->update([
                'customer_type' => $data['customer_type'] ?? $customer->customer_type,
                'company_name' => array_key_exists('company_name', $data) ? $data['company_name'] : $customer->company_name,
                'billing_address' => array_key_exists('billing_address', $data) ? $data['billing_address'] : $customer->billing_address,
                'notes' => array_key_exists('notes', $data) ? $data['notes'] : $customer->notes,
            ]);
        });

        return $customer->fresh(['user', 'worksites.district', 'worksites.town']);
    }

    public function getCustomerStatistics(Customer $customer): array
    {
        $totalComplaints = $customer->complaints()->count();
        $openComplaints = $customer->complaints()
            ->whereNotIn('current_status', [ComplaintStatus::Resolved->value, ComplaintStatus::Closed->value, ComplaintStatus::Cancelled->value])
            ->count();
        $resolvedComplaints = $customer->complaints()
            ->whereIn('current_status', [ComplaintStatus::Resolved->value, ComplaintStatus::Closed->value])
            ->count();

        $totalVisits = $customer->serviceVisits()->count();
        $completedVisits = $customer->serviceVisits()
            ->where('service_visits.status', ServiceVisitStatus::Completed->value)
            ->count();

        $worksiteIds = $customer->worksites()->pluck('id');
        $maintenanceReportsCount = $worksiteIds->isEmpty()
            ? 0
            : ServiceReport::query()
                ->whereHas('serviceVisit', fn ($q) => $q->whereIn('worksite_id', $worksiteIds))
                ->count();

        $averageRating = $customer->feedback()->avg('rating');

        return [
            'total_worksites' => $worksiteIds->count(),
            'active_worksites' => $customer->worksites()->where('is_active', true)->count(),
            'total_contacts' => $customer->contacts()->count(),
            'total_complaints' => $totalComplaints,
            'open_complaints' => $openComplaints,
            'resolved_complaints' => $resolvedComplaints,
            'total_visits' => $totalVisits,
            'completed_visits' => $completedVisits,
            'maintenance_reports' => $maintenanceReportsCount,
            'average_rating' => $averageRating !== null ? round((float) $averageRating, 1) : null,
        ];
    }
}
