<?php

namespace Database\Factories;

use App\Enums\TaskEvidence;
use App\Enums\TaskKind;
use App\Enums\TaskOwner;
use App\Enums\TaskStatus;
use App\Models\Opening;
use App\Models\OpeningTask;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<OpeningTask>
 */
class OpeningTaskFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'opening_id' => Opening::factory(),
            'code' => strtoupper(fake()->unique()->bothify('task-####')),
            'phase' => 3,
            'sort' => 0,
            'title' => fake()->sentence(3),
            'owner_type' => TaskOwner::Department,
            'kind' => TaskKind::Task,
            'evidence' => TaskEvidence::None,
            'duration_days' => 7,
            'depends_on' => [],
            'status' => TaskStatus::Open,
            'opened_at' => now()->toDateString(),
            'due_date' => now()->addDays(7)->toDateString(),
        ];
    }
}
