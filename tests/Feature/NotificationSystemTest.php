<?php

namespace Tests\Feature;

use App\Enums\NotificationEventType;
use App\Enums\TechnicianApprovalStatus;
use App\Enums\UserRole;
use App\Events\UserNotificationReceived;
use App\Events\UserNotificationStateUpdated;
use App\Models\Complaint;
use App\Models\ComplaintCategory;
use App\Models\ComplaintPriority;
use App\Models\ComplaintServiceType;
use App\Models\Customer;
use App\Models\CustomerWorksite;
use App\Models\DeviceToken;
use App\Models\District;
use App\Models\Technician;
use App\Models\TechnicianPosition;
use App\Models\TechnicianServiceArea;
use App\Models\User;
use App\Services\AppointmentSchedulingService;
use App\Services\ComplaintAssignmentService;
use App\Services\ComplaintService;
use App\Services\CustomerPortalService;
use App\Services\FieldMaintenanceService;
use App\Services\NotificationDispatchService;
use Database\Seeders\ComplaintLookupSeeder;
use Database\Seeders\GeoLocationSeeder;
use Database\Seeders\RoleAndPermissionSeeder;
use Database\Seeders\TechnicianPositionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class NotificationSystemTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed([
            RoleAndPermissionSeeder::class,
            GeoLocationSeeder::class,
            TechnicianPositionSeeder::class,
            ComplaintLookupSeeder::class,
        ]);
    }

    public function test_device_token_registration_multi_device_fcm_push_and_invalid_token_cleanup(): void
    {
        $user = User::factory()->withRole(UserRole::Customer)->create();
        Sanctum::actingAs($user);

        // Register two devices (Android + iOS)
        $this->postJson('/api/v1/notifications/devices', [
            'token' => 'fcm-token-android-valid-123456',
            'platform' => 'android',
            'device_id' => 'pixel-8',
            'device_name' => 'Pixel 8',
            'app_version' => '1.0.0',
        ])->assertCreated();

        $this->postJson('/api/v1/notifications/devices', [
            'token' => 'fcm-token-ios-stale-999999',
            'platform' => 'ios',
            'device_id' => 'iphone-15',
            'device_name' => 'iPhone 15',
            'app_version' => '1.0.0',
        ])->assertCreated();

        $this->getJson('/api/v1/notifications/devices')
            ->assertOk()
            ->assertJsonCount(2, 'data');

        // Configure temporary credentials file path & cached OAuth token (no private keys in source code)
        $credPath = sys_get_temp_dir().'/fcm-test-creds-'.uniqid().'.json';
        file_put_contents($credPath, json_encode([
            'client_email' => 'fcm-test@example.iam.gserviceaccount.com',
            'token_uri' => 'https://oauth2.googleapis.com/token',
        ]));
        \Illuminate\Support\Facades\Cache::put('fcm_oauth_token_'.md5($credPath), 'test-oauth-access-token', 3000);

        try {
            Config::set('services.fcm.enabled', true);
            Config::set('services.fcm.project_id', 'cctv-test-project');
            Config::set('services.fcm.credentials_path', $credPath);

            Http::fake([
                'https://oauth2.googleapis.com/token' => Http::response(['access_token' => 'test-oauth-access-token'], 200),
                'https://fcm.googleapis.com/v1/projects/cctv-test-project/messages:send' => function ($request) {
                    $token = $request['message']['token'] ?? '';
                    if ($token === 'fcm-token-ios-stale-999999') {
                        return Http::response([
                            'error' => [
                                'code' => 404,
                                'status' => 'NOT_FOUND',
                                'details' => [['errorCode' => 'UNREGISTERED']],
                            ],
                        ], 404);
                    }

                    return Http::response(['name' => 'projects/cctv-test-project/messages/1'], 200);
                },
            ]);

            $dispatcher = app(NotificationDispatchService::class);
            $dispatcher->sendToUser(
                $user,
                NotificationEventType::ComplaintSubmitted,
                'Ticket Logged',
                'Your service ticket was created.',
                ['complaint_number' => 'CMP-000001'],
                'test_dedup_1',
                true
            );

            // Duplicate with identical dedup_key must be suppressed!
            $sentDuplicate = $dispatcher->sendToUser(
                $user,
                NotificationEventType::ComplaintSubmitted,
                'Ticket Logged',
                'Your service ticket was created.',
                ['complaint_number' => 'CMP-000001'],
                'test_dedup_1',
                true
            );

            $this->assertFalse($sentDuplicate);
            $this->assertSame(1, $user->notifications()->count());
            Http::assertSentCount(2);

            // Verify FCM HTTP v1 payload includes Android HIGH priority channel and APNs sound
            Http::assertSent(function ($request): bool {
                $msg = $request['message'] ?? [];

                return ($msg['android']['priority'] ?? null) === 'HIGH'
                    && ($msg['android']['notification']['channel_id'] ?? null) === 'cctv_service_alerts'
                    && ($msg['apns']['payload']['aps']['sound'] ?? null) === 'default'
                    && ($msg['data']['title'] ?? null) === 'Ticket Logged';
            });

            // Dispatch a second unique alert -> only remaining active Android token should be pushed
            $dispatcher->sendToUser(
                $user,
                NotificationEventType::TechnicianAssigned,
                'Tech Assigned',
                'A technician was assigned.',
                ['complaint_number' => 'CMP-000001'],
                'test_dedup_2',
                false
            );
            Http::assertSentCount(3);

            // Stale iOS token should now be marked inactive while Android remains active
            $this->assertDatabaseHas('device_tokens', [
                'token' => 'fcm-token-android-valid-123456',
                'is_active' => true,
            ]);
            $this->assertDatabaseHas('device_tokens', [
                'token' => 'fcm-token-ios-stale-999999',
                'is_active' => false,
                'invalidation_reason' => 'UNREGISTERED',
            ]);

            $this->getJson('/api/v1/notifications/devices')
                ->assertOk()
                ->assertJsonCount(1, 'data');

            // Unregister remaining token
            $this->deleteJson('/api/v1/notifications/devices', [
                'token' => 'fcm-token-android-valid-123456',
            ])->assertOk()
                ->assertJsonPath('data.removed_count', 1);

            $this->assertDatabaseMissing('device_tokens', ['token' => 'fcm-token-android-valid-123456']);
            $this->assertSame(0, DeviceToken::query()->active()->where('user_id', $user->id)->count());

            // Verify ComplaintActivityNotification also dispatches via FcmChannel
            $district = District::query()->firstOrFail();
            $town = $district->towns()->firstOrFail();
            $category = ComplaintCategory::query()->firstOrFail();
            $serviceType = ComplaintServiceType::query()->where('category_id', $category->id)->firstOrFail();
            $priority = ComplaintPriority::query()->firstOrFail();
            $customer = Customer::query()->create(['user_id' => $user->id, 'customer_code' => 'CUS-FCM-01']);
            $worksite = CustomerWorksite::query()->create([
                'customer_id' => $customer->id,
                'district_id' => $district->id,
                'town_id' => $town->id,
                'site_code' => 'SITE-FCM-01',
                'site_name' => 'FCM Test Site',
                'address_line_1' => '1 Test Rd',
            ]);
            $complaint = Complaint::query()->create([
                'complaint_number' => 'CMP-FCM-01',
                'customer_id' => $customer->id,
                'worksite_id' => $worksite->id,
                'reported_by_user_id' => $user->id,
                'category_id' => $category->id,
                'service_type_id' => $serviceType->id,
                'priority_id' => $priority->id,
                'title' => 'FCM Complaint',
                'description' => 'Testing FCM push for ComplaintActivityNotification.',
                'current_status' => \App\Enums\ComplaintStatus::PendingAssignment,
            ]);

            $this->postJson('/api/v1/notifications/devices', [
                'token' => 'fcm-token-complaint-activity-999',
                'platform' => 'android',
            ])->assertCreated();

            $user->notify(new \App\Notifications\ComplaintActivityNotification(
                $complaint,
                'Complaint Updated',
                'Status changed.',
                'complaint_updated'
            ));

            Http::assertSent(fn ($request): bool => ($request['message']['token'] ?? null) === 'fcm-token-complaint-activity-999'
                && ($request['message']['notification']['title'] ?? null) === 'Complaint Updated'
                && ($request['message']['data']['complaint_number'] ?? null) === 'CMP-FCM-01');
        } finally {
            @unlink($credPath);
        }
    }

    public function test_all_customer_technician_and_admin_notification_events_sla_breach_and_read_tracking(): void
    {
        $tz = config('app.timezone', 'Asia/Colombo');
        $district = District::query()->firstOrFail();
        $town = $district->towns()->firstOrFail();
        $position = TechnicianPosition::query()->firstOrFail();

        $admin = User::factory()->withRole(UserRole::Admin)->create();
        $customerUser = User::factory()->withRole(UserRole::Customer)->create();
        $customer = Customer::query()->create(['user_id' => $customerUser->id, 'customer_code' => 'CUS-000001']);
        $worksite = CustomerWorksite::query()->create([
            'customer_id' => $customer->id,
            'district_id' => $district->id,
            'town_id' => $town->id,
            'site_code' => 'SITE-000001',
            'site_name' => 'Kandy Branch',
            'address_line_1' => '25 Peradeniya Rd',
        ]);

        // 1. Register technician -> fires NewTechnicianRegistration & TechnicianApprovalRequest to Admin
        $this->post(route('register.technician.store'), [
            'name' => 'Ruwan Bandara',
            'email' => 'ruwan.tech@example.com',
            'nic' => '199123456789',
            'phone' => '0775554443',
            'address' => 'Kandy',
            'district_id' => $district->id,
            'town_id' => $town->id,
            'position_id' => $position->id,
            'password' => 'TechPass123',
            'password_confirmation' => 'TechPass123',
        ])->assertRedirect();

        $techUser = User::query()->where('email', 'ruwan.tech@example.com')->firstOrFail();
        $technician = $techUser->technicianProfile;
        $technician->update([
            'approval_status' => TechnicianApprovalStatus::Approved,
            'approved_at' => now($tz),
            'is_available_for_dispatch' => true,
        ]);
        TechnicianServiceArea::query()->create([
            'technician_id' => $technician->id,
            'district_id' => $district->id,
            'town_id' => $town->id,
        ]);

        // 2. Submit Urgent Open Complaint -> fires ComplaintSubmitted (cust), NewComplaint + UrgentComplaint (admin), NewComplaintAvailable (tech)
        $category = ComplaintCategory::query()->firstOrFail();
        $serviceType = ComplaintServiceType::query()->where('category_id', $category->id)->firstOrFail();
        $urgentPriority = ComplaintPriority::query()->where('code', 'urgent')->firstOrFail();

        $complaint = app(ComplaintService::class)->createComplaint($customerUser, [
            'worksite_id' => $worksite->id,
            'category_id' => $category->id,
            'service_type_id' => $serviceType->id,
            'priority_id' => $urgentPriority->id,
            'title' => 'Core Switch Down',
            'description' => 'Entire bank branch network offline.',
            'is_open_for_acceptance' => true,
        ]);

        // 3. Assign -> Propose -> Accept -> En Route -> Arrived -> Start -> Complete -> Feedback -> SLA Breach -> Admin Message
        app(ComplaintAssignmentService::class)->assignTechnician($complaint, $technician->id, $admin);

        $scheduler = app(AppointmentSchedulingService::class);
        $proposal = $scheduler->proposeByTechnician($complaint->fresh(), $technician, $techUser, [
            'appointment_date' => now($tz)->addDay()->toDateString(),
            'start_time' => '09:00',
            'end_time' => '11:00',
            'work_plan' => 'Inspect core SFP uplink.',
        ]);
        $visit = $scheduler->acceptProposal($proposal, $customerUser);

        $maintenance = app(FieldMaintenanceService::class);
        $maintenance->markEnRoute($visit, $techUser);
        $maintenance->markArrived($visit, $techUser);
        $maintenance->startJob($visit, $techUser);
        $maintenance->completeJobAndSubmitReport($visit, $techUser, [
            'work_performed' => 'Replaced failed SFP transceiver module.',
            'resolution_outcome' => 'resolved',
        ]);

        app(ComplaintService::class)->transitionStatus($complaint->fresh(), \App\Enums\ComplaintStatus::Completed, $customerUser, 'Confirmed');
        app(CustomerPortalService::class)->submitFeedback($customer, $complaint->fresh(), [
            'rating' => 5,
            'technician_rating' => 5,
            'service_quality_rating' => 5,
            'punctuality_rating' => 5,
        ]);

        // Trigger Admin Broadcast Message
        $this->actingAs($admin)
            ->post(route('admin.notifications.send-message'), [
                'technician_ids' => [$technician->id],
                'subject' => 'Safety Protocol Reminder',
                'body' => 'Ensure insulated ladders on rooftop camera jobs.',
            ])
            ->assertRedirect();

        // Create an overdue unresolved complaint to test SLA Breach alert & deduplication
        $overdueComplaint = Complaint::query()->create([
            'complaint_number' => 'CMP-000999',
            'customer_id' => $customer->id,
            'worksite_id' => $worksite->id,
            'category_id' => $category->id,
            'service_type_id' => $serviceType->id,
            'priority_id' => $urgentPriority->id,
            'reported_by_user_id' => $customerUser->id,
            'title' => 'Overdue SLA Ticket',
            'description' => 'Unresolved past SLA.',
            'current_status' => \App\Enums\ComplaintStatus::PendingAssignment,
            'sla_due_at' => now($tz)->subHours(3),
        ]);

        $this->artisan('complaints:check-sla-breaches')->assertSuccessful();
        $this->artisan('complaints:check-sla-breaches')->assertSuccessful(); // Idempotent second run

        // Verify expected event types landed in each role's DB notifications
        $customerEvents = $customerUser->notifications()->get()->pluck('data.event_type')->all();
        foreach ([
            'complaint_submitted',
            'technician_assigned',
            'appointment_proposed',
            'appointment_confirmed',
            'technician_on_the_way',
            'technician_arrived',
            'maintenance_started',
            'maintenance_completed',
        ] as $ev) {
            $this->assertContains($ev, $customerEvents, "Missing customer notification event: {$ev}");
        }

        $techEvents = $techUser->notifications()->get()->pluck('data.event_type')->all();
        foreach ([
            'new_complaint_available',
            'complaint_assigned',
            'appointment_accepted',
            'admin_message',
        ] as $ev) {
            $this->assertContains($ev, $techEvents, "Missing technician notification event: {$ev}");
        }

        $adminEvents = $admin->notifications()->get()->pluck('data.event_type')->all();
        foreach ([
            'new_technician_registration',
            'technician_approval_request',
            'new_complaint',
            'urgent_complaint',
            'job_completion',
            'customer_feedback',
            'sla_breach',
        ] as $ev) {
            $this->assertContains($ev, $adminEvents, "Missing admin notification event: {$ev}");
        }
        $this->assertSame(1, $admin->notifications()->where('data->event_type', 'sla_breach')->count());

        // Read / Unread tracking via API v1 & Web notification centers
        Sanctum::actingAs($techUser);
        $unreadCount = (int) $this->getJson('/api/v1/notifications/unread-count')->assertOk()->json('data.unread_count');
        $this->assertGreaterThan(0, $unreadCount);

        $firstNotificationId = $techUser->notifications()->firstOrFail()->id;
        $this->patchJson("/api/v1/notifications/{$firstNotificationId}/read")->assertOk();
        $this->assertSame($unreadCount - 1, $this->getJson('/api/v1/notifications/unread-count')->json('data.unread_count'));

        $this->postJson('/api/v1/notifications/read-all')->assertOk();
        $this->assertSame(0, $this->getJson('/api/v1/notifications/unread-count')->json('data.unread_count'));

        $this->actingAs($admin)->get(route('admin.notifications.index'))->assertOk()->assertSee('SLA Breach Alert');
        $this->actingAs($techUser)->get(route('technician.notifications.index'))->assertOk()->assertSee('Safety Protocol Reminder');
    }

    public function test_notifications_live_feed_polling_is_removed_and_reverb_events_broadcast(): void
    {
        Event::fake([
            UserNotificationReceived::class,
            UserNotificationStateUpdated::class,
        ]);

        $admin = User::factory()->withRole(UserRole::Admin)->create();
        $customer = User::factory()->withRole(UserRole::Customer)->create();

        // Legacy HTTP polling endpoint must not exist
        $this->actingAs($admin)->get('/notifications/live-feed')->assertNotFound();

        // Dispatching a database notification broadcasts UserNotificationReceived over private user channel
        app(NotificationDispatchService::class)->sendToUser(
            $customer,
            NotificationEventType::ComplaintStatusChanged,
            'Reverb Real-Time Alert',
            'Notification delivered over WebSocket.',
            ['source' => 'reverb-test']
        );

        Event::assertDispatched(UserNotificationReceived::class, function (UserNotificationReceived $event) use ($customer): bool {
            $channels = array_map(fn ($c) => $c->name, $event->broadcastOn());
            $payload = $event->broadcastWith();

            return $event->userId === $customer->id
                && in_array("private-App.Models.User.{$customer->id}", $channels, true)
                && ($payload['notification']['title'] ?? null) === 'Reverb Real-Time Alert'
                && ($payload['unread_count'] ?? null) === 1
                && array_key_exists('open_jobs_count', $payload);
        });

        // Marking single read and read-all broadcast UserNotificationStateUpdated
        $notificationId = $customer->notifications()->firstOrFail()->id;

        $this->actingAs($customer)
            ->patchJson(route('notifications.ajax.read', $notificationId))
            ->assertOk()
            ->assertJsonPath('unread_count', 0);

        Event::assertDispatched(UserNotificationStateUpdated::class, function (UserNotificationStateUpdated $event) use ($customer, $notificationId): bool {
            $channels = array_map(fn ($c) => $c->name, $event->broadcastOn());

            return $event->userId === $customer->id
                && in_array("private-App.Models.User.{$customer->id}", $channels, true)
                && $event->action === 'read'
                && $event->notificationId === $notificationId
                && $event->unreadCount === 0;
        });

        app(NotificationDispatchService::class)->sendToUser(
            $customer,
            NotificationEventType::ComplaintStatusChanged,
            'Second Alert',
            'Second message.'
        );

        $this->actingAs($customer)
            ->postJson(route('notifications.ajax.read-all'))
            ->assertOk()
            ->assertJsonPath('unread_count', 0);

        Event::assertDispatched(UserNotificationStateUpdated::class, function (UserNotificationStateUpdated $event) use ($customer): bool {
            return $event->userId === $customer->id
                && $event->action === 'read_all'
                && $event->unreadCount === 0;
        });

        // Initial notifications hydrate in Blade layout without polling URL
        $this->actingAs($admin)
            ->get(route('admin.notifications.index'))
            ->assertOk()
            ->assertSee('id="nw-initial-notifications"', false)
            ->assertSee('data-user-id="'.$admin->id.'"', false)
            ->assertDontSee('notifications/live-feed', false);
    }
}
