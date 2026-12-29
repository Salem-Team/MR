<?php

declare(strict_types=1);

namespace App\Services\Export;

use App\Models\Attendance;
use App\Models\Branch;
use App\Models\Client;
use App\Models\Contract;
use App\Models\Department;
use App\Models\Designation;
use App\Models\Finance\Invoice;
use App\Models\Leave;
use App\Models\Project;
use App\Models\Salary;
use App\Models\Shift;
use App\Models\Task;
use App\Models\Timesheet;
use App\Models\User;

/**
 * Shared row/column resolution for structured list exports (PDF, CSV, XLSX, print).
 */
class StructuredListExportService
{
    /** @var array<string, mixed> */
    protected array $params = [];

    protected int $userId = 0;

    /**
     * @return array{0:string,1:string}
     */
    private function safeTaskSortParams(): array
    {
        $allowed = [
            'id' => 'id',
            'code' => 'id',
            'name' => 'name',
            'project' => 'project_id',
            'project_id' => 'project_id',
            'priority' => 'priority',
            'status' => 'status',
            'progress' => 'progress',
            'due_date' => 'due_date',
            'start_date' => 'start_date',
            'created_at' => 'created_at',
            'updated_at' => 'updated_at',
        ];

        $requestedSort = (string) ($this->params['sort'] ?? 'created_at');
        $requestedDirection = strtolower((string) ($this->params['direction'] ?? 'desc'));

        $sortField = $allowed[$requestedSort] ?? 'created_at';
        $sortDirection = in_array($requestedDirection, ['asc', 'desc'], true) ? $requestedDirection : 'desc';

        return [$sortField, $sortDirection];
    }

    /**
     * @return array{title: string, columns: array, rows: array, filters: array, filename: string}|null
     */
    public function resolve(string $kind, array $params, int $userId): ?array
    {
        $this->params = $params;
        $this->userId = $userId;
        $maxRows = max(
            100,
            (int) config('export.structured_list_max_rows', 5000)
        );

        $result = match ($kind) {
            'designations' => $this->getDesignationsData($maxRows),
            'branches' => $this->getBranchesData($maxRows),
            'departments' => $this->getDepartmentsData($maxRows),
            'employees' => $this->getEmployeesData($maxRows),
            'shifts' => $this->getShiftsData($maxRows),
            'leaves' => $this->getLeavesData($maxRows),
            'projects' => $this->getProjectsData($maxRows),
            'tasks' => $this->getTasksData($maxRows),
            'contracts' => $this->getContractsData($maxRows),
            'timesheets' => $this->getTimesheetsData($maxRows),
            'attendance' => $this->getAttendanceData($maxRows),
            'salaries' => $this->getSalariesData($maxRows),
            'salaries_inventory' => $this->getSalariesInventoryData($maxRows),
            'clients' => $this->getClientsData($maxRows),
            'invoices' => $this->getInvoicesData($maxRows),
            default => null,
        };

        if ($result === null) {
            return null;
        }

        return $this->normalizeExportPayload($result);
    }

    /**
     * @param  array{title: string, columns: array, rows: array, filters: array, filename: string}  $payload
     * @return array{title: string, columns: array, rows: array, filters: array, filename: string}
     */
    private function normalizeExportPayload(array $payload): array
    {
        $payload['rows'] = system_format_payload_dates($payload['rows']);
        $payload['filters'] = system_format_payload_dates($payload['filters']);

        return $payload;
    }

    private function getDesignationsData(int $limit): array
    {
        $query = Designation::query()->with('parent')->withCount('employees');

        if (! empty($this->params['search'])) {
            $search = $this->params['search'];
            $query->where(function ($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                    ->orWhere('name_ar', 'like', "%{$search}%");
            });
        }
        if (! empty($this->params['level'])) {
            $query->where('level', $this->params['level']);
        }
        if (isset($this->params['is_active'])) {
            if ($this->params['is_active'] === '1') {
                $query->where('is_active', true);
            } elseif ($this->params['is_active'] === '0') {
                $query->where('is_active', false);
            }
        }

        $designations = $query->latest()->limit($limit)->get();

        $headers = [
            'ID',
            'الاسم',
            'الاسم بالعربية',
            'المستوى',
            'المسمى الأعلى',
            'الحد الأدنى للراتب',
            'الحد الأعلى للراتب',
            'نشط',
            'عدد الموظفين',
            'تاريخ الإنشاء',
        ];

        $rows = $designations->map(function (Designation $d) {
            return [
                $d->id,
                $d->name,
                $d->name_ar,
                $d->level,
                $d->parent?->name,
                $d->min_salary,
                $d->max_salary,
                $d->is_active ? 'نعم' : 'لا',
                $d->employees_count ?? 0,
                $d->created_at?->format('Y-m-d H:i'),
            ];
        })->all();

        return [
            'title' => 'تقرير المسميات الوظيفية',
            'columns' => $headers,
            'rows' => $rows,
            'filters' => $this->params,
            'filename' => 'designations_'.now()->format('Y-m-d_H-i-s').'.pdf',
        ];
    }

    private function getBranchesData(int $limit): array
    {
        $query = Branch::with('manager')->withCount(['users', 'custodies']);
        $actor = User::query()->find($this->userId);
        if ($actor && $actor->shouldScopeQueriesToBranch()) {
            $query->whereKey((int) $actor->branch_id);
        }

        if (! empty($this->params['search'])) {
            $search = $this->params['search'];
            $query->where(function ($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                    ->orWhere('code', 'like', "%{$search}%")
                    ->orWhere('address', 'like', "%{$search}%");
            });
        }
        if (isset($this->params['is_active'])) {
            $query->where('is_active', $this->params['is_active'] === '1');
        }

        $branches = $query->latest()->limit($limit)->get();

        $headers = [
            'ID',
            'الاسم',
            'الكود',
            'الوصف',
            'العنوان',
            'الهاتف',
            'البريد الإلكتروني',
            'المدير',
            'نشط',
            'الموظفين',
            'العهد',
            'ملاحظات',
            'تاريخ الإنشاء',
        ];

        $rows = $branches->map(function (Branch $b) {
            return [
                $b->id,
                $b->name,
                $b->code,
                $b->description,
                $b->address,
                $b->phone,
                $b->email,
                $b->manager?->name ?? $b->manager_name,
                $b->is_active ? 'نعم' : 'لا',
                $b->users_count ?? 0,
                $b->custodies_count ?? 0,
                $b->notes,
                $b->created_at?->format('Y-m-d H:i'),
            ];
        })->all();

        return [
            'title' => 'تقرير الفروع',
            'columns' => $headers,
            'rows' => $rows,
            'filters' => $this->params,
            'filename' => 'branches_'.now()->format('Y-m-d_H-i-s').'.pdf',
        ];
    }

