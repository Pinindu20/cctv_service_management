<?php

namespace App\Http\Controllers\Web\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\UpdateCompanyDetailRequest;
use App\Services\CompanyDetailService;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

class CompanyDetailController extends Controller
{
    public function __construct(
        private readonly CompanyDetailService $companyDetailService,
    ) {}

    public function edit(): View
    {
        $company = $this->companyDetailService->current();

        return view('admin.company.edit', compact('company'));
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
}
