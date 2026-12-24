<?php

declare(strict_types=1);

namespace App\Http\Controllers\Platform;

use App\Http\Controllers\Controller;
use App\Models\Platform\PlatformTenant;
use App\Support\Platform\PlatformSettings;
use App\Support\Platform\Tenancy;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class SettingsController extends Controller
{
    public function edit(PlatformSettings $settings): Response
    {
        return Inertia::render('Platform/Settings', [
            'settings' => $settings->all(),
            'modules' => TenantController::moduleOptions(),
            // how many companies a longer or shorter grace period opens or closes is counted in the page, before saving
            'endDates' => PlatformTenant::query()->where('status', 'active')->whereNotNull('ends_at')->get()
                ->map(fn (PlatformTenant $t) => ['name' => $t->name, 'days_left' => $t->daysLeft()]),
        ]);
    }

    public function update(Request $request, PlatformSettings $settings): RedirectResponse
    {
        $data = $request->validate([
            'grace_days' => ['required', 'integer', 'between:0,60'],
            'warn_days' => ['required', 'integer', 'between:1,90'],
            'notify_tenants' => ['required', 'boolean'],
            'support_phone' => ['nullable', 'string', 'max:30', 'regex:/^\+?[0-9][0-9 \-]{5,}$/D'],
            'support_email' => ['nullable', 'email', 'max:190'],
            'expired_message' => ['nullable', 'string', 'max:300'],
            'suspended_message' => ['nullable', 'string', 'max:300'],
            'default_plan' => ['required', Rule::in(PlatformTenant::PLANS)],
            'default_months' => ['exclude_unless:default_plan,custom', 'required', 'integer', 'between:1,120'],
            'default_modules' => ['required', 'array', 'min:1'],
            'default_modules.*' => ['string', Rule::in(array_keys(config('platform.modules')))],
        ], [
            'grace_days.*' => 'اكتب رقماً من 0 إلى 60.',
            'warn_days.*' => 'اكتب رقماً من 1 إلى 90.',
            'notify_tenants.*' => 'اختر تشغيل التنبيه أو إيقافه.',
            'default_plan.*' => 'اختر نوع الاشتراك.',
            'support_phone.regex' => 'اكتب رقم هاتف صحيح، مثل ‎+201000000000.',
            'support_email.email' => 'اكتب بريداً إلكترونياً صحيحاً.',
            '*_message.max' => 'الرسالة أطول من 300 حرف.',
            'default_months.*' => 'حدد عدد الشهور من 1 إلى 120.',
            'default_modules.required' => 'اختر موديولاً واحداً على الأقل.',
        ]);

        $settings->save([
            ...$data,
            'grace_days' => (int) $data['grace_days'],
            'warn_days' => (int) $data['warn_days'],
            'notify_tenants' => (bool) $data['notify_tenants'],
            'default_months' => $data['default_plan'] === 'custom' ? (int) $data['default_months'] : null,
            'default_modules' => Tenancy::withRequired($data['default_modules']),
        ]);

        return back()->with('success', 'تم حفظ الإعدادات، وتسري الآن على كل المستأجرين.');
    }
}
