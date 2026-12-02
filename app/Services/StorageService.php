<?php

namespace App\Services;

use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\StreamedResponse;

class StorageService
{
    public function publicDisk(): string
    {
        return (string) config('service_management.storage.public_disk', 'public');
    }

    public function privateDisk(): string
    {
        return (string) config('service_management.storage.private_disk', 'private');
    }

    /**
     * Store a file on the private disk (complaints, service reports, signatures).
     *
     * @return array{disk: string, file_path: string, original_name: string, mime_type: string, file_size_bytes: int}
     */
    public function storePrivate(UploadedFile $file, string $directory): array
    {
        return $this->storeOnDisk($file, $directory, $this->privateDisk());
    }

    /**
     * Store a file on the public disk (avatars, company branding).
     *
     * @return array{disk: string, file_path: string, original_name: string, mime_type: string, file_size_bytes: int}
     */
    public function storePublic(UploadedFile $file, string $directory): array
    {
        return $this->storeOnDisk($file, $directory, $this->publicDisk());
    }

    public function streamPrivate(string $filePath, ?string $downloadName = null): StreamedResponse
    {
        $adapter = Storage::disk($this->privateDisk());

        abort_unless($adapter->exists($filePath), 404, 'File not found.');

        if (! $adapter instanceof FilesystemAdapter) {
            abort(500, 'Configured private storage disk does not support streamed responses.');
        }

        return $adapter->response($filePath, $downloadName);
    }

    public function delete(string $disk, string $filePath): bool
    {
        if (! Storage::disk($disk)->exists($filePath)) {
            return false;
        }

        return Storage::disk($disk)->delete($filePath);
    }

    /**
     * @return array{disk: string, file_path: string, original_name: string, mime_type: string, file_size_bytes: int}
     */
    protected function storeOnDisk(UploadedFile $file, string $directory, string $disk): array
    {
        $extension = $file->extension() ?: strtolower((string) $file->getClientOriginalExtension()) ?: 'bin';
        $filename = Str::uuid()->toString().'.'.$extension;
        $cleanDir = trim($directory, '/');
        $path = $file->storeAs($cleanDir, $filename, ['disk' => $disk]);

        return [
            'disk' => $disk,
            'file_path' => $path,
            'original_name' => $file->getClientOriginalName(),
            'mime_type' => $file->getClientMimeType() ?: 'application/octet-stream',
            'file_size_bytes' => (int) $file->getSize(),
        ];
    }
}