    private function getDepartmentsData(int $limit): array
    {
        $query = Department::query()->withCount('users');

        if (! empty($this->params['search'])) {
            $search = $this->params['search'];
            $query->where(function ($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                    ->orWhere('code', 'like', "%{$search}%");
            });
        }
        if (isset($this->params['is_active'])) {
            $query->where('is_active', $this->params['is_active'] === '1');
        }

        $departments = $query->latest()->limit($limit)->get();

        $headers = [
            'ID',
            'الاسم',
            'الكود',
            'الوصف',
            'نشط',
            'عدد الموظفين',
            'اللون',
            'الأيقونة',
            'تاريخ الإنشاء',
        ];

        $rows = $departments->map(function (Department $d) {
            return [
                $d->id,
                $d->name,
                $d->code,
                $d->description,
                $d->is_active ? 'نعم' : 'لا',
                $d->users_count ?? 0,
                $d->color,
                $d->icon,
                $d->created_at?->format('Y-m-d H:i'),
            ];
        })->all();

        return [
            'title' => 'تقرير الأقسام',
            'columns' => $headers,
            'rows' => $rows,
            'filters' => $this->params,
            'filename' => 'departments_'.now()->format('Y-m-d_H-i-s').'.pdf',
        ];
    }

    private function getEmployeesData(int $limit): array
    {
        $query = User::whereHrEmployeesRoster()
            ->with(['department', 'designation', 'branch']);

        $actor = User::query()->find($this->userId);
        if ($actor && $actor->shouldScopeQueriesToBranch()) {
            $query->where('branch_id', $actor->branch_id);
        }

        if (! empty($this->params['search'])) {
            $search = $this->params['search'];
            $query->where(function ($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                    ->orWhere('email', 'like', "%{$search}%")
                    ->orWhere('employee_code', 'like', "%{$search}%");
            });
        }
        if (! empty($this->params['status'])) {
            $query->where('status', $this->params['status']);
        }
        if (! empty($this->params['department_id'])) {
            $query->where('department_id', (int) $this->params['department_id']);
        }
        if (($actor?->shouldScopeQueriesToBranch() ?? false) === false && ! empty($this->params['branch_id'])) {
            $query->where('branch_id', (int) $this->params['branch_id']);
        }

        $employees = $query->latest()->limit($limit)->get();

        $headers = [
            'ID',
            'الكود الوظيفي',
            'الاسم',
            'البريد الإلكتروني',
            'الهاتف',
            'الدور',
            'القسم',
            'المسمى الوظيفي',
            'الفرع',
            'نوع التوظيف',
            'الراتب',
            'نظام القبض',
            'الحالة',
            'تاريخ الالتحاق',
            'تاريخ الميلاد',
            'تاريخ الانتهاء',
            'العنوان',
            'اسم جهة اتصال الطوارئ',
            'هاتف جهة اتصال الطوارئ',
            'تاريخ الإنشاء',
        ];

        $rows = $employees->map(function (User $employee) use ($actor) {
            return [
                $employee->id,
                $employee->employee_code,
                $employee->name,
                $employee->email,
                $employee->phone,
                $employee->role,
                $employee->department?->name,
                $employee->designation?->name_ar ?? $employee->designation?->name,
                $employee->branch?->name,
                $employee->employment_type,
                $actor?->canSeeSalaryOf($employee) ? $employee->salary : null,
                ['daily' => 'باليومية', 'hourly' => 'بالساعة'][$employee->pay_type] ?? 'شهري',
                $employee->status,
                $employee->joining_date?->format('Y-m-d'),
                $employee->date_of_birth?->format('Y-m-d'),
                $employee->termination_date?->format('Y-m-d'),
                $employee->address,
                $employee->emergency_contact_name,
                $employee->emergency_contact_phone,
                $employee->created_at?->format('Y-m-d H:i'),
            ];
        })->all();

        return [
            'title' => 'تقرير الموظفين',
            'columns' => $headers,
            'rows' => $rows,
            'filters' => $this->params,
            'filename' => 'employees_'.now()->format('Y-m-d_H-i-s').'.pdf',
        ];
    }

    private function getShiftsData(int $limit): array
    {
        $query = Shift::query()->withCount('activeEmployees');

        if (! empty($this->params['search'])) {
            $search = $this->params['search'];
            $query->where(function ($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                    ->orWhere('name_ar', 'like', "%{$search}%");
            });
        }
        if (! empty($this->params['shift_type'])) {
            $query->where('shift_type', $this->params['shift_type']);
        }
        if (isset($this->params['is_active'])) {
            $query->where('is_active', $this->params['is_active'] === 'true');
        }

        $shifts = $query->latest()->limit($limit)->get();

        $headers = [
            'ID',
            'الاسم',
            'الاسم بالعربية',
            'نوع الوردية',
            'وقت البداية',
            'وقت النهاية',
            'مدة الوردية (دقيقة)',
            'وقت بداية الاستراحة',
            'وقت نهاية الاستراحة',
            'مدة الاستراحة (دقيقة)',
            'أيام العمل',
            'نشط',
            'عدد الموظفين النشطين',
            'اللون',
            'الوصف',
            'تاريخ الإنشاء',
        ];

        $rows = $shifts->map(function (Shift $s) {
            $workingDays = is_array($s->working_days) ? implode('، ', $s->working_days) : '';

            return [
                $s->id,
                $s->name,
                $s->name_ar,
                $s->shift_type,
                $s->start_time,
                $s->end_time,
                $s->duration_minutes,
                $s->break_start_time,
                $s->break_end_time,
                $s->break_duration_minutes,
                $workingDays,
                $s->is_active ? 'نعم' : 'لا',
                $s->active_employees_count ?? 0,
                $s->color,
                $s->description,
                $s->created_at?->format('Y-m-d H:i'),
            ];
        })->all();

        return [
            'title' => 'تقرير الورديات',
            'columns' => $headers,
            'rows' => $rows,
            'filters' => $this->params,
            'filename' => 'shifts_'.now()->format('Y-m-d_H-i-s').'.pdf',
        ];
    }

