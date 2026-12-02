<?php

namespace App\Models;

use App\Enums\AppointmentProposalStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ComplaintAppointmentProposal extends Model
{
    protected $fillable = [
        'complaint_id',
        'technician_id',
        'proposed_by_user_id',
        'service_visit_id',
        'attempt_number',
        'is_admin_intervention',
        'appointment_date',
        'start_time',
        'end_time',
        'proposed_start_at',
        'proposed_end_at',
        'estimated_duration_minutes',
        'work_plan',
        'additional_notes',
        'status',
        'responded_by_user_id',
        'responded_at',
        'rejection_reason',
    ];

    protected function casts(): array
    {
        return [
            'attempt_number' => 'integer',
            'is_admin_intervention' => 'boolean',
            'appointment_date' => 'date',
            'proposed_start_at' => 'datetime',
            'proposed_end_at' => 'datetime',
            'estimated_duration_minutes' => 'integer',
            'status' => AppointmentProposalStatus::class,
            'responded_at' => 'datetime',
        ];
    }

    public function complaint(): BelongsTo
    {
        return $this->belongsTo(Complaint::class);
    }

    public function technician(): BelongsTo
    {
        return $this->belongsTo(Technician::class);
    }

    public function proposedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'proposed_by_user_id');
    }

    public function respondedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'responded_by_user_id');
    }

    public function serviceVisit(): BelongsTo
    {
        return $this->belongsTo(ServiceVisit::class);
    }

    public function isPending(): bool
    {
        return $this->status === AppointmentProposalStatus::PendingCustomerApproval;
    }
}
