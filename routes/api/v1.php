<?php

use App\Http\Controllers\Api\V1\Admin\AnalyticsController as AdminAnalyticsApiController;
use App\Http\Controllers\Api\V1\Admin\LocationTrackingController as AdminLocationTrackingApiController;
use App\Http\Controllers\Api\V1\Auth\AuthController;
use App\Http\Controllers\Api\V1\Complaint\ComplaintController as SharedComplaintApiController;
use App\Http\Controllers\Api\V1\Customer\AppointmentProposalController as CustomerProposalApiController;
use App\Http\Controllers\Api\V1\Customer\BillingController as CustomerBillingApiController;
use App\Http\Controllers\Api\V1\Customer\ComplaintController as CustomerComplaintApiController;
use App\Http\Controllers\Api\V1\Customer\LocationTrackingController as CustomerLocationTrackingApiController;
use App\Http\Controllers\Api\V1\Customer\PortalController as CustomerPortalApiController;
use App\Http\Controllers\Api\V1\Customer\WorksiteContactController;
use App\Http\Controllers\Api\V1\Customer\WorksiteController;
use App\Http\Controllers\Api\V1\HealthController;
use App\Http\Controllers\Api\V1\LookupController;
use App\Http\Controllers\Api\V1\NotificationController;
use App\Http\Controllers\Api\V1\ReportController;
use App\Http\Controllers\Api\V1\Technician\AppointmentController as TechnicianAppointmentApiController;
use App\Http\Controllers\Api\V1\Technician\AvailabilityController as TechnicianAvailabilityApiController;
use App\Http\Controllers\Api\V1\Technician\ComplaintController as TechnicianComplaintApiController;
use App\Http\Controllers\Api\V1\Technician\CustomerController as TechnicianCustomerApiController;
use App\Http\Controllers\Api\V1\Technician\DirectBillingController as TechnicianDirectBillingApiController;
use App\Http\Controllers\Api\V1\Technician\LocationTrackingController as TechnicianLocationTrackingApiController;
use App\Http\Controllers\Api\V1\Technician\MaterialController as TechnicianMaterialApiController;
use App\Http\Controllers\Api\V1\Technician\PortalController as TechnicianPortalApiController;
use App\Http\Controllers\Api\V1\Technician\VisitExecutionController as TechnicianVisitExecutionApiController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Broadcast;
use Illuminate\Support\Facades\Route;

Route::get('/health', HealthController::class)->name('health');

/*
|--------------------------------------------------------------------------
| Public Reference Lookups & Auth Endpoints
|--------------------------------------------------------------------------
*/
Route::get('/districts', [LookupController::class, 'districts'])->name('districts.index');
Route::get('/districts/{district}/towns', [LookupController::class, 'townsByDistrict'])->name('districts.towns');
Route::get('/banks', [LookupController::class, 'banks'])->name('banks.index');
Route::get('/banks/{bank}/branches', [LookupController::class, 'branchesByBank'])->name('banks.branches');
Route::get('/technician-positions', [LookupController::class, 'technicianPositions'])->name('technician-positions.index');
Route::get('/complaint-categories', [LookupController::class, 'complaintCategories'])->name('complaint-categories.index');
Route::get('/complaint-categories/{category}/service-types', [LookupController::class, 'serviceTypesByCategory'])->name('complaint-categories.service-types');
Route::get('/complaint-priorities', [LookupController::class, 'complaintPriorities'])->name('complaint-priorities.index');
Route::get('/materials', [LookupController::class, 'materials'])->name('materials.index');
Route::get('/expenses', [LookupController::class, 'expenses'])->name('expenses.index');
Route::get('/company-details', [LookupController::class, 'companyDetails'])->name('company-details.show');

Route::prefix('auth')->name('auth.')->group(function (): void {
    Route::post('/login', [AuthController::class, 'login'])
        ->middleware('throttle:auth-login')
        ->name('login');
    Route::post('/register/customer', [AuthController::class, 'registerCustomer'])->name('register.customer');
    Route::post('/register/technician', [AuthController::class, 'registerTechnician'])->name('register.technician');
    Route::post('/forgot-password', [AuthController::class, 'forgotPassword'])
        ->middleware('throttle:auth-login')
        ->name('forgot-password');
    Route::post('/reset-password', [AuthController::class, 'resetPassword'])->name('reset-password');
});

