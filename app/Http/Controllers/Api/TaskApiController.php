<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Work\StoreTaskRequest;
use App\Http\Requests\Work\UpdateTaskRequest;
use App\Models\Task;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

class TaskApiController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        try {
            $this->authorize('work.tasks.view');
            $filters = $request->validateForm([
                'search' => 'sometimes|nullable|string|max:255',
                'status' => 'sometimes|nullable|string|in:todo,in_progress,review,completed,cancelled',
                'project_id' => 'sometimes|nullable|integer|exists:projects,id',
                'per_page' => 'sometimes|integer|min:1|max:100',
            ]);
            $query = Task::with(['project:id,name,code', 'assignedUser:id,name']);
            if (! empty($filters['search'])) {
                $s = $filters['search'];
                $query->where('name', 'like', "%{$s}%");
            }
            if (! empty($filters['status'])) {
                $query->where('status', $filters['status']);
            }
            if (array_key_exists('project_id', $filters) && $filters['project_id'] !== null) {
                $query->where('project_id', (int) $filters['project_id']);
            }
            $perPage = (int) ($filters['per_page'] ?? 15);
            $items = $query->latest()->paginate($perPage)->withQueryString();

            return response()->json($items);
        } catch (AuthorizationException $e) {
            return response()->json(['message' => 'Unauthorized'], 403);
        } catch (ValidationException $e) {
            throw $e;
        } catch (\Throwable $e) {
            Log::channel('single')->error('TaskApiController::index failed', ['message' => $e->getMessage()]);

            return response()->json(['message' => 'Failed to load tasks.'], 500);
        }
    }

    public function store(StoreTaskRequest $request): JsonResponse
    {
        try {
            $this->authorize('work.tasks.create');
            $task = Task::create($request->validated());
            $task->load(['project:id,name,code', 'assignedUser:id,name']);

            return response()->json($task, 201);
        } catch (AuthorizationException $e) {
            return response()->json(['message' => 'Unauthorized'], 403);
        } catch (ValidationException $e) {
            throw $e;
        } catch (\Throwable $e) {
            Log::channel('single')->error('TaskApiController::store failed', ['message' => $e->getMessage()]);

            return response()->json(['message' => 'Failed to create task.'], 500);
        }
    }

    public function show(Task $task): JsonResponse
    {
        try {
            $this->authorize('work.tasks.view');
        } catch (AuthorizationException $e) {
            return response()->json(['message' => 'Unauthorized'], 403);
        }

        try {
            $task->load(['project', 'assignedUser', 'subtasks']);
        } catch (\Throwable $e) {
            Log::channel('single')->error('TaskApiController::show load failed', ['message' => $e->getMessage()]);

            return response()->json(['message' => 'Failed to load task.'], 500);
        }

        return response()->json($task);
    }

    public function update(UpdateTaskRequest $request, Task $task): JsonResponse
    {
        try {
            $this->authorize('work.tasks.edit');
            $task->update($request->validated());
            $task->load(['project:id,name,code', 'assignedUser:id,name']);

            return response()->json($task);
        } catch (AuthorizationException $e) {
            return response()->json(['message' => 'Unauthorized'], 403);
        } catch (ValidationException $e) {
            throw $e;
        } catch (\Throwable $e) {
            Log::channel('single')->error('TaskApiController::update failed', ['message' => $e->getMessage()]);

            return response()->json(['message' => 'Failed to update task.'], 500);
        }
    }

    public function destroy(Task $task): JsonResponse
    {
        try {
            $this->authorize('work.tasks.delete');
            $task->delete();

            return response()->json(null, 204);
        } catch (AuthorizationException $e) {
            return response()->json(['message' => 'Unauthorized'], 403);
        } catch (ValidationException $e) {
            throw $e;
        } catch (\Throwable $e) {
            Log::channel('single')->error('TaskApiController::destroy failed', ['message' => $e->getMessage()]);

            return response()->json(['message' => 'Failed to delete task.'], 500);
        }
    }
}
