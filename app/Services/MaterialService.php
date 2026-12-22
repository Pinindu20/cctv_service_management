<?php

namespace App\Services;

use App\Exceptions\DomainException;
use App\Models\Material;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection;

class MaterialService
{
    /**
     * @return Collection<int, Material>
     */
    public function listAll(?string $search = null, ?string $status = null): Collection
    {
        return Material::query()
            ->withCount('serviceReportMaterials')
            ->when($search !== null && trim($search) !== '', function ($query) use ($search): void {
                $term = '%'.trim($search).'%';
                $query->where(function ($q) use ($term): void {
                    $q->where('name', 'like', $term)
                        ->orWhere('part_code', 'like', $term)
                        ->orWhere('description', 'like', $term);
                });
            })
            ->when($status === 'active', fn ($q) => $q->where('is_active', true))
            ->when($status === 'inactive', fn ($q) => $q->where('is_active', false))
            ->orderBy('name')
            ->get();
    }

    /**
     * @return Collection<int, Material>
     */
    public function listActive(): Collection
    {
        return Material::query()
            ->active()
            ->orderBy('name')
            ->get(['id', 'name', 'part_code', 'default_unit', 'default_unit_cost', 'description']);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function create(array $data, ?User $actor = null): Material
    {
        return Material::query()->create([
            'name' => trim((string) $data['name']),
            'part_code' => $this->nullableTrim($data['part_code'] ?? null),
            'default_unit' => trim((string) ($data['default_unit'] ?? 'pcs')) ?: 'pcs',
            'default_unit_cost' => $this->nullableDecimal($data['default_unit_cost'] ?? null),
            'description' => $this->nullableTrim($data['description'] ?? null),
            'is_active' => (bool) ($data['is_active'] ?? true),
            'created_by_user_id' => $actor?->id,
        ]);
    }

    /**
     * Find an existing material by case-insensitive name or create a new catalog entry.
     *
     * @param  array<string, mixed>  $data
     */
    public function findOrCreateByName(array $data, ?User $actor = null): Material
    {
        $name = trim((string) $data['name']);
        $existing = Material::query()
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
            'part_code' => $data['part_code'] ?? null,
            'default_unit' => $data['default_unit'] ?? 'pcs',
            'default_unit_cost' => $data['default_unit_cost'] ?? null,
            'description' => $data['description'] ?? null,
            'is_active' => true,
        ], $actor);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(Material $material, array $data): Material
    {
        $material->update([
            'name' => trim((string) $data['name']),
            'part_code' => $this->nullableTrim($data['part_code'] ?? null),
            'default_unit' => trim((string) ($data['default_unit'] ?? $material->default_unit)) ?: 'pcs',
            'default_unit_cost' => $this->nullableDecimal($data['default_unit_cost'] ?? null),
            'description' => $this->nullableTrim($data['description'] ?? null),
            'is_active' => array_key_exists('is_active', $data)
                ? (bool) $data['is_active']
                : $material->is_active,
        ]);

        return $material->fresh();
    }

    public function toggleActive(Material $material): Material
    {
        $material->update(['is_active' => ! $material->is_active]);

        return $material->fresh();
    }

    public function delete(Material $material): void
    {
        if ($material->serviceReportMaterials()->exists() || $material->complaintMaterials()->exists()) {
            throw new DomainException(
                'This material has already been used in service visit logs and cannot be deleted. Deactivate it instead.',
                'MATERIAL_IN_USE',
                422
            );
        }

        $material->delete();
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
