<?php

namespace App\Policies;

use App\Models\Project;
use App\Models\Task;
use App\Models\User;

class TaskPolicy
{
    public function before(User $user): ?bool
    {
        return $user->isAdmin() ? true : null;
    }

    public function viewAny(User $user): bool
    {
        return true;
    }

    public function view(User $user, Task $task): bool
    {
        return $this->managesProject($user, $task) || $task->assigned_to === $user->id;
    }

    public function create(User $user, Project $project): bool
    {
        return $user->isProjectManager() && $project->isOwnedBy($user);
    }

    public function update(User $user, Task $task): bool
    {
        return $this->view($user, $task);
    }

    public function updateStatus(User $user, Task $task): bool
    {
        return $this->view($user, $task);
    }

    public function delete(User $user, Task $task): bool
    {
        return $this->managesProject($user, $task);
    }

    public function comment(User $user, Task $task): bool
    {
        return $this->view($user, $task);
    }

    private function managesProject(User $user, Task $task): bool
    {
        return $user->isProjectManager() && $task->project->isOwnedBy($user);
    }
}