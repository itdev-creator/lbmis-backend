<?php

namespace Database\Factories;

use App\Models\Vendor;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Vendor>
 */
class VendorFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => fake()->company(),
            'trade' => fake()->randomElement(['Renovation', 'Wiring and piping', 'CCTV', 'Gas system', 'Signboard']),
            'is_internal' => false,
            'contact_name' => fake()->name(),
            'phone' => fake()->numerify('01#-#######'),
            'email' => fake()->companyEmail(),
            'is_active' => true,
        ];
    }
}
