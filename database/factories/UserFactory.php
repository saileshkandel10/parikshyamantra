<?php

namespace Database\Factories;

use App\Domain\Identity\Roles;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * @extends Factory<User>
 */
class UserFactory extends Factory
{
    protected static ?string $password;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => fake()->name(),
            'email' => fake()->unique()->safeEmail(),
            'email_verified_at' => now(),
            'phone' => null,
            'phone_verified_at' => null,
            'password' => static::$password ??= Hash::make('password'),
            'remember_token' => Str::random(10),
            'status' => User::STATUS_ACTIVE,
        ];
    }

    public function unverified(): static
    {
        return $this->state(fn (array $attributes) => [
            'email_verified_at' => null,
        ]);
    }

    public function suspended(): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => User::STATUS_SUSPENDED,
            'suspended_at' => now(),
            'suspension_reason' => 'Suspended in test factory.',
        ]);
    }

    public function withPhone(bool $verified = true): static
    {
        return $this->state(fn (array $attributes) => [
            'phone' => '+97798'.fake()->unique()->numerify('########'),
            'phone_verified_at' => $verified ? now() : null,
        ]);
    }

    /** Assign one or more roles after creation (roles must be seeded). */
    public function withRoles(string ...$roles): static
    {
        return $this->afterCreating(function (User $user) use ($roles) {
            $user->assignRole($roles ?: [Roles::STUDENT]);
        });
    }
}
