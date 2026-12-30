<?php

namespace App\Http\Controllers\HR;

use App\Http\Controllers\Controller;
use App\Models\LeaveBalance;
use App\Models\LeaveType;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

/** أنواع الإجازات من شاشة إعدادات الموارد البشرية: لا حذف، التعطيل يكفي لأن الطلبات والأرصدة مرتبطة بالنوع */
class LeaveTypeController extends Controller
{
    public function index(Request $request): Response
    {
        return Inertia::render('SystemSettings/LeaveTypes', [
            'types' => LeaveType::query()->orderBy('id')
                ->get(['id', 'name', 'name_ar', 'max_days_per_year', 'is_paid', 'requires_attachment', 'is_active']),
            'canEdit' => $request->user()->can('settings.system.edit'),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validated($request);
        LeaveType::create($data + ['name' => $data['name_ar']]);

        return back()->with('success', 'تمت إضافة نوع الإجازة.');
    }

    public function update(Request $request, LeaveType $leaveType): RedirectResponse
    {
        $data = $this->validated($request);

        DB::transaction(function () use ($leaveType, $data) {
            $delta = $data['max_days_per_year'] - $leaveType->max_days_per_year;
            $leaveType->update($data);

            // الفرق فقط: المستخدم والمُرحَّل وأي تعديل فردي على الرصيد تبقى كما هي
            if ($delta !== 0) {
                LeaveBalance::where('leave_type_id', $leaveType->id)
                    ->where('year', '>=', now()->year)
                    ->incrementEach(['total_allocated' => $delta, 'remaining' => $delta]);
            }
        });

        return back()->with('success', 'تم حفظ نوع الإجازة.');
    }

    private function validated(Request $request): array
    {
        return $request->validate([
            'name_ar' => ['required', 'string', 'max:100'],
            'max_days_per_year' => ['required', 'integer', 'min:0', 'max:365'],
            'is_paid' => ['required', 'boolean'],
            'requires_attachment' => ['required', 'boolean'],
            'is_active' => ['required', 'boolean'],
        ], [], ['name_ar' => 'اسم النوع', 'max_days_per_year' => 'عدد الأيام في السنة']);
    }
}
