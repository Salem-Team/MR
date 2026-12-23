<?php

namespace App\Http\Controllers\Work;

use App\Events\Finance\ExpenseApproved;
use App\Http\Controllers\Controller;
use App\Models\Client;
use App\Models\ClientActivity;
use App\Models\Finance\Expense;
use App\Models\Finance\FiscalPeriod;
use App\Models\Project;
use App\Models\Task;
use App\Models\User;
use App\Services\ClientService;
use App\Support\Work\ProjectTeamHelper;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\ToArray;
use Maatwebsite\Excel\Concerns\WithMultipleSheets;
use Maatwebsite\Excel\Concerns\WithTitle;
use Maatwebsite\Excel\Facades\Excel;
use PhpOffice\PhpSpreadsheet\Shared\Date;

/**
 * استيراد ملف مشروع: 3 شيتات (المشاريع، المهام، المصروفات) في معاملة واحدة؛ أي صف خاطئ يلغي الملف كله.
 * الميزانية تُحفظ كإجمالي فقط (بلا رسوم/أتعاب) فلا تُنشأ فاتورة تلقائية.
 */
class ProjectImportController extends Controller
{
    private const SHEETS = [
        'المشاريع' => ['اسم المشروع', 'العميل', 'الحالة', 'تاريخ البدء', 'تاريخ الانتهاء', 'الميزانية', 'مدير المشروع', 'المدينة'],
        'المهام' => ['اسم المشروع', 'المهمة', 'المسؤول', 'الأولوية', 'الحالة', 'تاريخ البدء', 'تاريخ الاستحقاق'],
        'المصروفات' => ['اسم المشروع', 'الفئة', 'الوصف', 'المبلغ', 'التاريخ', 'الحالة'],
    ];

    private const PROJECT_STATUS = ['تخطيط' => 'planning', 'قيد التنفيذ' => 'in_progress', 'متوقف' => 'on_hold', 'مكتمل' => 'completed', 'ملغي' => 'cancelled'];

    private const TASK_STATUS = ['جديدة' => 'todo', 'قيد التنفيذ' => 'in_progress', 'مراجعة' => 'review', 'مكتملة' => 'completed', 'ملغاة' => 'cancelled'];

    private const PRIORITY = ['منخفضة' => 'low', 'متوسطة' => 'medium', 'عالية' => 'high', 'عاجلة' => 'urgent'];

    private const EXPENSE_STATUS = ['معلق' => 'pending', 'معتمد' => 'approved'];

    public function template(Request $request, ClientService $clients)
    {
        $this->authorize('work.projects.create');
        $first = $clients->clientsForPicker($request)->first();
        $client = $first ? ($first->company ?: $first->name) : '';
        $me = $request->user()->name;
        $day = fn (int $add) => now()->addDays($add)->toDateString();
        $name = 'مشروع تجريبي '.now()->format('H:i');

        $rows = [
            'المشاريع' => [[$name, $client, 'قيد التنفيذ', $day(-30), $day(60), 250000, $me, 'القاهرة']],
            'المهام' => [
                [$name, 'رفع المقاسات', $me, 'عالية', 'مكتملة', $day(-28), $day(-20)],
                [$name, 'توريد الخامات', $me, 'متوسطة', 'قيد التنفيذ', $day(-10), $day(10)],
                [$name, 'التسليم الابتدائي', '', 'منخفضة', 'جديدة', $day(30), $day(55)],
            ],
            'المصروفات' => [[$name, 'خامات', 'دفعة خامات', 15000, $day(-5), 'معتمد']],
        ];

        $sheets = [];
        foreach (self::SHEETS as $title => $head) {
            $sheets[] = new class($title, [$head, ...$rows[$title]]) implements FromArray, ShouldAutoSize, WithTitle
            {
                public function __construct(private string $name, private array $data) {}

                public function array(): array
                {
                    return $this->data;
                }

                public function title(): string
                {
                    return $this->name;
                }
            };
        }

        return Excel::download(new class($sheets) implements WithMultipleSheets
        {
            public function __construct(private array $list) {}

            public function sheets(): array
            {
                return $this->list;
            }
        }, 'projects-import-template.xlsx');
    }

