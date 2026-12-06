<?php

namespace App\Http\Controllers\HR;

use App\Http\Controllers\Controller;
use App\Models\AwardType;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;

class AwardTypeController extends Controller
{
    public function index(): InertiaResponse
    {
        $this->authorize('hr.appreciations.view');

        $awardTypes = AwardType::query()
            ->orderBy('name_ar')
            ->orderBy('name')
            ->withCount('appreciations')
            ->get();

        return Inertia::render('HR/AwardTypes/Index', [
            'awardTypes' => $awardTypes,
            'can' => [
                'create' => auth()->user()?->can('hr.appreciations.create') ?? false,
                'edit' => auth()->user()?->can('hr.appreciations.edit') ?? false,
            ],
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $this->authorize('hr.appreciations.create');
        $data = $this->validatedAwardType($request);
        AwardType::create($data);

        return redirect()
            ->route('hr.award-types.index')
            ->with('success', 'تمت إضافة نوع التقدير.');
    }

    public function update(Request $request, AwardType $award_type): RedirectResponse
    {
        $this->authorize('hr.appreciations.edit');
        $data = $this->validatedAwardType($request);
        $award_type->update($data);

        return redirect()
            ->route('hr.award-types.index')
            ->with('success', 'تم تحديث نوع التقدير.');
    }

    public function destroy(AwardType $award_type): RedirectResponse
    {
        $this->authorize('hr.appreciations.edit');
        if ($award_type->appreciations()->exists()) {
            return redirect()
                ->route('hr.award-types.index')
                ->with('error', 'لا يمكن حذف النوع لأنه مرتبط بتقديرات مسجّلة.');
        }
        $award_type->delete();

        return redirect()
            ->route('hr.award-types.index')
            ->with('success', 'تم حذف نوع التقدير.');
    }

    /**
     * @return array<string, mixed>
     */
    private function validatedAwardType(Request $request): array
    {
        /** @var AwardType|null $awardType */
        $awardType = $request->route('award_type');
        $tenantId = (int) auth()->user()->tenant_id;

        $validated = $request->validateForm([
            'name' => [
                'required',
                'string',
                'max:255',
                Rule::unique('award_types', 'name')
                    ->where(fn ($q) => $q->where('tenant_id', $tenantId))
                    ->ignore($awardType?->id),
            ],
            'name_ar' => [
                'nullable',
                'string',
                'max:255',
                Rule::unique('award_types', 'name_ar')
                    ->where(fn ($q) => $q->where('tenant_id', $tenantId))
                    ->ignore($awardType?->id),
            ],
            'description' => ['nullable', 'string', 'max:2000'],
            'type' => ['required', 'string', 'in:recognition,monetary,gift,certificate,trophy,achievement,performance,incentive,bonus'],
            'default_amount' => ['nullable', 'numeric', 'min:0', 'max:999999.99'],
            'is_active' => ['nullable', 'boolean'],
        ], [
            'name.required' => 'الاسم بالإنجليزية (أو المعرف) مطلوب.',
            'name.unique' => 'هذا الاسم موجود بالفعل داخل نفس الشركة.',
            'name_ar.unique' => 'الاسم العربي موجود بالفعل داخل نفس الشركة.',
            'type.required' => 'تصنيف النوع مطلوب.',
        ]);

        $validated['name'] = trim((string) $validated['name']);
        $validated['name_ar'] = isset($validated['name_ar']) ? trim((string) $validated['name_ar']) : null;
        $validated['default_amount'] = $validated['default_amount'] ?? 0;
        $validated['is_active'] = $request->boolean('is_active', true);
        // Professional automatic icon/color by selected type (no manual icon entry needed).
        $validated['icon'] = AwardType::defaultIconForType($validated['type']);
        $validated['color'] = AwardType::defaultColorForType($validated['type']);

        return $validated;
    }
}
