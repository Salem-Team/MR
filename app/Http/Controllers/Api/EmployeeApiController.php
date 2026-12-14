<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\JobTitleSync;
use App\Services\Security\RbacEscalationGuard;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

class EmployeeApiController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        try {
            $this->authorize('hr.employees.view');
            $filters = $request->validateForm([
                'search' => 'sometimes|nullable|string|max:255',
                'status' => 'sometimes|nullable|string|in:active,inactive,on_leave,terminated',
                'department_id' => 'sometimes|nullable|integer|exists:departments,id',
                'per_page' => 'sometimes|integer|min:1|max:100',
            ]);
            $query = User::whereHrEmployeesRoster()
                ->with(['department:id,name', 'designation:id,name,name_ar']);
            if (! empty($filters['search'])) {
                $s = $filters['search'];
                $query->where(fn ($q) => $q->where('name', 'like', "%{$s}%")
                    ->orWhere('email', 'like', "%{$s}%")
                    ->orWhere('employee_code', 'like', "%{$s}%"));
            }
            if (! empty($filters['status'])) {
                $query->where('status', $filters['status']);
            }
            if (array_key_exists('department_id', $filters) && $filters['department_id'] !== null) {
                $query->where('department_id', (int) $filters['department_id']);
            }
            $perPage = (int) ($filters['per_page'] ?? 15);
            $items = $query->latest()->paginate($perPage)->withQueryString();

            return response()->json($items);
        } catch (\Illuminate\Auth\Access\AuthorizationException $e) {
            return response()->json(['message' => 'Unauthorized'], 403);
        } catch (\Illuminate\Validation\ValidationException $e) {
            throw $e;
        } catch (\Throwable $e) {
            Log::channel('single')->error('EmployeeApiController::index failed', ['message' => $e->getMessage()]);

            return response()->json(['message' => 'Failed to load employees.'], 500);
        }
    }

    public function store(Request $request): JsonResponse
    {
        try {
            $this->authorize('hr.employees.create');
            $validated = $request->validateForm([
                'name' => 'required|string|max:255',
                'email' => 'required|email|unique:users,email',
                'password' => ['required', 'string', Password::defaults()],
                'employee_code' => 'nullable|string|max:50|unique:users,employee_code',
                'department_id' => 'nullable|exists:departments,id',
                'designation_id' => 'nullable|exists:designations,id',
                'phone' => 'nullable|string|max:50',
                'status' => 'nullable|in:active,inactive,on_leave,terminated',
            ]);
            $this->assertCanAssignDesignation($request, $validated);
            $validated['password'] = Hash::make($validated['password']);
            $validated['role'] = 'employee';
            $validated['status'] = $validated['status'] ?? 'active';
            $employee = User::createTrusted($validated);
            $employee->load(['department:id,name', 'designation:id,name,name_ar']);

            return response()->json($employee, 201);
        } catch (\Illuminate\Auth\Access\AuthorizationException $e) {
            return response()->json(['message' => 'Unauthorized'], 403);
        } catch (\Illuminate\Validation\ValidationException $e) {
            throw $e;
        } catch (\Throwable $e) {
            Log::channel('single')->error('EmployeeApiController::store failed', ['message' => $e->getMessage()]);

            return response()->json(['message' => 'Failed to create employee.'], 500);
        }
    }

    public function show(User $employee): JsonResponse
    {
        try {
            $this->authorize('hr.employees.view');
        } catch (\Illuminate\Auth\Access\AuthorizationException $e) {
            return response()->json(['message' => 'Unauthorized'], 403);
        }

        try {
            $employee->load(['department', 'designation']);
        } catch (\Throwable $e) {
            Log::channel('single')->error('EmployeeApiController::show load failed', ['message' => $e->getMessage()]);

            return response()->json(['message' => 'Failed to load employee.'], 500);
        }

        return response()->json($employee);
    }

    public function update(Request $request, User $employee): JsonResponse
    {
        try {
            $this->authorize('hr.employees.edit');
            $validated = $request->validateForm([
                'name' => 'sometimes|required|string|max:255',
                'email' => ['sometimes', 'email', 'max:255', Rule::unique('users', 'email')->ignore($employee->id)],
                'password' => ['nullable', 'string', Password::defaults()],
                'employee_code' => 'nullable|string|max:50|unique:users,employee_code,'.$employee->id,
                'department_id' => 'nullable|exists:departments,id',
                'designation_id' => 'nullable|exists:designations,id',
                'phone' => 'nullable|string|max:50',
                'status' => 'nullable|in:active,inactive,on_leave,terminated',
            ]);
            if (! empty($validated['password'] ?? null)) {
                $validated['password'] = Hash::make($validated['password']);
            } else {
                unset($validated['password']);
            }
            $this->assertCanAssignDesignation($request, $validated);
            $employee->update($validated);
            $employee->load(['department:id,name', 'designation:id,name,name_ar']);

            return response()->json($employee);
        } catch (\Illuminate\Auth\Access\AuthorizationException $e) {
            return response()->json(['message' => 'Unauthorized'], 403);
        } catch (\Illuminate\Validation\ValidationException $e) {
            throw $e;
        } catch (\Throwable $e) {
            Log::channel('single')->error('EmployeeApiController::update failed', ['message' => $e->getMessage()]);

            return response()->json(['message' => 'Failed to update employee.'], 500);
        }
    }

    public function destroy(User $employee): JsonResponse
    {
        try {
            $this->authorize('hr.employees.delete');
        } catch (\Illuminate\Auth\Access\AuthorizationException $e) {
            return response()->json(['message' => 'Unauthorized'], 403);
        }

        try {
            if ($employee->isPrimaryProtectedSuperadminEmail()) {
                return response()->json(['message' => 'لا يمكن حذف حساب المدير الأساسي للنظام (superadmin@admin.com).'], 422);
            }
            $employee->delete();
        } catch (\Throwable $e) {
            Log::channel('single')->error('EmployeeApiController::destroy failed', ['message' => $e->getMessage()]);

            return response()->json(['message' => 'Failed to delete employee.'], 500);
        }

        return response()->json(null, 204);
    }

    private function assertCanAssignDesignation(Request $request, array $validated): void
    {
        $role = JobTitleSync::roleFor($validated['designation_id'] ?? null);
        if ($role) {
            RbacEscalationGuard::assertCanAssignRole($request->user(), $role);
        }
    }
}
