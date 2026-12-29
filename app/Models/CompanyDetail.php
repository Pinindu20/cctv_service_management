<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class CompanyDetail extends Model
{
    protected $fillable = [
        'company_name',
        'tagline',
        'address_line_1',
        'address_line_2',
        'city',
        'phone',
        'email',
        'website',
        'registration_number',
        'currency_symbol',
        'quotation_terms',
        'invoice_terms',
        'logo_path',
        'updated_by_user_id',
    ];

    public function updatedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by_user_id');
    }

    public function bankDetails(): HasMany
    {
        return $this->hasMany(BankDetail::class);
    }

    public function defaultBankDetail(): HasOne
    {
        return $this->hasOne(BankDetail::class)->where('is_default', true);
    }

    public function formattedAddress(): string
    {
        $parts = array_filter([
            trim((string) $this->address_line_1),
            trim((string) $this->address_line_2),
            trim((string) $this->city),
        ], fn (string $v): bool => $v !== '');

        return implode(', ', $parts);
    }

    public function contactSummary(): string
    {
        $parts = array_filter([
            $this->phone ? 'Tel: '.trim((string) $this->phone) : '',
            $this->email ? trim((string) $this->email) : '',
            $this->website ? trim((string) $this->website) : '',
        ], fn (string $v): bool => $v !== '');

        return implode(' | ', $parts);
    }
}
