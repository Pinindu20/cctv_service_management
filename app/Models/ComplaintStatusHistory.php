<?php

namespace App\Models;

use App\Enums\ComplaintStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ComplaintStatusHistory extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = [
        'complaint_id',
        'from_status',
        'to_status',
        'changed_by_user_id',
        'reason',
        'metadata',
        'created_at',
    ];

    protected function casts(): array
    {
        return [
            'metadata' => 'array',
            'created_at' => 'datetime',
        ];
    }

    public function complaint(): BelongsTo
    {
        return $this->belongsTo(Complaint::class);
    }

    public function changedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'changed_by_user_id');
    }

    public function fromStatusEnum(): ?ComplaintStatus
    {
        return $this->from_status ? ComplaintStatus::tryFrom($this->from_status) : null;
    }

    public function toStatusEnum(): ?ComplaintStatus
    {
        return $this->to_status ? ComplaintStatus::tryFrom($this->to_status) : null;
    }
}
