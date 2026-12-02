<?php

namespace App\Http\Resources\V1;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class CustomerWorksiteResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'site_code' => $this->site_code,
            'site_name' => $this->site_name,
            'address_line_1' => $this->address_line_1,
            'address_line_2' => $this->address_line_2,
            'contact_number' => $this->contact_number,
            'district' => $this->whenLoaded('district', fn () => [
                'id' => $this->district->id,
                'name' => $this->district->name,
            ]),
            'town' => $this->whenLoaded('town', fn () => [
                'id' => $this->town->id,
                'name' => $this->town->name,
                'postal_code' => $this->town->postal_code,
            ]),
            'latitude' => $this->latitude !== null ? (float) $this->latitude : null,
            'longitude' => $this->longitude !== null ? (float) $this->longitude : null,
            'google_maps_link' => $this->google_maps_link,
            'description' => $this->description,
            'access_instructions' => $this->access_instructions,
            'is_primary' => $this->is_primary,
            'is_active' => $this->is_active,
            'contacts' => CustomerContactResource::collection($this->whenLoaded('contacts')),
        ];
    }
}
