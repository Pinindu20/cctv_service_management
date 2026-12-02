<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ComplaintFeedback extends Model
{
    protected $table = 'complaint_feedback';

    protected $fillable = [
        'complaint_id',
        'customer_id',
        'rating',
        'technician_rating',
        'service_quality_rating',
        'punctuality_rating',
        'comments',
        'submitted_at',
    ];

    protected function casts(): array
    {
        return [
            'rating' => 'integer',
            'technician_rating' => 'integer',
            'service_quality_rating' => 'integer',
            'punctuality_rating' => 'integer',
            'submitted_at' => 'datetime',
        ];
    }

    public function complaint(): BelongsTo
    {
        return $this->belongsTo(Complaint::class);
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }
}
