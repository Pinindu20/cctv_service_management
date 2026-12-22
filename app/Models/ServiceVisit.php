<?php

namespace App\Models;

use App\Enums\ServiceVisitStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;

class ServiceVisit extends Model
{
    use SoftDeletes;

    protected $fillable = [
        'visit_number',
        'visit_type',
        'complaint_id',
        'worksite_id',
        'technician_id',
        'scheduled_by_user_id',
        'scheduled_start_at',
        'scheduled_end_at',
        'status',
        'en_route_at',
        'arrived_at',
        'started_at',
        'completed_at',
        'cancelled_at',
        'cancellation_reason',
        'check_in_latitude',
        'check_in_longitude',
        'check_out_latitude',
        'check_out_longitude',
        'notes',
        'progress_updates',
    ];

    protected function casts(): array
    {
        return [
            'status' => ServiceVisitStatus::class,
            'progress_updates' => 'array',
            'scheduled_start_at' => 'datetime',
            'scheduled_end_at' => 'datetime',
            'en_route_at' => 'datetime',
            'arrived_at' => 'datetime',
            'started_at' => 'datetime',
            'completed_at' => 'datetime',
            'cancelled_at' => 'datetime',
            'check_in_latitude' => 'decimal:7',
            'check_in_longitude' => 'decimal:7',
            'check_out_latitude' => 'decimal:7',
            'check_out_longitude' => 'decimal:7',
        ];
    }

    public function complaint(): BelongsTo
    {
        return $this->belongsTo(Complaint::class);
    }

    public function worksite(): BelongsTo
    {
        return $this->belongsTo(CustomerWorksite::class, 'worksite_id');
    }

    public function technician(): BelongsTo
    {
        return $this->belongsTo(Technician::class);
    }

    public function scheduledBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'scheduled_by_user_id');
    }

    public function report(): HasOne
    {
        return $this->hasOne(ServiceReport::class);
    }

    public function proposal(): HasOne
    {
        return $this->hasOne(ComplaintAppointmentProposal::class, 'service_visit_id');
    }

    public function reportAttachments(): HasMany
    {
        return $this->hasMany(ServiceReportAttachment::class, 'service_visit_id')->orderBy('created_at');
    }

    public function beforePhotos(): HasMany
    {
        return $this->reportAttachments()->where('photo_category', 'before');
    }

    public function afterPhotos(): HasMany
    {
        return $this->reportAttachments()->where('photo_category', 'after');
    }

    public function materials(): HasMany
    {
        return $this->hasMany(ServiceReportMaterial::class, 'service_visit_id')->orderBy('id');
    }

    public function expenses(): HasMany
    {
        return $this->hasMany(ServiceReportExpense::class, 'service_visit_id')->orderBy('id');
    }

    public function complaintMaterials(): HasMany
    {
        return $this->hasMany(ComplaintMaterial::class, 'service_visit_id')->orderBy('id');
    }
}
