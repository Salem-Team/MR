<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Contract;
use App\Services\Work\ContractLocationService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

class ContractApiController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        try {
            $this->authorize('work.contracts.view');
            $filters = $request->validateForm([
                'search' => 'sometimes|nullable|string|max:255',
                'status' => 'sometimes|nullable|string|in:draft,active,completed,cancelled,expired',
                'per_page' => 'sometimes|integer|min:1|max:100',
            ]);
            $query = Contract::with(['client:id,name,company']);
            if (! empty($filters['search'])) {
                $s = $filters['search'];
                $query->where(fn ($q) => $q->where('contract_number', 'like', "%{$s}%")
                    ->orWhere('subject', 'like', "%{$s}%"));
            }
            if (! empty($filters['status'])) {
                $query->where('status', $filters['status']);
            }
            $perPage = (int) ($filters['per_page'] ?? 15);
            $items = $query->latest()->paginate($perPage)->withQueryString();

            return response()->json($items);
        } catch (AuthorizationException $e) {
            return response()->json(['message' => 'Unauthorized'], 403);
        } catch (ValidationException $e) {
            throw $e;
        } catch (\Throwable $e) {
            Log::channel('single')->error('ContractApiController::index failed', ['message' => $e->getMessage()]);

            return response()->json(['message' => 'Failed to load contracts.'], 500);
        }
    }

    public function store(Request $request): JsonResponse
    {
        try {
            $this->authorize('work.contracts.create');
            if (auth()->user()?->role === 'client') {
                return response()->json(['message' => 'Unauthorized'], 403);
            }
            $locationService = app(ContractLocationService::class);
            $validated = $request->validateForm([
                'subject' => 'required|string|max:255',
                'title' => 'nullable|string|max:500',
                'location_link' => 'nullable|string|max:1000',
                ...$locationService->validationRules(),
                'client_id' => 'nullable|exists:clients,id',
                'party_type' => 'nullable|in:template,client,employee,other',
                'party_id' => 'nullable|integer',
                'party_name' => 'nullable|string|max:500',
                'type' => 'nullable|in:service,maintenance,consulting,support,other',
                'value' => 'nullable|numeric|min:0',
                'currency' => 'nullable|string|max:3',
                'start_date' => 'nullable|date',
                'end_date' => 'nullable|date',
                'status' => 'nullable|in:draft,active,completed,cancelled,expired',
                'description' => 'nullable|string',
                'terms' => 'nullable|string',
                'execution_type' => 'nullable|in:cost_plus,boq,lump_sum',
                'fee_percent' => 'nullable|numeric|min:0|max:100',
            ]);
            $validated = $locationService->normalize($validated);
            $validated['contract_number'] = $validated['contract_number'] ?? 'CNT-'.now()->format('Ymd').'-'.strtoupper(\Illuminate\Support\Str::random(6));
            $validated['type'] = $validated['type'] ?? 'other';
            $validated['currency'] = $validated['currency'] ?? 'EGP';
            $validated['status'] = $validated['status'] ?? 'draft';
            $validated['created_by'] = auth()->id();
            if (($validated['party_type'] ?? null) === 'client' && ! empty($validated['party_id'] ?? null)) {
                $validated['client_id'] = $validated['party_id'];
            }
            if (($validated['party_type'] ?? null) === 'employee' || ($validated['party_type'] ?? null) === 'other') {
                $validated['client_id'] = null;
                if (($validated['party_type'] ?? null) === 'other') {
                    $validated['party_id'] = null;
                }
            }
            if (($validated['party_type'] ?? null) === 'template') {
                $validated['client_id'] = null;
                $validated['party_id'] = null;
                $validated['party_name'] = null;
            }
            $contract = Contract::create($validated);
            $contract->load('client:id,name,company');

            return response()->json($contract, 201);
        } catch (AuthorizationException $e) {
            return response()->json(['message' => 'Unauthorized'], 403);
        } catch (ValidationException $e) {
            throw $e;
        } catch (\Throwable $e) {
            Log::channel('single')->error('ContractApiController::store failed', ['message' => $e->getMessage()]);

            return response()->json(['message' => 'Failed to create contract.'], 500);
        }
    }

    public function show(Contract $contract): JsonResponse
    {
        try {
            $this->authorize('work.contracts.view');
        } catch (AuthorizationException $e) {
            return response()->json(['message' => 'Unauthorized'], 403);
        }

        try {
            $contract->load(['client', 'attachments']);
        } catch (\Throwable $e) {
            Log::channel('single')->error('ContractApiController::show load failed', ['message' => $e->getMessage()]);

            return response()->json(['message' => 'Failed to load contract.'], 500);
        }

        return response()->json($contract);
    }

    public function update(Request $request, Contract $contract): JsonResponse
    {
        try {
            $this->authorize('work.contracts.edit');
            if (auth()->user()?->role === 'client') {
                return response()->json(['message' => 'Unauthorized'], 403);
            }
            $locationService = app(ContractLocationService::class);
            $validated = $request->validateForm([
                'subject' => 'sometimes|string|max:255',
                'title' => 'nullable|string|max:500',
                'location_link' => 'nullable|string|max:1000',
                ...$locationService->validationRules(),
                'client_id' => 'nullable|exists:clients,id',
                'party_type' => 'nullable|in:template,client,employee,other',
                'party_id' => 'nullable|integer',
                'party_name' => 'nullable|string|max:500',
                'type' => 'nullable|in:service,maintenance,consulting,support,other',
                'value' => 'nullable|numeric|min:0',
                'currency' => 'nullable|string|max:3',
                'start_date' => 'nullable|date',
                'end_date' => 'nullable|date',
                'status' => 'nullable|in:draft,active,completed,cancelled,expired',
                'description' => 'nullable|string',
                'terms' => 'nullable|string',
                'execution_type' => 'nullable|in:cost_plus,boq,lump_sum',
                'fee_percent' => 'nullable|numeric|min:0|max:100',
            ]);

            // تحديث جزئي: لا نلمس الموقع إلا إذا أُرسل مصدره صراحةً
            if ($request->hasAny(['location_type', 'location_id'])) {
                $validated = $locationService->normalize($validated);
            }

            if (array_key_exists('party_type', $validated)) {
                $partyType = $validated['party_type'];
                validate_array(
                    $validated,
                    match ($partyType) {
                        'client' => ['party_id' => 'required|exists:clients,id'],
                        'employee' => ['party_id' => 'required|exists:users,id'],
                        'other' => ['party_name' => 'required|string|max:500'],
                        'template' => [],
                        default => [],
                    },
                );

                if ($partyType === 'client' && ! empty($validated['party_id'])) {
                    $validated['client_id'] = $validated['party_id'];
                } elseif ($partyType === 'employee') {
                    $validated['client_id'] = null;
                } elseif ($partyType === 'other') {
                    $validated['client_id'] = null;
                    $validated['party_id'] = null;
                } elseif ($partyType === 'template') {
                    $validated['client_id'] = null;
                    $validated['party_id'] = null;
                    $validated['party_name'] = null;
                }
            }

            $contract->update($validated);
            $contract->load('client:id,name,company');

            return response()->json($contract);
        } catch (AuthorizationException $e) {
            return response()->json(['message' => 'Unauthorized'], 403);
        } catch (ValidationException $e) {
            throw $e;
        } catch (\Throwable $e) {
            Log::channel('single')->error('ContractApiController::update failed', ['message' => $e->getMessage()]);

            return response()->json(['message' => 'Failed to update contract.'], 500);
        }
    }

    public function destroy(Contract $contract): JsonResponse
    {
        try {
            $this->authorize('work.contracts.delete');
            $contract->delete();

            return response()->json(null, 204);
        } catch (AuthorizationException $e) {
            return response()->json(['message' => 'Unauthorized'], 403);
        } catch (\Illuminate\Validation\ValidationException $e) {
            throw $e;
        } catch (\Throwable $e) {
            Log::channel('single')->error('ContractApiController::destroy failed', ['message' => $e->getMessage()]);

            return response()->json(['message' => 'Failed to delete contract.'], 500);
        }
    }
}
