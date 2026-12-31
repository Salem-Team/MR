<?php

namespace App\Services;

use App\Models\Asset;
use App\Models\Attendance;
use App\Models\Branch;
use App\Models\Custody;
use App\Models\Finance\Expense;
use App\Models\Finance\Invoice;
use App\Models\Finance\Payment;
use App\Models\InventoryItem;
use App\Models\Leave;
use App\Models\Project;
use App\Models\Salary;
use App\Models\Task;
use App\Models\User;
use App\Services\Finance\ReportService as FinanceReportService;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

class ComprehensiveReportService
{
    /**
     * HR Reports
     */

    /**
     * Employee Summary Report
     */
    public function getEmployeeSummary(?Carbon $startDate = null, ?Carbon $endDate = null, ?int $departmentId = null, ?int $designationId = null): array
    {
        $query = User::where('role', '!=', 'client');

        if ($departmentId) {
            $query->where('department_id', $departmentId);
        }

        if ($designationId) {
            $query->where('designation_id', $designationId);
        }

        $employees = $query->with(['department', 'designation', 'branch'])->get();

        $summary = [
            'total_employees' => $employees->count(),
            'active_employees' => $employees->where('status', 'active')->count(),
            'inactive_employees' => $employees->where('status', 'inactive')->count(),
            'by_department' => $employees->groupBy('department_id')->map(function ($group) {
                return [
                    'department_name' => $group->first()->department?->name ?? 'غير محدد',
                    'count' => $group->unique('user_id')->count(),
                    'active' => $group->where('status', 'active')->count(),
                ];
            })->values(),
            'by_designation' => $employees->groupBy('designation_id')->map(function ($group) {
                return [
                    'designation_name' => $group->first()->designation?->name ?? 'غير محدد',
                    'count' => $group->unique('user_id')->count(),
                ];
            })->values(),
            'by_branch' => $employees->groupBy('branch_id')->map(function ($group) {
                return [
                    'branch_id' => $group->first()->branch?->id,
                    'branch_name' => $group->first()->branch?->name ?? 'غير محدد',
                    'count' => $group->unique('user_id')->count(),
                ];
            })->values(),
            'by_employment_type' => $employees->groupBy('employment_type')->map(function ($group, $type) {
                return [
                    'type' => $type ?? 'غير محدد',
                    'count' => $group->unique('user_id')->count(),
                ];
            })->values(),
        ];

        return [
            'start_date' => $startDate?->toDateString(),
            'end_date' => $endDate?->toDateString(),
            'summary' => $summary,
            'employees' => $employees->map(fn ($e) => [
                'id' => $e->id,
                'name' => $e->name,
                'email' => $e->email,
                'department' => $e->department?->name,
                'designation' => $e->designation?->name,
                'branch' => $e->branch?->name,
                'branch_id' => $e->branch?->id,
                'status' => $e->status,
                'employment_type' => $e->employment_type,
                'joining_date' => $e->joining_date?->toDateString(),
            ]),
        ];
    }

    /** صافي الرواتب لآخر 6 شهور حتى نهاية الفترة (لرسم الاتجاه). */
    private function salaryMonthlyNet(Carbon $end, ?int $departmentId): array
    {
        $months = collect(range(5, 0))->map(fn ($i) => $end->copy()->startOfMonth()->subMonths($i));
        $totals = Salary::query()
            ->whereIn('year', $months->pluck('year')->unique()->all())
            ->when($departmentId, fn ($q) => $q->whereHas('user', fn ($u) => $u->where('department_id', $departmentId)))
            ->get(['year', 'month', 'net_salary'])
            ->groupBy(fn ($s) => sprintf('%d-%02d', $s->year, $s->month));

        return $months->map(fn (Carbon $m) => [
            'month' => $m->format('Y-m'),
            'total' => (float) ($totals->get($m->format('Y-m'))?->sum('net_salary') ?? 0),
        ])->all();
    }

