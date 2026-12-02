<?php

namespace App\Services;

use App\Exceptions\DomainException;
use App\Models\ComplaintCategory;
use App\Models\ComplaintServiceType;
use Illuminate\Support\Str;

class ComplaintCatalogService
{
    public function createCategory(array $data): ComplaintCategory
    {
        $slug = $this->uniqueCategorySlug($data['name']);

        return ComplaintCategory::query()->create([
            'name' => trim($data['name']),
            'slug' => $slug,
            'description' => $data['description'] ?? null,
            'is_active' => (bool) ($data['is_active'] ?? true),
            'sort_order' => (int) ($data['sort_order'] ?? 0),
        ]);
    }

    public function updateCategory(ComplaintCategory $category, array $data): ComplaintCategory
    {
        $category->update([
            'name' => trim($data['name']),
            'slug' => $category->name !== trim($data['name'])
                ? $this->uniqueCategorySlug($data['name'], $category->id)
                : $category->slug,
            'description' => $data['description'] ?? null,
            'is_active' => array_key_exists('is_active', $data) ? (bool) $data['is_active'] : $category->is_active,
            'sort_order' => (int) ($data['sort_order'] ?? $category->sort_order),
        ]);

        return $category->fresh();
    }

    public function toggleCategory(ComplaintCategory $category): ComplaintCategory
    {
        $category->update(['is_active' => ! $category->is_active]);

        return $category->fresh();
    }

    public function deleteCategory(ComplaintCategory $category): void
    {
        if ($category->complaints()->exists() || $category->serviceTypes()->exists()) {
            throw new DomainException(
                'Cannot delete category while service types or complaints reference it. Deactivate it instead.',
                'CATEGORY_IN_USE',
                422
            );
        }

        $category->delete();
    }

    public function createServiceType(array $data): ComplaintServiceType
    {
        $category = ComplaintCategory::query()->findOrFail($data['category_id']);
        $slug = $this->uniqueServiceTypeSlug($category->slug.'-'.$data['name']);

        return ComplaintServiceType::query()->create([
            'category_id' => $category->id,
            'name' => trim($data['name']),
            'slug' => $slug,
            'estimated_duration_minutes' => (int) ($data['estimated_duration_minutes'] ?? 60),
            'default_sla_hours' => (int) ($data['default_sla_hours'] ?? 24),
            'is_active' => (bool) ($data['is_active'] ?? true),
        ]);
    }

    public function updateServiceType(ComplaintServiceType $serviceType, array $data): ComplaintServiceType
    {
        $category = ComplaintCategory::query()->findOrFail($data['category_id']);

        $serviceType->update([
            'category_id' => $category->id,
            'name' => trim($data['name']),
            'slug' => $serviceType->name !== trim($data['name']) || (int) $serviceType->category_id !== $category->id
                ? $this->uniqueServiceTypeSlug($category->slug.'-'.$data['name'], $serviceType->id)
                : $serviceType->slug,
            'estimated_duration_minutes' => (int) ($data['estimated_duration_minutes'] ?? $serviceType->estimated_duration_minutes),
            'default_sla_hours' => (int) ($data['default_sla_hours'] ?? $serviceType->default_sla_hours),
            'is_active' => array_key_exists('is_active', $data) ? (bool) $data['is_active'] : $serviceType->is_active,
        ]);

        return $serviceType->fresh();
    }

    public function toggleServiceType(ComplaintServiceType $serviceType): ComplaintServiceType
    {
        $serviceType->update(['is_active' => ! $serviceType->is_active]);

        return $serviceType->fresh();
    }

    public function deleteServiceType(ComplaintServiceType $serviceType): void
    {
        if ($serviceType->complaints()->exists()) {
            throw new DomainException(
                'Cannot delete a service type referenced by existing complaints. Deactivate it instead.',
                'SERVICE_TYPE_IN_USE',
                422
            );
        }

        $serviceType->delete();
    }

    private function uniqueCategorySlug(string $name, ?int $ignoreId = null): string
    {
        $base = Str::slug($name) ?: 'category';
        $slug = $base;
        $counter = 1;

        while (ComplaintCategory::query()
            ->where('slug', $slug)
            ->when($ignoreId, fn ($q) => $q->where('id', '!=', $ignoreId))
            ->exists()) {
            $slug = $base.'-'.(++$counter);
        }

        return $slug;
    }

    private function uniqueServiceTypeSlug(string $name, ?int $ignoreId = null): string
    {
        $base = Str::slug($name) ?: 'service-type';
        $slug = $base;
        $counter = 1;

        while (ComplaintServiceType::query()
            ->where('slug', $slug)
            ->when($ignoreId, fn ($q) => $q->where('id', '!=', $ignoreId))
            ->exists()) {
            $slug = $base.'-'.(++$counter);
        }

        return $slug;
    }
}
