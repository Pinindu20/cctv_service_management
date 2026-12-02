<?php

namespace Database\Factories;

use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Role;

/**
 * @extends Factory<User>
 */
class UserFactory extends Factory
{
    protected static ?string $password;

    public function definition(): array
    {
        $defaultRole = Role::query()->firstOrCreate(
            ['name' => UserRole::Customer->value, 'guard_name' => 'web']
        );

        return [
            'primary_role_id' => $defaultRole->id,
            'name' => fake()->name(),
            'email' => fake()->unique()->safeEmail(),
            'phone' => fake()->unique()->numerify('07########'),
            'email_verified_at' => now(),
            'password' => static::$password ??= Hash::make('Password123!'),
            'is_active' => true,
            'remember_token' => Str::random(10),
        ];
    }

    public function configure(): static
    {
        return $this->afterCreating(function (User $user): void {
            if ($user->primaryRole && ! $user->hasRole($user->primaryRole)) {
                $user->syncRoles([$user->primaryRole]);
            }
        });
    }

    public function withRole(UserRole $role): static
    {
        return $this->state(function () use ($role): array {
            $roleModel = Role::query()->firstOrCreate([
                'name' => $role->value,
                'guard_name' => 'web',
            ]);

            return ['primary_role_id' => $roleModel->id];
        });
    }

    public function unverified(): static
    {
        return $this->state(fn (array $attributes) => [
            'email_verified_at' => null,
        ]);
    }

    public function inactive(): static
    {
        return $this->state(fn (array $attributes) => [
            'is_active' => false,
            'deactivated_at' => now(),
        ]);
    }
}
