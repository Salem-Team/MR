<?php

namespace App\Http\Controllers;

use App\Models\Branch;
use App\Models\ClientFile;
use App\Models\Project;
use App\Models\SystemSetting;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;
use Inertia\Inertia;
use Inertia\Response;

class SystemSettingController extends Controller
{
    public function edit(): Response
    {
        $this->authorize('settings.system.view');

        $tablesReady = Schema::hasTable('system_settings');
        $setting = SystemSetting::instance();
        $perBranch = (bool) $setting->reset_file_numbering_per_branch;
        $year = (int) date('Y');

        $numberingPreview = [];
        if ($tablesReady && Schema::hasTable('branches')) {
            if ($perBranch) {
                $branches = Branch::query()
                    ->where('is_active', true)
                    ->orderBy('name')
                    ->get(['id', 'name', 'code']);

                foreach ($branches as $branch) {
                    $branchId = (int) $branch->id;
                    $numberingPreview[] = [
                        'branch_id' => $branchId,
                        'branch_name' => $branch->name,
                        'branch_code' => $branch->code,
                        'next_settlement' => ClientFile::allocateNextFileNumber($branchId, $year),
                        'next_project' => Project::allocateNextCode($year, $branchId),
                    ];
                }
            } else {
                $numberingPreview[] = [
                    'branch_id' => null,
                    'branch_name' => 'كل الفروع (تسلسل موحّد)',
                    'branch_code' => null,
                    'next_settlement' => ClientFile::allocateNextFileNumber(null, $year),
                    'next_project' => Project::allocateNextCode($year, null),
                ];
            }
        }

        return Inertia::render('SystemSettings/Index', [
            'setting' => [
                'reset_file_numbering_per_branch' => $perBranch,
            ],
            'canEdit' => request()->user()?->can('settings.system.edit') ?? false,
            'tablesReady' => $tablesReady,
            'numberingPreview' => $numberingPreview,
            'numberingYear' => $year,
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $this->authorize('settings.system.edit');

        if (! Schema::hasTable('system_settings')) {
            return back()->with('error', 'جدول إعدادات النظام غير موجود. نفّذ php artisan migrate ثم أعد المحاولة.');
        }

        // Normalize switch payloads (true/false, 1/0, "true"/"false", "") so Inertia/form posts stay reliable.
        $request->merge([
            'reset_file_numbering_per_branch' => $request->boolean('reset_file_numbering_per_branch'),
        ]);

        $validated = $request->validate([
            'reset_file_numbering_per_branch' => ['required', 'boolean'],
        ], [
            'reset_file_numbering_per_branch.required' => 'قيمة إعداد الترقيم مطلوبة.',
        ]);

        $setting = SystemSetting::instance();
        $setting->update([
            'reset_file_numbering_per_branch' => (bool) $validated['reset_file_numbering_per_branch'],
        ]);
        SystemSetting::forgetCache();

        return back()->with('success', 'تم حفظ إعدادات النظام بنجاح.');
    }
}
