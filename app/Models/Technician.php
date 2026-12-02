<?php

namespace App\Models;

use App\Enums\TechnicianApprovalStatus;
use App\Enums\TechnicianDutyStatus;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;

class Technician extends Model
{
    use HasFactory, SoftDeletes;

    protected $fillable = [
        'user_id',
        'position_id',
        'district_id',
        'town_id',
        'employee_code',
        'nic',
        'address',
        'registration_number',
        'approval_status',
        'approved_by_user_id',
        'approved_at',
        'rejection_reason',
        'duty_status',
        'is_available_for_dispatch',
        'last_latitude',
        'last_longitude',
        'last_location_accuracy_m',
        'last_location_at',
    ];

    protected function casts(): array
    {
        return [
            'approval_status' => TechnicianApprovalStatus::class,
            'duty_status' => TechnicianDutyStatus::class,
            'approved_at' => 'datetime',
            'last_location_at' => 'datetime',
            'is_available_for_dispatch' => 'boolean',
            'last_latitude' => 'decimal:7',
            'last_longitude' => 'decimal:7',
            'last_location_accuracy_m' => 'decimal:2',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function position(): BelongsTo
    {
        return $this->belongsTo(TechnicianPosition::class, 'position_id');
    }

    public function district(): BelongsTo
    {
        return $this->belongsTo(District::class);
    }

    public function town(): BelongsTo
    {
        return $this->belongsTo(Town::class);
    }

    public function approvedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by_user_id');
    }

    public function serviceVisits(): HasMany
    {
        return $this->hasMany(ServiceVisit::class);
    }

    public function serviceReports(): HasMany
    {
        return $this->hasMany(ServiceReport::class);
    }

    public function availabilities(): HasMany
    {
        return $this->hasMany(TechnicianAvailability::class);
    }

    public function leaves(): HasMany
    {
        return $this->hasMany(TechnicianLeave::class);
    }

    public function specialAvailabilities(): HasMany
    {
        return $this->hasMany(TechnicianSpecialAvailability::class);
    }

    public function serviceAreas(): HasMany
    {
        return $this->hasMany(TechnicianServiceArea::class);
    }

    public function complaintAssignments(): HasMany
    {
        return $this->hasMany(ComplaintAssignment::class);
    }

    public function locationSessions(): HasMany
    {
        return $this->hasMany(TechnicianLocationSession::class);
    }

    public function activeLocationSession(): HasOne
    {
        return $this->hasOne(TechnicianLocationSession::class)
            ->where('status', 'active')
            ->latestOfMany('started_at');
    }

    public function isApproved(): bool
    {
        return $this->approval_status === TechnicianApprovalStatus::Approved;
    }

    public function isPending(): bool
    {
        return $this->approval_status === TechnicianApprovalStatus::Pending;
    }

    public function isRejected(): bool
    {
        return $this->approval_status === TechnicianApprovalStatus::Rejected;
    }

    public function scopeApproved(Builder $query): Builder
    {
        return $query->where('approval_status', TechnicianApprovalStatus::Approved->value);
    }
}
