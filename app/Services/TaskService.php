<?php

namespace App\Services;

use App\Enums\TaskStatus;
use App\Exceptions\BusinessRuleException;
use App\Models\Project;
use App\Models\Task;
use App\Models\TaskComment;
use App\Models\User;
use Illuminate\Support\Arr;
use Illuminate\Support\Carbon;

class TaskService
{
    public function create(Project $project, User $creator, array $data): Task
    {
        $this->ensureAssigneeIsMember($project, $data['assigned_to'] ?? null);
        $this->ensureDueDateWithinProject($project, $data['due_date']);

        $task = $project->tasks()->make(Arr::except($data, 'project_id'));
        $task->creator()->associate($creator);
        $task->save();

        return $task;
    }

    public function update(Task $task, User $user, array $data): Task
    {
        if ($user->isDeveloper() && array_diff(array_keys($data), ['status'])) {
            throw new BusinessRuleException('Developers can only update the status of their tasks.', [], 403);
        }

        if (array_key_exists('assigned_to', $data)) {
            $this->ensureAssigneeIsMember($task->project, $data['assigned_to']);
        }

        if (array_key_exists('due_date', $data)) {
            $this->ensureDueDateWithinProject($task->project, $data['due_date']);
        }

        if (array_key_exists('status', $data)) {
            $this->ensureStatusChangeAllowed($task, TaskStatus::from($data['status']), $user);
        }

        $task->update($data);

        return $task;
    }

    public function changeStatus(Task $task, User $user, TaskStatus $status): Task
    {
        $this->ensureStatusChangeAllowed($task, $status, $user);

        $task->update(['status' => $status]);

        return $task;
    }

    public function addComment(Task $task, User $user, string $body): TaskComment
    {
        $comment = $task->comments()->make(['body' => $body]);
        $comment->user()->associate($user);
        $comment->save();

        return $comment;
    }

    private function ensureAssigneeIsMember(Project $project, ?int $userId): void
    {
        if ($userId === null) {
            return;
        }

        if (! $project->members()->whereKey($userId)->exists()) {
            throw new BusinessRuleException('The task can only be assigned to a developer who is a member of this project.', [
                'assigned_to' => ['This developer is not a member of the project.'],
            ]);
        }
    }

    private function ensureDueDateWithinProject(Project $project, string $dueDate): void
    {
        $due = Carbon::parse($dueDate);

        if ($due->lt($project->start_date) || $due->gt($project->end_date)) {
            throw new BusinessRuleException('The due date must be within the project dates.', [
                'due_date' => [sprintf(
                    'The due date must be between %s and %s.',
                    $project->start_date->toDateString(),
                    $project->end_date->toDateString(),
                )],
            ]);
        }
    }

    private function ensureStatusChangeAllowed(Task $task, TaskStatus $to, User $user): void
    {
        $from = $task->status;

        if ($from === $to || ! $user->isDeveloper()) {
            return;
        }

        if ($from === TaskStatus::Completed) {
            throw new BusinessRuleException('Only an admin or project manager can reopen a completed task.', [], 403);
        }

        if ($from === TaskStatus::Todo && $to === TaskStatus::Completed) {
            throw new BusinessRuleException('A task must be moved to In Progress before it can be completed.');
        }
    }
}