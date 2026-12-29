<?php

namespace App\Http\Controllers\Web\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\StoreBankDetailRequest;
use App\Http\Requests\Admin\UpdateBankDetailRequest;
use App\Http\Requests\Admin\UpdateCompanyDetailRequest;
use App\Models\Bank;
use App\Models\BankDetail;
use App\Models\Branch;
use App\Services\BankDetailService;
use App\Services\CompanyDetailService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;
use Illuminate\View\View;

class CompanyDetailController extends Controller
{
    public function __construct(
        private readonly CompanyDetailService $companyDetailService,
        private readonly BankDetailService $bankDetailService,
    ) {}

    public function edit(): View
    {
        $company = $this->companyDetailService->current();
        $banks = Schema::hasTable('banks')
            ? Bank::query()->active()->orderBy('name')->get(['id', 'name', 'code'])
            : collect();
        $branches = Schema::hasTable('branches')
            ? Branch::query()->active()->orderBy('name')->get(['id', 'bank_id', 'name', 'code'])
            : collect();
        $bankDetails = $this->bankDetailService->listForCompany($company);

        return view('admin.company.edit', compact('company', 'banks', 'branches', 'bankDetails'));
    }

    public function update(UpdateCompanyDetailRequest $request): RedirectResponse
    {
        $this->companyDetailService->update(
            $request->validated(),
            $request->user(),
            $request->file('logo'),
            $request->boolean('remove_logo')
        );

        return back()->with('success', 'Company details updated successfully.');
    }

    public function storeBankDetail(StoreBankDetailRequest $request): RedirectResponse
    {
        $this->bankDetailService->create(
            $request->validated(),
            $request->user(),
        );

        return redirect()
            ->route('admin.company.edit')
            ->with('success', 'Bank detail added successfully.');
    }

    public function updateBankDetail(UpdateBankDetailRequest $request, BankDetail $bankDetail): RedirectResponse
    {
        $this->bankDetailService->update(
            $bankDetail,
            $request->validated(),
            $request->user(),
        );

        return redirect()
            ->route('admin.company.edit')
            ->with('success', 'Bank detail updated successfully.');
    }

    public function setDefaultBankDetail(Request $request, BankDetail $bankDetail): RedirectResponse
    {
        $this->bankDetailService->setDefault($bankDetail, $request->user());

        return redirect()
            ->route('admin.company.edit')
            ->with('success', 'Default bank detail updated successfully.');
    }

    public function destroyBankDetail(BankDetail $bankDetail): RedirectResponse
    {
        $this->bankDetailService->delete($bankDetail);

        return redirect()
            ->route('admin.company.edit')
            ->with('success', 'Bank detail deleted successfully.');
    }
}
