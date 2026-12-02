<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreCommentRequest;
use App\Http\Resources\CommentResource;
use App\Models\Task;
use App\Services\TaskService;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Gate;

class TaskCommentController extends Controller
{
    public function store(StoreCommentRequest $request, Task $task, TaskService $tasks): JsonResponse
    {
        Gate::authorize('comment', $task);

        $comment = $tasks->addComment($task, $request->user(), $request->validated('body'));

        return $this->success(new CommentResource($comment->load('user')), 'Comment added successfully.', 201);
    }
}