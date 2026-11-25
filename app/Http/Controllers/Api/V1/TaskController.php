<?php

namespace App\Http\Controllers\Api\V1;

use App\Billing\FeatureUsage;
use App\Exceptions\ApiException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\TaskRequest;
use App\Http\Resources\TaskResource;
use App\Models\Task;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * The member's tasks: the starter's example feature. Adding one is limited by the plan's
 * `tasks` allowance (a "count" meter: how many tasks a member keeps at once), plus any
 * extra places bought as an extra-use pack.
 */
class TaskController extends Controller
{
    public function __construct(private readonly FeatureUsage $usage) {}

    public function index(Request $request): JsonResponse
    {
        return $this->list($request);
    }

    public function store(TaskRequest $request): JsonResponse
    {
        $user = $request->user();

        if (! $this->usage->canUse($user, 'tasks')) {
            throw new ApiException('plan_limit_reached', 403, $this->usage->limitParams($user, 'tasks'));
        }

        Task::query()->create(['user_id' => $user->id, 'title' => trim($request->string('title'))]);
        $this->usage->forget($user);

        return $this->list($request, 201);
    }

    public function update(TaskRequest $request, Task $task): JsonResponse
    {
        if ($request->has('title')) {
            $task->title = trim($request->string('title'));
        }
        if ($request->has('done')) {
            $task->completed_at = $request->boolean('done') ? ($task->completed_at ?? now()) : null;
        }
        $task->save();

        return $this->list($request);
    }

    public function destroy(Request $request, Task $task): Response
    {
        $this->authorize('delete', $task);
        $task->delete();

        return response()->noContent();
    }

    private function list(Request $request, int $status = 200): JsonResponse
    {
        $user = $request->user();
        $tasks = Task::query()->where('user_id', $user->id)->orderBy('completed_at')->orderBy('id')->get();

        return TaskResource::collection($tasks)->additional(['meta' => [
            'limit' => $this->usage->limit($user, 'tasks'),
            'remaining' => $this->usage->remaining($user, 'tasks'),
        ]])->response()->setStatusCode($status);
    }
}
