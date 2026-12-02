<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class ServiceReport extends Model
{
    use SoftDeletes;

    protected $fillable = [
        'report_number',
        'service_visit_id',
        'technician_id',
        'technician_name_snapshot',
        'problem_description',
        'diagnosis',
        'work_performed',
        'problems_identified',
        'replaced_equipment',
        'recommendations',
        'additional_notes',
        'resolution_outcome',
        'requires_follow_up',
        'customer_representative_name',
        'customer_representative_phone',
        'customer_signature_path',
        'signed_at',
        'submitted_at',
    ];

    protected function casts(): array
    {
        return [
            'requires_follow_up' => 'boolean',
            'signed_at' => 'datetime',
            'submitted_at' => 'datetime',
        ];
    }

    public function serviceVisit(): BelongsTo
    {
        return $this->belongsTo(ServiceVisit::class);
    }

    public function technician(): BelongsTo
    {
        return $this->belongsTo(Technician::class);
    }

    public function attachments(): HasMany
    {
        return $this->hasMany(ServiceReportAttachment::class, 'service_report_id')->orderBy('created_at');
    }

    public function beforePhotos(): HasMany
    {
        return $this->attachments()->where('photo_category', 'before');
    }

    public function afterPhotos(): HasMany
    {
        return $this->attachments()->where('photo_category', 'after');
    }

    public function materials(): HasMany
    {
        return $this->hasMany(ServiceReportMaterial::class, 'service_report_id')->orderBy('id');
    }
}