    private function getLeavesData(int $limit): array
    {
        $query = Leave::with(['user', 'leaveType', 'approver']);

        if (isset($this->params['user_id'])) {
            $query->where('user_id', (int) $this->params['user_id']);
        }
        if (! empty($this->params['status'])) {
            $query->where('status', $this->params['status']);
        }
        if (! empty($this->params['leave_type_id'])) {
            $query->where('leave_type_id', (int) $this->params['leave_type_id']);
        }
        if (! empty($this->params['start_date'])) {
            $query->where('start_date', '>=', $this->params['start_date']);
        }
        if (! empty($this->params['end_date'])) {
            $query->where('end_date', '<=', $this->params['end_date']);
        }
        if (! empty($this->params['date_from']) && ! empty($this->params['date_to'])) {
            $query->inDateRange($this->params['date_from'], $this->params['date_to']);
        }

        $leaves = $query->orderBy('created_at', 'desc')->limit($limit)->get();

        $headers = [
            'ID',
            'الموظف',
            'كود الموظف',
            'نوع الإجازة',
            'من تاريخ',
            'إلى تاريخ',
            'عدد الأيام',
            'مدفوعة',
            'الحالة',
            'السبب',
            'الموافق',
            'تاريخ الإنشاء',
        ];

        $rows = $leaves->map(function (Leave $l) {
            return [
                $l->id,
                $l->user?->name,
                $l->user?->employee_code,
                $l->leaveType?->name_ar ?? $l->leaveType?->name,
                $l->start_date?->format('Y-m-d'),
                $l->end_date?->format('Y-m-d'),
                $l->total_days,
                $l->is_paid ? 'نعم' : 'لا',
                $l->status,
                $l->reason,
                $l->approver?->name,
                $l->created_at?->format('Y-m-d H:i'),
            ];
        })->all();

        return [
            'title' => 'تقرير الإجازات',
            'columns' => $headers,
            'rows' => $rows,
            'filters' => $this->params,
            'filename' => 'leaves_'.now()->format('Y-m-d_H-i-s').'.pdf',
        ];
    }

    /** «تصدير المحدد»: ids=1,2,3 يضيّق النتيجة ولا يوسّع ما يراه المستخدم. */
    private function onlySelected($query): void
    {
        // '0' ليست فارغة: تحديد لا يطابق شيئاً يصدّر لا شيء لا كل شيء
        if (filled($this->params['ids'] ?? null)) {
            $query->whereKey(array_map('intval', explode(',', (string) $this->params['ids'])));
        }
    }

    private function getProjectsData(int $limit): array
    {
        $user = User::find($this->userId);
        if (! $user) {
            return ['title' => 'تقرير المشاريع', 'columns' => [], 'rows' => [], 'filters' => $this->params, 'filename' => 'projects_'.now()->format('Y-m-d_H-i-s').'.pdf'];
        }

        $query = Project::with(['client.branch:id,name', 'client', 'projectManager', 'teamMembers'])
            ->withCount([
                'tasks as tasks_count' => fn ($q) => $q->where('status', '!=', 'cancelled'),
                'tasks as completed_tasks_count' => fn ($q) => $q->where('status', 'completed'),
                'attachments as attachments_count',
            ]);

        if ($user->role === 'client') {
            $clientId = $user->resolveLinkedClientId();
            if (! $clientId) {
                $query->whereRaw('1 = 0');
            } else {
                $query->where('client_id', $clientId);
            }
        } elseif ($user->hasRestrictedWorkDataScope()) {
            $query->where(function ($q) use ($user) {
                $q->where('project_manager_id', $user->id)
                    ->orWhereHas('teamMembers', fn ($q2) => $q2->where('user_id', $user->id));
            });
        }

        if (! empty($this->params['search'])) {
            $search = $this->params['search'];
            $query->where(function ($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                    ->orWhere('code', 'like', "%{$search}%")
                    ->orWhere('government_entity', 'like', "%{$search}%")
                    ->orWhere('city', 'like', "%{$search}%")
                    ->orWhereHas('client', fn ($q2) => $q2->where('name', 'like', "%{$search}%")->orWhere('company', 'like', "%{$search}%"));
            });
        }
        if (! empty($this->params['status'])) {
            $query->byStatus($this->params['status']);
        }
        if (! empty($this->params['government_entity'])) {
            $ge = trim((string) $this->params['government_entity']);
            if ($ge !== '') {
                $query->where('government_entity', 'like', '%'.$ge.'%');
            }
        }
        if (! empty($this->params['city'])) {
            $city = trim((string) $this->params['city']);
            if ($city !== '') {
                $query->where('city', 'like', '%'.$city.'%');
            }
        }
        if (! empty($this->params['branch_id']) && (int) $this->params['branch_id'] > 0) {
            $query->whereHas('client', fn ($q) => $q->where('branch_id', (int) $this->params['branch_id']));
        }

        $sortField = $this->params['sort_by'] ?? 'created_at';
        $sortDirection = strtolower((string) ($this->params['sort_direction'] ?? 'desc'));
        $sortDirection = in_array($sortDirection, ['asc', 'desc'], true) ? $sortDirection : 'desc';
        $sortable = ['code' => 'code', 'name' => 'name', 'status' => 'status', 'start_date' => 'start_date', 'end_date' => 'end_date', 'dates' => 'start_date', 'created_at' => 'created_at'];
        if (array_key_exists($sortField, $sortable)) {
            $query->orderBy($sortable[$sortField], $sortDirection);
        } else {
            $query->orderBy('created_at', 'desc');
        }

        $this->onlySelected($query);
        $projects = $query->withExists('contracts')->limit($limit)->get();
        $costs = ! $user->isMoneyBlind() && $user->can('finance.expenses.view')
            ? app(\App\Http\Controllers\Work\ProjectManagementController::class)->costRows($projects, $user)->keyBy('id')
            : null;

        $headers = ['ID', 'الكود', 'اسم المشروع', 'العميل', 'الفرع', 'الجهة', 'المدينة', 'الحالة', 'التقدم', 'تاريخ البدء', 'تاريخ الانتهاء', 'المدير', 'الفريق', 'المهام', 'المكتملة', 'المرفقات', 'الميزانية', 'العملة', 'الوصف', 'تاريخ الإنشاء'];
        if ($costs !== null) {
            array_push($headers, 'التكلفة التقديرية', 'المصروف الفعلي', 'المتبقي');
        }
        $rows = $projects->map(function (Project $p) use ($user, $costs) {
            $teamNames = $p->teamMembers?->pluck('name')->filter()->implode(' | ');
            $clientName = $p->client?->name ?: $p->client?->company;
            $progress = method_exists($p, 'calculateProgressFromTasks') ? $p->calculateProgressFromTasks() : ($p->progress ?? 0);

            return [
                $p->id, $p->code, $p->name, $clientName, $p->client?->branch?->name ?? '—', $p->government_entity, $p->city, $p->status_label ?? $p->status, $progress,
                $p->start_date?->format('Y-m-d'), $p->end_date?->format('Y-m-d'), $p->projectManager?->name, $teamNames,
                $p->tasks_count ?? 0, $p->completed_tasks_count ?? 0, $p->attachments_count ?? 0, $p->hidesBudgetFrom($user) ? '' : ($p->budget_total ?? ''), $p->currency, $p->description, $p->created_at?->format('Y-m-d H:i'),
                ...($costs === null ? [] : $this->projectCostCells($costs->get($p->id))),
            ];
        })->all();

        return ['title' => 'تقرير المشاريع', 'columns' => $headers, 'rows' => $rows, 'filters' => $this->params, 'filename' => 'projects_'.now()->format('Y-m-d_H-i-s').'.pdf'];
    }