    /**
     * Salary Report
     */
    public function getSalaryReport(?Carbon $startDate = null, ?Carbon $endDate = null, ?int $departmentId = null, ?int $fiscalPeriodId = null): array
    {
        $query = Salary::query();

        if ($fiscalPeriodId) {
            $query->where('fiscal_period_id', $fiscalPeriodId);
        } elseif ($startDate && $endDate) {
            // Use year and month instead of salary_month
            $query->where(function ($q) use ($startDate, $endDate) {
                $q->where(function ($subQ) use ($startDate) {
                    $subQ->where('year', '>', $startDate->year)
                        ->orWhere(function ($sq) use ($startDate) {
                            $sq->where('year', $startDate->year)
                                ->where('month', '>=', $startDate->month);
                        });
                })
                    ->where(function ($subQ) use ($endDate) {
                        $subQ->where('year', '<', $endDate->year)
                            ->orWhere(function ($sq) use ($endDate) {
                                $sq->where('year', $endDate->year)
                                    ->where('month', '<=', $endDate->month);
                            });
                    });
            });
        } else {
            $startDate = Carbon::now()->startOfMonth();
            $endDate = Carbon::now()->endOfMonth();
            $query->where('year', $startDate->year)
                ->where('month', $startDate->month);
        }

        if ($departmentId) {
            $query->whereHas('user', function ($q) use ($departmentId) {
                $q->where('department_id', $departmentId);
            });
        }

        $salaries = $query->with(['user.department', 'user.designation'])->get();

        // Calculate totals - Salary model uses base_salary, bonuses, overtime, deductions, net_salary
        $totalGross = $salaries->sum(function ($s) {
            return ($s->base_salary ?? 0) + ($s->bonuses ?? 0) + ($s->overtime ?? 0);
        });
        $totalDeductions = $salaries->sum('deductions') ?? 0;
        $totalNet = $salaries->sum('net_salary') ?? 0;

        return [
            'start_date' => $startDate?->toDateString() ?? Carbon::now()->startOfMonth()->toDateString(),
            'end_date' => $endDate?->toDateString() ?? Carbon::now()->endOfMonth()->toDateString(),
            'monthly' => $this->salaryMonthlyNet($endDate ?? Carbon::now(), $departmentId),
            'total_employees' => $salaries->unique('user_id')->count(),
            'total_gross' => $totalGross,
            'total_deductions' => $totalDeductions,
            'total_net' => $totalNet,
            'by_department' => $salaries->groupBy(function ($salary) {
                return $salary->user->department_id ?? 'null';
            })->map(function ($group) {
                return [
                    'department_name' => $group->first()->user->department?->name ?? 'غير محدد',
                    'count' => $group->unique('user_id')->count(),
                    'total_gross' => $group->sum(function ($s) {
                        return ($s->base_salary ?? 0) + ($s->bonuses ?? 0) + ($s->overtime ?? 0);
                    }),
                    'total_net' => $group->sum('net_salary') ?? 0,
                ];
            })->values(),
            'salaries' => $salaries->map(fn ($s) => [
                'id' => $s->id,
                'employee_name' => $s->user->name ?? 'غير محدد',
                'employee_code' => $s->user->employee_code ?? '-',
                'email' => $s->user?->email,
                'phone' => $s->user?->phone,
                'department' => $s->user->department?->name,
                'designation' => $s->user->designation?->name,
                'gross_salary' => ($s->base_salary ?? 0) + ($s->bonuses ?? 0) + ($s->overtime ?? 0),
                'total_deductions' => $s->deductions ?? 0,
                'net_salary' => $s->net_salary ?? 0,
                'salary_month' => $s->year && $s->month ? sprintf('%d-%02d', $s->year, $s->month) : '-',
            ]),
        ];
    }

    /**
     * Attendance Report
     */
    public function getAttendanceReport(?Carbon $startDate = null, ?Carbon $endDate = null, ?int $departmentId = null, ?int $employeeId = null): array
    {
        if (! $startDate || ! $endDate) {
            $startDate = Carbon::now()->startOfMonth();
            $endDate = Carbon::now()->endOfMonth();
        }

        $query = Attendance::whereBetween('date', [$startDate, $endDate]);

        if ($employeeId) {
            $query->where('user_id', $employeeId);
        } elseif ($departmentId) {
            $query->whereHas('user', function ($q) use ($departmentId) {
                $q->where('department_id', $departmentId);
            });
        }

        $attendances = $query->with(['user.department'])->get();

        if ($attendances->isEmpty()) {
            return [
                'start_date' => $startDate->toDateString(),
                'end_date' => $endDate->toDateString(),
                'total_records' => 0,
                'by_employee' => [],
                'summary' => [
                    'total_present' => 0,
                    'total_absent' => 0,
                    'total_late' => 0,
                    'total_on_leave' => 0,
                ],
            ];
        }

        $byEmployee = $attendances->groupBy('user_id')->map(function ($group) {
            $user = $group->first()->user;
            $totalDays = $group->count();
            $present = $group->where('status', 'present')->count();
            $absent = $group->where('status', 'absent')->count();
            $late = $group->where('status', 'late')->count();
            $onLeave = $group->where('status', 'on_leave')->count();

            return [
                'employee_id' => $user->id,
                'employee_name' => $user->name,
                'employee_code' => $user->employee_code ?? '-',
                'email' => $user->email,
                'phone' => $user->phone,
                'department' => $user->department?->name,
                'total_days' => $totalDays,
                'present' => $present,
                'absent' => $absent,
                'late' => $late,
                'on_leave' => $onLeave,
                'attendance_rate' => $totalDays > 0 ? round(($present / $totalDays) * 100, 2) : 0,
            ];
        })->values();

        return [
            'start_date' => $startDate->toDateString(),
            'end_date' => $endDate->toDateString(),
            'total_records' => $attendances->count(),
            'by_employee' => $byEmployee,
            'summary' => [
                'total_present' => $attendances->where('status', 'present')->count(),
                'total_absent' => $attendances->where('status', 'absent')->count(),
                'total_late' => $attendances->where('status', 'late')->count(),
                'total_on_leave' => $attendances->where('status', 'on_leave')->count(),
            ],
        ];
    }

