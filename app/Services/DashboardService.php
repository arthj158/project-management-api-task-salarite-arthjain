<?php

namespace App\Services;

use App\Enums\TaskStatus;
use App\Models\Project;
use App\Models\Task;
use App\Models\User;

class DashboardService
{
    public function forUser(User $user): array
    {
        $counts = Task::visibleTo($user)
            ->toBase()
            ->selectRaw('count(*) as total')
            ->selectRaw('sum(case when status = ? then 1 else 0 end) as completed', [TaskStatus::Completed->value])
            ->selectRaw('sum(case when status != ? and due_date < ? then 1 else 0 end) as overdue', [
                TaskStatus::Completed->value,
                today()->toDateString(),
            ])
            ->first();

        $projects = Project::visibleTo($user)
            ->select('id', 'name')
            ->withCount([
                'tasks',
                'tasks as completed_tasks_count' => fn ($q) => $q->where('status', TaskStatus::Completed),
            ])
            ->orderBy('name')
            ->get();

        $total = (int) $counts->total;
        $completed = (int) $counts->completed;

        return [
            'total_projects' => $projects->count(),
            'total_tasks' => $total,
            'completed_tasks' => $completed,
            'pending_tasks' => $total - $completed,
            'overdue_tasks' => (int) $counts->overdue,
            'projects' => $projects->map(fn (Project $project) => [
                'id' => $project->id,
                'name' => $project->name,
                'total_tasks' => $project->tasks_count,
                'completed_tasks' => $project->completed_tasks_count,
                'completion_percentage' => $project->tasks_count > 0
                    ? round($project->completed_tasks_count / $project->tasks_count * 100, 2)
                    : 0,
            ])->values(),
        ];
    }
}