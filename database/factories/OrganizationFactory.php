<?php

namespace Database\Factories;

use App\Models\Organization;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Organization>
 */
class OrganizationFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $name = fake()->unique()->company().' Institute';

        return [
            'owner_user_id' => User::factory(),
            'name' => $name,
            'slug' => Str::slug($name).'-'.Str::lower(Str::random(6)),
            'type' => Organization::TYPE_INSTITUTION,
            'status' => Organization::STATUS_ACTIVE,
            'registration_number' => fake()->numerify('REG-#####'),
            'email' => fake()->companyEmail(),
            'phone' => '+97798'.fake()->numerify('########'),
            'address' => fake()->streetAddress(),
            'district' => fake()->randomElement(['Kathmandu', 'Lalitpur', 'Bhaktapur', 'Pokhara', 'Chitwan']),
            'description' => fake()->sentence(),
        ];
    }

    /** Attach a user as an active member with the given membership role. */
    public function withMember(User $user, string $membershipRole = 'staff', string $status = 'active'): static
    {
        return $this->afterCreating(function (Organization $organization) use ($user, $membershipRole, $status) {
            $organization->members()->attach($user->id, [
                'membership_role' => $membershipRole,
                'status' => $status,
            ]);
        });
    }
}
