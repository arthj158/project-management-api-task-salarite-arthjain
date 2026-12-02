<?php

namespace App\Http\Controllers\Api;

use App\Enums\TaskStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\StoreTaskRequest;
use App\Http\Requests\TaskIndexRequest;
use App\Http\Requests\UpdateTaskRequest;
use App\Http\Requests\UpdateTaskStatusRequest;
use App\Http\Resources\TaskResource;
use App\Models\Project;
use App\Models\Task;
use App\Services\TaskService;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Gate;

class TaskController extends Controller
{
    public function __construct(private TaskService $tasks)
    {
    }

    public function index(TaskIndexRequest $request): JsonResponse
    {
        $tasks = Task::visibleTo($request->user())
            ->filter($request->validated())
            ->with(['project', 'assignee'])
            ->latest()
            ->paginate($request->integer('per_page', 15))
            ->withQueryString();

        return $this->paginated($tasks, TaskResource::class);
    }

    public function store(StoreTaskRequest $request): JsonResponse
    {
        $project = Project::findOrFail($request->validated('project_id'));

        Gate::authorize('create', [Task::class, $project]);

        $task = $this->tasks->create($project, $request->user(), $request->validated());

        return $this->success(
            new TaskResource($task->load(['project', 'assignee', 'creator'])),
            'Task created successfully.',
            201,
        );
    }

    public function show(Task $task): JsonResponse
    {
        Gate::authorize('view', $task);

        $task->load(['project', 'assignee', 'creator', 'comments.user']);

        return $this->success(new TaskResource($task));
    }

    public function update(UpdateTaskRequest $request, Task $task): JsonResponse
    {
        Gate::authorize('update', $task);

        $task = $this->tasks->update($task, $request->user(), $request->validated());

        return $this->success(
            new TaskResource($task->load(['project', 'assignee', 'creator'])),
            'Task updated successfully.',
        );
    }

    public function updateStatus(UpdateTaskStatusRequest $request, Task $task): JsonResponse
    {
        Gate::authorize('updateStatus', $task);

        $task = $this->tasks->changeStatus(
            $task,
            $request->user(),
            TaskStatus::from($request->validated('status')),
        );

        return $this->success(
            new TaskResource($task->load(['project', 'assignee'])),
            'Task status updated successfully.',
        );
    }

    public function destroy(Task $task): JsonResponse
    {
        Gate::authorize('delete', $task);

        $task->delete();

        return $this->success(null, 'Task deleted successfully.');
    }
}