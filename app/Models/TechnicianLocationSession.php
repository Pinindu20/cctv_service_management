<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class TechnicianLocationSession extends Model
{
    protected $fillable = [
        'technician_id',
        'service_visit_id',
        'complaint_id',
        'session_type',
        'status',
        'started_at',
        'ended_at',
        'expires_at',
        'last_ping_at',
        'start_latitude',
        'start_longitude',
        'end_latitude',
        'end_longitude',
        'device_platform',
        'app_version',
    ];

    protected function casts(): array
    {
        return [
            'started_at' => 'datetime',
            'ended_at' => 'datetime',
            'expires_at' => 'datetime',
            'last_ping_at' => 'datetime',
            'start_latitude' => 'decimal:7',
            'start_longitude' => 'decimal:7',
            'end_latitude' => 'decimal:7',
            'end_longitude' => 'decimal:7',
        ];
    }

    public function technician(): BelongsTo
    {
        return $this->belongsTo(Technician::class);
    }

    public function serviceVisit(): BelongsTo
    {
        return $this->belongsTo(ServiceVisit::class);
    }

    public function complaint(): BelongsTo
    {
        return $this->belongsTo(Complaint::class);
    }

    public function isActive(): bool
    {
        return $this->status === 'active'
            && ($this->expires_at === null || $this->expires_at->isFuture());
    }

    public function updates(): HasMany
    {
        return $this->hasMany(TechnicianLocationUpdate::class, 'location_session_id');
    }
}
