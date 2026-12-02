<?php

namespace App\Http\Resources\V1;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class CustomerResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'customer_code' => $this->customer_code,
            'customer_type' => $this->customer_type?->value,
            'company_name' => $this->company_name,
            'billing_address' => $this->billing_address,
            'worksites' => CustomerWorksiteResource::collection($this->whenLoaded('worksites')),
        ];
    }
}
