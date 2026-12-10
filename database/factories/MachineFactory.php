<?php

namespace Database\Factories;

use App\Enums\MachineCategory;
use App\Models\Machine;
use App\Models\Outlet;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Machine>
 */
class MachineFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'outlet_id' => Outlet::factory(),
            'category' => MachineCategory::Washer,
            'model' => 'Washer 14KG (drum 9:1) Euro std',
            'brand' => fake()->randomElement(['Electrolux', 'Speed Queen', 'Primus']),
            'capacity_kg' => 14,
            'serial_no' => strtoupper(fake()->unique()->bothify('SN-####-????')),
            'is_stacked' => false,
            'installed_at' => now()->subMonth(),
            'is_active' => true,
        ];
    }

    public function stackedDryer(): static
    {
        return $this->state(fn (array $attributes) => [
            'category' => MachineCategory::Dryer,
            'model' => 'Stack Dryer 15KG',
            'capacity_kg' => 15,
            'is_stacked' => true,
        ]);
    }
}
