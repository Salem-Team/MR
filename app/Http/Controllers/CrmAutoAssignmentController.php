<?php

namespace App\Http\Controllers;

use App\Models\CrmAutoAssignment;
use App\Models\CrmTeam;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class CrmAutoAssignmentController extends Controller
{
    public function edit(Request $request): Response
    {
        $settings = CrmAutoAssignment::withoutGlobalScopes()->where('tenant_id', $request->user()->tenant_id)->first();

        $teams = CrmTeam::query()->orderBy('name')->get(['id', 'name', 'is_active']);

        return Inertia::render('SystemSettings/CrmAssignment', [
            'settings' => [
                'enabled' => (bool) $settings?->enabled,
                // الفريق المحذوف يظل محفوظًا هنا ويُفشل الحفظ بصمت
                'team_ids' => array_values(array_intersect($settings?->team_ids ?? [], $teams->modelKeys())),
                'user_ids' => $settings?->user_ids ?? [],
            ],
            'teams' => $teams,
            'users' => CrmTeamController::staff($request),
            'canEdit' => $request->user()->can('settings.system.edit'),
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $tenantId = $request->user()->tenant_id;
        $data = $request->validate([
            'enabled' => ['required', 'boolean'],
            'team_ids' => ['present', 'array'],
            'team_ids.*' => ['integer', Rule::exists('crm_teams', 'id')->where('tenant_id', $tenantId)],
            'user_ids' => ['present', 'array'],
            'user_ids.*' => ['integer', Rule::exists('users', 'id')->where('tenant_id', $tenantId)->whereNull('deleted_at')],
        ]);
        CrmAutoAssignment::withoutGlobalScopes()->firstOrNew(['tenant_id' => $tenantId])->fill($data)->save();

        return back()->with('success', 'تم حفظ إعدادات التوزيع التلقائي');
    }
}
