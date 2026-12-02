<?php

namespace App\Services;

use App\Exceptions\DomainException;
use App\Models\Complaint;
use App\Models\ComplaintAttachment;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ComplaintAttachmentService
{
    public function __construct(
        private readonly StorageService $storageService,
    ) {}

    /**
     * @param  array<int, UploadedFile>  $files
     * @return Collection<int, ComplaintAttachment>
     */
    public function storeMany(Complaint $complaint, User $uploader, array $files): Collection
    {
        $created = collect();

        foreach ($files as $file) {
            if ($file instanceof UploadedFile) {
                $created->push($this->storeOne($complaint, $uploader, $file));
            }
        }

        return $created;
    }

    public function storeOne(Complaint $complaint, User $uploader, UploadedFile $file): ComplaintAttachment
    {
        $extension = strtolower($file->getClientOriginalExtension() ?: $file->guessExtension() ?: '');
        $allowed = config('service_management.storage.allowed_attachment_mimes', ['jpg', 'jpeg', 'png', 'webp', 'pdf', 'mp4', 'mov']);

        if (! in_array($extension, $allowed, true)) {
            throw new DomainException(
                'Unsupported attachment format. Allowed formats: '.implode(', ', $allowed).'.',
                'INVALID_ATTACHMENT_TYPE',
                422
            );
        }

        $maxBytes = ((int) config('service_management.storage.max_upload_kb', 10240)) * 1024;
        if ($file->getSize() > $maxBytes) {
            throw new DomainException('Attachment exceeds maximum allowed size.', 'ATTACHMENT_TOO_LARGE', 422);
        }

        $meta = $this->storageService->storePrivate($file, "complaints/{$complaint->id}");

        return ComplaintAttachment::query()->create([
            'complaint_id' => $complaint->id,
            'uploaded_by_user_id' => $uploader->id,
            'disk' => $meta['disk'],
            'file_path' => $meta['file_path'],
            'original_name' => $meta['original_name'],
            'mime_type' => $meta['mime_type'] ?? $file->getClientMimeType(),
            'file_size_bytes' => $meta['file_size_bytes'],
            'attachment_type' => $this->resolveType($extension, (string) $meta['mime_type']),
        ]);
    }

    public function streamAttachment(ComplaintAttachment $attachment): StreamedResponse
    {
        return $this->storageService->streamPrivate($attachment->file_path, $attachment->original_name);
    }

    public function deleteAttachment(ComplaintAttachment $attachment): void
    {
        $this->storageService->delete($attachment->disk, $attachment->file_path);
        $attachment->delete();
    }

    private function resolveType(string $extension, string $mimeType): string
    {
        if ($extension === 'pdf' || str_contains($mimeType, 'pdf')) {
            return 'pdf';
        }

        if (in_array($extension, ['mp4', 'mov'], true) || str_starts_with($mimeType, 'video/')) {
            return 'video';
        }

        return 'image';
    }
}
