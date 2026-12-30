<?php

namespace App\Imports;

use App\Models\Department;
use App\Models\Designation;
use App\Models\Role;
use App\Models\User;
use App\Services\JobTitleSync;
use App\Services\Security\RbacEscalationGuard;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Maatwebsite\Excel\Concerns\ToCollection;
use Maatwebsite\Excel\Concerns\WithMultipleSheets;
use PhpOffice\PhpSpreadsheet\Shared\Date;

class EmployeesImport implements ToCollection, WithMultipleSheets
{
    /** Column key => header label used by the downloadable template. */
    public const COLUMNS = [
        'first_name' => 'الاسم الأول *',
        'last_name' => 'اسم العائلة *',
        'email' => 'البريد الإلكتروني *',
        'phone' => 'الهاتف *',
        'employee_code' => 'كود الموظف',
        'department' => 'القسم',
        'designation' => 'المسمى الوظيفي',
        'joining_date' => 'تاريخ التعيين (Y-m-d)',
        'gender' => 'النوع (male/female) *',
        'date_of_birth' => 'تاريخ الميلاد (Y-m-d) *',
        'address' => 'العنوان',
        'basic_salary' => 'الراتب الأساسي',
        'password' => 'كلمة المرور',
        'status' => 'الحالة (active/inactive/on_leave/terminated)',
        'marital_status' => 'الحالة الاجتماعية (single/married/divorced/widowed) *',
        'experience_years' => 'سنوات الخبرة *',
    ];

    // shortcut: rows are imported inside the web request, move to a queued job if files need more than this.
    private const MAX_ROWS = 500;

    private array $errors = [];

    private int $importedCount = 0;

    public function __construct(private ?int $branchId = null) {}

    /** First sheet only: the template's second sheet is instructions. */
    public function sheets(): array
    {
        return [0 => $this];
    }

    public function collection(Collection $rows)
    {
        $labels = array_flip(self::COLUMNS);
        $keys = collect($rows->shift())->map(function ($header) use ($labels) {
            $header = trim((string) $header);

            return $labels[$header] ?? $header;
        });

        if ($keys->intersect(['first_name', 'last_name', 'email'])->count() < 3) {
            $this->errors[] = 'أعمدة الملف غير مطابقة، استخدم النموذج المتاح للتحميل';

            return;
        }

        if ($rows->count() > self::MAX_ROWS) {
            $this->errors[] = 'الحد الأقصى '.self::MAX_ROWS.' موظف في الملف الواحد';

            return;
        }

        $role = Role::where('slug', 'employee')->first();

        foreach ($rows as $index => $cells) {
            $row = [];
            foreach ($keys as $i => $key) {
                $value = trim((string) ($cells[$i] ?? ''));
                $row[$key] = $value === '' ? null : $value;
            }

            if (array_filter($row) === []) {
                continue;
            }

            $line = 'صف '.($index + 2).': ';
            $row['joining_date'] = $this->parseDate($row['joining_date'] ?? null);
            $row['date_of_birth'] = $this->parseDate($row['date_of_birth'] ?? null);

            $validator = Validator::make($row, User::profileRules() + [
                'first_name' => 'required|max:255',
                'last_name' => 'required|max:255',
                'email' => 'required|email|max:255',
                'employee_code' => 'nullable|max:50',
                'department' => 'nullable|max:255',
                'designation' => 'nullable|max:255',
                'joining_date' => 'nullable|date_format:Y-m-d',
                'basic_salary' => 'nullable|numeric|min:0',
                'password' => 'nullable|min:8',
                'status' => 'nullable|in:active,inactive,on_leave,terminated',
            ], validation_short_messages(), self::COLUMNS);

            if ($validator->fails()) {
                $this->errors[] = $line.implode('، ', $validator->errors()->all());

                continue;
            }

            // Import only adds: an existing account is never overwritten.
            $exists = User::withTrashed()
                ->where('email', $row['email'])
                ->when($row['employee_code'] ?? null, fn ($q, $code) => $q->orWhere('employee_code', $code))
                ->exists();

            if ($exists) {
                $this->errors[] = $line.'البريد أو كود الموظف مسجل بالفعل';

                continue;
            }

            try {
                DB::transaction(fn () => $this->createEmployee($row, $role));
                $this->importedCount++;
            } catch (\Throwable $e) {
                report($e);
                $this->errors[] = $line.'تعذر الحفظ';
            }
        }
    }

    private function createEmployee(array $row, ?Role $role): void
    {
        $password = $row['password'] ?? Str::password(12, symbols: false);

        $designationId = ($name = $row['designation'] ?? null)
            ? Designation::firstOrCreate(['name' => $name], ['is_active' => true])->id
            : null;
        $titleRole = JobTitleSync::roleFor($designationId);
        if ($titleRole && auth()->user()) {
            RbacEscalationGuard::assertCanAssignRole(auth()->user(), $titleRole);
        }

        $user = User::createTrusted([
            'first_name' => $row['first_name'],
            'last_name' => $row['last_name'],
            'name' => $row['first_name'].' '.$row['last_name'],
            'email' => $row['email'],
            'phone' => $row['phone'],
            'employee_code' => $row['employee_code'] ?? User::generateEmployeeCode(),
            'department_id' => ($name = $row['department'] ?? null)
                ? Department::firstOrCreate(['name' => $name], ['code' => 'DEP-'.Str::upper(Str::random(6)), 'is_active' => true])->id
                : null,
            'designation_id' => $designationId,
            'branch_id' => $this->branchId,
            'joining_date' => $row['joining_date'],
            'date_of_birth' => $row['date_of_birth'],
            'gender' => $row['gender'],
            'marital_status' => $row['marital_status'],
            'experience_years' => (int) $row['experience_years'],
            'address' => $row['address'] ?? null,
            'salary' => auth()->user()?->canEditSalaries() ? ($row['basic_salary'] ?? 0) : 0,
            'status' => $row['status'] ?? 'active',
            'role' => 'employee',
            'password' => Hash::make($password),
            // Same as manual creation: HR can read the credentials from the employee page.
            'portal_password_recoverable' => $password,
        ]);

        if ($role) {
            $user->assignRole($role->id);
        }
        if (! $user->hasPermission('dashboard.view')) {
            $user->ensureDirectPermission('dashboard.view');
        }
    }

    /** Returns Y-m-d, or the raw value so validation rejects it. */
    private function parseDate(?string $date): ?string
    {
        if ($date === null) {
            return null;
        }

        if (is_numeric($date)) {
            return Date::excelToDateTimeObject((float) $date)->format('Y-m-d');
        }

        foreach (['Y-m-d', 'd/m/Y', 'd-m-Y'] as $format) {
            $parsed = \DateTime::createFromFormat('!'.$format, $date);
            if ($parsed !== false && (\DateTime::getLastErrors()['warning_count'] ?? 0) === 0) {
                return $parsed->format('Y-m-d');
            }
        }

        return $date;
    }

    public function getErrors(): array
    {
        return $this->errors;
    }

    public function getImportedCount(): int
    {
        return $this->importedCount;
    }
}
