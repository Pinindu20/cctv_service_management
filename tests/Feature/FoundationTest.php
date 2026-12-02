<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Livewire\Foundation\SystemStatusPreview;
use App\Models\User;
use App\Services\StorageService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Tests\TestCase;

class FoundationTest extends TestCase
{
    use RefreshDatabase;

    public function test_welcome_page_renders_successfully(): void
    {
        $response = $this->get('/');

        $response->assertOk();
        $response->assertSee('CCTV &amp; Network Service Management', false);
    }

    public function test_admin_dashboard_design_system_page_renders_successfully(): void
    {
        $admin = User::factory()->withRole(UserRole::Admin)->create();

        $response = $this->actingAs($admin)->get(route('admin.dashboard'));

        $response->assertOk();
        $response->assertSee('Admin Dashboard');
        $response->assertSee('Monthly Complaint Trends');
        $response->assertSee('Asia/Colombo');
    }

    public function test_livewire_foundation_component_is_interactive(): void
    {
        Livewire::test(SystemStatusPreview::class)
            ->assertSee('MySQL Database Connection')
            ->call('setFilter', 'auth')
            ->assertSee('Sanctum & Spatie RBAC')
            ->assertDontSee('MySQL Database Connection')
            ->call('setViewState', 'empty')
            ->assertSee('No Matching Records')
            ->call('setViewState', 'error')
            ->assertSee('ERR_SYNC_TIMEOUT');
    }

    public function test_api_v1_health_endpoint_returns_standardized_json(): void
    {
        $response = $this->get('/api/v1/health');

        $response->assertOk()
            ->assertHeader('Content-Type', 'application/json')
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.api_version', 'v1')
            ->assertJsonPath('data.timezone', 'Asia/Colombo')
            ->assertJsonPath('data.tracking_timezone', 'UTC');
    }

    public function test_unauthenticated_api_v1_request_returns_standardized_401(): void
    {
        $response = $this->get('/api/v1/me');

        $response->assertUnauthorized()
            ->assertJsonPath('success', false)
            ->assertJsonPath('error_code', 'UNAUTHENTICATED');
    }

    public function test_inactive_user_middleware_blocks_api_requests_and_revokes_token(): void
    {
        $user = User::factory()->create();
        $user->setAttribute('is_active', false);

        $response = $this->actingAs($user, 'sanctum')->get('/api/v1/me');

        $response->assertForbidden()
            ->assertJsonPath('success', false)
            ->assertJsonPath('error_code', 'ACCOUNT_INACTIVE');
    }

    public function test_storage_disks_and_logging_channels_are_configured(): void
    {
        $this->assertSame('Asia/Colombo', config('app.timezone'));
        $this->assertFalse(config('filesystems.disks.private.serve'));
        $this->assertSame('private', config('filesystems.disks.private.visibility'));
        $this->assertSame('public', config('filesystems.disks.public.visibility'));
        $this->assertArrayHasKey('api', config('logging.channels'));
        $this->assertArrayHasKey('tracking', config('logging.channels'));
        $this->assertArrayHasKey('notifications', config('logging.channels'));
        $this->assertArrayHasKey('security', config('logging.channels'));
        $this->assertTrue(config('queue.connections.database.after_commit'));

        $privateDisk = Storage::fake('private');
        $privateDisk->put('test.txt', 'hello');
        $privateDisk->assertExists('test.txt');

        $response = app(StorageService::class)->streamPrivate('test.txt', 'evidence.txt');
        $this->assertInstanceOf(StreamedResponse::class, $response);
    }

    public function test_button_icons_compile_cleanly_and_component_titles_do_not_double_escape(): void
    {
        $this->get(route('register.customer'))
            ->assertOk()
            ->assertDontSee('<x-ui.icon', false)
            ->assertSee('whitespace-nowrap', false)
            ->assertSee('data-lucide="user-plus"', false)
            ->assertSee('Create Customer Account');

        $this->get(route('login'))
            ->assertOk()
            ->assertDontSee('<x-ui.icon', false);

        $customerUser = User::factory()->withRole(\App\Enums\UserRole::Customer)->create();
        \App\Models\Customer::query()->create([
            'user_id' => $customerUser->id,
            'customer_code' => 'CUS-999001',
        ]);

        $this->actingAs($customerUser)
            ->get(route('customer.worksites.create'))
            ->assertOk()
            ->assertDontSee('<x-ui.icon', false)
            ->assertDontSee('&amp;amp;', false)
            ->assertSee('data-lucide="crosshair"', false)
            ->assertSee('Worksite Details & Location');
    }

    public function test_session_flash_messages_render_as_floating_toaster_notifications(): void
    {
        $this->withSession(['error' => 'Session expired notice.'])
            ->get(route('login'))
            ->assertOk()
            ->assertSee('x-on:toast.window', false)
            ->assertSee('Session expired notice.');

        $admin = User::factory()->withRole(\App\Enums\UserRole::Admin)->create();
        $this->actingAs($admin)
            ->withSession(['success' => 'Technician approved via toaster.'])
            ->get(route('admin.dashboard'))
            ->assertOk()
            ->assertSee('x-on:toast.window', false)
            ->assertSee('Technician approved via toaster.');
    }

    public function test_password_inputs_render_show_password_toggle_across_forms(): void
    {
        $this->get(route('login'))
            ->assertOk()
            ->assertSee('showPassword = !showPassword', false)
            ->assertSee('pr-10', false);

        $this->get(route('register.customer'))
            ->assertOk()
            ->assertSee('showPassword = !showPassword', false);

        $this->get(route('register.technician'))
            ->assertOk()
            ->assertSee('showPassword = !showPassword', false);

        $user = User::factory()->withRole(\App\Enums\UserRole::Customer)->create();
        $this->actingAs($user)
            ->get(route('profile.edit'))
            ->assertOk()
            ->assertSee('showPassword = !showPassword', false);
    }
}
