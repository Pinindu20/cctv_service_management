<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TechnicianLocationUpdate extends Model
{
    public $timestamps = false;

    protected $fillable = [
        'location_session_id',
        'technician_id',
        'latitude',
        'longitude',
        'accuracy_m',
        'speed_mps',
        'heading_deg',
        'altitude_m',
        'battery_percentage',
        'is_mocked',
        'recorded_at',
        'created_at',
    ];

    protected function casts(): array
    {
        return [
            'latitude' => 'decimal:7',
            'longitude' => 'decimal:7',
            'accuracy_m' => 'decimal:2',
            'speed_mps' => 'decimal:2',
            'heading_deg' => 'decimal:2',
            'altitude_m' => 'decimal:2',
            'battery_percentage' => 'integer',
            'is_mocked' => 'boolean',
            'recorded_at' => 'datetime',
            'created_at' => 'datetime',
        ];
    }

    public function session(): BelongsTo
    {
        return $this->belongsTo(TechnicianLocationSession::class, 'location_session_id');
    }

    public function technician(): BelongsTo
    {
        return $this->belongsTo(Technician::class);
    }
}
