<?php

namespace App\Services;

use App\Models\TechnicianPosition;

class TechnicianPositionService
{
    public function create(array $data): TechnicianPosition
    {
        return TechnicianPosition::query()->create([
            'name' => trim($data['name']),
            'code' => strtoupper(trim($data['code'])),
            'level' => (int) ($data['level'] ?? 1),
            'description' => $data['description'] ?? null,
            'is_active' => (bool) ($data['is_active'] ?? true),
        ]);
    }

    public function update(TechnicianPosition $position, array $data): TechnicianPosition
    {
        $position->update([
            'name' => trim($data['name']),
            'code' => strtoupper(trim($data['code'])),
            'level' => (int) ($data['level'] ?? $position->level),
            'description' => array_key_exists('description', $data) ? $data['description'] : $position->description,
            'is_active' => (bool) ($data['is_active'] ?? $position->is_active),
        ]);

        return $position->fresh();
    }

    public function toggleActive(TechnicianPosition $position): TechnicianPosition
    {
        $position->update([
            'is_active' => ! $position->is_active,
        ]);

        return $position->fresh();
    }
}
