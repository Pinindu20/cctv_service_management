<?php

namespace App\Services;

use App\Models\CustomerContact;
use App\Models\CustomerWorksite;
use Illuminate\Support\Facades\DB;

class WorksiteContactService
{
    public function create(CustomerWorksite $worksite, array $data): CustomerContact
    {
        return DB::transaction(function () use ($worksite, $data): CustomerContact {
            $hasExisting = $worksite->contacts()->exists();
            $isPrimary = (bool) ($data['is_primary'] ?? ! $hasExisting);

            if ($isPrimary) {
                $worksite->contacts()->update(['is_primary' => false]);
            }

            return $worksite->contacts()->create([
                'name' => $data['name'],
                'designation' => $data['designation'] ?? null,
                'phone' => $data['phone'],
                'alternate_phone' => $data['alternate_phone'] ?? null,
                'email' => $data['email'] ?? null,
                'is_primary' => $isPrimary,
                'is_active' => (bool) ($data['is_active'] ?? true),
            ]);
        });
    }

    public function update(CustomerContact $contact, array $data): CustomerContact
    {
        return DB::transaction(function () use ($contact, $data): CustomerContact {
            $isPrimary = (bool) ($data['is_primary'] ?? $contact->is_primary);

            if ($isPrimary) {
                $contact->worksite->contacts()
                    ->where('id', '!=', $contact->id)
                    ->update(['is_primary' => false]);
            }

            $contact->update([
                'name' => $data['name'] ?? $contact->name,
                'designation' => array_key_exists('designation', $data) ? $data['designation'] : $contact->designation,
                'phone' => $data['phone'] ?? $contact->phone,
                'alternate_phone' => array_key_exists('alternate_phone', $data) ? $data['alternate_phone'] : $contact->alternate_phone,
                'email' => array_key_exists('email', $data) ? $data['email'] : $contact->email,
                'is_primary' => $isPrimary,
                'is_active' => (bool) ($data['is_active'] ?? $contact->is_active),
            ]);

            return $contact->fresh();
        });
    }

    public function delete(CustomerContact $contact): void
    {
        $contact->delete();
    }
}
