<?php

namespace Database\Factories;

use App\Enums\OpeningStatus;
use App\Models\Opening;
use App\Models\OpeningTemplate;
use App\Models\Outlet;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * An opening with no tasks. Use App\Services\Openings\OpeningWorkflow::start() for a real one.
 *
 * @extends Factory<Opening>
 */
class OpeningFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'outlet_id' => Outlet::factory(),
            'opening_template_id' => fn () => OpeningTemplate::query()->firstOrCreate(
                ['code' => OpeningTemplate::CORPORATE],
                ['name' => 'Corporate outlet opening'],
            )->id,
            'status' => OpeningStatus::InProgress,
            'started_at' => now()->toDateString(),
        ];
    }
}
