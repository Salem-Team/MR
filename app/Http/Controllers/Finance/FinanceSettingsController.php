<?php

namespace App\Http\Controllers\Finance;

use App\Http\Controllers\Controller;
use App\Http\Controllers\SystemSettingController;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * إعدادات الحسابات داخل الموديول.
 * الحفظ يمرّ على مسار إعدادات النظام وصلاحياته.
 */
class FinanceSettingsController extends Controller
{
    public function index(Request $request, SystemSettingController $settings): Response
    {
        abort_unless($request->user()->can('settings.system.view'), 403);

        return Inertia::render('Finance/Settings', [
            'fields' => $settings->moduleFields('accounting'),
            'links' => $settings->moduleLinks('accounting'),
            'canEdit' => $request->user()->can('settings.system.edit'),
        ]);
    }
}
