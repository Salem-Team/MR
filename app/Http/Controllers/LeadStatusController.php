<?php

namespace App\Http\Controllers;

use App\Models\Client;
use App\Models\LeadPipeline;
use App\Models\LeadStatus;
use App\Models\LeadSubStatus;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/** إدارة مسارات ومراحل متابعة العملاء (صفحة الإعدادات ونافذة صفحة العملاء). */
class LeadStatusController extends Controller
{
    public function index(Request $request): Response
    {
        LeadPipeline::defaultFor($request->user()->tenant_id);

        return Inertia::render('SystemSettings/CrmStages', [
            'pipelines' => LeadPipeline::query()->orderByDesc('is_default')->orderBy('id')->get(['id', 'name', 'is_default']),
            'stages' => LeadStatus::ordered(LeadStatus::query()->withCount('clients')->with('subStatuses:id,lead_status_id,name')),
        ]);
    }

    public function reorder(Request $request): RedirectResponse
    {
        $ids = $request->validate(['ids' => ['required', 'array'], 'ids.*' => ['integer', 'distinct']])['ids'];
        DB::transaction(function () use ($ids) {
            foreach (array_values($ids) as $i => $id) {
                LeadStatus::query()->whereKey($id)->update(['sort_order' => $i + 1]);
            }
        });

        return back();
    }

    public function storePipeline(Request $request): RedirectResponse
    {
        LeadPipeline::create($this->validatedName($request));

        return back()->with('success', 'تم إضافة المسار');
    }

    public function updatePipeline(Request $request, LeadPipeline $leadPipeline): RedirectResponse
    {
        $leadPipeline->update($this->validatedName($request));

        return back()->with('success', 'تم تحديث المسار');
    }

    public function destroyPipeline(LeadPipeline $leadPipeline): RedirectResponse
    {
        if ($leadPipeline->is_default || $leadPipeline->stages()->withoutGlobalScopes()->exists()) {
            throw ValidationException::withMessages(['name' => 'لا يمكن حذف المسار الافتراضي أو مسار به مراحل']);
        }
        $leadPipeline->delete();

        return back()->with('success', 'تم حذف المسار');
    }

    public function storeSubStatus(Request $request, LeadStatus $leadStatus): RedirectResponse
    {
        $leadStatus->subStatuses()->create($this->validatedName($request) + ['tenant_id' => $leadStatus->tenant_id]);

        return back()->with('success', 'تم إضافة الحالة الفرعية');
    }

    public function updateSubStatus(Request $request, LeadSubStatus $leadSubStatus): RedirectResponse
    {
        $leadSubStatus->update($this->validatedName($request));

        return back()->with('success', 'تم تحديث الحالة الفرعية');
    }

    public function destroySubStatus(LeadSubStatus $leadSubStatus): RedirectResponse
    {
        if (Client::withoutGlobalScopes()->where('lead_sub_status_id', $leadSubStatus->id)->exists()) {
            throw ValidationException::withMessages(['name' => 'لا يمكن حذف حالة فرعية مستخدمة في عملاء']);
        }
        $leadSubStatus->delete();

        return back()->with('success', 'تم حذف الحالة الفرعية');
    }

    private function validatedName(Request $request): array
    {
        return $request->validate(['name' => ['required', 'string', 'max:100']], ['name.required' => 'الاسم مطلوب']);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validated($request);
        $data['key'] = ($data['key'] ?? null) ?: 'stage_'.Str::lower(Str::random(8));
        LeadStatus::create($data);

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
        if (in_array($leadStatus->key, LeadStatus::SYSTEM_KEYS, true)) {
            throw ValidationException::withMessages(['status' => 'مرحلة أساسية يعتمد عليها النظام ولا يمكن حذفها']);
        }
        $leadStatus->delete();

        return back()->with('success', 'تم حذف المرحلة');
    }

    private function validated(Request $request, ?LeadStatus $status = null): array
    {
        $tenantId = $status?->tenant_id ?? $request->user()->tenant_id;

        $data = $request->validate([
            'key' => [$status ? 'prohibited' : 'nullable', 'string', 'max:50', 'regex:/^[a-z0-9_]+$/',
                Rule::unique('lead_statuses', 'key')->where('tenant_id', $tenantId)],
            'name' => ['required', 'string', 'max:255'],
            'name_en' => ['required', 'string', 'max:255'],
            // أسماء ألوان السمة مقبولة للمراحل المزروعة
            'color' => ['required', 'string', 'regex:/^(#[0-9a-fA-F]{6}|primary|secondary|success|info|warning|error)$/'],
            'sort_order' => ['required', 'integer', 'min:0'],
            'is_default' => ['required', 'boolean'],
            'is_active' => ['required', 'boolean'],
            'probability' => ['required', 'integer', 'min:0', 'max:100'],
            'expected_days' => ['required', 'integer', 'min:0', 'max:3650'],
            'pipeline_id' => [$status ? 'prohibited' : 'nullable', 'integer', Rule::exists('lead_pipelines', 'id')->where('tenant_id', $tenantId)],
        ], [
            'key.unique' => 'المفتاح مستخدم بالفعل',
            'key.regex' => 'المفتاح أحرف إنجليزية صغيرة وأرقام و _ فقط',
            'name.required' => 'اسم المرحلة مطلوب',
            'name_en.required' => 'الاسم بالإنجليزية مطلوب',
            'color.required' => 'اللون مطلوب',
            'color.regex' => 'اللون بصيغة #RRGGBB',
            'probability.required' => 'الاحتمالية مطلوبة',
            'expected_days.required' => 'الأيام المتوقعة مطلوبة',
        ], ['probability' => 'الاحتمالية', 'expected_days' => 'الأيام المتوقعة']);
        if ($data['is_default'] && in_array($status?->key ?? $data['key'] ?? null, ['done', 'lost'], true)) {
            throw ValidationException::withMessages(['is_default' => 'مرحلة الإغلاق (مكتملة أو خسارة) لا تصلح كمرحلة افتراضية للعملاء الجدد']);
        }
        if ($data['is_default'] && ! $data['is_active']) {
            throw ValidationException::withMessages(['is_active' => 'المرحلة الافتراضية يجب أن تكون مفعلة']);
        }

        return $data;
    }
}
