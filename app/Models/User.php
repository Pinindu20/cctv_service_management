<?php

namespace App\Models;

use App\Enums\UserRole;
use Database\Factories\UserFactory;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;
use Spatie\Permission\Models\Role;
use Spatie\Permission\Traits\HasRoles;

class User extends Authenticatable implements MustVerifyEmail
{
    /** @use HasFactory<UserFactory> */
    use HasApiTokens, HasFactory, HasRoles, Notifiable, SoftDeletes;

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'primary_role_id',
        'name',
        'email',
        'phone',
        'password',
        'avatar_path',
        'is_active',
        'deactivated_at',
        'deactivation_reason',
        'last_login_at',
        'email_verified_at',
    ];

    /**
     * The attributes that should be hidden for serialization.
     *
     * @var list<string>
     */
    protected $hidden = [
        'password',
        'remember_token',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'deactivated_at' => 'datetime',
            'last_login_at' => 'datetime',
            'is_active' => 'boolean',
            'password' => 'hashed',
        ];
    }

    public function primaryRole(): BelongsTo
    {
        return $this->belongsTo(Role::class, 'primary_role_id');
    }

    public function customerProfile(): HasOne
    {
        return $this->hasOne(Customer::class);
    }

    public function technicianProfile(): HasOne
    {
        return $this->hasOne(Technician::class);
    }

    public function deviceTokens(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(DeviceToken::class);
    }

    public function roleEnum(): ?UserRole
    {
        $roleName = $this->primaryRole?->name ?? $this->getRoleNames()->first();

        return $roleName ? UserRole::tryFrom($roleName) : null;
    }

    public function isAdmin(): bool
    {
        return $this->roleEnum() === UserRole::Admin;
    }

    public function isCustomer(): bool
    {
        return $this->roleEnum() === UserRole::Customer;
    }

    public function isTechnician(): bool
    {
        return $this->roleEnum() === UserRole::Technician;
    }

    public function isApprovedTechnician(): bool
    {
        return $this->is_active
            && $this->isTechnician()
            && ($this->technicianProfile?->isApproved() ?? false);
    }

    public function dashboardRouteName(): string
    {
        return $this->roleEnum()?->dashboardRouteName() ?? 'home';
    }
}