    public function import(Request $request, ClientService $clientService): RedirectResponse
    {
        $this->authorize('work.projects.create');
        $user = $request->user();
        abort_if($user->role === 'client', 403);
        $request->validate(['file' => ['required', 'file', 'mimes:xlsx,xls', 'extensions:xlsx,xls', 'max:10240']]);

        try {
            $book = Excel::toArray(new class implements ToArray
            {
                public function array(array $array): void {}
            }, $request->file('file'));
        } catch (\Throwable) {
            $this->fail('الملف غير صالح أو تالف');
        }

        $sheets = [];
        foreach (array_keys(self::SHEETS) as $i => $title) {
            $head = self::SHEETS[$title];
            $rows = $book[$i] ?? [];
            $first = array_map(fn ($v) => trim((string) $v), array_slice(array_shift($rows) ?? [], 0, count($head)));
            if ($first !== $head) {
                $this->fail("أعمدة شيت «{$title}» لا تطابق النموذج. نزّل نموذج الاستيراد واستخدم نفس الأعمدة.");
            }
            $sheets[$title] = [];
            foreach ($rows as $n => $r) {
                $r = array_map(fn ($v) => is_string($v) ? (trim($v) === '' ? null : trim($v)) : $v, array_slice(array_pad($r, count($head), null), 0, count($head)));
                if (array_filter($r, fn ($v) => $v !== null)) {
                    $sheets[$title][$n + 2] = $r;
                }
            }
            if (count($sheets[$title]) > 500) {
                $this->fail('الحد الأقصى 500 صف في الشيت الواحد');
            }
        }
        if (! $sheets['المشاريع']) {
            $this->fail('شيت «المشاريع» لا يحتوي على صفوف');
        }
        if ($sheets['المهام'] && ! $user->can('work.tasks.create')) {
            $this->fail('لا تملك صلاحية إضافة المهام');
        }
        if ($sheets['المصروفات'] && ($user->isMoneyBlind() || ! $user->can('finance.expenses.create'))) {
            $this->fail('لا تملك صلاحية إضافة المصروفات');
        }

        $clients = $clientService->clientsForPicker($request);
        $users = User::query()->whereHrEmployeesRoster()->get(['id', 'name']);
        $approved = [];

        DB::transaction(function () use ($sheets, $user, $clients, $users, &$approved) {
            $errors = [];
            $projects = [];
            $each = function (string $sheet, callable $fn) use ($sheets, &$errors) {
                foreach ($sheets[$sheet] as $line => $r) {
                    try {
                        $fn($r);
                    } catch (ValidationException $e) {
                        $errors[] = "{$sheet} – الصف {$line}: ".collect($e->errors())->flatten()->first();
                    }
                }
            };

            $each('المشاريع', function (array $r) use (&$projects, $user, $clients, $users) {
                [$name, $clientName, $status, $start, $end, $budget, $manager, $city] = $r;
                if ($budget !== null && $user->isMoneyBlind()) {
                    $this->fail('لا تملك صلاحية إدخال الميزانية');
                }
                $data = $this->check([
                    'name' => $name,
                    'status' => self::PROJECT_STATUS[$status] ?? null,
                    'start_date' => $this->date($start),
                    'end_date' => $this->date($end),
                    'budget' => $budget,
                    'city' => $city,
                ], [
                    'name' => 'required|string|max:255',
                    'status' => 'required',
                    'start_date' => 'required|date',
                    'end_date' => 'nullable|date|after:start_date',
                    'budget' => 'nullable|numeric|min:0',
                    'city' => 'nullable|string|max:255',
                ], ['name' => 'اسم المشروع', 'status' => 'الحالة', 'start_date' => 'تاريخ البدء', 'end_date' => 'تاريخ الانتهاء', 'budget' => 'الميزانية', 'city' => 'المدينة']);

                if (isset($projects[$data['name']]) || Project::query()->where('name', $data['name'])->exists()) {
                    $this->fail("يوجد مشروع بنفس الاسم «{$data['name']}»");
                }
                $client = null;
                if ($clientName !== null) {
                    $found = $clients->filter(fn (Client $c) => $c->company === $clientName || $c->name === $clientName);
                    if ($found->count() !== 1) {
                        $this->fail($found->isEmpty() ? "العميل «{$clientName}» غير موجود" : "أكثر من عميل باسم «{$clientName}»");
                    }
                    $client = $found->first();
                }
                $managerId = $this->userId($users, $manager);
                $branchId = Client::branchIdForClient($client?->id);

                $project = Project::create([
                    ...$data,
                    'budget' => $budget === null ? null : ['total' => (float) $budget],
                    'client_id' => $client?->id,
                    'project_manager_id' => $managerId,
                    'branch_id' => $branchId,
                    'code' => Project::allocateNextCode((int) date('Y'), $branchId),
                    'progress' => 0,
                    'created_by' => $user->id,
                ]);
                $project->teamMembers()->attach(ProjectTeamHelper::mergeProjectManagerIntoTeamIds($managerId, []));
                if ($client) {
                    ClientActivity::log($client->id, $user->id, 'project_created', 'تم إنشاء مشروع: '.$project->name.' ('.$project->code.')', 'Project', $project->id, null, $project->name);
                }
                $projects[$data['name']] = $project;
            });

            $projectFor = function (?string $name) use (&$projects): Project {
                return $projects[$name] ?? $this->fail("المشروع «{$name}» غير موجود في شيت المشاريع");
            };

            $each('المهام', function (array $r) use ($projectFor, $user, $users) {
                [$projectName, $name, $assignee, $priority, $status, $start, $due] = $r;
                $project = $projectFor($projectName);
                $data = $this->check([
                    'name' => $name,
                    'priority' => self::PRIORITY[$priority] ?? null,
                    'status' => self::TASK_STATUS[$status] ?? null,
                    'start_date' => $this->date($start),
                    'due_date' => $this->date($due),
                ], [
                    'name' => 'required|string|max:255',
                    'priority' => 'required',
                    'status' => 'required',
                    'start_date' => 'nullable|date',
                    'due_date' => $start !== null ? 'nullable|date|after_or_equal:start_date' : 'nullable|date',
                ], ['name' => 'المهمة', 'priority' => 'الأولوية', 'status' => 'الحالة', 'start_date' => 'تاريخ البدء', 'due_date' => 'تاريخ الاستحقاق']);
                $assigneeId = $this->userId($users, $assignee);
                // المسؤول غير العضو يُضاف لفريق المشروع (نفس شرط إسناد المهام)
                if ($assigneeId) {
                    $project->teamMembers()->syncWithoutDetaching([$assigneeId]);
                }
                Task::create([
                    ...$data,
                    'project_id' => $project->id,
                    'assigned_to' => $assigneeId,
                    'progress' => 0,
                    'created_by' => $user->id,
                    'completed_at' => $data['status'] === 'completed' ? now() : null,
                ])->recalculateProgress();
            });

            $each('المصروفات', function (array $r) use ($projectFor, $user, &$approved) {
                [$projectName, $category, $description, $amount, $date, $status] = $r;
                $project = $projectFor($projectName);
                $data = $this->check([
                    'category' => $category,
                    'description' => $description,
                    'amount' => $amount,
                    'expense_date' => $this->date($date),
                    'status' => self::EXPENSE_STATUS[$status] ?? null,
                ], [
                    'category' => 'required|string|max:255',
                    'description' => 'required|string|max:5000',
                    'amount' => 'required|numeric|min:0',
                    'expense_date' => 'required|date',
                    'status' => 'required',
                ], ['category' => 'الفئة', 'description' => 'الوصف', 'amount' => 'المبلغ', 'expense_date' => 'التاريخ', 'status' => 'الحالة']);
                $expense = Expense::create([
                    ...$data,
                    'currency' => 'EGP',
                    'project_id' => $project->id,
                    'created_by' => $user->id,
                    'fiscal_period_id' => FiscalPeriod::getPeriodForDate($data['expense_date'])?->id,
                ]);
                if ($data['status'] === 'approved') {
                    $approved[] = $expense;
                }
            });

            if ($errors) {
                $this->fail(implode("\n", array_slice($errors, 0, 20)));
            }
            foreach ($projects as $project) {
                $project->syncStatusFromTasks();
            }
        });

        // القيود المحاسبية بعد نجاح الملف كله، مثل شاشة المصروفات
        foreach ($approved as $expense) {
            event(new ExpenseApproved($expense));
        }

        return back()->with('success', 'تم استيراد '.count($sheets['المشاريع']).' مشروع، '.count($sheets['المهام']).' مهمة، '.count($sheets['المصروفات']).' مصروف');
    }

