<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\AssignMembersRequest;
use App\Http\Resources\UserResource;
use App\Models\Project;
use App\Services\ProjectService;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Gate;

class ProjectMemberController extends Controller
{
    public function store(AssignMembersRequest $request, Project $project, ProjectService $projects): JsonResponse
    {
        Gate::authorize('manageMembers', $project);

        $project = $projects->addMembers($project, $request->validated('user_ids'));

        return $this->success(UserResource::collection($project->members), 'Developers assigned successfully.');
    }
}