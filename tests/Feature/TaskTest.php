<?php

namespace Tests\Feature;

use App\Models\Project;
use App\Models\Task;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class TaskTest extends TestCase
{
    use RefreshDatabase;

    private User $manager;
    private User $developer;
    private Project $project;

    protected function setUp(): void
    {
        parent::setUp();

        $this->manager = User::factory()->projectManager()->create();
        $this->developer = User::factory()->developer()->create();
        $this->project = Project::factory()->create([
            'created_by' => $this->manager->id,
            'start_date' => '2027-01-01',
            'end_date' => '2027-03-31',
        ]);
        $this->project->members()->attach($this->developer);
    }

    private function taskData(array $overrides = []): array
    {
        return array_merge([
            'project_id' => $this->project->id,
            'title' => 'Build login API',
            'assigned_to' => $this->developer->id,
            'priority' => 'high',
            'due_date' => '2027-02-15',
        ], $overrides);
    }

    public function test_manager_can_create_a_task_for_a_project_member(): void
    {
        Sanctum::actingAs($this->manager);

        $this->postJson('/api/tasks', $this->taskData())
            ->assertCreated()
            ->assertJsonPath('data.status', 'todo')
            ->assertJsonPath('data.assignee.id', $this->developer->id);

        $this->assertDatabaseHas('tasks', [
            'title' => 'Build login API',
            'project_id' => $this->project->id,
            'created_by' => $this->manager->id,
        ]);
    }

    public function test_task_cannot_be_assigned_to_a_developer_outside_the_project(): void
    {
        $outsider = User::factory()->developer()->create();
        Sanctum::actingAs($this->manager);

        $this->postJson('/api/tasks', $this->taskData(['assigned_to' => $outsider->id]))
            ->assertUnprocessable()
            ->assertJsonValidationErrors('assigned_to');

        $this->assertDatabaseCount('tasks', 0);
    }

    public function test_due_date_must_be_within_the_project_dates(): void
    {
        Sanctum::actingAs($this->manager);

        $this->postJson('/api/tasks', $this->taskData(['due_date' => '2027-05-01']))
            ->assertUnprocessable()
            ->assertJsonValidationErrors('due_date');

        $this->postJson('/api/tasks', $this->taskData(['due_date' => '2026-12-01']))
            ->assertUnprocessable()
            ->assertJsonValidationErrors('due_date');

        $this->assertDatabaseCount('tasks', 0);
    }

    public function test_developer_cannot_create_tasks(): void
    {
        Sanctum::actingAs($this->developer);

        $this->postJson('/api/tasks', $this->taskData())->assertForbidden();
    }

    public function test_manager_cannot_create_tasks_in_another_managers_project(): void
    {
        Sanctum::actingAs(User::factory()->projectManager()->create());

        $this->postJson('/api/tasks', $this->taskData())->assertForbidden();
    }

    public function test_developer_cannot_access_a_task_assigned_to_someone_else(): void
    {
        $colleague = User::factory()->developer()->create();
        $this->project->members()->attach($colleague);
        $task = Task::factory()->for($this->project)->assignedTo($colleague)->create();

        Sanctum::actingAs($this->developer);

        $this->getJson("/api/tasks/{$task->id}")->assertForbidden();
        $this->putJson("/api/tasks/{$task->id}", ['status' => 'in_progress'])->assertForbidden();
        $this->patchJson("/api/tasks/{$task->id}/status", ['status' => 'in_progress'])->assertForbidden();
        $this->postJson("/api/tasks/{$task->id}/comments", ['body' => 'Hi'])->assertForbidden();
    }

    public function test_developer_can_only_change_the_status_of_their_task(): void
    {
        $task = Task::factory()->for($this->project)->assignedTo($this->developer)->create(['title' => 'Original']);

        Sanctum::actingAs($this->developer);

        $this->putJson("/api/tasks/{$task->id}", ['title' => 'Changed'])->assertForbidden();

        $this->assertDatabaseHas('tasks', ['id' => $task->id, 'title' => 'Original']);
    }

    public function test_developer_cannot_delete_tasks(): void
    {
        $task = Task::factory()->for($this->project)->assignedTo($this->developer)->create();

        Sanctum::actingAs($this->developer);

        $this->deleteJson("/api/tasks/{$task->id}")->assertForbidden();

        $this->assertModelExists($task);
    }

    public function test_developer_task_list_only_contains_their_tasks(): void
    {
        $colleague = User::factory()->developer()->create();
        Task::factory()->count(2)->for($this->project)->assignedTo($this->developer)->create();
        Task::factory()->for($this->project)->assignedTo($colleague)->create();

        Sanctum::actingAs($this->developer);

        $this->getJson('/api/tasks')
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('meta.total', 2);
    }

    public function test_tasks_can_be_filtered_searched_and_paginated(): void
    {
        Task::factory()->for($this->project)->inProgress()->create(['title' => 'Fix login bug', 'priority' => 'high']);
        Task::factory()->for($this->project)->create(['title' => 'Write docs', 'priority' => 'high']);
        Task::factory()->for($this->project)->inProgress()->create(['title' => 'Refactor login form', 'priority' => 'low']);

        Sanctum::actingAs($this->manager);

        $this->getJson('/api/tasks?status=in_progress&priority=high')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.title', 'Fix login bug');

        $this->getJson('/api/tasks?search=login')
            ->assertOk()
            ->assertJsonCount(2, 'data');

        $this->getJson('/api/tasks?per_page=2&page=2')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('meta.total', 3)
            ->assertJsonPath('meta.current_page', 2);
    }

    public function test_assigned_developer_can_comment_on_their_task(): void
    {
        $task = Task::factory()->for($this->project)->assignedTo($this->developer)->create();

        Sanctum::actingAs($this->developer);

        $this->postJson("/api/tasks/{$task->id}/comments", ['body' => 'Started working on it'])
            ->assertCreated()
            ->assertJsonPath('data.author.id', $this->developer->id);
    }
}