    /** التقديرية/الفعلي/المتبقي: المفتاح غائب = محجوبة (خانة فارغة)، null = لم تُحدد. */
    private function projectCostCells(array $row): array
    {
        $cell = fn (string $key) => array_key_exists($key, $row) ? ($row[$key] ?? 'لم تُحدد') : '';

        return [$cell('estimate'), $row['actual'], $cell('remaining')];
    }

    private function getTasksData(int $limit): array
    {
        $user = User::find($this->userId);
        if (! $user) {
            return $this->emptyTasksExportPayload();
        }

        $query = Task::with([
            'project:id,name,code,client_id',
            'project.client:id,name,company,branch_id',
            'project.client.branch:id,name',
            'assignedUser:id,name',
        ])
            ->withCount(['subtasks as subtasks_count', 'subtasks as completed_subtasks_count' => fn ($q) => $q->where('is_completed', true)]);

        if ($user->hasRestrictedWorkDataScope()) {
            $query->where(function ($q) use ($user) {
                $q->where('assigned_to', $user->id)
                    ->orWhereHas('subtasks', fn ($q2) => $q2->where('assigned_to', $user->id));
            });
        }

        if (! empty($this->params['search'])) {
            $search = $this->params['search'];
            $codeId = Task::idFromCodeSearch((string) $search);
            $query->where(function ($q) use ($search, $codeId) {
                $q->where('name', 'like', "%{$search}%")
                    ->orWhereHas('project', fn ($q2) => $q2->where('name', 'like', "%{$search}%"))
                    ->orWhereHas('project.client', fn ($q2) => $q2->where('name', 'like', "%{$search}%")->orWhere('company', 'like', "%{$search}%"))
                    ->orWhereHas('assignedUser', fn ($q2) => $q2->where('name', 'like', "%{$search}%"));
                if ($codeId !== null) {
                    $q->orWhere('id', $codeId);
                }
            });
        }
        if (! empty($this->params['status'])) {
            $query->where('status', $this->params['status']);
        }
        if (! empty($this->params['priority'])) {
            $query->where('priority', $this->params['priority']);
        }
        if (! empty($this->params['project_id'])) {
            $query->where('project_id', (int) $this->params['project_id']);
        }
        if (! empty($this->params['client_id'])) {
            $clientId = (int) $this->params['client_id'];
            $query->whereHas('project', fn ($q) => $q->where('client_id', $clientId));
        }
        if (! empty($this->params['government_entity'])) {
            $ge = trim((string) $this->params['government_entity']);
            $query->where('government_entity', 'like', '%'.$ge.'%');
        }
        if (! empty($this->params['city'])) {
            $city = trim((string) $this->params['city']);
            $query->where('city', 'like', '%'.$city.'%');
        }
        if (! empty($this->params['overdue'])) {
            $query->overdue();
        }

        [$sortField, $sortDirection] = $this->safeTaskSortParams();
        $query->orderBy($sortField, $sortDirection);

        $tasks = $query->limit($limit)->get();
        $schema = $this->tasksExportSchema();

        $rows = $tasks->map(fn (Task $t) => $this->mapTaskExportRow($t))->all();

        return [
            'title' => 'تقرير المهام',
            'columns' => $schema['columns'],
            'columnWidths' => $schema['columnWidths'],
            'columnClasses' => $schema['columnClasses'],
            'rows' => $rows,
            'filters' => $this->formatTaskExportFilters($this->params),
            'filename' => 'tasks_'.now()->format('Y-m-d_H-i-s').'.pdf',
        ];
    }

