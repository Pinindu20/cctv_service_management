<?php

namespace App\Http\Resources\V1;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class CustomerContactResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'worksite_id' => $this->worksite_id,
            'name' => $this->name,
            'designation' => $this->designation,
            'phone' => $this->phone,
            'alternate_phone' => $this->alternate_phone,
            'email' => $this->email,
            'is_primary' => $this->is_primary,
            'is_active' => $this->is_active,
        ];
    }
}
