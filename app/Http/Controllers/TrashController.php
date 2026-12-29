<?php

namespace App\Http\Controllers;

use App\Models;
use App\Services\AuditService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;

/**
 * سلة المحذوفات. المستندات المالية ليست هنا عمداً: حذفها يعكس قيودها، فاستعادتها تترك مستنداً بلا قيد.
 * والأصل كذلك: حذفه يعيد وحدته للمخزون.
 */
class TrashController extends Controller
{
    /** نوع => [الموديل، الاسم، عمود الاسم، صلاحية الحذف، السجل الأب إن وُجد] */
    private const TYPES = [
        'clients' => [Models\Client::class, 'العملاء', 'name', 'clients.delete', null],
        'projects' => [Models\Project::class, 'المشاريع', 'name', 'work.projects.delete', 'client'],
        'contracts' => [Models\Contract::class, 'العقود', 'subject', 'work.contracts.delete', 'client'],
        'tasks' => [Models\Task::class, 'المهام', 'name', 'work.tasks.delete', 'project'],
        'employees' => [Models\User::class, 'الموظفون', 'name', 'hr.employees.delete', null],
        'employee-documents' => [Models\EmployeeDocument::class, 'مستندات الموظفين', 'name', 'hr.employees.edit', 'employee'],
        'departments' => [Models\Department::class, 'الأقسام', 'name', 'hr.departments.delete', null],
        'designations' => [Models\Designation::class, 'المسميات الوظيفية', 'name', 'hr.designations.delete', null],
        'work-sites' => [Models\WorkSite::class, 'مواقع العمل', 'name', 'hr.employees.edit', null],
        'training' => [Models\TrainingCourse::class, 'الدورات التدريبية', 'title', 'hr.training.manage', null],
        'penalties' => [Models\Penalty::class, 'العقوبات', 'reason', 'hr.penalties.manage', 'user'],
        'kpis' => [Models\KPI::class, 'مؤشرات الأداء', 'name', 'kpis.delete', null],
        'branches' => [Models\Branch::class, 'الفروع', 'name', 'branches.delete', null],
        'warehouses' => [Models\Warehouse::class, 'المخازن', 'name', 'warehouses.main.delete', null],
        'items' => [Models\InventoryItem::class, 'الأصناف', 'name', 'warehouses.items.delete', 'warehouse'],
        'suppliers' => [Models\Supplier::class, 'الموردون', 'name', 'warehouses.suppliers.delete', null],
    ];

    public function index(Request $request): InertiaResponse
    {
        $allowed = array_filter(self::TYPES, fn (array $t) => $request->user()->can($t[3]));
        $types = collect($allowed)->map(fn (array $t, string $key) => ['value' => $key, 'title' => $t[1], 'count' => $t[0]::onlyTrashed()->count()])->values();
        $type = $request->query('type');
        if (! isset($allowed[$type])) {
            $type = ($types->firstWhere('count', '>', 0) ?? $types->first())['value'] ?? null;
        }

        return Inertia::render('System/Trash', [
            'types' => $types,
            'type' => $type,
            'rows' => $type ? $allowed[$type][0]::onlyTrashed()->latest('deleted_at')
                ->paginate($this->perPage($request, 20))->withQueryString()
                ->through(fn ($row) => [
                    'id' => $row->getKey(),
                    'name' => $row->{$allowed[$type][2]} ?: "#{$row->getKey()}",
                    'deleted_at' => $row->deleted_at->format('Y-m-d H:i'),
                ]) : null,
        ]);
    }

    public function restore(Request $request, string $type, int $id): RedirectResponse
    {
        abort_unless(isset(self::TYPES[$type]), 404);
        [$model, $label, $nameColumn, $permission, $parent] = self::TYPES[$type];
        $this->authorize($permission);
        $row = $model::onlyTrashed()->findOrFail($id);

        if ($parent && $row->{$parent}()->onlyTrashed()->exists()) {
            return back()->with('error', 'السجل المرتبط به «'.$row->{$parent}()->onlyTrashed()->value('name').'» محذوف، استعده أولاً');
        }
        $row->restore();
        AuditService::log($model, $id, 'restored', null, null, "استعادة من سلة المحذوفات ({$label}): {$row->{$nameColumn}}");

        return back()->with('success', 'تمت الاستعادة');
    }
}
