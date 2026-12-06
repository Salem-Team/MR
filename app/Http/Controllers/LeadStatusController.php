<?php

namespace App\Http\Controllers;

use App\Models\Client;
use App\Models\LeadStatus;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** إدارة مراحل متابعة العملاء — تُفتح كنافذة من صفحة العملاء (لا صفحة مستقلة). */
class LeadStatusController extends Controller
{
    public function store(Request $request): RedirectResponse
    {
        LeadStatus::create($this->validated($request));

        return back()->with('success', 'تم إضافة المرحلة');
    }

    public function update(Request $request, LeadStatus $leadStatus): RedirectResponse
    {
        $data = $this->validated($request, $leadStatus);
        if ($leadStatus->is_default && ! $data['is_default']) {
            throw ValidationException::withMessages(['is_default' => 'يجب أن تبقى مرحلة افتراضية واحدة؛ عيّن مرحلة أخرى كافتراضية أولاً']);
        }
        $leadStatus->update($data);

        return back()->with('success', 'تم تحديث المرحلة');
    }

    public function destroy(LeadStatus $leadStatus): RedirectResponse
    {
        if ($leadStatus->is_default) {
            throw ValidationException::withMessages(['status' => 'لا يمكن حذف المرحلة الافتراضية']);
        }
        if (Client::withTrashed()->where('lead_status_id', $leadStatus->id)->exists()) {
            throw ValidationException::withMessages(['status' => 'لا يمكن حذف مرحلة مستخدمة في عملاء؛ يمكنك تعطيلها بدلاً من ذلك']);
        }
        $leadStatus->delete();

        return back()->with('success', 'تم حذف المرحلة');
    }

    private function validated(Request $request, ?LeadStatus $status = null): array
    {
        $tenantId = $status?->tenant_id ?? $request->user()->tenant_id;

        $data = $request->validate([
            'key' => [$status ? 'prohibited' : 'required', 'string', 'max:50', 'regex:/^[a-z0-9_]+$/',
                Rule::unique('lead_statuses', 'key')->where('tenant_id', $tenantId)],
            'name' => ['required', 'string', 'max:255'],
            'color' => ['nullable', 'string', 'max:30'],
            'sort_order' => ['required', 'integer', 'min:0'],
            'is_default' => ['required', 'boolean'],
            'is_active' => ['required', 'boolean'],
        ], [
            'key.unique' => 'المفتاح مستخدم بالفعل',
            'key.regex' => 'المفتاح أحرف إنجليزية صغيرة وأرقام و _ فقط',
            'name.required' => 'اسم المرحلة مطلوب',
        ]);
        if ($data['is_default'] && ! $data['is_active']) {
            throw ValidationException::withMessages(['is_active' => 'المرحلة الافتراضية يجب أن تكون مفعلة']);
        }

        return $data;
    }
}
