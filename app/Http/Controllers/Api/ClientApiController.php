<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreClientRequest;
use App\Http\Requests\UpdateClientRequest;
use App\Models\Client;
use App\Services\IdempotencyService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

class ClientApiController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        try {
            $this->authorize('viewAny', Client::class);
        } catch (AuthorizationException $e) {
            return response()->json(['message' => 'Unauthorized'], 403);
        }

        try {
            $filters = $request->validateForm([
                'search' => 'sometimes|nullable|string|max:255',
                'status' => 'sometimes|nullable|string|in:active,inactive,prospect',
                'branch_id' => 'sometimes|nullable|integer|exists:branches,id',
                'per_page' => 'sometimes|integer|min:1|max:100',
            ]);
            $query = Client::query()->with('branch:id,name');
            $user = $request->user();
            if ($user?->shouldLimitClientsToWorkAssignments()) {
                $query->whereAccessibleToEmployeeViaProjects($user);
            } elseif ($user?->shouldScopeQueriesToBranch()) {
                $query->where('branch_id', $user->branch_id);
            } elseif (array_key_exists('branch_id', $filters) && $filters['branch_id'] !== null) {
                $query->where('branch_id', (int) $filters['branch_id']);
            }
            if (! empty($filters['search'])) {
                $s = $filters['search'];
                $query->where(fn ($q) => $q->where('name', 'like', "%{$s}%")
                    ->orWhere('company', 'like', "%{$s}%")
                    ->orWhere('email', 'like', "%{$s}%"));
            }
            if (! empty($filters['status'])) {
                $query->where('status', $filters['status']);
            }
            $perPage = (int) ($filters['per_page'] ?? 15);
            $items = $query->orderByDesc('created_at')->paginate($perPage)->withQueryString();

            return response()->json($items);
        } catch (ValidationException $e) {
            throw $e;
        } catch (\Throwable $e) {
            Log::channel('single')->error('ClientApiController::index failed', [
                'message' => $e->getMessage(),
                'trace' => $e->getTraceAsString(),
            ]);

            return response()->json(['message' => 'Failed to load clients.'], 500);
        }
    }

    public function store(StoreClientRequest $request): JsonResponse
    {
        try {
            $this->authorize('create', Client::class);
        } catch (AuthorizationException $e) {
            return response()->json(['message' => 'Unauthorized'], 403);
        }

        $idemKey = IdempotencyService::key($request);
        if ($idemKey !== null) {
            $stored = IdempotencyService::getStoredResponse($idemKey);
            if ($stored !== null) {
                return response()->json(
                    json_decode($stored['body'], true),
                    $stored['status'],
                    $stored['headers'] ?? []
                )->header('X-Idempotency-Replayed', 'true');
            }
        }

        try {
            $client = DB::transaction(function () use ($request) {
                $data = $request->validated();
                if ($request->user()?->shouldScopeQueriesToBranch()) {
                    $data['branch_id'] = $request->user()->branch_id;
                }

                return Client::create($data);
            });
            $response = response()->json($client, 201);
            if ($idemKey !== null) {
                IdempotencyService::storeResponse($idemKey, [
                    'status' => 201,
                    'headers' => [],
                    'body' => $client->toJson(),
                ]);
            }

            return $response;
        } catch (ValidationException $e) {
            throw $e;
        } catch (\Throwable $e) {
            Log::channel('single')->error('ClientApiController::store failed', ['message' => $e->getMessage(), 'trace' => $e->getTraceAsString()]);

            return response()->json(['message' => 'Failed to create client.'], 500);
        }
    }

    public function show(Client $client): JsonResponse
    {
        try {
            $this->authorize('view', $client);
        } catch (AuthorizationException $e) {
            return response()->json(['message' => 'Unauthorized'], 403);
        }

        return response()->json($client);
    }

    public function update(UpdateClientRequest $request, Client $client): JsonResponse
    {
        try {
            $this->authorize('update', $client);
            DB::transaction(function () use ($request, $client): void {
                $data = $request->validated();
                if ($request->user()?->shouldScopeQueriesToBranch()) {
                    $data['branch_id'] = $request->user()->branch_id;
                }
                $client->update($data);
            });

            return response()->json($client->fresh());
        } catch (AuthorizationException $e) {
            return response()->json(['message' => 'Unauthorized'], 403);
        } catch (ValidationException $e) {
            throw $e;
        } catch (\Throwable $e) {
            Log::channel('single')->error('ClientApiController::update failed', ['message' => $e->getMessage(), 'client_id' => $client->id ?? null]);

            return response()->json(['message' => 'Failed to update client.'], 500);
        }
    }

    public function destroy(Client $client): JsonResponse
    {
        try {
            $this->authorize('delete', $client);
            DB::transaction(fn () => $client->delete());

            return response()->json(null, 204);
        } catch (AuthorizationException $e) {
            return response()->json(['message' => 'Unauthorized'], 403);
        } catch (ValidationException $e) {
            throw $e;
        } catch (\Throwable $e) {
            Log::channel('single')->error('ClientApiController::destroy failed', ['message' => $e->getMessage(), 'client_id' => $client->id ?? null]);

            return response()->json(['message' => 'Failed to delete client.'], 500);
        }
    }
}
