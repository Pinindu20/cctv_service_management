<?php

namespace App\Http\Controllers\Web\Admin;

use App\Exceptions\DomainException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\StoreExpenseRequest;
use App\Models\Expense;
use App\Services\ExpenseService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class ExpenseController extends Controller
{
    public function __construct(
        private readonly ExpenseService $expenseService,
    ) {}

    public function index(Request $request): View
    {
        $search = $request->string('search')->toString();
        $statusFilter = $request->string('status')->toString();

        $expenses = $this->expenseService->listAll($search, $statusFilter);

        return view('admin.expenses.index', compact('expenses', 'search', 'statusFilter'));
    }

    public function store(StoreExpenseRequest $request): RedirectResponse
    {
        $expense = $this->expenseService->create($request->validated(), $request->user());

        return back()->with('success', "Expense '{$expense->name}' added to catalog.");
    }

    public function update(StoreExpenseRequest $request, Expense $expense): RedirectResponse
    {
        $updated = $this->expenseService->update($expense, $request->validated());

        return back()->with('success', "Expense '{$updated->name}' updated.");
    }

    public function toggleActive(Expense $expense): RedirectResponse
    {
        $updated = $this->expenseService->toggleActive($expense);
        $label = $updated->is_active ? 'activated' : 'deactivated';

        return back()->with('success', "Expense '{$updated->name}' {$label}.");
    }

    public function destroy(Expense $expense): RedirectResponse
    {
        try {
            $name = $expense->name;
            $this->expenseService->delete($expense);

            return back()->with('success', "Expense '{$name}' deleted.");
        } catch (DomainException $e) {
            return back()->with('error', $e->getMessage());
        }
    }
}
