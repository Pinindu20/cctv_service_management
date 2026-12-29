<?php

use App\Http\Controllers\Api\V1\LookupController;
use App\Http\Controllers\Web\Admin\AnalyticsController as AdminAnalyticsController;
use App\Http\Controllers\Web\Admin\AppointmentController as AdminAppointmentController;
use App\Http\Controllers\Web\Admin\AssetController as AdminAssetController;
use App\Http\Controllers\Web\Admin\CompanyDetailController as AdminCompanyDetailController;
use App\Http\Controllers\Web\Admin\ComplaintCatalogController as AdminComplaintCatalogController;
use App\Http\Controllers\Web\Admin\ComplaintController as AdminComplaintController;
use App\Http\Controllers\Web\Admin\CustomerController as AdminCustomerController;
use App\Http\Controllers\Web\Admin\CustomerOutstandingController as AdminCustomerOutstandingController;
use App\Http\Controllers\Web\Admin\DashboardController as AdminDashboardController;
use App\Http\Controllers\Web\Admin\DistrictController as AdminDistrictController;
use App\Http\Controllers\Web\Admin\ExpenseController as AdminExpenseController;
use App\Http\Controllers\Web\Admin\LiveTrackingController as AdminLiveTrackingController;
use App\Http\Controllers\Web\Admin\MaterialController as AdminMaterialController;
use App\Http\Controllers\Web\Admin\ModulePlaceholderController;
use App\Http\Controllers\Web\Admin\NotificationController as AdminNotificationController;
use App\Http\Controllers\Web\Admin\ServiceReportController as AdminServiceReportController;
use App\Http\Controllers\Web\Admin\TechnicianController as AdminTechnicianController;
use App\Http\Controllers\Web\Admin\TechnicianPositionController as AdminTechnicianPositionController;
use App\Http\Controllers\Web\Admin\UserManagementController;
use App\Http\Controllers\Web\Admin\WorksiteContactController as AdminWorksiteContactController;
use App\Http\Controllers\Web\Admin\WorksiteController as AdminWorksiteController;
use App\Http\Controllers\Web\Auth\AuthenticatedSessionController;
use App\Http\Controllers\Web\Auth\CustomerRegistrationController;
use App\Http\Controllers\Web\Auth\PasswordResetController;
use App\Http\Controllers\Web\Auth\TechnicianRegistrationController;
use App\Http\Controllers\Web\Customer\AppointmentProposalController as CustomerAppointmentProposalController;
use App\Http\Controllers\Web\Customer\BillingController as CustomerBillingController;
use App\Http\Controllers\Web\Customer\ComplaintController as CustomerComplaintController;
use App\Http\Controllers\Web\Customer\DashboardController as CustomerDashboardController;
use App\Http\Controllers\Web\Customer\PortalController as CustomerPortalController;
use App\Http\Controllers\Web\Customer\WorksiteContactController as CustomerWorksiteContactController;
use App\Http\Controllers\Web\Customer\WorksiteController as CustomerWorksiteController;
use App\Http\Controllers\Web\NotificationFeedController;
use App\Http\Controllers\Web\ProfileController;
use App\Http\Controllers\Web\Technician\AppointmentController as TechnicianAppointmentController;
use App\Http\Controllers\Web\Technician\AvailabilityController as TechnicianAvailabilityController;
use App\Http\Controllers\Web\Technician\ComplaintController as TechnicianComplaintController;
use App\Http\Controllers\Web\Technician\CustomerController as TechnicianCustomerController;
use App\Http\Controllers\Web\Technician\CustomerOutstandingController as TechnicianCustomerOutstandingController;
use App\Http\Controllers\Web\Technician\DashboardController as TechnicianDashboardController;
use App\Http\Controllers\Web\Technician\DirectBillingController as TechnicianDirectBillingController;
use App\Http\Controllers\Web\Technician\MaterialController as TechnicianMaterialController;
use App\Http\Controllers\Web\Technician\NotificationController as TechnicianNotificationController;
use App\Http\Controllers\Web\Technician\VisitExecutionController as TechnicianVisitExecutionController;
use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return view('welcome');
})->name('home');