    /**
     * Leave Report
     */
    public function getLeaveReport(?Carbon $startDate = null, ?Carbon $endDate = null, ?int $departmentId = null): array
    {
        $query = Leave::query();

        if ($startDate && $endDate) {
            $query->whereBetween('start_date', [$startDate, $endDate]);
        }

        if ($departmentId) {
            $query->whereHas('user', function ($q) use ($departmentId) {
                $q->where('department_id', $departmentId);
            });
        }

        $leaves = $query->with(['user.department', 'leaveType'])->get();

        return [
            'start_date' => $startDate?->toDateString(),
            'end_date' => $endDate?->toDateString(),
            'total_leaves' => $leaves->count(),
            'by_type' => $leaves->groupBy('leave_type_id')->map(function ($group) {
                return [
                    'type' => $group->first()->leaveType?->name_ar ?? $group->first()->leaveType?->name ?? 'غير محدد',
                    'count' => $group->unique('user_id')->count(),
                    'total_days' => $group->sum('total_days'),
                ];
            })->values(),
            'by_status' => $leaves->groupBy('status')->map(function ($group) {
                return [
                    'status' => $group->first()->status,
                    'count' => $group->unique('user_id')->count(),
                ];
            })->values(),
            'by_department' => $leaves->groupBy(function ($leave) {
                return $leave->user->department_id ?? 'null';
            })->map(function ($group) {
                return [
                    'department_name' => $group->first()->user->department?->name ?? 'غير محدد',
                    'count' => $group->unique('user_id')->count(),
                    'total_days' => $group->sum('total_days'),
                ];
            })->values(),
            'leaves' => $leaves->map(fn ($l) => [
                'id' => $l->id,
                'employee_name' => $l->user->name,
                'employee_code' => $l->user->employee_code ?? '-',
                'email' => $l->user->email,
                'phone' => $l->user->phone,
                'department' => $l->user->department?->name,
                'leave_type' => $l->leaveType?->name_ar ?? $l->leaveType?->name ?? 'غير محدد',
                'start_date' => $l->start_date->toDateString(),
                'end_date' => $l->end_date->toDateString(),
                'total_days' => $l->total_days,
                'status' => $l->status,
            ]),
        ];
    }

    /**
     * Project Reports
     */

