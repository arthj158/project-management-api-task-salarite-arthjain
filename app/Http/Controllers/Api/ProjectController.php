<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreProjectRequest;
use App\Http\Requests\UpdateProjectRequest;
use App\Http\Resources\ProjectResource;
use App\Models\Project;
use App\Services\ProjectService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class ProjectController extends Controller
{
    public function __construct(private ProjectService $projects)
    {
    }

    public function index(Request $request): JsonResponse
    {
        $perPage = min(max($request->integer('per_page', 15), 1), 100);

        $projects = Project::visibleTo($request->user())
            ->with('creator')
            ->withCount('tasks')
            ->latest()
            ->paginate($perPage);

        return $this->paginated($projects, ProjectResource::class);
    }

    public function store(StoreProjectRequest $request): JsonResponse
    {
        Gate::authorize('create', Project::class);

        $project = $this->projects->create($request->user(), $request->validated());

        return $this->success(
            new ProjectResource($project->load(['creator', 'members'])),
            'Project created successfully.',
            201,
        );
    }

    public function show(Request $request, Project $project): JsonResponse
    {
        Gate::authorize('view', $project);

        $project->load([
            'creator',
            'members',
            'tasks' => fn ($q) => $q->visibleTo($request->user())->with('assignee'),
        ])->loadCount('tasks');

        return $this->success(new ProjectResource($project));
    }

    public function update(UpdateProjectRequest $request, Project $project): JsonResponse
    {
        Gate::authorize('update', $project);

        $project = $this->projects->update($project, $request->validated());

        return $this->success(
            new ProjectResource($project->load(['creator', 'members'])),
            'Project updated successfully.',
        );
    }

    public function destroy(Project $project): JsonResponse
    {
        Gate::authorize('delete', $project);

        $project->delete();

        return $this->success(null, 'Project deleted successfully.');
    }
}