/*
|--------------------------------------------------------------------------
| Guest Authentication Routes
|--------------------------------------------------------------------------
*/
Route::middleware('guest')->group(function (): void {
    Route::get('/login', [AuthenticatedSessionController::class, 'create'])->name('login');
    Route::post('/login', [AuthenticatedSessionController::class, 'store'])
        ->middleware('throttle:auth-login')
        ->name('login.store');

    Route::get('/register/customer', [CustomerRegistrationController::class, 'create'])->name('register.customer');
    Route::post('/register/customer', [CustomerRegistrationController::class, 'store'])->name('register.customer.store');

    Route::get('/register/technician', [TechnicianRegistrationController::class, 'create'])->name('register.technician');
    Route::post('/register/technician', [TechnicianRegistrationController::class, 'store'])->name('register.technician.store');

    Route::get('/forgot-password', [PasswordResetController::class, 'createForgot'])->name('password.request');
    Route::post('/forgot-password', [PasswordResetController::class, 'storeForgot'])->name('password.email');

    Route::get('/reset-password/{token}', [PasswordResetController::class, 'createReset'])->name('password.reset');
    Route::post('/reset-password', [PasswordResetController::class, 'storeReset'])->name('password.update');
});

/*
|--------------------------------------------------------------------------
| Authenticated User Routes (Logout, Profile, Geo Proxy)
|--------------------------------------------------------------------------
*/
Route::middleware(['auth', 'active'])->group(function (): void {
    Route::post('/logout', [AuthenticatedSessionController::class, 'destroy'])->name('logout');

    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::put('/profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::put('/profile/password', [ProfileController::class, 'updatePassword'])->name('profile.password');

    // Server-side geocoding proxy for interactive map picker (no API keys in frontend)
    Route::get('/geo/search', [LookupController::class, 'geocodeSearch'])->name('geo.search');
    Route::get('/geo/reverse', [LookupController::class, 'reverseGeocode'])->name('geo.reverse');

    // AJAX notification read actions (real-time delivery handled via Laravel Reverb)
    Route::patch('/notifications/{notificationId}/ajax-read', [NotificationFeedController::class, 'markRead'])->name('notifications.ajax.read');
    Route::post('/notifications/ajax-read-all', [NotificationFeedController::class, 'markAllRead'])->name('notifications.ajax.read-all');
});

/*
|--------------------------------------------------------------------------
| Admin Operations Routes
|--------------------------------------------------------------------------
*/
Route::prefix('admin')
    ->name('admin.')
    ->middleware(['auth', 'active', 'role:admin'])
    ->group(function (): void {
        Route::get('/dashboard', [AdminDashboardController::class, 'index'])->name('dashboard');

        Route::get('/users', [UserManagementController::class, 'index'])->name('users.index');
        Route::patch('/users/{user}/activate', [UserManagementController::class, 'activate'])->name('users.activate');
        Route::patch('/users/{user}/deactivate', [UserManagementController::class, 'deactivate'])->name('users.deactivate');
        Route::patch('/technicians/{technician}/approve', [UserManagementController::class, 'approveTechnician'])->name('technicians.approve');
        Route::patch('/technicians/{technician}/reject', [UserManagementController::class, 'rejectTechnician'])->name('technicians.reject');

        // Customer Management
        Route::resource('customers', AdminCustomerController::class)->except(['destroy']);
        Route::get('/customers/{customer}/outstanding', [AdminCustomerOutstandingController::class, 'show'])->name('customers.outstanding');
        Route::post('/customers/{customer}/outstanding/settle', [AdminCustomerOutstandingController::class, 'settleOutstanding'])->name('customers.outstanding.settle');
        Route::post('/customers/{customer}/outstanding/existing/payments', [AdminCustomerOutstandingController::class, 'recordExistingPayment'])->name('customers.existing-outstanding.pay');
        Route::post('/customers/{customer}/invoices/{invoice}/payments', [AdminCustomerOutstandingController::class, 'recordPayment'])->name('customers.invoices.pay');
        Route::get('/customers/{customer}/invoices/{invoice}/preview', [AdminCustomerOutstandingController::class, 'previewInvoice'])->name('customers.invoices.preview');
        Route::get('/customers/{customer}/invoices/{invoice}/download', [AdminCustomerOutstandingController::class, 'downloadInvoice'])->name('customers.invoices.download');
        Route::patch('/customers/{customer}/activate', [AdminCustomerController::class, 'activate'])->name('customers.activate');
        Route::patch('/customers/{customer}/deactivate', [AdminCustomerController::class, 'deactivate'])->name('customers.deactivate');

        // Worksite & Contact Management
        Route::resource('worksites', AdminWorksiteController::class);
        Route::post('/worksites/{worksite}/contacts', [AdminWorksiteContactController::class, 'store'])->name('worksites.contacts.store');
        Route::put('/contacts/{contact}', [AdminWorksiteContactController::class, 'update'])->name('contacts.update');
        Route::delete('/contacts/{contact}', [AdminWorksiteContactController::class, 'destroy'])->name('contacts.destroy');

        // Equipment & Assets Registry
        Route::resource('assets', AdminAssetController::class);
        Route::patch('/assets/{asset}/status', [AdminAssetController::class, 'updateStatus'])->name('assets.status');

        // District & Town Management
        Route::get('/districts', [AdminDistrictController::class, 'index'])->name('districts.index');
        Route::post('/districts', [AdminDistrictController::class, 'store'])->name('districts.store');
        Route::put('/districts/{district}', [AdminDistrictController::class, 'update'])->name('districts.update');
        Route::delete('/districts/{district}', [AdminDistrictController::class, 'destroy'])->name('districts.destroy');

        Route::post('/towns', [AdminDistrictController::class, 'storeTown'])->name('towns.store');
        Route::put('/towns/{town}', [AdminDistrictController::class, 'updateTown'])->name('towns.update');
        Route::delete('/towns/{town}', [AdminDistrictController::class, 'destroyTown'])->name('towns.destroy');

        // Technician Management & Suggestions
        Route::get('/technicians/suggestions', [AdminTechnicianController::class, 'suggestions'])->name('technicians.suggestions');
        Route::resource('technicians', AdminTechnicianController::class)->except(['destroy']);
        Route::patch('/technicians/{technician}/suspend', [AdminTechnicianController::class, 'suspend'])->name('technicians.suspend');
        Route::patch('/technicians/{technician}/reactivate', [AdminTechnicianController::class, 'reactivate'])->name('technicians.reactivate');
        Route::post('/technicians/{technician}/service-areas', [AdminTechnicianController::class, 'addServiceArea'])->name('technicians.service-areas.store');
        Route::delete('/technicians/{technician}/service-areas/{area}', [AdminTechnicianController::class, 'removeServiceArea'])->name('technicians.service-areas.destroy');
        Route::patch('/technician-leaves/{leave}/approve', [AdminTechnicianController::class, 'approveLeave'])->name('technicians.leaves.approve');
        Route::patch('/technician-leaves/{leave}/reject', [AdminTechnicianController::class, 'rejectLeave'])->name('technicians.leaves.reject');

        // Technician Positions
        Route::get('/positions', [AdminTechnicianPositionController::class, 'index'])->name('positions.index');
        Route::post('/positions', [AdminTechnicianPositionController::class, 'store'])->name('positions.store');
        Route::put('/positions/{position}', [AdminTechnicianPositionController::class, 'update'])->name('positions.update');
        Route::patch('/positions/{position}/toggle', [AdminTechnicianPositionController::class, 'toggleActive'])->name('positions.toggle');

        // Complaint Categories & Service Types
        Route::get('/categories', [AdminComplaintCatalogController::class, 'index'])->name('categories.index');
        Route::post('/categories', [AdminComplaintCatalogController::class, 'storeCategory'])->name('categories.store');
        Route::put('/categories/{category}', [AdminComplaintCatalogController::class, 'updateCategory'])->name('categories.update');
        Route::patch('/categories/{category}/toggle', [AdminComplaintCatalogController::class, 'toggleCategory'])->name('categories.toggle');
        Route::delete('/categories/{category}', [AdminComplaintCatalogController::class, 'destroyCategory'])->name('categories.destroy');
        Route::post('/service-types', [AdminComplaintCatalogController::class, 'storeServiceType'])->name('service-types.store');
        Route::put('/service-types/{serviceType}', [AdminComplaintCatalogController::class, 'updateServiceType'])->name('service-types.update');
        Route::patch('/service-types/{serviceType}/toggle', [AdminComplaintCatalogController::class, 'toggleServiceType'])->name('service-types.toggle');
        Route::delete('/service-types/{serviceType}', [AdminComplaintCatalogController::class, 'destroyServiceType'])->name('service-types.destroy');

        // Materials Catalog
        Route::get('/materials', [AdminMaterialController::class, 'index'])->name('materials.index');
        Route::post('/materials', [AdminMaterialController::class, 'store'])->name('materials.store');
        Route::put('/materials/{material}', [AdminMaterialController::class, 'update'])->name('materials.update');
        Route::patch('/materials/{material}/toggle', [AdminMaterialController::class, 'toggleActive'])->name('materials.toggle');
        Route::delete('/materials/{material}', [AdminMaterialController::class, 'destroy'])->name('materials.destroy');

        // Expenses Catalog
        Route::get('/expenses', [AdminExpenseController::class, 'index'])->name('expenses.index');
        Route::post('/expenses', [AdminExpenseController::class, 'store'])->name('expenses.store');
        Route::put('/expenses/{expense}', [AdminExpenseController::class, 'update'])->name('expenses.update');
        Route::patch('/expenses/{expense}/toggle', [AdminExpenseController::class, 'toggleActive'])->name('expenses.toggle');
        Route::delete('/expenses/{expense}', [AdminExpenseController::class, 'destroy'])->name('expenses.destroy');

        // Company Details & Settings
        Route::get('/company-details', [AdminCompanyDetailController::class, 'edit'])->name('company.edit');
        Route::put('/company-details', [AdminCompanyDetailController::class, 'update'])->name('company.update');
        Route::post('/company-details/bank-details', [AdminCompanyDetailController::class, 'storeBankDetail'])->name('company.bank-details.store');
        Route::put('/company-details/bank-details/{bankDetail}', [AdminCompanyDetailController::class, 'updateBankDetail'])->name('company.bank-details.update');
        Route::patch('/company-details/bank-details/{bankDetail}/default', [AdminCompanyDetailController::class, 'setDefaultBankDetail'])->name('company.bank-details.default');
        Route::delete('/company-details/bank-details/{bankDetail}', [AdminCompanyDetailController::class, 'destroyBankDetail'])->name('company.bank-details.destroy');

        // Complaint Management
        Route::get('/complaints', [AdminComplaintController::class, 'index'])->name('complaints.index');
        Route::get('/complaints/{complaint}', [AdminComplaintController::class, 'show'])->name('complaints.show');
        Route::post('/complaints/{complaint}/assign', [AdminComplaintController::class, 'assign'])->name('complaints.assign');
        Route::patch('/complaints/{complaint}/open-acceptance', [AdminComplaintController::class, 'toggleOpenAcceptance'])->name('complaints.open-acceptance');
        Route::patch('/complaints/{complaint}/priority', [AdminComplaintController::class, 'updatePriority'])->name('complaints.priority');
        Route::patch('/complaints/{complaint}/status', [AdminComplaintController::class, 'updateStatus'])->name('complaints.status');
        Route::post('/complaints/{complaint}/cancel', [AdminComplaintController::class, 'cancel'])->name('complaints.cancel');
        Route::post('/complaints/{complaint}/reopen', [AdminComplaintController::class, 'reopen'])->name('complaints.reopen');
        Route::post('/complaints/{complaint}/comments', [AdminComplaintController::class, 'storeComment'])->name('complaints.comments.store');
        Route::post('/complaints/{complaint}/attachments', [AdminComplaintController::class, 'storeAttachment'])->name('complaints.attachments.store');
        Route::get('/complaints/{complaint}/attachments/{attachment}/download', [AdminComplaintController::class, 'downloadAttachment'])->name('complaints.attachments.download');
        Route::delete('/complaints/{complaint}/attachments/{attachment}', [AdminComplaintController::class, 'destroyAttachment'])->name('complaints.attachments.destroy');

        // Appointment Calendar & Scheduling Resolution
        Route::get('/appointments', [AdminAppointmentController::class, 'index'])->name('appointments.index');
        Route::post('/complaints/{complaint}/schedule', [AdminAppointmentController::class, 'schedule'])->name('appointments.schedule');
        Route::post('/appointments/{visit}/cancel', [AdminAppointmentController::class, 'cancelVisit'])->name('appointments.cancel');

        // Maintenance & Service Reports
        Route::get('/reports', [AdminServiceReportController::class, 'index'])->name('reports.index');
        Route::get('/reports/{report}', [AdminServiceReportController::class, 'show'])->name('reports.show');
        Route::get('/reports/{report}/pdf', [AdminServiceReportController::class, 'downloadPdf'])->name('reports.pdf');
        Route::post('/reports/{report}/billing-document', [AdminServiceReportController::class, 'generateBillingDocument'])->name('reports.billing-document.generate');
        Route::put('/reports/{report}/billing-items', [AdminServiceReportController::class, 'updateBillingItems'])->name('reports.billing-items.update');
        Route::get('/reports/{report}/billing-document/preview', [AdminServiceReportController::class, 'previewBillingDocument'])->name('reports.billing-document.preview');
        Route::get('/reports/{report}/billing-document/download', [AdminServiceReportController::class, 'downloadBillingDocument'])->name('reports.billing-document.download');
        Route::get('/reports/{report}/photos/{attachment}', [AdminServiceReportController::class, 'viewPhoto'])->name('reports.photos.view');

        // Live Technician Location Tracking
        Route::get('/live-tracking', [AdminLiveTrackingController::class, 'index'])->name('tracking.index');
        Route::get('/live-tracking/feed', [AdminLiveTrackingController::class, 'feed'])->name('tracking.feed');

        // Admin Notifications & Technician Broadcasts
        Route::get('/notifications', [AdminNotificationController::class, 'index'])->name('notifications.index');
        Route::patch('/notifications/{notificationId}/read', [AdminNotificationController::class, 'markRead'])->name('notifications.read');
        Route::post('/notifications/read-all', [AdminNotificationController::class, 'markAllRead'])->name('notifications.read-all');
        Route::post('/notifications/send-message', [AdminNotificationController::class, 'sendMessage'])->name('notifications.send-message');

        // Admin Analytics & Reporting
        Route::get('/analytics', [AdminAnalyticsController::class, 'index'])->name('analytics.index');
        Route::get('/analytics/export/pdf', [AdminAnalyticsController::class, 'exportPdf'])->name('analytics.export.pdf');
        Route::get('/analytics/export/excel', [AdminAnalyticsController::class, 'exportExcel'])->name('analytics.export.excel');

        Route::get('/modules/{module}', ModulePlaceholderController::class)->name('module');
    });

/*
|--------------------------------------------------------------------------
| Customer Portal Routes
|--------------------------------------------------------------------------
*/
Route::prefix('customer')
    ->name('customer.')
    ->middleware(['auth', 'active', 'role:customer'])
    ->group(function (): void {
        Route::get('/dashboard', [CustomerDashboardController::class, 'index'])->name('dashboard');
        Route::resource('worksites', CustomerWorksiteController::class);

        Route::post('/worksites/{worksite}/contacts', [CustomerWorksiteContactController::class, 'store'])->name('worksites.contacts.store');
        Route::put('/contacts/{contact}', [CustomerWorksiteContactController::class, 'update'])->name('contacts.update');
        Route::delete('/contacts/{contact}', [CustomerWorksiteContactController::class, 'destroy'])->name('contacts.destroy');

        Route::get('/complaints', [CustomerComplaintController::class, 'index'])->name('complaints.index');
        Route::get('/complaints/create', [CustomerComplaintController::class, 'create'])->name('complaints.create');
        Route::post('/complaints', [CustomerComplaintController::class, 'store'])->name('complaints.store');
        Route::get('/complaints/{complaint}', [CustomerComplaintController::class, 'show'])->name('complaints.show');
        Route::post('/complaints/{complaint}/cancel', [CustomerComplaintController::class, 'cancel'])->name('complaints.cancel');
        Route::post('/complaints/{complaint}/reopen', [CustomerComplaintController::class, 'reopen'])->name('complaints.reopen');
        Route::post('/complaints/{complaint}/confirm-completion', [CustomerComplaintController::class, 'confirmCompletion'])->name('complaints.confirm-completion');
        Route::post('/complaints/{complaint}/request-inspection', [CustomerComplaintController::class, 'requestInspection'])->name('complaints.request-inspection');
        Route::get('/complaints/{complaint}/reports/{report}/pdf', [CustomerComplaintController::class, 'downloadReportPdf'])->name('complaints.reports.pdf');
        Route::get('/complaints/{complaint}/reports/{report}/billing-document/preview', [CustomerComplaintController::class, 'previewBillingDocument'])->name('complaints.reports.billing-document.preview');
        Route::get('/complaints/{complaint}/reports/{report}/billing-document/download', [CustomerComplaintController::class, 'downloadBillingDocument'])->name('complaints.reports.billing-document.download');
        Route::get('/complaints/{complaint}/reports/{report}/photos/{attachment}', [CustomerComplaintController::class, 'viewReportPhoto'])->name('complaints.reports.photos.view');
        Route::get('/complaints/{complaint}/tracking-status', [CustomerComplaintController::class, 'trackingStatus'])->name('complaints.tracking');
        Route::post('/complaints/{complaint}/comments', [CustomerComplaintController::class, 'storeComment'])->name('complaints.comments.store');
        Route::post('/complaints/{complaint}/attachments', [CustomerComplaintController::class, 'storeAttachment'])->name('complaints.attachments.store');
        Route::get('/complaints/{complaint}/attachments/{attachment}/download', [CustomerComplaintController::class, 'downloadAttachment'])->name('complaints.attachments.download');
        Route::delete('/complaints/{complaint}/attachments/{attachment}', [CustomerComplaintController::class, 'destroyAttachment'])->name('complaints.attachments.destroy');

        Route::get('/appointments', [CustomerPortalController::class, 'appointments'])->name('appointments.index');
        Route::post('/proposals/{proposal}/accept', [CustomerAppointmentProposalController::class, 'accept'])->name('proposals.accept');
        Route::post('/proposals/{proposal}/reject', [CustomerAppointmentProposalController::class, 'reject'])->name('proposals.reject');

        // Customer Billing (Invoices, Quotations & Existing Payments)
        Route::get('/billing', [CustomerBillingController::class, 'index'])->name('billing.index');
        Route::get('/billing/invoices/{invoice}/preview', [CustomerBillingController::class, 'previewInvoice'])->name('billing.invoices.preview');
        Route::get('/billing/invoices/{invoice}/download', [CustomerBillingController::class, 'downloadInvoice'])->name('billing.invoices.download');
        Route::get('/billing/quotations/service-reports/{report}/preview', [CustomerBillingController::class, 'previewServiceReportQuotation'])->name('billing.quotations.service-report.preview');
        Route::get('/billing/quotations/service-reports/{report}/download', [CustomerBillingController::class, 'downloadServiceReportQuotation'])->name('billing.quotations.service-report.download');
        Route::get('/billing/quotations/direct/{document}/preview', [CustomerBillingController::class, 'previewDirectQuotation'])->name('billing.quotations.direct.preview');
        Route::get('/billing/quotations/direct/{document}/download', [CustomerBillingController::class, 'downloadDirectQuotation'])->name('billing.quotations.direct.download');

        Route::get('/notifications', [CustomerPortalController::class, 'notifications'])->name('notifications.index');
        Route::patch('/notifications/{notificationId}/read', [CustomerPortalController::class, 'markNotificationRead'])->name('notifications.read');
        Route::post('/notifications/read-all', [CustomerPortalController::class, 'markAllNotificationsRead'])->name('notifications.read-all');
        Route::get('/feedback', [CustomerPortalController::class, 'feedback'])->name('feedback.index');
        Route::post('/complaints/{complaint}/feedback', [CustomerPortalController::class, 'storeFeedback'])->name('feedback.store');
    });

/*
|--------------------------------------------------------------------------
| Technician Portal Routes
|--------------------------------------------------------------------------
*/
Route::prefix('technician')
    ->name('technician.')
    ->middleware(['auth', 'active', 'role:technician'])
    ->group(function (): void {
        Route::get('/dashboard', [TechnicianDashboardController::class, 'index'])->name('dashboard');

        Route::get('/availability', [TechnicianAvailabilityController::class, 'index'])->name('availability.index');
        Route::put('/availability/weekly', [TechnicianAvailabilityController::class, 'saveWeekly'])->name('availability.weekly');
        Route::post('/availability/leaves', [TechnicianAvailabilityController::class, 'storeLeave'])->name('availability.leaves.store');
        Route::patch('/availability/leaves/{leave}/cancel', [TechnicianAvailabilityController::class, 'cancelLeave'])->name('availability.leaves.cancel');
        Route::post('/availability/special', [TechnicianAvailabilityController::class, 'storeSpecial'])->name('availability.special.store');
        Route::delete('/availability/special/{special}', [TechnicianAvailabilityController::class, 'destroySpecial'])->name('availability.special.destroy');

        Route::get('/complaints', [TechnicianComplaintController::class, 'index'])->name('complaints.index');
        Route::get('/appointments', [TechnicianAppointmentController::class, 'index'])->name('appointments.index');
        Route::get('/notifications', [TechnicianNotificationController::class, 'index'])->name('notifications.index');
        Route::patch('/notifications/{notificationId}/read', [TechnicianNotificationController::class, 'markRead'])->name('notifications.read');
        Route::post('/notifications/read-all', [TechnicianNotificationController::class, 'markAllRead'])->name('notifications.read-all');

        Route::middleware('approved.technician')->group(function (): void {
            Route::get('/jobs-ready', fn () => response()->json(['approved' => true]))->name('jobs.ready');
            Route::get('/complaints/{complaint}', [TechnicianComplaintController::class, 'show'])->name('complaints.show');
            Route::post('/complaints/{complaint}/accept', [TechnicianComplaintController::class, 'accept'])->name('complaints.accept');
            Route::post('/complaints/{complaint}/proposals', [TechnicianAppointmentController::class, 'propose'])->name('complaints.proposals.store');
            Route::patch('/complaints/{complaint}/status', [TechnicianComplaintController::class, 'updateStatus'])->name('complaints.status');
            Route::post('/complaints/{complaint}/comments', [TechnicianComplaintController::class, 'storeComment'])->name('complaints.comments.store');
            Route::post('/complaints/{complaint}/attachments', [TechnicianComplaintController::class, 'storeAttachment'])->name('complaints.attachments.store');
            Route::get('/complaints/{complaint}/attachments/{attachment}/download', [TechnicianComplaintController::class, 'downloadAttachment'])->name('complaints.attachments.download');
            Route::delete('/complaints/{complaint}/attachments/{attachment}', [TechnicianComplaintController::class, 'destroyAttachment'])->name('complaints.attachments.destroy');

            // Field Maintenance Execution & Structured Service Report
            Route::get('/visits/{visit}', [TechnicianVisitExecutionController::class, 'show'])->name('visits.show');
            Route::post('/visits/{visit}/en-route', [TechnicianVisitExecutionController::class, 'markEnRoute'])->name('visits.en-route');
            Route::post('/visits/{visit}/arrived', [TechnicianVisitExecutionController::class, 'markArrived'])->name('visits.arrived');
            Route::post('/visits/{visit}/start', [TechnicianVisitExecutionController::class, 'startJob'])->name('visits.start');
            Route::post('/visits/{visit}/progress', [TechnicianVisitExecutionController::class, 'addProgress'])->name('visits.progress');
            Route::post('/visits/{visit}/photos', [TechnicianVisitExecutionController::class, 'uploadPhotos'])->name('visits.photos.store');
            Route::get('/visits/{visit}/photos/{attachment}', [TechnicianVisitExecutionController::class, 'viewPhoto'])->name('visits.photos.view');
            Route::delete('/visits/{visit}/photos/{attachment}', [TechnicianVisitExecutionController::class, 'deletePhoto'])->name('visits.photos.destroy');
            Route::post('/visits/{visit}/materials', [TechnicianVisitExecutionController::class, 'addMaterial'])->name('visits.materials.store');
            Route::delete('/visits/{visit}/materials/{material}', [TechnicianVisitExecutionController::class, 'removeMaterial'])->name('visits.materials.destroy');
            Route::get('/materials', [TechnicianMaterialController::class, 'index'])->name('materials.index');
            Route::post('/materials', [TechnicianMaterialController::class, 'store'])->name('materials.store');
            Route::put('/materials/{material}', [TechnicianMaterialController::class, 'update'])->name('materials.update');
            Route::patch('/materials/{material}/toggle', [TechnicianMaterialController::class, 'toggleActive'])->name('materials.toggle');
            Route::delete('/materials/{material}', [TechnicianMaterialController::class, 'destroy'])->name('materials.destroy');
            Route::post('/visits/{visit}/expenses', [TechnicianVisitExecutionController::class, 'addExpense'])->name('visits.expenses.store');
            Route::delete('/visits/{visit}/expenses/{expense}', [TechnicianVisitExecutionController::class, 'removeExpense'])->name('visits.expenses.destroy');
            Route::post('/expenses', [TechnicianVisitExecutionController::class, 'storeCatalogExpense'])->name('expenses.store');
            Route::post('/visits/{visit}/complete', [TechnicianVisitExecutionController::class, 'complete'])->name('visits.complete');
            Route::get('/visits/{visit}/report/pdf', [TechnicianVisitExecutionController::class, 'downloadReportPdf'])->name('visits.report.pdf');
            Route::post('/visits/{visit}/billing-document', [TechnicianVisitExecutionController::class, 'generateBillingDocument'])->name('visits.billing-document.generate');
            Route::put('/visits/{visit}/billing-items', [TechnicianVisitExecutionController::class, 'updateBillingItems'])->name('visits.billing-items.update');
            Route::get('/visits/{visit}/billing-document/preview', [TechnicianVisitExecutionController::class, 'previewBillingDocument'])->name('visits.billing-document.preview');
            Route::get('/visits/{visit}/billing-document/download', [TechnicianVisitExecutionController::class, 'downloadBillingDocument'])->name('visits.billing-document.download');

            // Customer Management & Outstanding (full Admin Customers module access)
            Route::resource('customers', TechnicianCustomerController::class)->except(['destroy']);
            Route::get('/customers/{customer}/outstanding', [TechnicianCustomerOutstandingController::class, 'show'])->name('customers.outstanding');
            Route::post('/customers/{customer}/outstanding/settle', [TechnicianCustomerOutstandingController::class, 'settleOutstanding'])->name('customers.outstanding.settle');
            Route::post('/customers/{customer}/outstanding/existing/payments', [TechnicianCustomerOutstandingController::class, 'recordExistingPayment'])->name('customers.existing-outstanding.pay');
            Route::post('/customers/{customer}/invoices/{invoice}/payments', [TechnicianCustomerOutstandingController::class, 'recordPayment'])->name('customers.invoices.pay');
            Route::get('/customers/{customer}/invoices/{invoice}/preview', [TechnicianCustomerOutstandingController::class, 'previewInvoice'])->name('customers.invoices.preview');
            Route::get('/customers/{customer}/invoices/{invoice}/download', [TechnicianCustomerOutstandingController::class, 'downloadInvoice'])->name('customers.invoices.download');
            Route::patch('/customers/{customer}/activate', [TechnicianCustomerController::class, 'activate'])->name('customers.activate');
            Route::patch('/customers/{customer}/deactivate', [TechnicianCustomerController::class, 'deactivate'])->name('customers.deactivate');

            // Standalone Direct Billing (Quotations & Invoices without complaint process)
            Route::get('/billing', [TechnicianDirectBillingController::class, 'index'])->name('billing.index');
            Route::get('/billing/create', [TechnicianDirectBillingController::class, 'create'])->name('billing.create');
            Route::post('/billing', [TechnicianDirectBillingController::class, 'store'])->name('billing.store');
            Route::get('/billing/{document}/edit', [TechnicianDirectBillingController::class, 'edit'])->name('billing.edit');
            Route::put('/billing/{document}', [TechnicianDirectBillingController::class, 'update'])->name('billing.update');
            Route::post('/billing/{document}/generate', [TechnicianDirectBillingController::class, 'generateDocument'])->name('billing.generate');
            Route::get('/billing/{document}/preview', [TechnicianDirectBillingController::class, 'previewPdf'])->name('billing.preview');
            Route::get('/billing/{document}/download', [TechnicianDirectBillingController::class, 'downloadPdf'])->name('billing.download');
        });
    });
