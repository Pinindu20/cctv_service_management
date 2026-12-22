<?php

namespace App\Providers;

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
use App\Observers\RealtimeModelObserver;
use App\Services\RealtimeBroadcastService;
use Illuminate\Database\Events\TransactionRolledBack;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use App\Policies\ComplaintAppointmentProposalPolicy;
use App\Policies\ComplaintAttachmentPolicy;
use App\Policies\ComplaintPolicy;
use App\Policies\CustomerContactPolicy;
use App\Policies\CustomerPolicy;
use App\Policies\CustomerWorksitePolicy;
use App\Policies\ServiceReportPolicy;
use App\Policies\ServiceVisitPolicy;
use App\Policies\TechnicianPolicy;
use App\Policies\UserPolicy;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->singleton(RealtimeBroadcastService::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // Force HTTPS on Railway production
        if (app()->environment('production')) {
            URL::forceScheme('https');
        }
        Gate::policy(User::class, UserPolicy::class);
        Gate::policy(Customer::class, CustomerPolicy::class);
        Gate::policy(CustomerWorksite::class, CustomerWorksitePolicy::class);
        Gate::policy(CustomerContact::class, CustomerContactPolicy::class);
        Gate::policy(Technician::class, TechnicianPolicy::class);
        Gate::policy(Complaint::class, ComplaintPolicy::class);
        Gate::policy(ComplaintAttachment::class, ComplaintAttachmentPolicy::class);
        Gate::policy(ComplaintAppointmentProposal::class, ComplaintAppointmentProposalPolicy::class);
        Gate::policy(ServiceVisit::class, ServiceVisitPolicy::class);
        Gate::policy(ServiceReport::class, ServiceReportPolicy::class);

        Event::listen(TransactionRolledBack::class, function (): void {
            if (DB::transactionLevel() === 0) {
                app(RealtimeBroadcastService::class)->reset();
            }
        });

        foreach ([
            Complaint::class,
            ComplaintAssignment::class,
            ComplaintAppointmentProposal::class,
            ComplaintComment::class,
            ComplaintAttachment::class,
            ComplaintFeedback::class,
            ServiceVisit::class,
            ServiceReport::class,
            ServiceReportAttachment::class,
            ServiceReportMaterial::class,
            ServiceReportExpense::class,
            Technician::class,
            TechnicianLeave::class,
            TechnicianAvailability::class,
            TechnicianSpecialAvailability::class,
            TechnicianServiceArea::class,
            Customer::class,
            CustomerInvoice::class,
            CustomerInvoicePayment::class,
            CustomerWorksite::class,
            CustomerContact::class,
            CustomerAsset::class,
            User::class,
            ComplaintCategory::class,
            ComplaintServiceType::class,
            District::class,
            Town::class,
            TechnicianPosition::class,
            Material::class,
            Expense::class,
            CompanyDetail::class,
        ] as $observedModel) {
            $observedModel::observe(RealtimeModelObserver::class);
        }

        Password::defaults(function () {
            return Password::min(8)->letters()->numbers();
        });

        RateLimiter::for('api-general', function (Request $request) {
            return Limit::perMinute(60)->by(
                $request->user()?->id ?: $request->ip()
            );
        });

        RateLimiter::for('auth-login', function (Request $request) {
            $identifier = (string) ($request->input('identifier') ?? $request->input('email') ?? '');

            return Limit::perMinute(5)->by(strtolower($identifier).'|'.$request->ip());
        });

        RateLimiter::for('location-tracking', function (Request $request) {
            return Limit::perMinute(30)->by(
                $request->user()?->id ?: $request->ip()
            );
        });

        RateLimiter::for('media-upload', function (Request $request) {
            return Limit::perMinute(20)->by(
                $request->user()?->id ?: $request->ip()
            );
        });
    }
}