    /**
     * @return array{columns: list<string>, columnWidths: list<string>, columnClasses: list<string>}
     */
    private function tasksExportSchema(): array
    {
        return [
            'columns' => [
                'المهمة',
                'العميل',
                'الفرع',
                'المشروع',
                'المسؤول',
                'الحالة',
                'الأولوية',
                'التقدم',
                'تاريخ الاستحقاق',
                'الجهة',
                'المدينة',
                'المهام الفرعية',
                'تاريخ الإنشاء',
            ],
            'columnWidths' => [
                '17%', '11%', '8%', '10%', '9%', '8%', '7%', '5%',
                '8%', '8%', '7%', '6%', '10%',
            ],
            'columnClasses' => [
                'text-main', 'text', 'text', 'text', 'text', 'text', 'text', 'num',
                'date', 'text', 'text', 'num', 'datetime',
            ],
        ];
    }

    /**
     * @return list<string|int|null>
     */
    private function mapTaskExportRow(Task $t): array
    {
        $client = $t->project?->client;
        $subtasksTotal = (int) ($t->subtasks_count ?? 0);
        $subtasksDone = (int) ($t->completed_subtasks_count ?? 0);
        $subtasksLabel = $subtasksTotal > 0
            ? "{$subtasksDone} / {$subtasksTotal}"
            : '—';

        return [
            $t->code.' — '.$this->truncateTaskExportText((string) $t->name, 72),
            $this->formatTaskExportClientName($client),
            $client?->branch?->name ?: '—',
            $t->project?->name ?: '—',
            $t->assignedUser?->name ?: '—',
            $t->status_label,
            $t->priority_label,
            ($t->calculated_progress ?? $t->progress ?? 0).'%',
            $t->due_date ? system_date($t->due_date) : '—',
            $t->government_entity ?: '—',
            $t->city ?: '—',
            $subtasksLabel,
            $t->created_at ? system_datetime($t->created_at) : '—',
        ];
    }

    private function formatTaskExportClientName(?Client $client): string
    {
        if (! $client) {
            return '—';
        }

        $name = trim((string) $client->name);
        $company = trim((string) $client->company);

        if ($name !== '' && $company !== '') {
            return $name.' ('.$company.')';
        }

        return $name !== '' ? $name : ($company !== '' ? $company : '—');
    }

    private function truncateTaskExportText(string $text, int $maxLength): string
    {
        $text = trim(preg_replace('/\s+/u', ' ', $text) ?? $text);
        if (mb_strlen($text) <= $maxLength) {
            return $text;
        }

        return mb_substr($text, 0, max(1, $maxLength - 1)).'…';
    }

    /**
     * @param  array<string, mixed>  $params
     * @return array<string, string>
     */
    private function formatTaskExportFilters(array $params): array
    {
        $statusLabels = [
            'todo' => 'قيد الانتظار',
            'in_progress' => 'قيد التنفيذ',
            'review' => 'قيد المراجعة',
            'completed' => 'مكتمل',
            'cancelled' => 'ملغي',
        ];
        $priorityLabels = [
            'low' => 'منخفضة',
            'medium' => 'متوسطة',
            'high' => 'عالية',
            'urgent' => 'عاجلة',
        ];
        $labels = [
            'search' => 'بحث',
            'status' => 'الحالة',
            'priority' => 'الأولوية',
            'project_id' => 'المشروع',
            'client_id' => 'العميل',
            'government_entity' => 'الجهة',
            'city' => 'المدينة',
            'overdue' => 'متأخرة فقط',
            'sort' => 'الترتيب',
            'direction' => 'الاتجاه',
        ];

        $formatted = [];
        foreach ($params as $key => $value) {
            if ($value === null || $value === '' || $value === []) {
                continue;
            }

            $label = $labels[$key] ?? (string) $key;
            $display = match ($key) {
                'status' => $statusLabels[(string) $value] ?? (string) $value,
                'priority' => $priorityLabels[(string) $value] ?? (string) $value,
                'project_id' => Project::query()->whereKey((int) $value)->value('name') ?: (string) $value,
                'client_id' => Client::query()->whereKey((int) $value)->value('name') ?: (string) $value,
                'overdue' => in_array($value, [1, '1', true, 'true'], true) ? 'نعم' : 'لا',
                'direction' => strtolower((string) $value) === 'asc' ? 'تصاعدي' : 'تنازلي',
                default => is_scalar($value) ? (string) $value : json_encode($value, JSON_UNESCAPED_UNICODE),
            };

            $formatted[$label] = $display;
        }

        return $formatted;
    }

    /**
     * @return array{title: string, columns: array, rows: array, filters: array, filename: string}
     */
    private function emptyTasksExportPayload(): array
    {
        $schema = $this->tasksExportSchema();

        return [
            'title' => 'تقرير المهام',
            'columns' => $schema['columns'],
            'columnWidths' => $schema['columnWidths'],
            'columnClasses' => $schema['columnClasses'],
            'rows' => [],
            'filters' => $this->formatTaskExportFilters($this->params),
            'filename' => 'tasks_'.now()->format('Y-m-d_H-i-s').'.pdf',
        ];
    }

