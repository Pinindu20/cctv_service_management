<?php

namespace App\Services;

use App\Exceptions\DomainException;
use App\Models\Expense;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection;

class ExpenseService
{
    /**
     * @return Collection<int, Expense>
     */
    public function listAll(?string $search = null, ?string $status = null): Collection
    {
        return Expense::query()
            ->withCount('serviceReportExpenses')
            ->when($search !== null && trim($search) !== '', function ($query) use ($search): void {
                $term = '%'.trim($search).'%';
                $query->where(function ($q) use ($term): void {
                    $q->where('name', 'like', $term)
                        ->orWhere('description', 'like', $term);
                });
            })
            ->when($status === 'active', fn ($q) => $q->where('is_active', true))
            ->when($status === 'inactive', fn ($q) => $q->where('is_active', false))
            ->orderBy('name')
            ->get();
    }

    /**
     * @return Collection<int, Expense>
     */
    public function listActive(): Collection
    {
        return Expense::query()
            ->active()
            ->orderBy('name')
            ->get(['id', 'name', 'default_price', 'description']);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function create(array $data, ?User $actor = null): Expense
    {
        return Expense::query()->create([
            'name' => trim((string) $data['name']),
            'default_price' => $this->nullableDecimal($data['default_price'] ?? null),
            'description' => $this->nullableTrim($data['description'] ?? null),
            'is_active' => (bool) ($data['is_active'] ?? true),
            'created_by_user_id' => $actor?->id,
        ]);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function findOrCreateByName(array $data, ?User $actor = null): Expense
    {
        $name = trim((string) $data['name']);
        $existing = Expense::query()
            ->whereRaw('LOWER(name) = ?', [mb_strtolower($name)])
            ->first();

        if ($existing !== null) {
            if (! $existing->is_active) {
                $existing->update(['is_active' => true]);
            }

            return $existing;
        }

        return $this->create([
            'name' => $name,
            'default_price' => $data['default_price'] ?? null,
            'description' => $data['description'] ?? null,
            'is_active' => true,
        ], $actor);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(Expense $expense, array $data): Expense
    {
        $expense->update([
            'name' => trim((string) $data['name']),
            'default_price' => $this->nullableDecimal($data['default_price'] ?? null),
            'description' => $this->nullableTrim($data['description'] ?? null),
            'is_active' => array_key_exists('is_active', $data)
                ? (bool) $data['is_active']
                : $expense->is_active,
        ]);

        return $expense->fresh();
    }

    public function toggleActive(Expense $expense): Expense
    {
        $expense->update(['is_active' => ! $expense->is_active]);

        return $expense->fresh();
    }

    public function delete(Expense $expense): void
    {
        if ($expense->serviceReportExpenses()->exists()) {
            throw new DomainException(
                'This expense has already been used in service visit logs and cannot be deleted. Deactivate it instead.',
                'EXPENSE_IN_USE',
                422
            );
        }

        $expense->delete();
    }

    private function nullableTrim(mixed $value): ?string
    {
        if ($value === null) {
            return null;
        }
        $trimmed = trim((string) $value);

        return $trimmed === '' ? null : $trimmed;
    }

    private function nullableDecimal(mixed $value): ?float
    {
        if ($value === null || $value === '') {
            return null;
        }

        return (float) $value;
    }
}
