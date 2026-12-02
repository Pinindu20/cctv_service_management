<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Support\Facades\DB;

class ProfileService
{
    public function updateProfile(User $user, array $data): User
    {
        $emailChanged = array_key_exists('email', $data) && $data['email'] !== $user->email;

        DB::transaction(function () use ($user, $data, $emailChanged): void {
            $user->fill([
                'name' => $data['name'] ?? $user->name,
                'phone' => $data['phone'] ?? $user->phone,
                'email' => $data['email'] ?? $user->email,
            ]);

            if ($emailChanged) {
                $user->email_verified_at = null;
            }

            $user->save();

            if ($user->isCustomer() && $user->customerProfile) {
                $user->customerProfile->update([
                    'customer_type' => $data['customer_type'] ?? $user->customerProfile->customer_type,
                    'company_name' => $data['company_name'] ?? $user->customerProfile->company_name,
                    'billing_address' => $data['billing_address'] ?? $user->customerProfile->billing_address,
                ]);
            }

            if ($user->isTechnician() && $user->technicianProfile) {
                $user->technicianProfile->update([
                    'address' => $data['address'] ?? $user->technicianProfile->address,
                    'district_id' => $data['district_id'] ?? $user->technicianProfile->district_id,
                    'town_id' => $data['town_id'] ?? $user->technicianProfile->town_id,
                    'registration_number' => array_key_exists('registration_number', $data)
                        ? $data['registration_number']
                        : $user->technicianProfile->registration_number,
                ]);
            }
        });

        if ($emailChanged) {
            $user->sendEmailVerificationNotification();
        }

        return $user->fresh(['primaryRole', 'customerProfile', 'technicianProfile.position', 'technicianProfile.district', 'technicianProfile.town']);
    }
}