    private function getContractsData(int $limit): array
    {
        $user = User::find($this->userId);
        if (! $user) {
            return ['title' => 'تقرير العقود', 'columns' => [], 'rows' => [], 'filters' => $this->params, 'filename' => 'contracts_'.now()->format('Y-m-d_H-i-s').'.pdf'];
        }

        $query = Contract::with(['client', 'creator'])->withCount(['attachments as attachments_count']);

        if ($user->role === 'client') {
            $clientId = $user->resolveLinkedClientId();
            if (! $clientId) {
                $query->whereRaw('1 = 0');
            } else {
                $query->where('client_id', $clientId);
            }
        }

        if (! empty($this->params['search'])) {
            $search = $this->params['search'];
            $query->where(function ($q) use ($search) {
                $q->where('contract_number', 'like', "%{$search}%")
                    ->orWhere('subject', 'like', "%{$search}%")
                    ->orWhereHas('client', fn ($q2) => $q2->where('name', 'like', "%{$search}%")->orWhere('company', 'like', "%{$search}%"));
            });
        }
        if (! empty($this->params['status'])) {
            $query->where('status', $this->params['status']);
        }

        $this->onlySelected($query);
        $contracts = $query->orderBy('created_at', 'desc')->limit($limit)->get();

        $headers = ['ID', 'رقم العقد', 'الموضوع', 'العنوان', 'العميل', 'النوع', 'القيمة', 'العملة', 'الحالة', 'تاريخ البدء', 'تاريخ الانتهاء', 'المرفقات', 'الموقع', 'الوصف', 'الشروط', 'المنشئ', 'تاريخ الإنشاء'];
        $rows = $contracts->map(function (Contract $c) {
            $clientName = $c->client?->name ?: $c->client?->company;

            return [
                $c->id, $c->contract_number, $c->subject, $c->title, $clientName, $c->type, $c->value, $c->currency, $c->status_label ?? $c->status,
                $c->start_date?->format('Y-m-d'), $c->end_date?->format('Y-m-d'), $c->attachments_count ?? 0, $c->location_link, $c->description, $c->terms, $c->creator?->name, $c->created_at?->format('Y-m-d H:i'),
            ];
        })->all();

        return ['title' => 'تقرير العقود', 'columns' => $headers, 'rows' => $rows, 'filters' => $this->params, 'filename' => 'contracts_'.now()->format('Y-m-d_H-i-s').'.pdf'];
    }

    private function getTimesheetsData(int $limit): array
    {
        $query = Timesheet::with(['user', 'project', 'task', 'approver']);

        if (! empty($this->params['user_id'])) {
            $query->where('user_id', (int) $this->params['user_id']);
        }
        if (! empty($this->params['status'])) {
            $query->where('status', $this->params['status']);
        }

        $timesheets = $query->latest('date')->limit($limit)->get();

        $headers = [
            'ID',
            'الموظف',
            'المشروع',
            'المهمة',
            'التاريخ',
            'وقت البدء',
            'وقت الانتهاء',
            'الساعات',
            'الوصف',
            'نسبة التقدم',
            'الحالة',
            'متأخر',
            'ملاحظات التأخير',
            'المعتمد',
            'تاريخ الاعتماد',
            'تاريخ الإنشاء',
        ];

        $rows = $timesheets->map(function (Timesheet $t) {
            return [
                $t->id,
                $t->user?->name,
                $t->project?->name,
                $t->task?->name,
                $t->date?->format('Y-m-d'),
                $t->start_time?->format('Y-m-d H:i'),
                $t->end_time?->format('Y-m-d H:i'),
                $t->hours,
                $t->description,
                $t->progress_percentage,
                $t->status,
                $t->is_delayed ? 'نعم' : 'لا',
                $t->delay_notes,
                $t->approver?->name,
                $t->approved_at?->format('Y-m-d H:i'),
                $t->created_at?->format('Y-m-d H:i'),
            ];
        })->all();

        return [
            'title' => 'تقرير سجلات الوقت',
            'columns' => $headers,
            'rows' => $rows,
            'filters' => $this->params,
            'filename' => 'timesheets_'.now()->format('Y-m-d_H-i-s').'.pdf',
        ];
    }

    private function getAttendanceData(int $limit): array
    {
        $query = Attendance::with(['user.department', 'user.designation'])
            ->orderBy('date', 'desc')
            ->orderBy('check_in', 'desc');

        $viewAll = ! empty($this->params['view_all']);
        if (! $viewAll) {
            $query->where('user_id', $this->userId);
        } elseif (! empty($this->params['user_id'])) {
            $query->where('user_id', (int) $this->params['user_id']);
        }
        if (! empty($this->params['department_id'])) {
            $query->whereHas('user', fn ($q) => $q->where('department_id', (int) $this->params['department_id']));
        }
        if (! empty($this->params['date_from'])) {
            $query->where('date', '>=', $this->params['date_from']);
        }
        if (! empty($this->params['date_to'])) {
            $query->where('date', '<=', $this->params['date_to']);
        }
        if (! empty($this->params['status'])) {
            $query->where('status', $this->params['status']);
        }
        if (isset($this->params['is_late']) && $this->params['is_late'] !== '') {
            $query->where('is_late', filter_var($this->params['is_late'], FILTER_VALIDATE_BOOLEAN));
        }

        $attendances = $query->limit($limit)->get();

        $headers = [
            'التاريخ',
            'الموظف',
            'كود الموظف',
            'القسم',
            'المسمى الوظيفي',
            'وقت الحضور',
            'وقت الانصراف',
            'ساعات العمل',
            'الوقت الإضافي',
            'الحالة',
            'متأخر',
            'دقائق التأخير',
            'انصراف مبكر',
            'دقائق الانصراف المبكر',
            'مكان العمل',
            'ملاحظات',
        ];

        $rows = $attendances->map(function (Attendance $attendance) {
            return [
                $attendance->date?->format('Y-m-d'),
                $attendance->user?->name,
                $attendance->user?->employee_code,
                $attendance->user?->department?->name,
                $attendance->user?->designation?->name_ar ?? $attendance->user?->designation?->name,
                $attendance->check_in,
                $attendance->check_out,
                $attendance->formatted_total_hours,
                $attendance->formatted_overtime,
                $attendance->status,
                $attendance->is_late ? 'نعم' : 'لا',
                $attendance->late_minutes,
                $attendance->is_early_leave ? 'نعم' : 'لا',
                $attendance->early_leave_minutes,
                $attendance->work_from,
                $attendance->notes,
            ];
        })->all();

        return [
            'title' => 'تقرير الحضور',
            'columns' => $headers,
            'rows' => $rows,
            'filters' => $this->params,
            'filename' => 'attendance_'.now()->format('Y-m-d_H-i-s').'.pdf',
        ];
    }

