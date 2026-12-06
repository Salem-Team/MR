<?php

namespace App\Imports;

use App\Models\Department;
use App\Models\Designation;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Hash;
use Maatwebsite\Excel\Concerns\SkipsOnFailure;
use Maatwebsite\Excel\Concerns\ToCollection;
use Maatwebsite\Excel\Concerns\WithHeadingRow;
use Maatwebsite\Excel\Concerns\WithValidation;
use Maatwebsite\Excel\Validators\Failure;

class EmployeesImport implements SkipsOnFailure, ToCollection, WithHeadingRow, WithValidation
{
    private array $errors = [];

    private int $importedCount = 0;

    private array $departmentsCache = [];

    private array $designationsCache = [];

    public function collection(Collection $rows)
    {
        // Pre-load departments and designations
        $this->departmentsCache = Department::pluck('id', 'name')->toArray();
        $this->designationsCache = Designation::pluck('id', 'name')->toArray();

        foreach ($rows as $index => $row) {
            try {
                // Get or create department
                $departmentId = $this->getDepartmentId($row['department'] ?? null);

                // Get or create designation
                $designationId = $this->getDesignationId($row['designation'] ?? null);

                // Check if employee exists by email or employee_code
                $existingEmployee = User::where('email', $row['email'])
                    ->orWhere('employee_code', $row['employee_code'] ?? null)
                    ->first();

                $employeeData = [
                    'first_name' => $row['first_name'],
                    'last_name' => $row['last_name'],
                    'name' => $row['first_name'].' '.$row['last_name'],
                    'email' => $row['email'],
                    'phone' => $row['phone'] ?? null,
                    'employee_code' => $row['employee_code'] ?? null,
                    'department_id' => $departmentId,
                    'designation_id' => $designationId,
                    'joining_date' => $this->parseDate($row['joining_date'] ?? null),
                    'gender' => $row['gender'] ?? 'male',
                    'date_of_birth' => $this->parseDate($row['date_of_birth'] ?? null),
                    'address' => $row['address'] ?? null,
                    'national_id' => $row['national_id'] ?? null,
                    'salary' => $row['basic_salary'] ?? 0,
                    'role' => 'employee',
                    'status' => $row['status'] ?? 'active',
                ];

                if ($existingEmployee) {
                    $salary = $employeeData['salary'];
                    $role = $employeeData['role'];
                    unset($employeeData['salary'], $employeeData['role']);
                    $existingEmployee->fill($employeeData);
                    $existingEmployee->forceFill(['salary' => $salary, 'role' => $role])->save();
                } else {
                    $employeeData['password'] = Hash::make($row['password'] ?? 'password123');
                    User::createTrusted($employeeData);
                }

                $this->importedCount++;
            } catch (\Exception $e) {
                $this->errors[] = [
                    'row' => $index + 2,
                    'error' => $e->getMessage(),
                    'data' => $row->toArray(),
                ];
            }
        }
    }

    private function getDepartmentId(?string $departmentName): ?int
    {
        if (empty($departmentName)) {
            return null;
        }

        if (isset($this->departmentsCache[$departmentName])) {
            return $this->departmentsCache[$departmentName];
        }

        $department = Department::firstOrCreate(
            ['name' => $departmentName],
            ['name' => $departmentName, 'is_active' => true]
        );

        $this->departmentsCache[$departmentName] = $department->id;

        return $department->id;
    }

    private function getDesignationId(?string $designationName): ?int
    {
        if (empty($designationName)) {
            return null;
        }

        if (isset($this->designationsCache[$designationName])) {
            return $this->designationsCache[$designationName];
        }

        $designation = Designation::firstOrCreate(
            ['name' => $designationName],
            ['name' => $designationName, 'is_active' => true]
        );

        $this->designationsCache[$designationName] = $designation->id;

        return $designation->id;
    }

    private function parseDate(?string $date): ?string
    {
        if (empty($date)) {
            return null;
        }

        // Try different date formats
        $formats = ['Y-m-d', 'd/m/Y', 'm/d/Y', 'd-m-Y'];

        foreach ($formats as $format) {
            $parsed = \DateTime::createFromFormat($format, $date);
            if ($parsed !== false) {
                return $parsed->format('Y-m-d');
            }
        }

        // Try strtotime as fallback
        $timestamp = strtotime($date);
        if ($timestamp !== false) {
            return date('Y-m-d', $timestamp);
        }

        return null;
    }

    public function rules(): array
    {
        return [
            'first_name' => 'required|string|max:255',
            'last_name' => 'required|string|max:255',
            'email' => 'required|email|max:255',
            'phone' => 'nullable|string|max:50',
            'employee_code' => 'nullable|string|max:50',
            'department' => 'nullable|string|max:255',
            'designation' => 'nullable|string|max:255',
            'joining_date' => 'nullable',
            'gender' => 'nullable|in:male,female',
            'date_of_birth' => 'nullable',
            'address' => 'nullable|string',
            'national_id' => 'nullable|string|max:50',
            'basic_salary' => 'nullable|numeric|min:0',
            'password' => 'nullable|string|min:6',
            'status' => 'nullable|in:active,inactive,on_leave,terminated',
        ];
    }

    public function onFailure(Failure ...$failures)
    {
        foreach ($failures as $failure) {
            $this->errors[] = [
                'row' => $failure->row(),
                'attribute' => $failure->attribute(),
                'errors' => $failure->errors(),
                'values' => $failure->values(),
            ];
        }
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