    private function fail(string $message): never
    {
        throw ValidationException::withMessages(['file' => $message]);
    }

    private function check(array $data, array $rules, array $names): array
    {
        return Validator::make($data, $rules, [
            'required' => ':attribute: قيمة مطلوبة أو غير معروفة',
            'numeric' => ':attribute: يجب أن يكون رقماً',
            'date' => ':attribute: تاريخ غير صحيح',
            'after' => ':attribute: يجب أن يكون بعد تاريخ البدء',
            'after_or_equal' => ':attribute: لا يسبق تاريخ البدء',
            'min' => ':attribute: لا يقل عن صفر',
            'max' => ':attribute: أطول من المسموح',
        ], $names)->validate();
    }

    /** Excel يعيد التاريخ رقماً تسلسلياً أو نصاً. */
    private function date(mixed $value): mixed
    {
        return is_numeric($value) ? Date::excelToDateTimeObject($value)->format('Y-m-d') : $value;
    }

    private function userId($users, ?string $name): ?int
    {
        if ($name === null) {
            return null;
        }
        $found = $users->where('name', $name);
        if ($found->count() !== 1) {
            $this->fail($found->isEmpty() ? "الموظف «{$name}» غير موجود" : "أكثر من موظف باسم «{$name}»");
        }

        return $found->first()->id;
    }
}
