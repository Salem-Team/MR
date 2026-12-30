<?php

namespace App\Http\Controllers\HR;

use App\Http\Controllers\Controller;
use App\Models\PayrollSchema;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;

class PayrollSchemaController extends Controller
{
    /**
     * قائمة قوالب المرتبات + إدارة كاملة.
     */
    public function index(): InertiaResponse
    {
        $this->authorize('hr.salaries.view_all');

        return Inertia::render('HR/PayrollSchema/Index', [
            'schemas' => $this->schemas(),
        ]);
    }

    public function schemas(): \Illuminate\Support\Collection
    {
        return PayrollSchema::query()
            ->orderByDesc('is_default')
            ->orderBy('name_ar')
            ->orderBy('name')
            ->get()
            ->map(fn (PayrollSchema $s) => [
                'id' => $s->id,
                'name' => $s->name,
                'name_ar' => $s->name_ar,
                'is_default' => (bool) $s->is_default,
                'late_deduction_type' => $s->late_deduction_type,
                'late_deduction_value' => (float) $s->late_deduction_value,
                'late_grace_minutes' => (int) ($s->late_grace_minutes ?? 0),
                'late_strict_mode' => (bool) ($s->late_strict_mode ?? false),
                'transport_allowance_default' => (float) $s->transport_allowance_default,
                'misconduct_deduction_default' => (float) $s->misconduct_deduction_default,
                'leave_deduction_daily_ratio' => (float) $s->leave_deduction_daily_ratio,
                'bonus_default' => (float) $s->bonus_default,
                'incentive_items' => $s->incentive_items ?? [],
                'users_count' => User::where('payroll_schema_id', $s->id)->count(),
            ]);
    }

    /**
     * إنشاء قالب جديد.
     */
    public function store(Request $request): RedirectResponse
    {
        $this->authorize('hr.salaries.view_all');
        $validated = $this->validatedPayload($request);
        $schema = new PayrollSchema($validated);
        if (! PayrollSchema::query()->exists()) {
            $schema->is_default = true;
        }
        $schema->save();

        if ($schema->is_default) {
            $this->clearOtherDefaults($schema);
        }

        return back()->with('success', 'تم إنشاء قالب المرتبات بنجاح.');
    }

    /**
     * تحديث قالب.
     */
    public function update(Request $request, PayrollSchema $payrollSchema): RedirectResponse
    {
        $this->authorize('hr.salaries.view_all');
        $validated = $this->validatedPayload($request);
        $payrollSchema->fill($validated);
        $payrollSchema->save();

        if ($payrollSchema->is_default) {
            $this->clearOtherDefaults($payrollSchema);
        }

        return back()->with('success', 'تم تحديث القالب بنجاح.');
    }

    /**
     * حذف قالب (لا يُحذف الافتراضي ولا آخر قالب).
     */
    public function destroy(PayrollSchema $payrollSchema): RedirectResponse
    {
        $this->authorize('hr.salaries.view_all');
        if (PayrollSchema::count() <= 1) {
            return back()->with('error', 'يجب الإبقاء على قالب مرتبات واحد على الأقل.');
        }
        if ($payrollSchema->is_default) {
            return back()->with('error', 'عيّن قالباً آخر كافتراضي أولاً، ثم احذف هذا القالب.');
        }
        User::where('payroll_schema_id', $payrollSchema->id)->update(['payroll_schema_id' => null]);
        $payrollSchema->delete();

        return back()->with('success', 'تم حذف القالب.');
    }

    /**
     * تعيين القالب الافتراضي للمستأجر الحالي.
     */
    public function setDefault(PayrollSchema $payrollSchema): RedirectResponse
    {
        $this->authorize('hr.salaries.view_all');
        PayrollSchema::query()->update(['is_default' => false]);
        $payrollSchema->is_default = true;
        $payrollSchema->save();

        return back()->with('success', 'تم تعيين القالب الافتراضي.');
    }

    /**
     * @return array<string, mixed>
     */
    /**
     * @return array<string, mixed>
     */
    protected function validatedPayload(Request $request): array
    {
        $rules = [
            'name' => 'required|string|max:120',
            'name_ar' => 'required|string|max:120',
            'is_default' => 'sometimes|boolean',
            'late_deduction_type' => 'required|in:per_occurrence,per_minute',
            'late_deduction_value' => 'required|numeric|min:0|max:99999.99',
            'late_grace_minutes' => 'nullable|integer|min:0|max:240',
            'late_strict_mode' => 'sometimes|boolean',
            'transport_allowance_default' => 'nullable|numeric|min:0|max:99999.99',
            'misconduct_deduction_default' => 'nullable|numeric|min:0|max:99999.99',
            'leave_deduction_daily_ratio' => 'nullable|numeric|min:0|max:1',
            'bonus_default' => 'nullable|numeric|min:0|max:99999.99',
            'incentive_items' => 'nullable|array',
            'incentive_items.*.label' => 'nullable|string|max:255',
            'incentive_items.*.amount' => 'nullable|numeric|min:0|max:99999.99',
        ];

        $validated = $request->validateForm($rules);
        $validated['transport_allowance_default'] = $validated['transport_allowance_default'] ?? 0;
        $validated['misconduct_deduction_default'] = $validated['misconduct_deduction_default'] ?? 0;
        $validated['leave_deduction_daily_ratio'] = $validated['leave_deduction_daily_ratio'] ?? round(1 / max(1, (int) \App\Models\ModuleSetting::get('hr.salary_day_divisor', 30)), 4);
        $validated['bonus_default'] = $validated['bonus_default'] ?? 0;
        $validated['late_grace_minutes'] = (int) ($validated['late_grace_minutes'] ?? 0);
        $validated['late_strict_mode'] = $request->boolean('late_strict_mode');
        $validated['is_default'] = $request->boolean('is_default');

        $items = [];
        foreach ($validated['incentive_items'] ?? [] as $row) {
            if (! is_array($row)) {
                continue;
            }
            $label = trim((string) ($row['label'] ?? ''));
            $amount = isset($row['amount']) ? (float) $row['amount'] : 0;
            if ($label !== '' && $amount > 0) {
                $items[] = ['label' => $label, 'amount' => $amount];
            }
        }
        $validated['incentive_items'] = $items;

        return $validated;
    }

    protected function clearOtherDefaults(PayrollSchema $keep): void
    {
        PayrollSchema::query()->where('id', '!=', $keep->id)->update(['is_default' => false]);
    }
}
