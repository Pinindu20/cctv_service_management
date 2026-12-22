<?php

namespace App\Services;

use App\Models\CompanyDetail;
use App\Models\User;
use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;

class CompanyDetailService
{
    public function __construct(
        private readonly StorageService $storageService,
    ) {}

    public function current(): CompanyDetail
    {
        if (Schema::hasTable('company_details')) {
            $record = CompanyDetail::query()->orderBy('id')->first();
            if ($record instanceof CompanyDetail) {
                return $record;
            }
        }

        return new CompanyDetail([
            'company_name' => config('service_management.company_name', 'NetWatch CCTV & Network Solutions'),
            'tagline' => 'CCTV Surveillance & Network Engineering Services',
            'currency_symbol' => 'LKR',
        ]);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(array $data, ?User $actor = null, ?UploadedFile $logoFile = null, bool $removeLogo = false): CompanyDetail
    {
        $record = CompanyDetail::query()->orderBy('id')->first() ?? new CompanyDetail;

        $logoPath = $record->logo_path;

        if ($removeLogo && $logoPath) {
            Storage::disk($this->storageService->publicDisk())->delete($logoPath);
            $logoPath = null;
        }

        if ($logoFile instanceof UploadedFile) {
            if ($logoPath) {
                Storage::disk($this->storageService->publicDisk())->delete($logoPath);
            }
            $logoPath = $logoFile->store('company', $this->storageService->publicDisk());
        }

        $record->fill([
            'company_name' => trim((string) $data['company_name']),
            'tagline' => $this->nullableTrim($data['tagline'] ?? null),
            'address_line_1' => $this->nullableTrim($data['address_line_1'] ?? null),
            'address_line_2' => $this->nullableTrim($data['address_line_2'] ?? null),
            'city' => $this->nullableTrim($data['city'] ?? null),
            'phone' => $this->nullableTrim($data['phone'] ?? null),
            'email' => $this->nullableTrim($data['email'] ?? null),
            'website' => $this->nullableTrim($data['website'] ?? null),
            'registration_number' => $this->nullableTrim($data['registration_number'] ?? null),
            'currency_symbol' => trim((string) ($data['currency_symbol'] ?? 'LKR')) ?: 'LKR',
            'quotation_terms' => $this->nullableTrim($data['quotation_terms'] ?? null),
            'invoice_terms' => $this->nullableTrim($data['invoice_terms'] ?? null),
            'logo_path' => $logoPath,
            'updated_by_user_id' => $actor?->id,
        ]);
        $record->save();

        return $record->fresh();
    }

    public function logoDataUri(CompanyDetail $company): ?string
    {
        $path = $company->logo_path;
        if (! $path) {
            return null;
        }

        /** @var FilesystemAdapter $filesystem */
        $filesystem = Storage::disk($this->storageService->publicDisk());
        if (! $filesystem->exists($path)) {
            return null;
        }

        $bytes = $filesystem->get($path);
        if ($bytes === null || $bytes === '') {
            return null;
        }

        $mime = $filesystem->mimeType($path) ?: 'image/png';

        return 'data:'.$mime.';base64,'.base64_encode($bytes);
    }

    /**
     * @return array<string, mixed>
     */
    public function toPublicArray(?CompanyDetail $company = null): array
    {
        $record = $company ?? $this->current();
        /** @var FilesystemAdapter $filesystem */
        $filesystem = Storage::disk($this->storageService->publicDisk());

        return [
            'company_name' => $record->company_name,
            'tagline' => $record->tagline,
            'address_line_1' => $record->address_line_1,
            'address_line_2' => $record->address_line_2,
            'city' => $record->city,
            'formatted_address' => $record->formattedAddress(),
            'phone' => $record->phone,
            'email' => $record->email,
            'website' => $record->website,
            'registration_number' => $record->registration_number,
            'currency_symbol' => $record->currency_symbol ?: 'LKR',
            'quotation_terms' => $record->quotation_terms,
            'invoice_terms' => $record->invoice_terms,
            'logo_url' => $record->logo_path
                ? $filesystem->url($record->logo_path)
                : null,
        ];
    }

    private function nullableTrim(mixed $value): ?string
    {
        if ($value === null) {
            return null;
        }
        $trimmed = trim((string) $value);

        return $trimmed === '' ? null : $trimmed;
    }
}
