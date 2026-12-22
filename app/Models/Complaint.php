<?php

namespace App\Models;

use App\Enums\ComplaintStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;

class Complaint extends Model
{
    use SoftDeletes;

    protected $fillable = [
        'complaint_number',
        'customer_id',
        'worksite_id',
        'asset_id',
        'category_id',
        'service_type_id',
        'priority_id',
        'reported_by_user_id',
        'source_channel',
        'title',
        'description',
        'current_status',
        'is_open_for_acceptance',
        'sla_due_at',
        'acknowledged_at',
        'resolved_at',
        'completed_at',
        'reopened_at',
        'closed_at',
        'cancelled_at',
        'cancellation_reason',
        'cancelled_by_user_id',
    ];

    protected function casts(): array
    {
        return [
            'current_status' => ComplaintStatus::class,
            'is_open_for_acceptance' => 'boolean',
            'sla_due_at' => 'datetime',
            'acknowledged_at' => 'datetime',
            'resolved_at' => 'datetime',
            'completed_at' => 'datetime',
            'reopened_at' => 'datetime',
            'closed_at' => 'datetime',
            'cancelled_at' => 'datetime',
        ];
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function worksite(): BelongsTo
    {
        return $this->belongsTo(CustomerWorksite::class, 'worksite_id');
    }

    public function asset(): BelongsTo
    {
        return $this->belongsTo(CustomerAsset::class, 'asset_id');
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(ComplaintCategory::class, 'category_id');
    }

    public function serviceType(): BelongsTo
    {
        return $this->belongsTo(ComplaintServiceType::class, 'service_type_id');
    }

    public function priority(): BelongsTo
    {
        return $this->belongsTo(ComplaintPriority::class, 'priority_id');
    }

    public function reportedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reported_by_user_id');
    }

    public function assignments(): HasMany
    {
        return $this->hasMany(ComplaintAssignment::class);
    }

    public function activeAssignment(): HasOne
    {
        return $this->hasOne(ComplaintAssignment::class)->where('is_active', true);
    }

    public function serviceVisits(): HasMany
    {
        return $this->hasMany(ServiceVisit::class);
    }

    public function complaintMaterials(): HasMany
    {
        return $this->hasMany(ComplaintMaterial::class)->orderBy('id');
    }

    public function appointmentProposals(): HasMany
    {
        return $this->hasMany(ComplaintAppointmentProposal::class)->orderBy('attempt_number');
    }

    public function pendingAppointmentProposal(): HasOne
    {
        return $this->hasOne(ComplaintAppointmentProposal::class)
            ->where('status', 'pending_customer_approval')
            ->latestOfMany('attempt_number');
    }

    public function feedback(): HasOne
    {
        return $this->hasOne(ComplaintFeedback::class);
    }

    public function attachments(): HasMany
    {
        return $this->hasMany(ComplaintAttachment::class)->latest();
    }

    public function statusHistories(): HasMany
    {
        return $this->hasMany(ComplaintStatusHistory::class)->orderBy('created_at')->orderBy('id');
    }

    public function comments(): HasMany
    {
        return $this->hasMany(ComplaintComment::class)->latest();
    }

    public function cancelledBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'cancelled_by_user_id');
    }

    public function isAssignedToTechnician(int $technicianId): bool
    {
        return $this->activeAssignment?->technician_id === $technicianId;
    }
}
