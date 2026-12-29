<?php

namespace App\Services;

use App\Models\BankDetail;
use App\Models\CompanyDetail;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class BankDetailService
{
    public function __construct(
        private readonly CompanyDetailService $companyDetailService,
    ) {}

    /**
     * @return Collection<int, BankDetail>
     */
    public function listForCompany(?CompanyDetail $company = null): Collection
    {
        if (! Schema::hasTable('bank_details')) {
            return new Collection;
        }

        $targetCompany = $company ?? $this->companyDetailService->current();

        return BankDetail::query()
            ->with(['bank:id,name,code', 'branch:id,bank_id,name,code'])
            ->when(
                $targetCompany->exists,
                fn ($query) => $query->where(function ($nested) use ($targetCompany): void {
                    $nested->where('company_detail_id', $targetCompany->id)
                        ->orWhereNull('company_detail_id');
                }),
            )
            ->orderByDesc('is_default')
            ->orderBy('id')
            ->get();
    }

    public function defaultForCompany(?CompanyDetail $company = null): ?BankDetail
    {
        if (! Schema::hasTable('bank_details')) {
            return null;
        }

        $targetCompany = $company ?? $this->companyDetailService->current();

        return BankDetail::query()
            ->with(['bank:id,name,code', 'branch:id,bank_id,name,code'])
            ->where('is_default', true)
            ->when(
                $targetCompany->exists,
                fn ($query) => $query->where(function ($nested) use ($targetCompany): void {
                    $nested->where('company_detail_id', $targetCompany->id)
                        ->orWhereNull('company_detail_id');
                }),
            )
            ->orderBy('id')
            ->first();
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function create(array $data, ?User $actor = null): BankDetail
    {
        return DB::transaction(function () use ($data, $actor): BankDetail {
            $company = $this->companyDetailService->current();
            $isDefault = (bool) ($data['is_default'] ?? false);

            if ($isDefault) {
                BankDetail::query()->where('is_default', true)->update(['is_default' => false]);
            }

            $bankDetail = BankDetail::query()->create([
                'company_detail_id' => $company->exists ? $company->id : null,
                'bank_id' => (int) $data['bank_id'],
                'branch_id' => (int) $data['branch_id'],
                'account_number' => trim((string) $data['account_number']),
                'account_holder_name' => trim((string) $data['account_holder_name']),
                'is_default' => $isDefault,
                'created_by_user_id' => $actor?->id,
                'updated_by_user_id' => $actor?->id,
            ]);

            return $bankDetail->fresh(['bank', 'branch']);
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(BankDetail $bankDetail, array $data, ?User $actor = null): BankDetail
    {
        return DB::transaction(function () use ($bankDetail, $data, $actor): BankDetail {
            $isDefault = (bool) ($data['is_default'] ?? false);

            if ($isDefault) {
                BankDetail::query()
                    ->where('id', '!=', $bankDetail->id)
                    ->where('is_default', true)
                    ->update(['is_default' => false]);
            }

            $bankDetail->update([
                'bank_id' => (int) $data['bank_id'],
                'branch_id' => (int) $data['branch_id'],
                'account_number' => trim((string) $data['account_number']),
                'account_holder_name' => trim((string) $data['account_holder_name']),
                'is_default' => $isDefault,
                'updated_by_user_id' => $actor?->id,
            ]);

            return $bankDetail->fresh(['bank', 'branch']);
        });
    }

    public function setDefault(BankDetail $bankDetail, ?User $actor = null): BankDetail
    {
        return DB::transaction(function () use ($bankDetail, $actor): BankDetail {
            BankDetail::query()
                ->where('id', '!=', $bankDetail->id)
                ->where('is_default', true)
                ->update(['is_default' => false]);

            $bankDetail->update([
                'is_default' => true,
                'updated_by_user_id' => $actor?->id,
            ]);

            return $bankDetail->fresh(['bank', 'branch']);
        });
    }

    public function delete(BankDetail $bankDetail): void
    {
        DB::transaction(function () use ($bankDetail): void {
            $wasDefault = (bool) $bankDetail->is_default;
            $bankDetail->delete();

            if ($wasDefault) {
                $next = BankDetail::query()->orderBy('id')->first();
                if ($next instanceof BankDetail) {
                    $next->update(['is_default' => true]);
                }
            }
        });
    }
}