    /**
     * Project Performance Report
     */
    public function getProjectPerformanceReport(?Carbon $startDate = null, ?Carbon $endDate = null, ?int $clientId = null): array
    {
        $query = Project::query()
            ->with('client:id,name')
            ->withCount('tasks')
            ->withCount([
                'tasks as completed_tasks_count' => function ($q) {
                    $q->where('status', 'completed');
                },
            ]);

        if ($clientId) {
            $query->where('client_id', $clientId);
        }

        if ($startDate && $endDate) {
            $query->whereBetween('start_date', [$startDate, $endDate]);
        }

        $projects = $query->withExists('contracts')->get([
            'id',
            'code',
            'name',
            'client_id',
            'status',
            'progress',
            'start_date',
            'end_date',
            'budget',
        ]);

        $clientIds = $projects->pluck('client_id')->filter()->unique()->values();
        $projectIds = $projects->pluck('id')->values();

        /** إيراد مباشر لكل مشروع (فواتير مدفوعة مربوطة بـ project_id) */
        $revenueByProject = [];
        if ($projectIds->isNotEmpty()) {
            $revenueQuery = Invoice::query()
                ->where('status', 'paid')
                ->whereNotNull('project_id')
                ->whereIn('project_id', $projectIds);

            if ($startDate && $endDate) {
                $revenueQuery->whereBetween('invoice_date', [$startDate, $endDate]);
            }

            $revenueByProject = $revenueQuery
                ->select('project_id', DB::raw('SUM(total * exchange_rate) as total_revenue'))
                ->groupBy('project_id')
                ->pluck('total_revenue', 'project_id')
                ->map(fn ($v) => (float) $v)
                ->all();
        }

        /**
         * فواتير مدفوعة بدون مشروع: توزيع بالتساوي على مشاريع نفس العميل الظاهرة في التقرير
         * (أدق من تكرار إجمالي العميل على كل مشروع).
         */
        $orphanRevenueByClient = [];
        if ($clientIds->isNotEmpty()) {
            $orphanQuery = Invoice::query()
                ->where('status', 'paid')
                ->whereNull('project_id')
                ->whereIn('client_id', $clientIds);

            if ($startDate && $endDate) {
                $orphanQuery->whereBetween('invoice_date', [$startDate, $endDate]);
            }

            $orphanRevenueByClient = $orphanQuery
                ->select('client_id', DB::raw('SUM(total * exchange_rate) as total_revenue'))
                ->groupBy('client_id')
                ->pluck('total_revenue', 'client_id')
                ->map(fn ($v) => (float) $v)
                ->all();
        }

        $projectCountByClient = $projects
            ->filter(fn ($p) => $p->client_id !== null)
            ->countBy('client_id');

        $costsByProject = [];
        if ($projectIds->isNotEmpty()) {
            $costsQuery = Expense::query()
                ->whereIn('status', ['approved', 'paid'])
                ->whereIn('project_id', $projectIds);

            if ($startDate && $endDate) {
                $costsQuery->whereBetween('expense_date', [$startDate, $endDate]);
            }

            $costsByProject = $costsQuery
                ->select('project_id', DB::raw('SUM(amount * exchange_rate) as total_costs'))
                ->groupBy('project_id')
                ->pluck('total_costs', 'project_id')
                ->all();
        }

        $performance = $projects->map(function ($project) use (
            $revenueByProject,
            $orphanRevenueByClient,
            $costsByProject,
            $projectCountByClient
        ) {
            $totalTasks = (int) ($project->tasks_count ?? 0);
            $completedTasks = (int) ($project->completed_tasks_count ?? 0);
            $completionRate = $totalTasks > 0 ? round(($completedTasks / $totalTasks) * 100, 2) : 0;

            $directRevenue = (float) ($revenueByProject[$project->id] ?? 0);
            $clientId = $project->client_id;
            $siblingCount = $clientId !== null ? (int) ($projectCountByClient[$clientId] ?? 0) : 0;
            $orphanShare = ($siblingCount > 0)
                ? ((float) ($orphanRevenueByClient[$clientId] ?? 0)) / $siblingCount
                : 0.0;
            $revenue = $directRevenue + $orphanShare;
            $costs = (float) ($costsByProject[$project->id] ?? 0);

            $profit = $revenue - $costs;
            $margin = $revenue > 0 ? round(($profit / $revenue) * 100, 2) : 0;

            return [
                'project_id' => $project->id,
                'project_code' => $project->code,
                'project_name' => $project->name,
                'client_name' => $project->client?->name,
                'status' => $project->status,
                'progress' => $project->progress,
                'start_date' => $project->start_date?->toDateString(),
                'end_date' => $project->end_date?->toDateString(),
                'budget' => $project->hidesBudgetFrom(auth()->user()) ? null : $project->budget,
                'total_tasks' => $totalTasks,
                'completed_tasks' => $completedTasks,
                'completion_rate' => $completionRate,
                'revenue' => $revenue,
                'costs' => $costs,
                'profit' => $profit,
                'margin' => $margin,
            ];
        });

        return [
            'start_date' => $startDate?->toDateString(),
            'end_date' => $endDate?->toDateString(),
            'total_projects' => $projects->count(),
            'by_status' => $projects->groupBy('status')->map(function ($group) {
                return [
                    'status' => $group->first()->status,
                    'count' => $group->unique('user_id')->count(),
                ];
            })->values(),
            'performance' => $performance,
            'summary' => [
                'total_revenue' => $performance->sum('revenue'),
                'total_costs' => $performance->sum('costs'),
                'total_profit' => $performance->sum('profit'),
                'average_completion_rate' => $performance->avg('completion_rate'),
            ],
        ];
    }

