<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class ComplaintAttachment extends Model
{
    use SoftDeletes;

    protected $fillable = [
        'complaint_id',
        'uploaded_by_user_id',
        'disk',
        'file_path',
        'original_name',
        'mime_type',
        'file_size_bytes',
        'attachment_type',
    ];

    protected function casts(): array
    {
        return [
            'file_size_bytes' => 'integer',
        ];
    }

    public function complaint(): BelongsTo
    {
        return $this->belongsTo(Complaint::class);
    }

    public function uploadedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'uploaded_by_user_id');
    }

    public function isImage(): bool
    {
        return $this->attachment_type === 'image';
    }

    public function isPdf(): bool
    {
        return $this->attachment_type === 'pdf';
    }

    public function isVideo(): bool
    {
        return $this->attachment_type === 'video';
    }

    public function humanSize(): string
    {
        $bytes = (int) $this->file_size_bytes;

        if ($bytes >= 1048576) {
            return number_format($bytes / 1048576, 2).' MB';
        }

        return number_format(max(1, (int) ceil($bytes / 1024))).' KB';
    }
}