    private function getSalariesData(int $limit): array
    {
        $user = User::find($this->userId);
        if (! $user) {
            return ['title' => 'تقرير الرواتب', 'columns' => [], 'rows' => [], 'filters' => $this->params, 'filename' => 'salaries_'.now()->format('Y-m-d_H-i-s').'.pdf'];
        }

        $query = Salary::with(['user.department', 'user.branch', 'processor']);
        $canViewAll = $user->hasPermission('hr.salaries.view_all') || $user->isSuperAdmin();
        $scopeId = $user->shouldScopeQueriesToBranch() ? (int) $user->branch_id : null;
        if (! $canViewAll) {
            $query->where('user_id', $user->id);
        } else {
            if ($scopeId !== null) {
                $query->whereHas('user', fn ($q) => $q->where('branch_id', $scopeId));
            }
            if (! empty($this->params['branch_id'])) {
                $query->whereHas('user', fn ($q) => $q->where('branch_id', (int) $this->params['branch_id']));
            }
            if (! empty($this->params['user_id'])) {
                $query->where('user_id', (int) $this->params['user_id']);
            }
            if (is_array($this->params['user_ids'] ?? null) && count($this->params['user_ids']) > 0) {
                $ids = array_map('intval', array_filter($this->params['user_ids']));
                if ($ids) {
                    $query->whereIn('user_id', $ids);
                }
            }
            if (! empty($this->params['department_id'])) {
                $query->whereHas('user', fn ($q) => $q->where('department_id', (int) $this->params['department_id']));
            }
        }
        if (! empty($this->params['status'])) {
            $query->where('status', $this->params['status']);
        }
        if (! empty($this->params['year'])) {
            $query->where('year', (int) $this->params['year']);
        }
        if (! empty($this->params['month'])) {
            $query->where('month', (int) $this->params['month']);
        }

        $salaries = $query->limit($limit)->get();
        $headers = ['ID', 'الموظف', 'كود الموظف', 'الفرع', 'القسم', 'السنة', 'الشهر', 'الراتب الأساسي', 'المكافآت', 'الساعات الإضافية', 'الخصومات', 'صافي الراتب', 'الحالة', 'تاريخ الدفع', 'المعالج بواسطة', 'ملاحظات', 'تاريخ الإنشاء'];
        $rows = $salaries->map(function (Salary $s) {
            return [
                $s->id, $s->user?->name, $s->user?->employee_code, $s->user?->branch?->name, $s->user?->department?->name,
                $s->year, $s->month, number_format((float) $s->base_salary, 2), number_format((float) $s->bonuses, 2), number_format((float) $s->overtime, 2), number_format((float) $s->deductions, 2), number_format((float) $s->net_salary, 2),
                $s->status_label ?? $s->status, $s->payment_date?->format('Y-m-d'), $s->processor?->name, $s->notes, $s->created_at?->format('Y-m-d H:i'),
            ];
        })->all();

        return ['title' => 'تقرير الرواتب', 'columns' => $headers, 'rows' => $rows, 'filters' => $this->params, 'filename' => 'salaries_'.now()->format('Y-m-d_H-i-s').'.pdf'];
    }

    private function getSalariesInventoryData(int $limit): array
    {
        $user = User::find($this->userId);
        if (! $user) {
            return ['title' => 'تقرير جرد المرتبات', 'columns' => [], 'rows' => [], 'filters' => $this->params, 'filename' => 'salaries_inventory_'.now()->format('Y-m-d_H-i-s').'.pdf'];
        }

        $year = (int) ($this->params['year'] ?? now()->year);
        $month = (int) ($this->params['month'] ?? now()->month);
        $departmentId = ! empty($this->params['department_id']) ? (int) $this->params['department_id'] : null;
        $canViewAll = $user->hasPermission('hr.salaries.view_all') || $user->isSuperAdmin();
        $scopeId = $user->shouldScopeQueriesToBranch() ? (int) $user->branch_id : null;

        $query = Salary::with(['user.department', 'processor'])->where('year', $year)->where('month', $month);
        if (! $canViewAll) {
            $query->where('user_id', $user->id);
        }
        if ($scopeId !== null) {
            $query->whereHas('user', fn ($q) => $q->where('branch_id', $scopeId));
        }
        if ($departmentId) {
            $query->whereHas('user', fn ($q) => $q->where('department_id', $departmentId));
        }
        $salaries = $query->orderBy('user_id')->limit($limit)->get();

        $headers = ['ID', 'الموظف', 'كود الموظف', 'القسم', 'السنة', 'الشهر', 'الراتب الأساسي', 'المكافآت', 'الساعات الإضافية', 'إجمالي استحقاق', 'زيادات عن الأساسي', 'الخصومات', 'صافي الراتب', 'فرق صافي عن الأساسي', 'الحالة', 'تاريخ الدفع', 'المعالج بواسطة', 'تفاصيل الاستحقاقات/الخصومات', 'ملاحظات'];
        $rows = $salaries->map(function (Salary $s) {
            $bd = $s->getBreakdown();
            $tot = $bd['_totals'] ?? [];
            $gross = (float) ($tot['total_income'] ?? 0);
            if ($gross <= 0.0001) {
                $gross = (float) $s->base_salary + (float) $s->bonuses + (float) $s->overtime;
            }
            $additions = max(0, round($gross - (float) $s->base_salary, 2));
            $deltaVsBase = round((float) $s->net_salary - (float) $s->base_salary, 2);
            $breakdown = collect($bd)->except('_totals')->map(fn ($item) => (($item['type'] ?? '') === 'deduction' ? 'خصم' : 'إضافة').': '.($item['label'] ?? $item['key'] ?? '').' ('.($item['value'] ?? '').')')->filter()->implode(' | ');

            return [
                $s->id, $s->user?->name, $s->user?->employee_code, $s->user?->department?->name, $s->year, $s->month,
                number_format((float) $s->base_salary, 2), number_format((float) $s->bonuses, 2), number_format((float) $s->overtime, 2),
                number_format($gross, 2), number_format($additions, 2), number_format((float) $s->deductions, 2), number_format((float) $s->net_salary, 2),
                number_format($deltaVsBase, 2),
                $s->status_label ?? $s->status, $s->payment_date?->format('Y-m-d'), $s->processor?->name, $breakdown, $s->notes,
            ];
        })->all();

        return ['title' => 'تقرير جرد المرتبات', 'columns' => $headers, 'rows' => $rows, 'filters' => $this->params, 'filename' => 'salaries_inventory_'.now()->format('Y-m-d_H-i-s').'.pdf'];
    }

