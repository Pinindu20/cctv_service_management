<?php

namespace App\Services;

use App\Exceptions\DomainException;
use App\Models\District;
use App\Models\Town;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class GeoLocationService
{
    public function createDistrict(array $data): District
    {
        return District::query()->create([
            'name' => trim($data['name']),
            'code' => isset($data['code']) && $data['code'] !== '' ? strtoupper(trim($data['code'])) : null,
            'is_active' => (bool) ($data['is_active'] ?? true),
        ]);
    }

    public function updateDistrict(District $district, array $data): District
    {
        $district->update([
            'name' => trim($data['name']),
            'code' => isset($data['code']) && $data['code'] !== '' ? strtoupper(trim($data['code'])) : null,
            'is_active' => (bool) ($data['is_active'] ?? $district->is_active),
        ]);

        return $district->fresh();
    }

    public function deleteDistrict(District $district): void
    {
        if ($district->towns()->exists() || $district->worksites()->exists()) {
            throw new DomainException(
                'Cannot delete a district that still has towns or customer worksites assigned.',
                'DISTRICT_IN_USE',
                422
            );
        }

        $district->delete();
    }

    public function createTown(District $district, array $data): Town
    {
        return $district->towns()->create([
            'name' => trim($data['name']),
            'postal_code' => $data['postal_code'] ?? null,
            'is_active' => (bool) ($data['is_active'] ?? true),
        ]);
    }

    public function updateTown(Town $town, array $data): Town
    {
        $town->update([
            'district_id' => (int) ($data['district_id'] ?? $town->district_id),
            'name' => trim($data['name']),
            'postal_code' => array_key_exists('postal_code', $data) ? $data['postal_code'] : $town->postal_code,
            'is_active' => (bool) ($data['is_active'] ?? $town->is_active),
        ]);

        return $town->fresh('district');
    }

    public function deleteTown(Town $town): void
    {
        if ($town->worksites()->exists()) {
            throw new DomainException(
                'Cannot delete a town that is referenced by customer worksites.',
                'TOWN_IN_USE',
                422
            );
        }

        $town->delete();
    }

    /**
     * Server-side geocoding search proxy so no provider keys/tokens ever appear in frontend code.
     *
     * @return list<array{display_name: string, latitude: float, longitude: float}>
     */
    public function geocodeSearch(string $query): array
    {
        $trimmed = trim($query);
        if ($trimmed === '') {
            return [];
        }

        try {
            $response = Http::timeout(5)
                ->withHeaders([
                    'User-Agent' => config('app.name', 'CCTVServiceManagement').'/1.0',
                    'Accept' => 'application/json',
                ])
                ->get('https://nominatim.openstreetmap.org/search', [
                    'q' => $trimmed,
                    'format' => 'jsonv2',
                    'limit' => 5,
                    'countrycodes' => 'lk',
                ]);

            if (! $response->successful()) {
                return [];
            }

            return collect($response->json())
                ->map(fn (array $item): array => [
                    'display_name' => (string) ($item['display_name'] ?? ''),
                    'latitude' => (float) ($item['lat'] ?? 0),
                    'longitude' => (float) ($item['lon'] ?? 0),
                ])
                ->filter(fn (array $item): bool => $item['display_name'] !== '')
                ->values()
                ->all();
        } catch (\Throwable $e) {
            Log::channel('api')->warning('Geocoding search failed.', ['error' => $e->getMessage()]);

            return [];
        }
    }

    public function reverseGeocode(float $latitude, float $longitude): ?string
    {
        try {
            $response = Http::timeout(5)
                ->withHeaders([
                    'User-Agent' => config('app.name', 'CCTVServiceManagement').'/1.0',
                    'Accept' => 'application/json',
                ])
                ->get('https://nominatim.openstreetmap.org/reverse', [
                    'lat' => $latitude,
                    'lon' => $longitude,
                    'format' => 'jsonv2',
                ]);

            if (! $response->successful()) {
                return null;
            }

            return $response->json('display_name');
        } catch (\Throwable $e) {
            Log::channel('api')->warning('Reverse geocoding failed.', ['error' => $e->getMessage()]);

            return null;
        }
    }
}
