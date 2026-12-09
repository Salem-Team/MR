<?php

namespace App\Http\Controllers;

use App\Models\CrmOption;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/** إدارة قوائم العملاء (المصادر، أسباب الخسارة، ...). النوع مقيد على مستوى المسار. */
class CrmOptionController extends Controller
{
    public function index(string $type): Response
    {
        $this->authorize($this->ability($type, 'view'));

        return Inertia::render('SystemSettings/CrmOptions', [
            'type' => $type,
            'title' => CrmOption::TYPES[$type],
            'options' => CrmOption::query()->where('type', $type)->orderBy('sort_order')->orderBy('id')->get(['id', 'name', 'sort_order', 'is_active']),
            'canEdit' => request()->user()?->can($this->ability($type, 'edit')) ?? false,
            'tabs' => in_array($type, CrmOption::UNIT_TYPES, true)
                ? array_map(fn ($t) => ['type' => $t, 'title' => CrmOption::TYPES[$t]], CrmOption::UNIT_TYPES)
                : [],
        ]);
    }

    private function ability(string $type, string $action): string
    {
        return in_array($type, CrmOption::UNIT_TYPES, true) ? 'clients.manage_unit_options' : "settings.system.{$action}";
    }

    public function store(Request $request, string $type): RedirectResponse
    {
        $this->authorize($this->ability($type, 'edit'));
        CrmOption::create(['type' => $type] + $this->validated($request, $type));

        return back()->with('success', 'تمت الإضافة بنجاح');
    }

    public function update(Request $request, string $type, CrmOption $crmOption): RedirectResponse
    {
        $this->authorize($this->ability($type, 'edit'));
        abort_unless($crmOption->type === $type, 404);
        $data = $this->validated($request, $type, $crmOption);

        DB::transaction(function () use ($crmOption, $data) {
            // إعادة التسمية تنتقل إلى السجلات التي تخزن الاسم القديم
            if ($data['name'] !== $crmOption->name) {
                $crmOption->usageQuery()?->update([$crmOption->usageColumn() => $data['name']]);
            }
            $crmOption->update($data);
        });

        return back()->with('success', 'تم التحديث بنجاح');
    }

    public function destroy(string $type, CrmOption $crmOption): RedirectResponse
    {
        $this->authorize($this->ability($type, 'edit'));
        abort_unless($crmOption->type === $type, 404);
        if ($crmOption->usageQuery()?->exists()) {
            throw ValidationException::withMessages(['name' => 'لا يمكن حذف خيار مستخدم؛ يمكنك تعطيله بدلاً من ذلك']);
        }
        $crmOption->delete();

        return back()->with('success', 'تم الحذف بنجاح');
    }

    public function restoreDefaults(Request $request, string $type): RedirectResponse
    {
        $this->authorize($this->ability($type, 'edit'));
        CrmOption::restoreDefaults($type, $request->user()->tenant_id);

        return back()->with('success', 'تمت استعادة القيم الافتراضية');
    }

    private function validated(Request $request, string $type, ?CrmOption $option = null): array
    {
        $tenantId = $option?->tenant_id ?? $request->user()->tenant_id;

        return $request->validate([
            'name' => ['required', 'string', 'max:50',
                Rule::unique('crm_options', 'name')->where('tenant_id', $tenantId)->where('type', $type)->ignore($option?->id)],
            'sort_order' => ['required', 'integer', 'min:0', 'max:100000'],
            'is_active' => ['required', 'boolean'],
        ], [
            'name.required' => 'الاسم مطلوب',
            'name.unique' => 'هذا الاسم موجود بالفعل',
        ]);
    }
}
