<?php

namespace App\Models;

use App\Enums\AssetStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Str;

class CustomerAsset extends Model
{
    use SoftDeletes;

    public const ASSET_TYPES = [
        'ip_camera' => 'IP Camera',
        'analog_camera' => 'Analog / HD Camera',
        'nvr' => 'NVR (Network Video Recorder)',
        'dvr' => 'DVR (Digital Video Recorder)',
        'poe_switch' => 'PoE Switch',
        'network_switch' => 'Network Switch',
        'router' => 'Router / Firewall',
        'access_point' => 'Wi-Fi Access Point',
        'ups' => 'UPS / Power Backup',
        'access_controller' => 'Access Controller / Biometric',
        'intercom' => 'Video Intercom',
        'other' => 'Other Equipment',
    ];

    protected $fillable = [
        'worksite_id',
        'asset_tag',
        'asset_type',
        'brand',
        'model',
        'serial_number',
        'location_label',
        'installed_at',
        'warranty_expires_at',
        'status',
        'specifications',
        'notes',
    ];

    protected function casts(): array
    {
        return [
            'installed_at' => 'date',
            'warranty_expires_at' => 'date',
            'specifications' => 'array',
        ];
    }

    public function worksite(): BelongsTo
    {
        return $this->belongsTo(CustomerWorksite::class, 'worksite_id');
    }

    public function complaints(): HasMany
    {
        return $this->hasMany(Complaint::class, 'asset_id');
    }

    public function statusEnum(): AssetStatus
    {
        return AssetStatus::tryFrom((string) $this->status) ?? AssetStatus::Active;
    }

    public function assetTypeLabel(): string
    {
        return self::ASSET_TYPES[$this->asset_type] ?? Str::headline((string) $this->asset_type);
    }
}
