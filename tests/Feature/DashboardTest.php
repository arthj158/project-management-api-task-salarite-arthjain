<?php

namespace Tests\Feature;

use App\Models\Project;
use App\Models\Task;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class DashboardTest extends TestCase
{
    use RefreshDatabase;

    public function test_dashboard_shows_correct_totals_for_a_manager(): void
    {
        $manager = User::factory()->projectManager()->create();
        $alpha = Project::factory()->create(['name' => 'Alpha', 'created_by' => $manager->id]);
        Project::factory()->create(['name' => 'Beta', 'created_by' => $manager->id]);

        Task::factory()->count(2)->for($alpha)->completed()->create();
        Task::factory()->for($alpha)->inProgress()->overdue()->create();
        Task::factory()->for($alpha)->create();

        Task::factory()->completed()->create();

        Sanctum::actingAs($manager);

        $this->getJson('/api/dashboard')
            ->assertOk()
            ->assertJsonPath('data.total_projects', 2)
            ->assertJsonPath('data.total_tasks', 4)
            ->assertJsonPath('data.completed_tasks', 2)
            ->assertJsonPath('data.pending_tasks', 2)
            ->assertJsonPath('data.overdue_tasks', 1)
            ->assertJsonPath('data.projects.0.name', 'Alpha')
            ->assertJsonPath('data.projects.0.completion_percentage', 50)
            ->assertJsonPath('data.projects.1.name', 'Beta')
            ->assertJsonPath('data.projects.1.completion_percentage', 0);
    }

    public function test_completed_tasks_are_never_counted_as_overdue(): void
    {
        $admin = User::factory()->admin()->create();
        Task::factory()->completed()->overdue()->create();
        Task::factory()->overdue()->create();

        Sanctum::actingAs($admin);

        $this->getJson('/api/dashboard')->assertJsonPath('data.overdue_tasks', 1);
    }

    public function test_completion_percentage_is_rounded(): void
    {
        $manager = User::factory()->projectManager()->create();
        $project = Project::factory()->create(['created_by' => $manager->id]);
        Task::factory()->for($project)->completed()->create();
        Task::factory()->count(2)->for($project)->create();

        Sanctum::actingAs($manager);

        $this->getJson('/api/dashboard')->assertJsonPath('data.projects.0.completion_percentage', 33.33);
    }

    public function test_developer_dashboard_only_counts_their_own_tasks(): void
    {
        $developer = User::factory()->developer()->create();
        $project = Project::factory()->create();
        $project->members()->attach($developer);

        Task::factory()->for($project)->assignedTo($developer)->completed()->create();
        Task::factory()->for($project)->create();
        Task::factory()->create();

        Sanctum::actingAs($developer);

        $this->getJson('/api/dashboard')
            ->assertOk()
            ->assertJsonPath('data.total_projects', 1)
            ->assertJsonPath('data.total_tasks', 1)
            ->assertJsonPath('data.completed_tasks', 1)
            ->assertJsonPath('data.projects.0.completion_percentage', 50);
    }
}