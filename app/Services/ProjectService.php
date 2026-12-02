<?php

namespace App\Services;

use App\Enums\UserRole;
use App\Exceptions\BusinessRuleException;
use App\Models\Project;
use App\Models\User;
use Illuminate\Support\Arr;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class ProjectService
{
    public function create(User $user, array $data): Project
    {
        return DB::transaction(function () use ($user, $data) {
            $project = $user->createdProjects()->create(Arr::except($data, 'member_ids'));

            if (! empty($data['member_ids'])) {
                $this->addMembers($project, $data['member_ids']);
            }

            return $project;
        });
    }

    public function update(Project $project, array $data): Project
    {
        $start = Carbon::parse($data['start_date'] ?? $project->start_date);
        $end = Carbon::parse($data['end_date'] ?? $project->end_date);

        if ($end->lt($start)) {
            throw new BusinessRuleException('The end date cannot be before the start date.', [
                'end_date' => ['The end date cannot be before the start date.'],
            ]);
        }

        $tasksOutside = $project->tasks()
            ->where(fn ($q) => $q->whereDate('due_date', '<', $start)->orWhereDate('due_date', '>', $end))
            ->exists();

        if ($tasksOutside) {
            throw new BusinessRuleException('Some tasks have due dates outside the new project dates.');
        }

        $project->update($data);

        return $project;
    }

    public function addMembers(Project $project, array $userIds): Project
    {
        $userIds = array_values(array_unique($userIds));

        $developerIds = User::whereIn('id', $userIds)
            ->where('role', UserRole::Developer)
            ->pluck('id')
            ->all();

        $invalid = array_values(array_diff($userIds, $developerIds));

        if ($invalid) {
            throw new BusinessRuleException('Only developers can be assigned to a project.', [
                'user_ids' => ['These users are not developers: '.implode(', ', $invalid)],
            ]);
        }

        DB::transaction(fn () => $project->members()->syncWithoutDetaching($developerIds));

        return $project->load('members');
    }
}