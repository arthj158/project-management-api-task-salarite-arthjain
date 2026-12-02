<?php

namespace Tests\Feature;

use App\Models\Project;
use App\Models\Task;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class TaskStatusTest extends TestCase
{
    use RefreshDatabase;

    private User $manager;
    private User $developer;
    private Task $task;

    protected function setUp(): void
    {
        parent::setUp();

        $this->manager = User::factory()->projectManager()->create();
        $this->developer = User::factory()->developer()->create();

        $project = Project::factory()->create(['created_by' => $this->manager->id]);
        $project->members()->attach($this->developer);

        $this->task = Task::factory()->for($project)->assignedTo($this->developer)->create();
    }

    private function changeStatus(User $user, string $status): TestResponse
    {
        Sanctum::actingAs($user);

        return $this->patchJson("/api/tasks/{$this->task->id}/status", ['status' => $status]);
    }

    public function test_developer_cannot_move_a_task_from_todo_to_completed(): void
    {
        $this->changeStatus($this->developer, 'completed')->assertUnprocessable();

        $this->assertDatabaseHas('tasks', ['id' => $this->task->id, 'status' => 'todo']);
    }

    public function test_developer_can_move_a_task_through_in_progress_to_completed(): void
    {
        $this->changeStatus($this->developer, 'in_progress')->assertOk()->assertJsonPath('data.status', 'in_progress');
        $this->changeStatus($this->developer, 'completed')->assertOk()->assertJsonPath('data.status', 'completed');
    }

    public function test_developer_cannot_reopen_a_completed_task(): void
    {
        $this->task->update(['status' => 'completed']);

        $this->changeStatus($this->developer, 'in_progress')->assertForbidden();

        $this->assertDatabaseHas('tasks', ['id' => $this->task->id, 'status' => 'completed']);
    }

    public function test_manager_can_reopen_a_completed_task(): void
    {
        $this->task->update(['status' => 'completed']);

        $this->changeStatus($this->manager, 'todo')->assertOk()->assertJsonPath('data.status', 'todo');
    }

    public function test_admin_can_reopen_a_completed_task(): void
    {
        $this->task->update(['status' => 'completed']);

        $this->changeStatus(User::factory()->admin()->create(), 'in_progress')->assertOk();
    }

    public function test_status_rules_also_apply_to_the_update_endpoint(): void
    {
        Sanctum::actingAs($this->developer);

        $this->putJson("/api/tasks/{$this->task->id}", ['status' => 'completed'])->assertUnprocessable();

        $this->assertDatabaseHas('tasks', ['id' => $this->task->id, 'status' => 'todo']);
    }

    public function test_invalid_status_is_rejected(): void
    {
        $this->changeStatus($this->manager, 'done')
            ->assertUnprocessable()
            ->assertJsonValidationErrors('status');
    }
}