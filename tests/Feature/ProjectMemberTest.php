<?php

namespace Tests\Feature;

use App\Models\Project;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class ProjectMemberTest extends TestCase
{
    use RefreshDatabase;

    public function test_owner_can_assign_developers_to_their_project(): void
    {
        $project = Project::factory()->create();
        $developers = User::factory()->developer()->count(2)->create();

        Sanctum::actingAs($project->creator);

        $this->postJson("/api/projects/{$project->id}/members", ['user_ids' => $developers->pluck('id')->all()])
            ->assertOk()
            ->assertJsonCount(2, 'data');

        $this->assertDatabaseCount('project_members', 2);
    }

    public function test_only_developers_can_be_assigned(): void
    {
        $project = Project::factory()->create();
        $manager = User::factory()->projectManager()->create();

        Sanctum::actingAs($project->creator);

        $this->postJson("/api/projects/{$project->id}/members", ['user_ids' => [$manager->id]])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('user_ids');

        $this->assertDatabaseCount('project_members', 0);
    }

    public function test_assigning_the_same_developer_twice_does_not_duplicate(): void
    {
        $project = Project::factory()->create();
        $dev = User::factory()->developer()->create();

        Sanctum::actingAs($project->creator);

        $this->postJson("/api/projects/{$project->id}/members", ['user_ids' => [$dev->id]])->assertOk();
        $this->postJson("/api/projects/{$project->id}/members", ['user_ids' => [$dev->id]])->assertOk();

        $this->assertDatabaseCount('project_members', 1);
    }

    public function test_unknown_users_cannot_be_assigned(): void
    {
        $project = Project::factory()->create();

        Sanctum::actingAs($project->creator);

        $this->postJson("/api/projects/{$project->id}/members", ['user_ids' => [999999]])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('user_ids.0');
    }

    public function test_other_users_cannot_assign_members(): void
    {
        $project = Project::factory()->create();
        $dev = User::factory()->developer()->create();

        Sanctum::actingAs(User::factory()->projectManager()->create());
        $this->postJson("/api/projects/{$project->id}/members", ['user_ids' => [$dev->id]])->assertForbidden();

        Sanctum::actingAs($dev);
        $this->postJson("/api/projects/{$project->id}/members", ['user_ids' => [$dev->id]])->assertForbidden();

        $this->assertDatabaseCount('project_members', 0);
    }
}