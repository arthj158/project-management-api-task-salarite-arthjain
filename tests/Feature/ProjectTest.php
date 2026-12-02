<?php

namespace Tests\Feature;

use App\Models\Project;
use App\Models\Task;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class ProjectTest extends TestCase
{
    use RefreshDatabase;

    private function projectData(array $overrides = []): array
    {
        return array_merge([
            'name' => 'Website Redesign',
            'description' => 'New company website',
            'start_date' => '2027-01-01',
            'end_date' => '2027-03-31',
        ], $overrides);
    }

    public function test_project_manager_can_create_a_project(): void
    {
        $pm = User::factory()->projectManager()->create();
        Sanctum::actingAs($pm);

        $this->postJson('/api/projects', $this->projectData())
            ->assertCreated()
            ->assertJsonPath('data.name', 'Website Redesign')
            ->assertJsonPath('data.creator.id', $pm->id);

        $this->assertDatabaseHas('projects', ['name' => 'Website Redesign', 'created_by' => $pm->id]);
    }

    public function test_admin_can_create_a_project(): void
    {
        Sanctum::actingAs(User::factory()->admin()->create());

        $this->postJson('/api/projects', $this->projectData())->assertCreated();
    }

    public function test_developer_cannot_create_a_project(): void
    {
        Sanctum::actingAs(User::factory()->developer()->create());

        $this->postJson('/api/projects', $this->projectData())->assertForbidden();

        $this->assertDatabaseCount('projects', 0);
    }

    public function test_end_date_cannot_be_before_start_date(): void
    {
        Sanctum::actingAs(User::factory()->projectManager()->create());

        $this->postJson('/api/projects', $this->projectData(['end_date' => '2026-12-01']))
            ->assertUnprocessable()
            ->assertJsonValidationErrors('end_date');
    }

    public function test_project_manager_cannot_change_another_managers_project(): void
    {
        $project = Project::factory()->create();
        Sanctum::actingAs(User::factory()->projectManager()->create());

        $this->putJson("/api/projects/{$project->id}", ['name' => 'Hijacked'])->assertForbidden();
        $this->deleteJson("/api/projects/{$project->id}")->assertForbidden();

        $this->assertDatabaseHas('projects', ['id' => $project->id, 'name' => $project->name]);
    }

    public function test_owner_can_update_and_delete_their_project(): void
    {
        $project = Project::factory()->create();
        Sanctum::actingAs($project->creator);

        $this->putJson("/api/projects/{$project->id}", ['name' => 'Renamed'])
            ->assertOk()
            ->assertJsonPath('data.name', 'Renamed');

        $this->deleteJson("/api/projects/{$project->id}")->assertOk();

        $this->assertModelMissing($project);
    }

    public function test_developer_only_sees_projects_they_are_assigned_to(): void
    {
        $dev = User::factory()->developer()->create();
        $assigned = Project::factory()->create();
        $assigned->members()->attach($dev);
        $other = Project::factory()->create();

        Sanctum::actingAs($dev);

        $this->getJson('/api/projects')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $assigned->id);

        $this->getJson("/api/projects/{$assigned->id}")->assertOk();
        $this->getJson("/api/projects/{$other->id}")->assertForbidden();
    }

    public function test_project_details_include_its_tasks(): void
    {
        $project = Project::factory()->create();
        Task::factory()->count(2)->for($project)->create();

        Sanctum::actingAs($project->creator);

        $this->getJson("/api/projects/{$project->id}")
            ->assertOk()
            ->assertJsonCount(2, 'data.tasks');
    }
}