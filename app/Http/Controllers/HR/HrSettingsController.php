<?php

namespace App\Http\Controllers\HR;

use App\Http\Controllers\Controller;
use App\Http\Controllers\SystemSettingController;
use App\Models\AwardType;
use App\Models\Department;
use App\Models\Designation;
use App\Models\LeaveType;
use App\Models\MedicalInsurancePlan;
use App\Models\PenaltyType;
use App\Models\Shift;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * إعدادات الموارد البشرية داخل الموديول: صفحة واحدة بتبويبات.
 * الحفظ والحذف يمرّان على مسارات الشاشات الأصلية وصلاحياتها.
 */
class HrSettingsController extends Controller
{
    public function index(Request $request): Response
    {
        $user = $request->user();
        // نفس ما يفتحه hr.settings.manage في AuthServiceProvider على مسارات تلك الشاشات
        $manage = $user->hasPermission('hr.settings.manage');
        abort_unless($manage || $user->can('settings.system.view'), 403);
        // بدون تبويب: نفس صفحة قسم الموارد البشرية في إعدادات النظام، على رابط hr/settings
        if (! $request->hasAny(['category', 'section'])) {
            return app(SystemSettingController::class)->module('hr');
        }
        $can = fn (string $ability): bool => $manage || $user->can($ability);
        $crud = fn (string $prefix): array => [
            'view' => $can("$prefix.view"),
            'create' => $can("$prefix.create"),
            'edit' => $can("$prefix.edit"),
            'delete' => $user->can("$prefix.delete"), // الحذف لا يفتحه hr.settings.manage
        ];

        // مسارات أنواع الجزاءات لا يفتحها hr.settings.manage
        $penalties = $user->can('hr.penalties.view') && $user->can('hr.penalties.manage');

        $access = [
            'departments' => $crud('hr.departments'),
            'designations' => $crud('hr.designations'),
            'shifts' => $crud('hr.shifts'),
            'awardTypes' => ['view' => $can('hr.appreciations.view'), 'create' => $can('hr.appreciations.create'), 'edit' => $can('hr.appreciations.edit')],
            'penaltyTypes' => ['view' => $penalties, 'create' => $penalties, 'edit' => $penalties, 'delete' => $penalties],
            'system' => ['view' => $can('settings.system.view'), 'edit' => $can('settings.system.edit')],
            'workSites' => ['view' => $can('hr.employees.edit')],
            'payroll' => ['view' => $can('hr.salaries.view_all')],
            'recruitment' => ['view' => $user->can('hr.recruitment.view'), 'manage' => $user->can('hr.recruitment.manage')],
        ];

        $categories = array_keys(array_filter([
            'organization' => $access['departments']['view'] || $access['designations']['view'] || $access['awardTypes']['view'] || $penalties,
            'leaves' => true,
            'attendance' => true,
            'salaries' => true,
            'insurance' => true,
            'recruitment' => $access['recruitment']['view'],
        ]));
        $category = in_array($request->query('category'), $categories, true) ? $request->query('category') : $categories[0];

        $data = match ($category) {
            'organization' => [
                'departments' => $access['departments']['view'] ? Department::orderBy('name')->get() : [],
                'designations' => $access['designations']['view'] ? Designation::orderBy('name')->get() : [],
                'awardTypes' => $access['awardTypes']['view'] ? AwardType::orderBy('name_ar')->orderBy('name')->withCount('appreciations')->get() : [],
                'penaltyTypes' => $penalties ? PenaltyType::orderBy('id')->get() : [],
            ],
            'leaves' => ['leaveTypes' => $access['system']['view'] ? LeaveType::orderBy('id')->get() : []],
            'attendance' => [
                'shifts' => $access['shifts']['view'] ? Shift::orderBy('name')->get() : [],
                'workSites' => $access['workSites']['view'] ? app(WorkSiteController::class)->data() : null,
            ],
            'salaries' => ['schemas' => $access['payroll']['view'] ? app(PayrollSchemaController::class)->schemas() : []],
            'insurance' => ['plans' => $access['system']['view'] ? MedicalInsurancePlan::orderBy('name')->get() : []],
            'recruitment' => ['openings' => app(JobOpeningController::class)->data($request)],
        };

        return Inertia::render('HR/Settings', [
            'categories' => $categories,
            'category' => $category,
            'access' => $access,
            'data' => $data,
            'fields' => app(SystemSettingController::class)->moduleFields('hr'),
        ]);
    }
}