    private function getClientsData(int $limit): array
    {
        $query = Client::query()
            ->with('branch:id,name')
            ->withCount(['projects', 'contracts', 'invoices', 'tickets', 'documents']);

        $actor = User::query()->find($this->userId);
        if ($actor) {
            $query->visibleTo($actor);
        }
        if ($actor && $actor->shouldLimitClientsToWorkAssignments()) {
            $query->whereAccessibleToEmployeeViaProjects($actor);
        } elseif ($actor && $actor->shouldScopeQueriesToBranch()) {
            $query->where('branch_id', $actor->branch_id);
        }

        if (! empty($this->params['search'])) {
            $query->search((string) $this->params['search']);
        }
        if (! empty($this->params['status'])) {
            $query->where('status', $this->params['status']);
        }
        if (! empty($this->params['branch_id'])) {
            $query->where('branch_id', (int) $this->params['branch_id']);
        }
        if (! empty($this->params['government_entity'])) {
            $ge = trim((string) $this->params['government_entity']);
            if ($ge !== '') {
                $query->where('company', 'like', '%'.$ge.'%');
            }
        }

        if (! empty($this->params['lead_status_id'])) {
            $query->where('lead_status_id', (int) $this->params['lead_status_id']);
        }
        if (! empty($this->params['segment'])) {
            \App\Services\ClientService::applySegment($query, (string) $this->params['segment']);
        }
        \App\Services\ClientService::applyPanelFilters($query, $this->params);
        \App\Services\ClientService::applyBucket($query, $this->params['potential'] ?? null);

        $allowedSort = ['sort_order', 'created_at', 'updated_at', 'name', 'company', 'email', 'status', 'id'];
        $sortField = $this->params['sort'] ?? 'sort_order';
        if (! in_array($sortField, $allowedSort, true)) {
            $sortField = 'sort_order';
        }
        $sortDirection = strtolower((string) ($this->params['direction'] ?? 'asc'));
        $sortDirection = in_array($sortDirection, ['asc', 'desc'], true) ? $sortDirection : 'asc';
        $query->orderBy($sortField, $sortDirection)->orderBy('id', 'asc');

        $clients = $query->limit($limit)->get();

        $headers = [
            'ID',
            'الترتيب',
            'الاسم',
            'الشركة',
            'الفرع',
            'البريد الإلكتروني',
            'الهاتف',
            'الحالة',
            'نوع النشاط',
            'الموقع الإلكتروني',
            'واتساب',
            'فيسبوك',
            'إنستغرام',
            'الرقم الضريبي',
            'المشاريع',
            'العقود',
            'الفواتير',
            'التذاكر',
            'المستندات',
            'تاريخ الإنشاء',
        ];

        $rows = $clients->map(function (Client $client) {
            return [
                $client->id,
                (int) ($client->sort_order ?? 0) + 1,
                $client->name,
                $client->company,
                $client->branch?->name,
                $client->email,
                $client->phone,
                $client->status_label ?? $client->status,
                $client->activity_type,
                $client->website,
                $client->whatsapp,
                $client->facebook,
                $client->instagram,
                $client->tax_number,
                $client->projects_count ?? 0,
                $client->contracts_count ?? 0,
                $client->invoices_count ?? 0,
                $client->tickets_count ?? 0,
                $client->documents_count ?? 0,
                $client->created_at?->format('Y-m-d H:i'),
            ];
        })->all();

        return [
            'title' => 'تقرير العملاء',
            'columns' => $headers,
            'rows' => $rows,
            'filters' => $this->params,
            'filename' => 'clients_'.now()->format('Y-m-d_H-i-s').'.pdf',
        ];
    }

    private function getInvoicesData(int $limit): array
    {
        $user = User::find($this->userId);
        if (! $user) {
            return ['title' => 'تقرير الفواتير', 'columns' => [], 'rows' => [], 'filters' => $this->params, 'filename' => 'invoices_'.now()->format('Y-m-d_H-i-s').'.pdf'];
        }

        $query = Invoice::query()->with(['client:id,name,email']);

        if ($user->role === 'client') {
            $clientId = $user->resolveLinkedClientId();
            if ($clientId) {
                $query->forClient($clientId);
            } else {
                $query->whereRaw('1 = 0');
            }
        } elseif (! empty($this->params['client_id'])) {
            $query->forClient((int) $this->params['client_id']);
        }

        if (! empty($this->params['search'])) {
            $query->search((string) $this->params['search']);
        }
        if (! empty($this->params['status'])) {
            $query->ofStatus($this->params['status']);
        }

        $sortField = $this->params['sort'] ?? 'created_at';
        $sortDirection = strtolower((string) ($this->params['direction'] ?? 'desc'));
        $sortDirection = in_array($sortDirection, ['asc', 'desc'], true) ? $sortDirection : 'desc';
        $query->orderBy($sortField, $sortDirection);

        $invoices = $query->limit($limit)->get();

        $headers = [
            'ID',
            'رقم الفاتورة',
            'العميل',
            'البريد',
            'المبلغ',
            'العملة',
            'الحالة',
            'تاريخ الفاتورة',
            'تاريخ الاستحقاق',
            'تاريخ الإنشاء',
        ];

        $rows = $invoices->map(function (Invoice $inv) {
            return [
                $inv->id,
                $inv->invoice_number,
                $inv->client_name ?: $inv->client?->name,
                $inv->client_email ?: $inv->client?->email,
                (float) $inv->total,
                $inv->currency ?? '',
                $inv->status,
                $inv->invoice_date?->format('Y-m-d'),
                $inv->due_date?->format('Y-m-d'),
                $inv->created_at?->format('Y-m-d H:i'),
            ];
        })->all();

        return [
            'title' => 'تقرير الفواتير',
            'columns' => $headers,
            'rows' => $rows,
            'filters' => $this->params,
            'filename' => 'invoices_'.now()->format('Y-m-d_H-i-s').'.pdf',
        ];
    }
}
