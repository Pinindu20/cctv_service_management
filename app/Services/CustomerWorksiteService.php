<?php

namespace App\Services;

use App\Models\Customer;
use App\Models\CustomerWorksite;
use Illuminate\Support\Facades\DB;

class CustomerWorksiteService
{
    public function __construct(
        private readonly CodeGeneratorService $codeGenerator,
    ) {}

    public function createForCustomer(Customer $customer, array $data): CustomerWorksite
    {
        return DB::transaction(function () use ($customer, $data): CustomerWorksite {
            $hasExisting = $customer->worksites()->exists();
            $isPrimary = (bool) ($data['is_primary'] ?? ! $hasExisting);

            if ($isPrimary) {
                $customer->worksites()->update(['is_primary' => false]);
            }

            $lat = $data['latitude'] ?? null;
            $lng = $data['longitude'] ?? null;

            return $customer->worksites()->create([
                'district_id' => (int) $data['district_id'],
                'town_id' => (int) $data['town_id'],
                'site_code' => $this->codeGenerator->nextWorksiteCode(),
                'site_name' => $data['site_name'],
                'address_line_1' => $data['address_line_1'],
                'address_line_2' => $data['address_line_2'] ?? null,
                'contact_number' => $data['contact_number'] ?? null,
                'latitude' => $lat,
                'longitude' => $lng,
                'google_maps_link' => $this->resolveGoogleMapsLink($data['google_maps_link'] ?? null, $lat, $lng),
                'description' => $data['description'] ?? null,
                'access_instructions' => $data['access_instructions'] ?? null,
                'is_primary' => $isPrimary,
                'is_active' => (bool) ($data['is_active'] ?? true),
            ])->load(['district', 'town', 'contacts']);
        });
    }

    public function update(CustomerWorksite $worksite, array $data): CustomerWorksite
    {
        return DB::transaction(function () use ($worksite, $data): CustomerWorksite {
            $isPrimary = (bool) ($data['is_primary'] ?? $worksite->is_primary);

            if ($isPrimary) {
                $worksite->customer->worksites()
                    ->where('id', '!=', $worksite->id)
                    ->update(['is_primary' => false]);
            }

            $lat = array_key_exists('latitude', $data) ? $data['latitude'] : $worksite->latitude;
            $lng = array_key_exists('longitude', $data) ? $data['longitude'] : $worksite->longitude;
            $providedMapsLink = array_key_exists('google_maps_link', $data) ? $data['google_maps_link'] : $worksite->google_maps_link;

            $worksite->update([
                'district_id' => (int) ($data['district_id'] ?? $worksite->district_id),
                'town_id' => (int) ($data['town_id'] ?? $worksite->town_id),
                'site_name' => $data['site_name'] ?? $worksite->site_name,
                'address_line_1' => $data['address_line_1'] ?? $worksite->address_line_1,
                'address_line_2' => array_key_exists('address_line_2', $data) ? $data['address_line_2'] : $worksite->address_line_2,
                'contact_number' => array_key_exists('contact_number', $data) ? $data['contact_number'] : $worksite->contact_number,
                'latitude' => $lat,
                'longitude' => $lng,
                'google_maps_link' => $this->resolveGoogleMapsLink($providedMapsLink, $lat, $lng),
                'description' => array_key_exists('description', $data) ? $data['description'] : $worksite->description,
                'access_instructions' => array_key_exists('access_instructions', $data) ? $data['access_instructions'] : $worksite->access_instructions,
                'is_primary' => $isPrimary,
                'is_active' => (bool) ($data['is_active'] ?? $worksite->is_active),
            ]);

            return $worksite->fresh(['district', 'town', 'contacts']);
        });
    }

    public function delete(CustomerWorksite $worksite): void
    {
        $worksite->delete();
    }

    private function resolveGoogleMapsLink(?string $link, mixed $lat, mixed $lng): ?string
    {
        $trimmed = $link !== null ? trim($link) : null;

        if ($trimmed !== null && $trimmed !== '') {
            return $trimmed;
        }

        if ($lat !== null && $lat !== '' && $lng !== null && $lng !== '') {
            return sprintf('https://www.google.com/maps/search/?api=1&query=%s,%s', $lat, $lng);
        }

        return null;
    }
}
