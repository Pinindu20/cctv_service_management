<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\Bank;
use App\Models\BankDetail;
use App\Models\Branch;
use App\Models\CompanyDetail;
use App\Models\User;
use Database\Seeders\BankAndBranchSeeder;
use Database\Seeders\CompanyDetailSeeder;
use Database\Seeders\RoleAndPermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CompanyBankDetailsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed([
            RoleAndPermissionSeeder::class,
            CompanyDetailSeeder::class,
            BankAndBranchSeeder::class,
        ]);
    }

    public function test_bank_and_branch_seeder_populates_tables_and_is_idempotent(): void
    {
        $initialBanks = Bank::query()->count();
        $initialBranches = Branch::query()->count();

        $this->assertGreaterThanOrEqual(16, $initialBanks);
        $this->assertGreaterThan(100, $initialBranches);
        $this->assertDatabaseHas('banks', ['name' => "People's Bank", 'code' => '7135']);

        $this->seed(BankAndBranchSeeder::class);

        $this->assertSame($initialBanks, Bank::query()->count());
        $this->assertSame($initialBranches, Branch::query()->count());
    }

    public function test_admin_can_view_company_details_page_with_add_bank_detail_card_and_dropdowns(): void
    {
        $admin = User::factory()->withRole(UserRole::Admin)->create(['is_active' => true]);

        $response = $this->actingAs($admin)->get(route('admin.company.edit'));

        $response->assertOk()
            ->assertSee('Add Bank Detail')
            ->assertSee('Account Holder Name')
            ->assertSee('Account Number')
            ->assertSee('Bank of Ceylon')
            ->assertSee("People's Bank")
            ->assertSee('Colombo Fort');
    }

    public function test_admin_can_create_default_and_secondary_bank_details(): void
    {
        $admin = User::factory()->withRole(UserRole::Admin)->create(['is_active' => true]);
        $company = CompanyDetail::query()->firstOrFail();

        $boc = Bank::query()->where('code', '7010')->firstOrFail();
        $bocBranch = $boc->branches()->orderBy('name')->firstOrFail();

        $combank = Bank::query()->where('code', '7056')->firstOrFail();
        $combankBranch = $combank->branches()->orderBy('name')->firstOrFail();

        // Create non-default account first
        $this->actingAs($admin)
            ->post(route('admin.company.bank-details.store'), [
                'bank_id' => $boc->id,
                'branch_id' => $bocBranch->id,
                'account_number' => ' 0012345678 ',
                'account_holder_name' => ' NetWatch Solutions ',
                'is_default' => '0',
            ])
            ->assertRedirect(route('admin.company.edit'))
            ->assertSessionHas('success');

        $first = BankDetail::query()->where('account_number', '0012345678')->firstOrFail();
        $this->assertSame($company->id, $first->company_detail_id);
        $this->assertSame($boc->id, $first->bank_id);
        $this->assertSame($bocBranch->id, $first->branch_id);
        $this->assertSame('NetWatch Solutions', $first->account_holder_name);
        $this->assertFalse($first->is_default);

        // Create default account
        $this->actingAs($admin)
            ->post(route('admin.company.bank-details.store'), [
                'bank_id' => $combank->id,
                'branch_id' => $combankBranch->id,
                'account_number' => '8009876543',
                'account_holder_name' => 'NetWatch CCTV (Pvt) Ltd',
                'is_default' => '1',
            ])
            ->assertRedirect(route('admin.company.edit'))
            ->assertSessionHas('success');

        $second = BankDetail::query()->where('account_number', '8009876543')->firstOrFail();
        $this->assertTrue($second->is_default);
        $this->assertFalse($first->fresh()->is_default);

        // Creating another default clears the previous default
        $peoples = Bank::query()->where('code', '7135')->firstOrFail();
        $peoplesBranch = $peoples->branches()->orderBy('name')->firstOrFail();

        $this->actingAs($admin)
            ->post(route('admin.company.bank-details.store'), [
                'bank_id' => $peoples->id,
                'branch_id' => $peoplesBranch->id,
                'account_number' => '2001122334',
                'account_holder_name' => 'NetWatch Main Account',
                'is_default' => '1',
            ])
            ->assertRedirect(route('admin.company.edit'));

        $third = BankDetail::query()->where('account_number', '2001122334')->firstOrFail();
        $this->assertTrue($third->is_default);
        $this->assertFalse($second->fresh()->is_default);
        $this->assertSame(1, BankDetail::query()->where('is_default', true)->count());
    }

    public function test_validation_rejects_mismatched_branch_and_duplicate_account_number_per_bank(): void
    {
        $admin = User::factory()->withRole(UserRole::Admin)->create(['is_active' => true]);

        $boc = Bank::query()->where('code', '7010')->firstOrFail();
        $bocBranch = $boc->branches()->orderBy('name')->firstOrFail();
        $combank = Bank::query()->where('code', '7056')->firstOrFail();
        $combankBranch = $combank->branches()->orderBy('name')->firstOrFail();

        // Branch does not belong to bank
        $this->actingAs($admin)
            ->post(route('admin.company.bank-details.store'), [
                'bank_id' => $boc->id,
                'branch_id' => $combankBranch->id,
                'account_number' => '1234567890',
                'account_holder_name' => 'NetWatch Solutions',
            ])
            ->assertSessionHasErrors('branch_id');

        // Valid creation
        $this->actingAs($admin)
            ->post(route('admin.company.bank-details.store'), [
                'bank_id' => $boc->id,
                'branch_id' => $bocBranch->id,
                'account_number' => '1234567890',
                'account_holder_name' => 'NetWatch Solutions',
            ])
            ->assertRedirect(route('admin.company.edit'));

        // Duplicate account number under same bank fails
        $this->actingAs($admin)
            ->post(route('admin.company.bank-details.store'), [
                'bank_id' => $boc->id,
                'branch_id' => $bocBranch->id,
                'account_number' => '1234567890',
                'account_holder_name' => 'Another Holder',
            ])
            ->assertSessionHasErrors('account_number');

        // Same account number under a different bank is allowed
        $this->actingAs($admin)
            ->post(route('admin.company.bank-details.store'), [
                'bank_id' => $combank->id,
                'branch_id' => $combankBranch->id,
                'account_number' => '1234567890',
                'account_holder_name' => 'NetWatch Solutions',
            ])
            ->assertRedirect(route('admin.company.edit'));
    }

    public function test_admin_can_update_set_default_and_delete_bank_details(): void
    {
        $admin = User::factory()->withRole(UserRole::Admin)->create(['is_active' => true]);
        $company = CompanyDetail::query()->firstOrFail();

        $boc = Bank::query()->where('code', '7010')->firstOrFail();
        $bocBranch = $boc->branches()->orderBy('name')->firstOrFail();
        $sampath = Bank::query()->where('code', '7278')->firstOrFail();
        $sampathBranch = $sampath->branches()->orderBy('name')->firstOrFail();

        $first = BankDetail::query()->create([
            'company_detail_id' => $company->id,
            'bank_id' => $boc->id,
            'branch_id' => $bocBranch->id,
            'account_number' => '1111222233',
            'account_holder_name' => 'Holder One',
            'is_default' => true,
            'created_by_user_id' => $admin->id,
            'updated_by_user_id' => $admin->id,
        ]);

        $second = BankDetail::query()->create([
            'company_detail_id' => $company->id,
            'bank_id' => $sampath->id,
            'branch_id' => $sampathBranch->id,
            'account_number' => '4444555566',
            'account_holder_name' => 'Holder Two',
            'is_default' => false,
            'created_by_user_id' => $admin->id,
            'updated_by_user_id' => $admin->id,
        ]);

        // Set second as default
        $this->actingAs($admin)
            ->patch(route('admin.company.bank-details.default', $second))
            ->assertRedirect(route('admin.company.edit'))
            ->assertSessionHas('success');

        $this->assertFalse($first->fresh()->is_default);
        $this->assertTrue($second->fresh()->is_default);

        // Update first account (change bank/branch, account details, and toggle default on)
        $this->actingAs($admin)
            ->put(route('admin.company.bank-details.update', $first), [
                'bank_id' => $sampath->id,
                'branch_id' => $sampathBranch->id,
                'account_number' => '9999888877',
                'account_holder_name' => 'Holder One Updated',
                'is_default' => '1',
            ])
            ->assertRedirect(route('admin.company.edit'))
            ->assertSessionHas('success');

        $first->refresh();
        $this->assertSame($sampath->id, $first->bank_id);
        $this->assertSame($sampathBranch->id, $first->branch_id);
        $this->assertSame('9999888877', $first->account_number);
        $this->assertSame('Holder One Updated', $first->account_holder_name);
        $this->assertTrue($first->is_default);
        $this->assertFalse($second->fresh()->is_default);

        // Delete current default -> promotes next remaining account to default
        $this->actingAs($admin)
            ->delete(route('admin.company.bank-details.destroy', $first))
            ->assertRedirect(route('admin.company.edit'))
            ->assertSessionHas('success');

        $this->assertDatabaseMissing('bank_details', ['id' => $first->id]);
        $this->assertTrue($second->fresh()->is_default);
    }

    public function test_non_admin_users_cannot_manage_bank_details(): void
    {
        $admin = User::factory()->withRole(UserRole::Admin)->create(['is_active' => true]);
        $customer = User::factory()->withRole(UserRole::Customer)->create(['is_active' => true]);
        $technician = User::factory()->withRole(UserRole::Technician)->create(['is_active' => true]);

        $bank = Bank::query()->firstOrFail();
        $branch = $bank->branches()->firstOrFail();
        $detail = BankDetail::query()->create([
            'company_detail_id' => CompanyDetail::query()->firstOrFail()->id,
            'bank_id' => $bank->id,
            'branch_id' => $branch->id,
            'account_number' => '5555666677',
            'account_holder_name' => 'NetWatch',
            'is_default' => true,
            'created_by_user_id' => $admin->id,
            'updated_by_user_id' => $admin->id,
        ]);

        foreach ([$customer, $technician] as $user) {
            $this->actingAs($user)
                ->post(route('admin.company.bank-details.store'), [
                    'bank_id' => $bank->id,
                    'branch_id' => $branch->id,
                    'account_number' => '9876543210',
                    'account_holder_name' => 'Unauthorized',
                ])
                ->assertForbidden();

            $this->actingAs($user)
                ->put(route('admin.company.bank-details.update', $detail), [
                    'bank_id' => $bank->id,
                    'branch_id' => $branch->id,
                    'account_number' => '5555666677',
                    'account_holder_name' => 'Unauthorized',
                ])
                ->assertForbidden();

            $this->actingAs($user)
                ->patch(route('admin.company.bank-details.default', $detail))
                ->assertForbidden();

            $this->actingAs($user)
                ->delete(route('admin.company.bank-details.destroy', $detail))
                ->assertForbidden();
        }
    }

    public function test_public_bank_branch_and_company_detail_api_endpoints(): void
    {
        $admin = User::factory()->withRole(UserRole::Admin)->create(['is_active' => true]);
        $boc = Bank::query()->where('code', '7010')->firstOrFail();
        $bocBranch = $boc->branches()->orderBy('name')->firstOrFail();

        BankDetail::query()->create([
            'company_detail_id' => CompanyDetail::query()->firstOrFail()->id,
            'bank_id' => $boc->id,
            'branch_id' => $bocBranch->id,
            'account_number' => '7777888899',
            'account_holder_name' => 'NetWatch CCTV Solutions',
            'is_default' => true,
            'created_by_user_id' => $admin->id,
            'updated_by_user_id' => $admin->id,
        ]);

        $this->getJson('/api/v1/banks')
            ->assertOk()
            ->assertJsonFragment(['name' => 'Bank of Ceylon', 'code' => '7010']);

        $this->getJson("/api/v1/banks/{$boc->id}/branches")
            ->assertOk()
            ->assertJsonFragment(['id' => $bocBranch->id, 'bank_id' => $boc->id, 'name' => $bocBranch->name]);

        $this->getJson('/api/v1/company-details')
            ->assertOk()
            ->assertJsonPath('data.default_bank_detail.account_number', '7777888899')
            ->assertJsonPath('data.default_bank_detail.bank_name', 'Bank of Ceylon')
            ->assertJsonPath('data.default_bank_detail.branch_name', $bocBranch->name)
            ->assertJsonPath('data.bank_details.0.account_holder_name', 'NetWatch CCTV Solutions');
    }
}
