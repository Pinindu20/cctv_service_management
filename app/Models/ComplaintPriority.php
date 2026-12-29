<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ComplaintPriority extends Model
{
    protected $fillable = [
        'name',
        'code',
        'severity_rank',
        'sla_response_hours',
        'sla_resolution_hours',
        'color_hex',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'severity_rank' => 'integer',
            'sla_response_hours' => 'integer',
            'sla_resolution_hours' => 'integer',
            'is_active' => 'boolean',
        ];
    }

    public function complaints(): HasMany
    {
        return $this->hasMany(Complaint::class, 'priority_id');
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }

    public static function defaultNormal(): ?self
    {
        $active = self::query()
            ->active()
            ->orderBy('severity_rank')
            ->get();

        return $active->first(fn (self $p): bool => strtolower((string) $p->code) === 'normal')
            ?? $active->first(fn (self $p): bool => strtolower((string) $p->name) === 'normal')
            ?? $active->first(fn (self $p): bool => (int) $p->sla_resolution_hours === 48)
            ?? $active->first();
    }
}
