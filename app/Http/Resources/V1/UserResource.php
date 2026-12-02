<?php

namespace App\Http\Resources\V1;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class UserResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $role = $this->roleEnum();

        return [
            'id' => $this->id,
            'name' => $this->name,
            'email' => $this->email,
            'phone' => $this->phone,
            'role' => $role?->value,
            'role_label' => $role?->label(),
            'is_active' => $this->is_active,
            'email_verified' => $this->hasVerifiedEmail(),
            'email_verified_at' => $this->email_verified_at?->toIso8601String(),
            'last_login_at' => $this->last_login_at?->toIso8601String(),
            'customer_profile' => $this->whenLoaded('customerProfile', fn () => new CustomerResource($this->customerProfile)),
            'technician_profile' => $this->whenLoaded('technicianProfile', fn () => new TechnicianResource($this->technicianProfile)),
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
