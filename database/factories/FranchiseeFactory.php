<?php

namespace Database\Factories;

use App\Models\Franchisee;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Franchisee>
 */
class FranchiseeFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'company_name' => fake()->company().' Sdn Bhd',
            'entity_type' => 'company',
            'entity_subtype' => 'sdn_bhd',
            'status' => 'verified',
            'registration_no' => (string) fake()->unique()->numerify('20##01######'),
            'contact_name' => fake()->name(),
            'email' => fake()->unique()->safeEmail(),
            'phone' => fake()->numerify('01#-#######'),
            'address' => fake()->address(),
            'is_active' => true,
        ];
    }

    public function pending(): static
    {
        return $this->state(fn (array $attributes) => ['status' => 'pending']);
    }
}