/*
|--------------------------------------------------------------------------
| Protected API v1 Endpoints
|--------------------------------------------------------------------------
*/
Route::middleware(['auth:sanctum', 'active', 'throttle:api-general'])->group(function (): void {
    Route::post('/broadcasting/auth', fn (Request $request) => Broadcast::auth($request))
        ->name('broadcasting.auth');

    Route::post('/auth/logout', [AuthController::class, 'logout'])->name('auth.logout');
    Route::post('/auth/logout-all', [AuthController::class, 'logoutAll'])->name('auth.logout-all');
    Route::get('/auth/me', [AuthController::class, 'me'])->name('auth.me');
    Route::get('/me', [AuthController::class, 'me'])->name('me');
    Route::put('/auth/password', [AuthController::class, 'changePassword'])->name('auth.password');

    Route::put('/profile', [AuthController::class, 'updateProfile'])->name('profile.update');

    // Geocoding Proxy for Mobile / Map Picker
    Route::get('/geocode/search', [LookupController::class, 'geocodeSearch'])->name('geocode.search');
    Route::get('/geocode/reverse', [LookupController::class, 'reverseGeocode'])->name('geocode.reverse');

    // Notifications & Multi-Device FCM Push Tokens (Shared across Customer & Technician mobile clients)
    Route::get('/notifications', [NotificationController::class, 'index'])->name('notifications.index');
    Route::get('/notifications/unread-count', [NotificationController::class, 'unreadCount'])->name('notifications.unread-count');
    Route::match(['post', 'patch'], '/notifications/{id}/read', [NotificationController::class, 'markRead'])->name('notifications.read');
    Route::post('/notifications/read-all', [NotificationController::class, 'markAllRead'])->name('notifications.read-all');
    Route::get('/notifications/devices', [NotificationController::class, 'devices'])->name('notifications.devices.index');
    Route::post('/notifications/devices', [NotificationController::class, 'registerDevice'])->name('notifications.devices.register');
    Route::delete('/notifications/devices', [NotificationController::class, 'unregisterDevice'])->name('notifications.devices.unregister');
    Route::delete('/notifications/devices/{tokenId}', [NotificationController::class, 'unregisterDevice'])->name('notifications.devices.destroy');
    Route::post('/devices/register', [NotificationController::class, 'registerDevice'])->name('devices.register');
    Route::delete('/devices/unregister', [NotificationController::class, 'unregisterDevice'])->name('devices.unregister');
    Route::post('/device-tokens', [NotificationController::class, 'registerDevice'])->name('device-tokens.store');
    Route::delete('/device-tokens', [NotificationController::class, 'unregisterDevice'])->name('device-tokens.destroy');

    // Worksite Equipment Lookup & Policy-Protected Complaint Interactions
    Route::get('/worksites/{worksite}/assets', [LookupController::class, 'worksiteAssets'])->name('worksites.assets');
    Route::post('/complaints/{complaint}/comments', [SharedComplaintApiController::class, 'storeComment'])->name('complaints.comments.store');
    Route::post('/complaints/{complaint}/attachments', [SharedComplaintApiController::class, 'storeAttachments'])
        ->middleware('throttle:media-upload')
        ->name('complaints.attachments.store');
    Route::get('/complaints/{complaint}/attachments/{attachment}/download', [SharedComplaintApiController::class, 'downloadAttachment'])
        ->name('complaints.attachments.download');
    Route::delete('/complaints/{complaint}/attachments/{attachment}', [SharedComplaintApiController::class, 'destroyAttachment'])
        ->name('complaints.attachments.destroy');

    // Authorized Service Reports & PDF Downloads (Admin, Owning Customer, Assigned Technician)
    Route::get('/reports/{report}', [ReportController::class, 'show'])->name('reports.show');
    Route::get('/reports/{report}/pdf', [ReportController::class, 'downloadPdf'])->name('reports.pdf');
    Route::post('/reports/{report}/billing-document', [ReportController::class, 'generateBillingDocument'])->name('reports.billing-document.generate');
    Route::put('/reports/{report}/billing-items', [ReportController::class, 'updateBillingItems'])->name('reports.billing-items.update');
    Route::get('/reports/{report}/billing-document/pdf', [ReportController::class, 'downloadBillingDocumentPdf'])->name('reports.billing-document.pdf');
    Route::get('/reports/{report}/photos/{attachment}', [ReportController::class, 'downloadPhoto'])->name('reports.photos.download');

    Route::prefix('customer')
        ->name('customer.')
        ->middleware(['role:customer'])
        ->group(function (): void {
            Route::get('/dashboard', [CustomerPortalApiController::class, 'dashboard'])->name('dashboard');
            Route::get('/profile', [CustomerPortalApiController::class, 'profile'])->name('profile.show');
            Route::put('/profile', [CustomerPortalApiController::class, 'updateProfile'])->name('profile.update');
            Route::apiResource('worksites', WorksiteController::class);
            Route::apiResource('worksites.contacts', WorksiteContactController::class)->except(['show']);

            Route::get('/complaints', [CustomerComplaintApiController::class, 'index'])->name('complaints.index');
            Route::post('/complaints', [CustomerComplaintApiController::class, 'store'])->name('complaints.store');
            Route::get('/complaints/{complaint}', [CustomerComplaintApiController::class, 'show'])->name('complaints.show');
            Route::post('/complaints/{complaint}/cancel', [CustomerComplaintApiController::class, 'cancel'])->name('complaints.cancel');
            Route::post('/complaints/{complaint}/reopen', [CustomerComplaintApiController::class, 'reopen'])->name('complaints.reopen');
            Route::post('/complaints/{complaint}/confirm-completion', [CustomerComplaintApiController::class, 'confirmCompletion'])->name('complaints.confirm-completion');
            Route::post('/complaints/{complaint}/request-inspection', [CustomerComplaintApiController::class, 'requestInspection'])->name('complaints.request-inspection');
            Route::post('/complaints/{complaint}/completion-confirmation', [CustomerComplaintApiController::class, 'completionConfirmation'])->name('complaints.completion-confirmation');
            Route::get('/complaints/{complaint}/tracking', [CustomerLocationTrackingApiController::class, 'show'])->name('complaints.tracking');
            Route::get('/complaints/{complaint}/technician-location', [CustomerLocationTrackingApiController::class, 'show'])->name('complaints.technician-location');

            Route::get('/appointments', [CustomerPortalApiController::class, 'appointments'])->name('appointments.index');
            Route::get('/appointments/{appointment}', [CustomerPortalApiController::class, 'showAppointment'])->name('appointments.show');
            Route::get('/complaints/{complaint}/proposals', [CustomerProposalApiController::class, 'index'])->name('complaints.proposals.index');
            Route::post('/complaints/{complaint}/appointment-response', [CustomerProposalApiController::class, 'respond'])->name('complaints.appointment-response');
            Route::post('/proposals/{proposal}/accept', [CustomerProposalApiController::class, 'accept'])->name('proposals.accept');
            Route::post('/proposals/{proposal}/reject', [CustomerProposalApiController::class, 'reject'])->name('proposals.reject');
            Route::get('/feedback', [CustomerPortalApiController::class, 'feedback'])->name('feedback.index');
            Route::post('/complaints/{complaint}/feedback', [CustomerPortalApiController::class, 'storeFeedback'])->name('feedback.store');

            // Customer Billing (Summary, Invoices, Quotations & Existing Payments)
            Route::get('/billing', [CustomerBillingApiController::class, 'index'])->name('billing.index');
            Route::get('/billing/invoices', [CustomerBillingApiController::class, 'invoices'])->name('billing.invoices.index');
            Route::get('/billing/invoices/{invoice}/pdf', [CustomerBillingApiController::class, 'downloadInvoicePdf'])->name('billing.invoices.pdf');
            Route::get('/billing/quotations', [CustomerBillingApiController::class, 'quotations'])->name('billing.quotations.index');
            Route::get('/billing/quotations/service-reports/{report}/pdf', [CustomerBillingApiController::class, 'downloadServiceReportQuotationPdf'])->name('billing.quotations.service-report.pdf');
            Route::get('/billing/quotations/direct/{document}/pdf', [CustomerBillingApiController::class, 'downloadDirectQuotationPdf'])->name('billing.quotations.direct.pdf');
            Route::get('/billing/payments', [CustomerBillingApiController::class, 'payments'])->name('billing.payments.index');
        });

    Route::prefix('technician')
        ->name('technician.')
        ->middleware(['role:technician'])
        ->group(function (): void {
            Route::get('/profile', [TechnicianPortalApiController::class, 'profile'])->name('profile.show');
            Route::put('/profile', [TechnicianPortalApiController::class, 'updateProfile'])->name('profile.update');
            Route::get('/availability', [TechnicianAvailabilityApiController::class, 'index'])->name('availability.index');
            Route::put('/availability/weekly', [TechnicianAvailabilityApiController::class, 'saveWeekly'])->name('availability.weekly');
            Route::post('/availability/leaves', [TechnicianAvailabilityApiController::class, 'storeLeave'])->name('availability.leaves.store');
            Route::patch('/availability/leaves/{leave}/cancel', [TechnicianAvailabilityApiController::class, 'cancelLeave'])->name('availability.leaves.cancel');
            Route::post('/availability/special', [TechnicianAvailabilityApiController::class, 'storeSpecial'])->name('availability.special.store');
            Route::delete('/availability/special/{special}', [TechnicianAvailabilityApiController::class, 'destroySpecial'])->name('availability.special.destroy');

            Route::middleware('approved.technician')->group(function (): void {
                Route::get('/dashboard', [TechnicianPortalApiController::class, 'dashboard'])->name('dashboard');
                Route::get('/status', fn () => response()->json([
                    'success' => true,
                    'message' => 'Technician account approved for field operations.',
                    'data' => ['approved' => true],
                ]))->name('status');

                Route::get('/complaints/assigned', [TechnicianComplaintApiController::class, 'assigned'])->name('complaints.assigned');
                Route::get('/complaints/available', [TechnicianComplaintApiController::class, 'available'])->name('complaints.available');
                Route::get('/complaints/{complaint}', [TechnicianComplaintApiController::class, 'show'])->name('complaints.show');
                Route::post('/complaints/{complaint}/accept', [TechnicianComplaintApiController::class, 'accept'])->name('complaints.accept');
                Route::post('/complaints/{complaint}/proposals', [TechnicianAppointmentApiController::class, 'propose'])->name('complaints.proposals.store');
                Route::post('/complaints/{complaint}/appointment-proposals', [TechnicianAppointmentApiController::class, 'propose'])->name('complaints.appointment-proposals.store');
                Route::get('/appointments', [TechnicianAppointmentApiController::class, 'index'])->name('appointments.index');
                Route::patch('/complaints/{complaint}/status', [TechnicianComplaintApiController::class, 'updateStatus'])->name('complaints.status');

                // Customer Management & Outstanding (full Admin Customers module access)
                Route::get('/customers', [TechnicianCustomerApiController::class, 'index'])->name('customers.index');
                Route::post('/customers', [TechnicianCustomerApiController::class, 'store'])->name('customers.store');
                Route::get('/customers/{customer}', [TechnicianCustomerApiController::class, 'show'])->name('customers.show');
                Route::put('/customers/{customer}', [TechnicianCustomerApiController::class, 'update'])->name('customers.update');
                Route::patch('/customers/{customer}/activate', [TechnicianCustomerApiController::class, 'activate'])->name('customers.activate');
                Route::patch('/customers/{customer}/deactivate', [TechnicianCustomerApiController::class, 'deactivate'])->name('customers.deactivate');
                Route::get('/customers/{customer}/outstanding', [TechnicianCustomerApiController::class, 'outstanding'])->name('customers.outstanding');
                Route::post('/customers/{customer}/outstanding/settle', [TechnicianCustomerApiController::class, 'settleOutstanding'])->name('customers.outstanding.settle');
                Route::post('/customers/{customer}/outstanding/existing/payments', [TechnicianCustomerApiController::class, 'recordExistingOutstandingPayment'])->name('customers.existing-outstanding.pay');
                Route::post('/customers/{customer}/invoices/{invoice}/payments', [TechnicianCustomerApiController::class, 'recordPayment'])->name('customers.invoices.pay');

                // Standalone Direct Billing (Quotations & Invoices without complaint process)
                Route::get('/direct-billing', [TechnicianDirectBillingApiController::class, 'index'])->name('direct-billing.index');
                Route::post('/direct-billing', [TechnicianDirectBillingApiController::class, 'store'])->name('direct-billing.store');
                Route::get('/direct-billing/{document}', [TechnicianDirectBillingApiController::class, 'show'])->name('direct-billing.show');
                Route::put('/direct-billing/{document}', [TechnicianDirectBillingApiController::class, 'update'])->name('direct-billing.update');
                Route::post('/direct-billing/{document}/generate', [TechnicianDirectBillingApiController::class, 'generateDocument'])->name('direct-billing.generate');
                Route::get('/direct-billing/{document}/pdf', [TechnicianDirectBillingApiController::class, 'downloadPdf'])->name('direct-billing.pdf');

                // Field Job Workflow & Service Report Submission
                Route::get('/visits/{visit}', [TechnicianVisitExecutionApiController::class, 'show'])->name('visits.show');
                Route::post('/visits/{visit}/en-route', [TechnicianVisitExecutionApiController::class, 'markEnRoute'])->name('visits.en-route');
                Route::post('/visits/{visit}/arrived', [TechnicianVisitExecutionApiController::class, 'markArrived'])->name('visits.arrived');
                Route::post('/visits/{visit}/start', [TechnicianVisitExecutionApiController::class, 'startJob'])->name('visits.start');
                Route::post('/visits/{visit}/progress', [TechnicianVisitExecutionApiController::class, 'addProgress'])->name('visits.progress');
                Route::post('/visits/{visit}/photos', [TechnicianVisitExecutionApiController::class, 'uploadPhotos'])
                    ->middleware('throttle:media-upload')
                    ->name('visits.photos.store');
                Route::post('/visits/{visit}/materials', [TechnicianVisitExecutionApiController::class, 'addMaterial'])->name('visits.materials.store');
                Route::put('/visits/{visit}/materials/{material}', [TechnicianVisitExecutionApiController::class, 'updateMaterial'])->name('visits.materials.update');
                Route::delete('/visits/{visit}/materials/{material}', [TechnicianVisitExecutionApiController::class, 'removeMaterial'])->name('visits.materials.destroy');
                Route::get('/materials', [TechnicianMaterialApiController::class, 'index'])->name('materials.index');
                Route::post('/materials', [TechnicianMaterialApiController::class, 'store'])->name('materials.store');
                Route::put('/materials/{material}', [TechnicianMaterialApiController::class, 'update'])->name('materials.update');
                Route::patch('/materials/{material}/toggle', [TechnicianMaterialApiController::class, 'toggleActive'])->name('materials.toggle');
                Route::delete('/materials/{material}', [TechnicianMaterialApiController::class, 'destroy'])->name('materials.destroy');
                Route::post('/visits/{visit}/expenses', [TechnicianVisitExecutionApiController::class, 'addExpense'])->name('visits.expenses.store');
                Route::put('/visits/{visit}/expenses/{expense}', [TechnicianVisitExecutionApiController::class, 'updateExpense'])->name('visits.expenses.update');
                Route::delete('/visits/{visit}/expenses/{expense}', [TechnicianVisitExecutionApiController::class, 'removeExpense'])->name('visits.expenses.destroy');
                Route::post('/expenses', [TechnicianVisitExecutionApiController::class, 'storeCatalogExpense'])->name('expenses.store');
                Route::post('/visits/{visit}/complete', [TechnicianVisitExecutionApiController::class, 'complete'])->name('visits.complete');

                Route::post('/jobs/{visit}/on-the-way', [TechnicianVisitExecutionApiController::class, 'markEnRoute'])->name('jobs.on-the-way');
                Route::post('/jobs/{visit}/arrived', [TechnicianVisitExecutionApiController::class, 'markArrived'])->name('jobs.arrived');
                Route::post('/jobs/{visit}/start', [TechnicianVisitExecutionApiController::class, 'startJob'])->name('jobs.start');
                Route::post('/jobs/{visit}/complete', [TechnicianVisitExecutionApiController::class, 'complete'])->name('jobs.complete');

                // Real-time Technician Location Tracking (Job-Scoped & Privacy-Enforced)
                Route::middleware('throttle:location-tracking')->prefix('tracking')->name('tracking.')->group(function (): void {
                    Route::get('/status', [TechnicianLocationTrackingApiController::class, 'status'])->name('status');
                    Route::post('/sessions/start', [TechnicianLocationTrackingApiController::class, 'startSession'])->name('sessions.start');
                    Route::post('/updates', [TechnicianLocationTrackingApiController::class, 'updateLocation'])->name('updates');
                    Route::post('/sessions/{session}/end', [TechnicianLocationTrackingApiController::class, 'endSession'])->name('sessions.end');
                });

                Route::middleware('throttle:location-tracking')->prefix('location')->name('location.')->group(function (): void {
                    Route::post('/start-session', [TechnicianLocationTrackingApiController::class, 'startSession'])->name('start-session');
                    Route::post('/update', [TechnicianLocationTrackingApiController::class, 'updateLocation'])->name('update');
                    Route::post('/end-session', [TechnicianLocationTrackingApiController::class, 'endSessionAuto'])->name('end-session');
                });
            });
        });

    Route::prefix('admin')
        ->name('admin.')
        ->middleware(['role:admin'])
        ->group(function (): void {
            Route::get('/tracking/technicians', [AdminLocationTrackingApiController::class, 'index'])->name('tracking.technicians');
            Route::get('/technicians/live-locations', [AdminLocationTrackingApiController::class, 'index'])->name('technicians.live-locations');
            Route::get('/analytics', [AdminAnalyticsApiController::class, 'summary'])->name('analytics.summary');
        });
});
