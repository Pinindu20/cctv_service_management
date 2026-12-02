<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class CustomerWorksite extends Model
{
    use HasFactory, SoftDeletes;

    protected $fillable = [
        'customer_id',
        'district_id',
        'town_id',
        'site_code',
        'site_name',
        'address_line_1',
        'address_line_2',
        'contact_number',
        'latitude',
        'longitude',
        'google_maps_link',
        'description',
        'access_instructions',
        'is_primary',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'latitude' => 'decimal:7',
            'longitude' => 'decimal:7',
            'is_primary' => 'boolean',
            'is_active' => 'boolean',
        ];
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function district(): BelongsTo
    {
        return $this->belongsTo(District::class);
    }

    public function town(): BelongsTo
    {
        return $this->belongsTo(Town::class);
    }

    public function contacts(): HasMany
    {
        return $this->hasMany(CustomerContact::class, 'worksite_id');
    }

    public function assets(): HasMany
    {
        return $this->hasMany(CustomerAsset::class, 'worksite_id');
    }

    public function complaints(): HasMany
    {
        return $this->hasMany(Complaint::class, 'worksite_id');
    }

    public function serviceVisits(): HasMany
    {
        return $this->hasMany(ServiceVisit::class, 'worksite_id');
    }
}
