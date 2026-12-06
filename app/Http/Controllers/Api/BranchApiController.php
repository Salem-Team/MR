<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Branch;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

class BranchApiController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        try {
            $this->authorize('branches.view');
            $filters = $request->validateForm([
                'search' => 'sometimes|nullable|string|max:255',
                'per_page' => 'sometimes|integer|min:1|max:100',
                'is_active' => 'sometimes|nullable|boolean',
            ]);
            $query = Branch::with('manager:id,name,email')->withCount(['users', 'clients']);
            $scopeId = $this->scopeBranchId($request);
            if ($scopeId !== null) {
                $query->whereKey($scopeId);
            }
            if (! empty($filters['search'])) {
                $s = $filters['search'];
                $query->where(fn ($q) => $q->where('name', 'like', "%{$s}%")
                    ->orWhere('code', 'like', "%{$s}%")
                    ->orWhere('address', 'like', "%{$s}%"));
            }
            if (array_key_exists('is_active', $filters) && $filters['is_active'] !== null) {
                $query->where('is_active', (bool) $filters['is_active']);
            }
            $perPage = (int) ($filters['per_page'] ?? 15);
            $items = $query->latest()->paginate($perPage)->withQueryString();

            return response()->json($items);
        } catch (AuthorizationException $e) {
            return response()->json(['message' => 'Unauthorized'], 403);
        } catch (ValidationException $e) {
            throw $e;
        } catch (\Throwable $e) {
            Log::channel('single')->error('BranchApiController::index failed', ['message' => $e->getMessage()]);

            return response()->json(['message' => 'Failed to load branches.'], 500);
        }
    }

    public function store(Request $request): JsonResponse
    {
        try {
            $this->authorize('branches.create');
            if ($this->scopeBranchId($request) !== null) {
                return response()->json(['message' => 'مدير الفرع يمكنه إدارة فرعه فقط.'], 403);
            }
            $validated = $request->validateForm([
                'name' => 'required|string|max:255',
                'code' => 'nullable|string|max:50|unique:branches,code',
                'description' => 'nullable|string',
                'address' => 'nullable|string|max:500',
                'phone' => 'nullable|string|max:50',
                'email' => 'nullable|email|max:255',
                'manager_name' => 'nullable|string|max:255',
                'manager_id' => 'nullable|exists:users,id',
                'is_active' => 'boolean',
                'notes' => 'nullable|string',
            ]);
            $branch = Branch::create($validated);
            $branch->load('manager:id,name,email');

            return response()->json($branch, 201);
        } catch (AuthorizationException $e) {
            return response()->json(['message' => 'Unauthorized'], 403);
        } catch (ValidationException $e) {
            throw $e;
        } catch (\Throwable $e) {
            Log::channel('single')->error('BranchApiController::store failed', ['message' => $e->getMessage()]);

            return response()->json(['message' => 'Failed to create branch.'], 500);
        }
    }

    public function show(Branch $branch): JsonResponse
    {
        try {
            $this->authorize('branches.view');
            $this->authorizeScopedBranchAccess(request(), $branch);
        } catch (AuthorizationException $e) {
            return response()->json(['message' => 'Unauthorized'], 403);
        }

        try {
            $branch->load(['manager', 'users:id,name,email,status,role', 'clients:id,branch_id,name,company,email,status', 'custodies'])
                ->loadCount(['users', 'custodies', 'clients']);
        } catch (\Throwable $e) {
            Log::channel('single')->error('BranchApiController::show load failed', ['message' => $e->getMessage()]);

            return response()->json(['message' => 'Failed to load branch.'], 500);
        }

        return response()->json($branch);
    }

    public function update(Request $request, Branch $branch): JsonResponse
    {
        try {
            $this->authorize('branches.edit');
            $this->authorizeScopedBranchAccess($request, $branch);
            $validated = $request->validateForm([
                'name' => 'sometimes|required|string|max:255',
                'code' => 'nullable|string|max:50|unique:branches,code,'.$branch->id,
                'description' => 'nullable|string',
                'address' => 'nullable|string|max:500',
                'phone' => 'nullable|string|max:50',
                'email' => 'nullable|email|max:255',
                'manager_name' => 'nullable|string|max:255',
                'manager_id' => 'nullable|exists:users,id',
                'is_active' => 'boolean',
                'notes' => 'nullable|string',
            ]);
            $branch->update($validated);
            $branch->load('manager:id,name,email');

            return response()->json($branch);
        } catch (AuthorizationException $e) {
            return response()->json(['message' => 'Unauthorized'], 403);
        } catch (ValidationException $e) {
            throw $e;
        } catch (\Throwable $e) {
            Log::channel('single')->error('BranchApiController::update failed', ['message' => $e->getMessage()]);

            return response()->json(['message' => 'Failed to update branch.'], 500);
        }
    }

    public function destroy(Branch $branch): JsonResponse
    {
        try {
            $this->authorize('branches.delete');
            $this->authorizeScopedBranchAccess(request(), $branch);
            if ((request()->user()?->shouldScopeQueriesToBranch() ?? false) === true) {
                return response()->json(['message' => 'مدير الفرع يمكنه إدارة فرعه فقط.'], 403);
            }
            if ($branch->users()->exists() || $branch->custodies()->exists() || $branch->clients()->exists()) {
                return response()->json([
                    'message' => 'لا يمكن حذف الفرع لأنه مرتبط ببيانات أخرى.',
                ], 422);
            }
            $branch->delete();

            return response()->json(null, 204);
        } catch (AuthorizationException $e) {
            return response()->json(['message' => 'Unauthorized'], 403);
        } catch (\Throwable $e) {
            Log::channel('single')->error('BranchApiController::destroy failed', ['message' => $e->getMessage()]);

            return response()->json(['message' => 'Failed to delete branch.'], 500);
        }
    }

    private function scopeBranchId(Request $request): ?int
    {
        $user = $request->user();
        if (! $user || ! $user->shouldScopeQueriesToBranch()) {
            return null;
        }

        return (int) $user->branch_id;
    }

    /**
     * @throws AuthorizationException
     */
    private function authorizeScopedBranchAccess(Request $request, Branch $branch): void
    {
        $scopeId = $this->scopeBranchId($request);
        if ($scopeId === null) {
            return;
        }
        if ((int) $branch->id !== $scopeId) {
            throw new AuthorizationException('لا يمكنك الوصول إلى فرع خارج نطاق صلاحياتك.');
        }
    }
}