    /**
     * Task Report
     */
    public function getTaskReport(?Carbon $startDate = null, ?Carbon $endDate = null, ?int $projectId = null, ?int $assignedTo = null): array
    {
        $query = Task::query();

        if ($projectId) {
            $query->where('project_id', $projectId);
        }

        if ($assignedTo) {
            $query->where('assigned_to', $assignedTo);
        }

        if ($startDate && $endDate) {
            // لا تستبعد المهام بدون تاريخ استحقاق عند تطبيق نطاق زمني (تبقى ضمن نطاق المشروع كامل)
            $query->where(function ($q) use ($startDate, $endDate) {
                $q->whereBetween('due_date', [$startDate->toDateString(), $endDate->toDateString()])
                    ->orWhereNull('due_date');
            });
        }

        $totalTasks = (clone $query)->count();

        $overdueCount = (clone $query)
            ->whereNotIn('status', ['completed', 'cancelled'])
            ->whereNotNull('due_date')
            ->whereDate('due_date', '<', Carbon::today()->toDateString())
            ->count();

        $tasks = (clone $query)
            ->select([
                'id',
                'name',
                'project_id',
                'assigned_to',
                'status',
                'priority',
                'due_date',
            ])
            ->with([
                'project:id,name',
                'assignedUser:id,name',
            ])
            ->orderByDesc('due_date')
            ->get();

        $byStatus = (clone $query)
            ->select('status', DB::raw('COUNT(*) as count'))
            ->groupBy('status')
            ->get()
            ->map(fn ($row) => [
                'status' => $row->status ?? 'unknown',
                'count' => (int) $row->count,
            ])
            ->values();

        $byPriority = (clone $query)
            ->select('priority', DB::raw('COUNT(*) as count'))
            ->groupBy('priority')
            ->get()
            ->map(fn ($row) => [
                'priority' => $row->priority ?? 'unknown',
                'count' => (int) $row->count,
            ])
            ->values();

        $byProject = (clone $query)
            ->leftJoin('projects', 'tasks.project_id', '=', 'projects.id')
            ->selectRaw("
                COALESCE(projects.name, 'غير محدد') as project_name,
                COUNT(tasks.id) as count,
                SUM(CASE WHEN tasks.status = 'completed' THEN 1 ELSE 0 END) as completed
            ")
            ->groupBy('tasks.project_id', 'projects.name')
            ->orderByDesc('count')
            ->get()
            ->map(fn ($row) => [
                'project_name' => $row->project_name,
                'count' => (int) $row->count,
                'completed' => (int) $row->completed,
            ])
            ->values();

        return [
            'start_date' => $startDate?->toDateString(),
            'end_date' => $endDate?->toDateString(),
            'total_tasks' => $totalTasks,
            'overdue_count' => $overdueCount,
            'by_status' => $byStatus,
            'by_priority' => $byPriority,
            'by_project' => $byProject,
            'tasks' => $tasks->map(fn ($t) => [
                'id' => $t->id,
                'title' => $t->name,
                'project_name' => $t->project?->name,
                'assigned_to' => $t->assignedUser?->name,
                'status' => $t->status,
                'priority' => $t->priority,
                'due_date' => $t->due_date?->toDateString(),
            ]),
        ];
    }

    /**
     * Inventory Reports
     */

    /**
     * Inventory Summary Report
     */
    public function getInventorySummary(?int $categoryId = null): array
    {
        $query = InventoryItem::query();

        if ($categoryId) {
            $query->where('category', $categoryId);
        }

        $items = $query->get();
        $assets = Asset::with('inventoryItem')->get();

        return [
            'total_items' => $items->count(),
            'total_assets' => $assets->count(),
            'by_category' => $items->groupBy('category')->map(function ($group) {
                return [
                    'category' => $group->first()->category ?? 'غير محدد',
                    'count' => $group->unique('user_id')->count(),
                    'total_value' => $group->sum('purchase_price') ?? 0,
                ];
            })->values(),
            'by_status' => $assets->groupBy('status')->map(function ($group) {
                return [
                    'status' => $group->first()->status ?? 'غير محدد',
                    'count' => $group->unique('user_id')->count(),
                ];
            })->values(),
            'total_value' => $items->sum('purchase_price') ?? 0,
        ];
    }

    /**
     * Asset Utilization Report
     */
    public function getAssetUtilization(): array
    {
        $assets = Asset::with(['inventoryItem'])->get();

        return [
            'total_assets' => $assets->count(),
            'available' => $assets->where('status', 'available')->count(),
            'assigned' => $assets->where('status', 'assigned')->count(),
            'maintenance' => $assets->where('status', 'maintenance')->count(),
            'retired' => $assets->where('status', 'retired')->count(),
            'utilization_rate' => $assets->count() > 0
                ? round(($assets->where('status', 'assigned')->count() / $assets->count()) * 100, 2)
                : 0,
            'by_category' => $assets->groupBy(function ($asset) {
                return $asset->inventoryItem?->category ?? 'غير محدد';
            })->map(function ($group) {
                $firstAsset = $group->first();

                return [
                    'category' => $firstAsset->inventoryItem?->category ?? 'غير محدد',
                    'total' => $group->count(),
                    'assigned' => $group->where('status', 'assigned')->count(),
                ];
            })->values(),
        ];
    }

    /**
     * Branch & Custody Reports
     */

    /**
     * Branch Performance Report
     */
    public function getBranchPerformanceReport(?Carbon $startDate = null, ?Carbon $endDate = null, ?int $branchId = null): array
    {
        $custodyScoped = function ($query) use ($startDate, $endDate) {
            if ($startDate && $endDate) {
                $query->whereBetween('created_at', [$startDate, $endDate]);
            }
        };

        $branches = Branch::query()
            ->select(['id', 'name', 'code', 'is_active'])
            ->withCount('users')
            ->withCount(['custodies as total_custodies' => $custodyScoped])
            ->withSum(['custodies as total_custody_amount' => $custodyScoped], 'amount')
            ->withSum(['custodies as total_custody_expenses' => $custodyScoped], 'total_expenses')
            ->when($branchId, fn ($q) => $q->whereKey((int) $branchId))
            ->orderBy('name')
            ->get();

        return [
            'start_date' => $startDate?->toDateString(),
            'end_date' => $endDate?->toDateString(),
            'total_branches' => $branches->count(),
            'active_branches' => $branches->where('is_active', true)->count(),
            'by_branch' => $branches->map(function ($branch) {
                return [
                    'branch_id' => $branch->id,
                    'branch_name' => $branch->name,
                    'branch_code' => $branch->code,
                    'total_employees' => (int) ($branch->users_count ?? 0),
                    'total_custodies' => (int) ($branch->total_custodies ?? 0),
                    'total_custody_amount' => (float) ($branch->total_custody_amount ?? 0),
                    'total_custody_expenses' => (float) ($branch->total_custody_expenses ?? 0),
                ];
            }),
        ];
    }

    /**
     * Custody Report
     */
    public function getCustodyReport(?Carbon $startDate = null, ?Carbon $endDate = null, ?int $branchId = null, ?int $employeeId = null): array
    {
        $query = Custody::query();

        if ($startDate && $endDate) {
            $query->whereBetween('created_at', [$startDate, $endDate]);
        }

        if ($branchId) {
            $query->whereHas('employee', function ($q) use ($branchId) {
                $q->where('branch_id', (int) $branchId);
            });
        }

        if ($employeeId) {
            $query->where('employee_id', $employeeId);
        }

        $custodies = $query->with(['employee:id,name,email,phone,employee_code', 'branch:id,name'])
            ->orderBy('created_at', 'desc')
            ->get();

        return [
            'start_date' => $startDate?->toDateString(),
            'end_date' => $endDate?->toDateString(),
            'total_custodies' => $custodies->count(),
            'total_amount' => $custodies->sum('amount') ?? 0,
            'total_expenses' => $custodies->sum('total_expenses') ?? 0,
            'total_remaining' => $custodies->sum('remaining_amount') ?? 0,
            'by_status' => $custodies->groupBy('status')->map(function ($group) {
                return [
                    'status' => $group->first()->status ?? 'غير محدد',
                    'count' => $group->unique('user_id')->count(),
                    'total_amount' => $group->sum('amount') ?? 0,
                ];
            })->values(),
            'by_branch' => $custodies->groupBy('branch_id')->map(function ($group) {
                return [
                    'branch_id' => $group->first()->branch?->id,
                    'branch_name' => $group->first()->branch?->name ?? 'غير محدد',
                    'count' => $group->unique('user_id')->count(),
                    'total_amount' => $group->sum('amount') ?? 0,
                ];
            })->values(),
            'by_employee' => $custodies->groupBy('employee_id')->map(function ($group) {
                return [
                    'employee_name' => $group->first()->employee?->name ?? 'غير محدد',
                    'count' => $group->unique('user_id')->count(),
                    'total_amount' => $group->sum('amount') ?? 0,
                ];
            })->values(),
            'custodies' => $custodies->map(fn ($c) => [
                'id' => $c->id,
                'code' => $c->code,
                'employee_name' => $c->employee?->name,
                'employee_code' => $c->employee?->employee_code ?? '-',
                'email' => $c->employee?->email,
                'phone' => $c->employee?->phone,
                'branch_id' => $c->branch?->id,
                'branch_name' => $c->branch?->name,
                'amount' => $c->amount,
                'total_expenses' => $c->total_expenses,
                'remaining_amount' => $c->remaining_amount,
                'status' => $c->status,
                'status_label' => $c->status_label,
            ]),
        ];
    }

    /**
     * Financial Summary Report (combines multiple financial metrics)
     */
    public function getFinancialSummary(?Carbon $startDate = null, ?Carbon $endDate = null): array
    {
        if (! $startDate || ! $endDate) {
            $startDate = Carbon::now()->startOfMonth();
            $endDate = Carbon::now()->endOfMonth();
        }

        $invoiceQuery = Invoice::query()
            ->select(['id', 'invoice_number', 'client_id', 'invoice_date', 'total', 'exchange_rate', 'status'])
            ->whereBetween('invoice_date', [$startDate, $endDate]);

        $invoiceTotals = (clone $invoiceQuery)
            ->select(DB::raw('COUNT(*) as total_invoices')) // select يمسح أعمدة القائمة: MySQL يرفضها مع المجاميع
            ->selectRaw('COALESCE(SUM(total * exchange_rate), 0) as total_amount')
            ->selectRaw("COALESCE(SUM(CASE WHEN status = 'paid' THEN total * exchange_rate ELSE 0 END), 0) as paid_amount")
            ->selectRaw("COALESCE(SUM(CASE WHEN status IN ('sent', 'partially_paid') THEN total * exchange_rate ELSE 0 END), 0) as pending_amount")
            ->first();

        $invoices = (clone $invoiceQuery)
            ->with(['client:id,name'])
            ->orderByDesc('invoice_date')
            ->get();

        $expenseQuery = Expense::query()
            ->select(['id', 'expense_number', 'description', 'category', 'project_id', 'expense_date', 'amount', 'exchange_rate', 'status'])
            ->whereBetween('expense_date', [$startDate, $endDate]);

        $expenseTotals = (clone $expenseQuery)
            ->select(DB::raw('COUNT(*) as total_expenses'))
            ->selectRaw('COALESCE(SUM(amount * exchange_rate), 0) as total_amount')
            ->selectRaw("COALESCE(SUM(CASE WHEN status = 'approved' THEN amount * exchange_rate ELSE 0 END), 0) as approved_amount")
            ->selectRaw("COALESCE(SUM(CASE WHEN status = 'paid' THEN amount * exchange_rate ELSE 0 END), 0) as paid_amount")
            ->selectRaw("COALESCE(SUM(CASE WHEN status IN ('approved', 'paid') THEN amount * exchange_rate ELSE 0 END), 0) as approved_or_paid_amount")
            ->first();

        $expenses = (clone $expenseQuery)
            ->with(['project:id,name,client_id', 'project.client:id,name'])
            ->orderByDesc('expense_date')
            ->get();

        $expensesByCategory = (clone $expenseQuery)
            ->select(DB::raw("COALESCE(category, 'غير محدد') as category"))
            ->selectRaw('COUNT(*) as count')
            ->selectRaw('COALESCE(SUM(amount * exchange_rate), 0) as total')
            ->groupBy('category')
            ->get();

        $paymentQuery = Payment::query()
            ->select(['id', 'payment_number', 'invoice_id', 'bank_account_id', 'payment_date', 'amount', 'exchange_rate', 'payment_method', 'status'])
            ->whereBetween('payment_date', [$startDate, $endDate]);

        $paymentTotals = (clone $paymentQuery)
            ->select(DB::raw('COUNT(*) as total_payments'))
            ->selectRaw('COALESCE(SUM(amount * exchange_rate), 0) as total_amount')
            ->first();

        $payments = (clone $paymentQuery)
            ->with(['invoice:id,invoice_number', 'bankAccount:id,account_name'])
            ->orderByDesc('payment_date')
            ->get();

        return [
            'start_date' => $startDate->toDateString(),
            'end_date' => $endDate->toDateString(),
            'revenue' => [
                'total_invoices' => (int) ($invoiceTotals->total_invoices ?? 0),
                'total_amount' => (float) ($invoiceTotals->total_amount ?? 0),
                'paid_amount' => (float) ($invoiceTotals->paid_amount ?? 0),
                'pending_amount' => (float) ($invoiceTotals->pending_amount ?? 0),
                'invoices' => $invoices->map(fn ($inv) => [
                    'id' => $inv->id,
                    'invoice_number' => $inv->invoice_number ?? '-',
                    'client_name' => $inv->client?->name ?? 'غير محدد',
                    'invoice_date' => $inv->invoice_date?->format('Y-m-d') ?? '-',
                    'total' => $inv->toEgp($inv->total),
                    'status' => $inv->status ?? 'draft',
                    'paid_amount' => $inv->toEgp($inv->paid_amount),
                ]),
            ],
            'expenses' => [
                'total_expenses' => (int) ($expenseTotals->total_expenses ?? 0),
                'total_amount' => (float) ($expenseTotals->total_amount ?? 0),
                'approved_amount' => (float) ($expenseTotals->approved_amount ?? 0),
                'paid_amount' => (float) ($expenseTotals->paid_amount ?? 0),
                'expenses' => $expenses->map(fn ($exp) => [
                    'id' => $exp->id,
                    'expense_number' => $exp->expense_number ?? '-',
                    'description' => $exp->description ?? '-',
                    'category' => $exp->category ?? 'غير محدد',
                    'project_name' => $exp->project?->name ?? '-',
                    'client_name' => $exp->project?->client?->name ?? '-',
                    'expense_date' => $exp->expense_date?->format('Y-m-d') ?? '-',
                    'amount' => $exp->toEgp($exp->amount),
                    'status' => $exp->status ?? 'pending',
                ]),
                'by_category' => $expensesByCategory->map(fn ($row) => [
                    'category' => $row->category ?? 'غير محدد',
                    'count' => (int) ($row->count ?? 0),
                    'total' => (float) ($row->total ?? 0),
                ])->values(),
            ],
            'payments' => [
                'total_payments' => (int) ($paymentTotals->total_payments ?? 0),
                'total_amount' => (float) ($paymentTotals->total_amount ?? 0),
                'payments' => $payments->map(fn ($pay) => [
                    'id' => $pay->id,
                    'payment_number' => $pay->payment_number ?? '-',
                    'invoice_number' => $pay->invoice?->invoice_number ?? '-',
                    'bank_account' => $pay->bankAccount?->account_name ?? '-',
                    'payment_date' => $pay->payment_date?->format('Y-m-d') ?? '-',
                    'amount' => $pay->toEgp($pay->amount),
                    'payment_method' => $pay->payment_method ?? '-',
                    'status' => $pay->status ?? 'pending',
                ]),
            ],
            'net_income' => (float) (($invoiceTotals->paid_amount ?? 0) - ($expenseTotals->approved_or_paid_amount ?? 0)),
        ];
    }

    /**
     * Financial Reports - Delegates to FinanceReportService
     */
    public function getTrialBalance($periodId = null, ?Carbon $startDate = null, ?Carbon $endDate = null): array
    {
        $reportService = app(FinanceReportService::class);
        $period = $periodId ? \App\Models\Finance\FiscalPeriod::find($periodId) : null;

        return $reportService->getTrialBalance($period, $startDate, $endDate);
    }

    public function getBalanceSheet($periodId = null, ?Carbon $date = null): array
    {
        $reportService = app(FinanceReportService::class);
        $period = $periodId ? \App\Models\Finance\FiscalPeriod::find($periodId) : null;

        return $reportService->getBalanceSheet($period, $date);
    }

    public function getIncomeStatement($periodId = null, ?Carbon $startDate = null, ?Carbon $endDate = null): array
    {
        $reportService = app(FinanceReportService::class);
        $period = $periodId ? \App\Models\Finance\FiscalPeriod::find($periodId) : null;

        return $reportService->getIncomeStatement($period, $startDate, $endDate);
    }

    public function getCashFlow($periodId = null, ?Carbon $startDate = null, ?Carbon $endDate = null): array
    {
        $reportService = app(FinanceReportService::class);
        $period = $periodId ? \App\Models\Finance\FiscalPeriod::find($periodId) : null;

        return $reportService->getCashFlow($period, $startDate, $endDate);
    }

    public function getAccountsReceivable(?Carbon $date = null): array
    {
        $reportService = app(FinanceReportService::class);

        return $reportService->getAccountsReceivableAging($date ?? Carbon::now());
    }

    public function getAccountsPayable(?Carbon $date = null): array
    {
        $reportService = app(FinanceReportService::class);

        return $reportService->getAccountsPayableAging($date ?? Carbon::now());
    }

    public function getExpenseReport($periodId = null, ?Carbon $startDate = null, ?Carbon $endDate = null, ?int $projectId = null, ?int $departmentId = null): array
    {
        $reportService = app(FinanceReportService::class);
        $period = $periodId ? \App\Models\Finance\FiscalPeriod::find($periodId) : null;

        return $reportService->getExpenseReport($period, $startDate, $endDate, $projectId, $departmentId);
    }

    public function getProjectProfitability($periodId = null, ?Carbon $startDate = null, ?Carbon $endDate = null, ?int $projectId = null): array
    {
        $reportService = app(FinanceReportService::class);
        $period = $periodId ? \App\Models\Finance\FiscalPeriod::find($periodId) : null;

        return $reportService->getProjectProfitability($period, $startDate, $endDate, $projectId);
    }
}
