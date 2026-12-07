<?php

namespace App\Http\Controllers;

use App\Models\CrmTeam;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class CrmTeamController extends Controller
{
    public function index(Request $request): Response
    {
        return Inertia::render('SystemSettings/CrmTeams', [
            'teams' => CrmTeam::query()->with('leader:id,name', 'members:id,name')->orderBy('name')->get(),
            'users' => self::staff($request),
            'canEdit' => $request->user()->can('settings.system.edit'),
        ]);
    }

    /** موظفو المستأجر النشطون (بدون حسابات العملاء). */
    public static function staff(Request $request): Collection
    {
        return User::query()->where('tenant_id', $request->user()->tenant_id)->where('status', 'active')
            ->whereHrEmployeesRoster()->orderBy('name')->get(['id', 'name']);
    }

    public function store(Request $request): RedirectResponse
    {
        $this->save($request, new CrmTeam);

        return back()->with('success', 'تمت إضافة الفريق');
    }

    public function update(Request $request, CrmTeam $crmTeam): RedirectResponse
    {
        $this->save($request, $crmTeam);

        return back()->with('success', 'تم تحديث الفريق');
    }

    public function destroy(CrmTeam $crmTeam): RedirectResponse
    {
        $crmTeam->delete();

        return back()->with('success', 'تم حذف الفريق');
    }

    private function save(Request $request, CrmTeam $team): void
    {
        $user = Rule::exists('users', 'id')->where('tenant_id', $request->user()->tenant_id)->whereNull('deleted_at');
        $data = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'leader_id' => ['nullable', 'integer', $user],
            'is_active' => ['required', 'boolean'],
            'member_ids' => ['present', 'array'],
            'member_ids.*' => ['integer', 'distinct', $user],
        ], ['name.required' => 'اسم الفريق مطلوب']);

        DB::transaction(function () use ($team, $data) {
            $team->fill($data)->save();
            $team->members()->sync($data['member_ids']);
        });
    }
}
