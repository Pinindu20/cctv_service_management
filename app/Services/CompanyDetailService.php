<?php

namespace App\Services;

use App\Models\BankDetail;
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
        $publicDisk = $this->storageService->publicDisk();
        /** @var FilesystemAdapter $filesystem */
        $filesystem = Storage::disk($publicDisk);

        if ($removeLogo && $logoPath) {
            $normalizedLogo = ltrim(str_replace('\\', '/', trim($logoPath)), '/');
            if ($normalizedLogo !== '' && $filesystem->exists($normalizedLogo)) {
                $filesystem->delete($normalizedLogo);
            }
            $logoPath = null;
        }

        if ($logoFile instanceof UploadedFile) {
            if ($logoPath) {
                $normalizedLogo = ltrim(str_replace('\\', '/', trim($logoPath)), '/');
                if ($normalizedLogo !== '' && $filesystem->exists($normalizedLogo)) {
                    $filesystem->delete($normalizedLogo);
                }
            }
            $logoPath = $logoFile->store('company', $publicDisk);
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
        $rawPath = trim((string) $company->logo_path);
        if ($rawPath === '') {
            return null;
        }

        $normalizedPath = ltrim(str_replace('\\', '/', $rawPath), '/');

        /** @var FilesystemAdapter $filesystem */
        $filesystem = Storage::disk($this->storageService->publicDisk());
        if ($normalizedPath !== '' && $filesystem->exists($normalizedPath)) {
            $bytes = $filesystem->get($normalizedPath);
            if ($bytes !== null && $bytes !== '') {
                $mime = $filesystem->mimeType($normalizedPath) ?: 'image/png';

                return 'data:'.$mime.';base64,'.base64_encode($bytes);
            }
        }

        $resolved = $this->resolvePublicLogoFile($rawPath);
        if ($resolved === null) {
            return null;
        }

        $bytes = @file_get_contents($resolved['full_path']);
        if ($bytes === false || $bytes === '') {
            return null;
        }

        $mime = function_exists('mime_content_type')
            ? (@mime_content_type($resolved['full_path']) ?: '')
            : '';

        if ($mime === '') {
            $ext = strtolower(pathinfo($resolved['full_path'], PATHINFO_EXTENSION));
            $mime = match ($ext) {
                'jpg', 'jpeg' => 'image/jpeg',
                'webp' => 'image/webp',
                'gif' => 'image/gif',
                'svg' => 'image/svg+xml',
                default => 'image/png',
            };
        }

        return 'data:'.$mime.';base64,'.base64_encode($bytes);
    }

    public function logoUrl(CompanyDetail $company): ?string
    {
        $rawPath = trim((string) $company->logo_path);
        if ($rawPath === '') {
            return null;
        }

        $normalizedPath = ltrim(str_replace('\\', '/', $rawPath), '/');

        /** @var FilesystemAdapter $filesystem */
        $filesystem = Storage::disk($this->storageService->publicDisk());
        if ($normalizedPath !== '' && $filesystem->exists($normalizedPath)) {
            return $filesystem->url($normalizedPath);
        }

        $resolved = $this->resolvePublicLogoFile($rawPath);
        if ($resolved !== null) {
            return asset($resolved['relative_path']);
        }

        return $filesystem->url($normalizedPath);
    }

    /**
     * @return array<string, mixed>
     */
    public function toPublicArray(?CompanyDetail $company = null): array
    {
        $record = $company ?? $this->current();
        $bankDetails = [];
        $defaultBankDetail = null;

        if (Schema::hasTable('bank_details')) {
            $items = BankDetail::query()
                ->with(['bank:id,name,code', 'branch:id,bank_id,name,code'])
                ->when(
                    $record->exists,
                    fn ($query) => $query->where(function ($nested) use ($record): void {
                        $nested->where('company_detail_id', $record->id)
                            ->orWhereNull('company_detail_id');
                    }),
                )
                ->orderByDesc('is_default')
                ->orderBy('id')
                ->get();

            $bankDetails = $items->map(fn (BankDetail $item): array => [
                'id' => $item->id,
                'bank_id' => $item->bank_id,
                'bank_name' => $item->bank?->name,
                'branch_id' => $item->branch_id,
                'branch_name' => $item->branch?->name,
                'account_number' => $item->account_number,
                'account_holder_name' => $item->account_holder_name,
                'is_default' => (bool) $item->is_default,
            ])->values()->all();

            foreach ($bankDetails as $detail) {
                if ($detail['is_default']) {
                    $defaultBankDetail = $detail;
                    break;
                }
            }
        }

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
            'logo_url' => $this->logoUrl($record),
            'bank_details' => $bankDetails,
            'default_bank_detail' => $defaultBankDetail,
        ];
    }

    /**
     * @return array{full_path: string, relative_path: string}|null
     */
    private function resolvePublicLogoFile(string $rawPath): ?array
    {
        $normalized = ltrim(str_replace('\\', '/', trim($rawPath)), '/');
        if ($normalized === '' || str_contains($normalized, '..')) {
            return null;
        }

        $relativePublicPath = str_starts_with($normalized, 'public/')
            ? substr($normalized, 7)
            : $normalized;

        if ($relativePublicPath === '') {
            return null;
        }

        $realPublic = realpath(public_path());
        $realFile = realpath(public_path($relativePublicPath));

        if (
            $realPublic === false
            || $realFile === false
            || ! is_file($realFile)
            || ! str_starts_with($realFile, $realPublic.DIRECTORY_SEPARATOR)
        ) {
            return null;
        }

        return [
            'full_path' => $realFile,
            'relative_path' => $relativePublicPath,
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
