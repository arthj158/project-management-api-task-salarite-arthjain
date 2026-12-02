<?php

namespace Database\Factories;

use App\Enums\TaskPriority;
use App\Enums\TaskStatus;
use App\Models\Project;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

class TaskFactory extends Factory
{
    public function definition(): array
    {
        return [
            'project_id' => Project::factory(),
            'assigned_to' => null,
            'created_by' => fn (array $attributes) => Project::find($attributes['project_id'])->created_by,
            'title' => ucfirst(fake()->words(4, true)),
            'description' => fake()->sentence(),
            'priority' => fake()->randomElement(TaskPriority::cases()),
            'status' => TaskStatus::Todo,
            'due_date' => now()->addWeek()->toDateString(),
        ];
    }

    public function assignedTo(User $user): static
    {
        return $this->state(fn () => ['assigned_to' => $user->id]);
    }

    public function inProgress(): static
    {
        return $this->state(fn () => ['status' => TaskStatus::InProgress]);
    }

    public function completed(): static
    {
        return $this->state(fn () => ['status' => TaskStatus::Completed]);
    }

    public function overdue(): static
    {
        return $this->state(fn () => ['due_date' => now()->subDays(2)->toDateString()]);
    }
}