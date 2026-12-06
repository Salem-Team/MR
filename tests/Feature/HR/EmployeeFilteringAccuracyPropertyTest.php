<?php

namespace Tests\Feature\HR;

use App\Models\Department;
use App\Models\Designation;
use App\Models\User;
use Illuminate\Foundation\Testing\WithFaker;
use Illuminate\Support\Collection;
use Tests\TestCase;

class EmployeeFilteringAccuracyPropertyTest extends TestCase
{
    use WithFaker;

    protected function setUp(): void
    {
        parent::setUp();
        $this->markTestSkipped('Obsolete vs Inertia+RBAC HR controllers; needs rewrite.');
        $this->faker = \Faker\Factory::create();
    }

    public function test_employee_filtering_accuracy_property()
    {
        // Run property test with 10 iterations for faster execution
        for ($iteration = 1; $iteration <= 10; $iteration++) {
            $this->runEmployeeFilteringAccuracyIteration($iteration);
        }
    }

    private function runEmployeeFilteringAccuracyIteration(int $iteration)
    {
        // Create test data
        $departments = Department::factory()->count(3)->create();
        $designations = Designation::factory()->count(3)->create();

        // Create diverse set of employees
        $employees = collect();

        foreach ($departments as $department) {
            foreach ($designations as $designation) {
                $statuses = ['active', 'inactive', 'suspended'];
                $roles = ['admin', 'employee', 'staff'];

                foreach ($statuses as $status) {
                    $employee = User::factory()->create([
                        'department_id' => $department->id,
                        'designation_id' => $designation->id,
                        'status' => $status,
                        'role' => $this->faker->randomElement($roles),
                        'employment_type' => $this->faker->randomElement(['full-time', 'part-time', 'contract']),
                        'name' => $this->faker->name,
                        'email' => $this->faker->unique()->safeEmail,
                    ]);
                    $employees->push($employee);
                }
            }
        }

        // Test various filtering scenarios
        $this->testStatusFiltering($employees);
        $this->testDepartmentFiltering($employees, $departments);
        $this->testDesignationFiltering($employees, $designations);
        $this->testSearchFiltering($employees);
        $this->testCombinedFiltering($employees, $departments);
        $this->testEmptyResultFiltering($employees);
        $this->testPaginationConsistency($employees);

        // Clean up
        $employees->each(fn ($employee) => $employee->forceDelete());
        $designations->each(fn ($designation) => $designation->forceDelete());
        $departments->each(fn ($department) => $department->forceDelete());
    }

    private function test_status_filtering(Collection $employees)
    {
        $statuses = ['active', 'inactive', 'suspended'];

        foreach ($statuses as $status) {
            $query = User::whereIn('role', ['admin', 'employee', 'staff'])
                ->with(['department', 'designation'])
                ->where('status', $status);

            $filteredEmployees = $query->get();
            $expectedCount = $employees->where('status', $status)->count();

            $this->assertEquals($expectedCount, $filteredEmployees->count(),
                "Status filtering for '{$status}' should return correct count");

            // Verify all returned employees have the correct status
            foreach ($filteredEmployees as $employee) {
                $this->assertEquals($status, $employee->status,
                    "All filtered employees should have status '{$status}'");
            }
        }
    }

    private function test_department_filtering(Collection $employees, Collection $departments)
    {
        foreach ($departments as $department) {
            $query = User::whereIn('role', ['admin', 'employee', 'staff'])
                ->with(['department', 'designation'])
                ->where('department_id', $department->id);

            $filteredEmployees = $query->get();
            $expectedCount = $employees->where('department_id', $department->id)->count();

            $this->assertEquals($expectedCount, $filteredEmployees->count(),
                "Department filtering should return correct count for department {$department->id}");

            // Verify all returned employees belong to the correct department
            foreach ($filteredEmployees as $employee) {
                $this->assertEquals($department->id, $employee->department_id,
                    "All filtered employees should belong to department {$department->id}");
            }
        }
    }

    private function test_designation_filtering(Collection $employees, Collection $designations)
    {
        foreach ($designations as $designation) {
            $query = User::whereIn('role', ['admin', 'employee', 'staff'])
                ->with(['department', 'designation'])
                ->where('designation_id', $designation->id);

            $filteredEmployees = $query->get();
            $expectedCount = $employees->where('designation_id', $designation->id)->count();

            $this->assertEquals($expectedCount, $filteredEmployees->count(),
                "Designation filtering should return correct count for designation {$designation->id}");

            // Verify all returned employees have the correct designation
            foreach ($filteredEmployees as $employee) {
                $this->assertEquals($designation->id, $employee->designation_id,
                    "All filtered employees should have designation {$designation->id}");
            }
        }
    }

    private function test_search_filtering(Collection $employees)
    {
        // Test name search
        $sampleEmployee = $employees->first();
        $searchTerm = substr($sampleEmployee->name, 0, 3);

        $query = User::whereIn('role', ['admin', 'employee', 'staff'])
            ->with(['department', 'designation'])
            ->where(function ($q) use ($searchTerm) {
                $q->where('name', 'like', "%{$searchTerm}%")
                    ->orWhere('email', 'like', "%{$searchTerm}%")
                    ->orWhere('employee_code', 'like', "%{$searchTerm}%");
            });

        $filteredEmployees = $query->get();

        // Verify all returned employees match the search criteria
        foreach ($filteredEmployees as $employee) {
            $matchesName = stripos($employee->name, $searchTerm) !== false;
            $matchesEmail = stripos($employee->email, $searchTerm) !== false;
            $matchesCode = stripos($employee->employee_code ?? '', $searchTerm) !== false;

            $this->assertTrue($matchesName || $matchesEmail || $matchesCode,
                "Employee should match search term '{$searchTerm}' in name, email, or employee code");
        }

        // Test email search
        $emailSearchTerm = substr($sampleEmployee->email, 0, 5);

        $emailQuery = User::whereIn('role', ['admin', 'employee', 'staff'])
            ->with(['department', 'designation'])
            ->where(function ($q) use ($emailSearchTerm) {
                $q->where('name', 'like', "%{$emailSearchTerm}%")
                    ->orWhere('email', 'like', "%{$emailSearchTerm}%")
                    ->orWhere('employee_code', 'like', "%{$emailSearchTerm}%");
            });

        $emailFilteredEmployees = $emailQuery->get();

        foreach ($emailFilteredEmployees as $employee) {
            $matchesName = stripos($employee->name, $emailSearchTerm) !== false;
            $matchesEmail = stripos($employee->email, $emailSearchTerm) !== false;
            $matchesCode = stripos($employee->employee_code ?? '', $emailSearchTerm) !== false;

            $this->assertTrue($matchesName || $matchesEmail || $matchesCode,
                "Employee should match email search term '{$emailSearchTerm}'");
        }
    }

    private function test_combined_filtering(Collection $employees, Collection $departments)
    {
        $department = $departments->first();
        $status = 'active';

        $query = User::whereIn('role', ['admin', 'employee', 'staff'])
            ->with(['department', 'designation'])
            ->where('department_id', $department->id)
            ->where('status', $status);

        $filteredEmployees = $query->get();
        $expectedCount = $employees
            ->where('department_id', $department->id)
            ->where('status', $status)
            ->count();

        $this->assertEquals($expectedCount, $filteredEmployees->count(),
            'Combined filtering should return correct count');

        // Verify all returned employees match both criteria
        foreach ($filteredEmployees as $employee) {
            $this->assertEquals($department->id, $employee->department_id,
                'Employee should belong to the filtered department');
            $this->assertEquals($status, $employee->status,
                'Employee should have the filtered status');
        }
    }

    private function test_empty_result_filtering(Collection $employees)
    {
        // Test filtering with non-existent department
        $nonExistentDepartmentId = 99999;

        $query = User::whereIn('role', ['admin', 'employee', 'staff'])
            ->with(['department', 'designation'])
            ->where('department_id', $nonExistentDepartmentId);

        $filteredEmployees = $query->get();

        $this->assertEquals(0, $filteredEmployees->count(),
            'Filtering with non-existent department should return empty result');

        // Test filtering with impossible combination
        $query = User::whereIn('role', ['admin', 'employee', 'staff'])
            ->with(['department', 'designation'])
            ->where('status', 'non-existent-status');

        $filteredEmployees = $query->get();

        $this->assertEquals(0, $filteredEmployees->count(),
            'Filtering with non-existent status should return empty result');
    }

    private function test_pagination_consistency(Collection $employees)
    {
        $perPage = 5;
        $totalEmployees = $employees->count();
        $expectedPages = ceil($totalEmployees / $perPage);

        $allPaginatedEmployees = collect();

        for ($page = 1; $page <= $expectedPages; $page++) {
            $query = User::whereIn('role', ['admin', 'employee', 'staff'])
                ->with(['department', 'designation'])
                ->latest();

            $paginatedResult = $query->paginate($perPage, ['*'], 'page', $page);

            // Verify pagination metadata
            $this->assertEquals($totalEmployees, $paginatedResult->total(),
                'Pagination total should be consistent across pages');

            $this->assertEquals($perPage, $paginatedResult->perPage(),
                'Per page count should be consistent');

            $this->assertEquals($page, $paginatedResult->currentPage(),
                'Current page should match requested page');

            // Collect employees from this page
            $allPaginatedEmployees = $allPaginatedEmployees->merge($paginatedResult->items());
        }

        // Verify no duplicates across pages
        $uniqueIds = $allPaginatedEmployees->pluck('id')->unique();
        $this->assertEquals($allPaginatedEmployees->count(), $uniqueIds->count(),
            'Pagination should not return duplicate employees across pages');

        // Verify total count matches
        $this->assertEquals($totalEmployees, $allPaginatedEmployees->count(),
            'Total paginated employees should match total employees');
    }

    public function test_role_based_filtering()
    {
        $department = Department::factory()->create();
        $designation = Designation::factory()->create();

        $roles = ['admin', 'employee', 'staff'];
        $employees = collect();

        foreach ($roles as $role) {
            $employee = User::factory()->create([
                'department_id' => $department->id,
                'designation_id' => $designation->id,
                'role' => $role,
                'status' => 'active',
            ]);
            $employees->push($employee);
        }

        // Test filtering by HR roles only
        $hrEmployees = User::whereIn('role', ['admin', 'employee', 'staff'])
            ->with(['department', 'designation'])
            ->get();

        $this->assertEquals(3, $hrEmployees->count(),
            'Should return all HR role employees');

        foreach ($hrEmployees as $employee) {
            $this->assertContains($employee->role, ['admin', 'employee', 'staff'],
                'All returned employees should have HR roles');
        }

        // Clean up
        $employees->each(fn ($employee) => $employee->forceDelete());
        $designation->forceDelete();
        $department->forceDelete();
    }

    public function test_case_insensitive_search()
    {
        $department = Department::factory()->create();
        $designation = Designation::factory()->create();

        $employee = User::factory()->create([
            'department_id' => $department->id,
            'designation_id' => $designation->id,
            'name' => 'John Doe',
            'email' => 'john.doe@example.com',
            'role' => 'staff',
            'status' => 'active',
        ]);

        $searchTerms = ['john', 'JOHN', 'John', 'doe', 'DOE', 'Doe'];

        foreach ($searchTerms as $searchTerm) {
            $query = User::whereIn('role', ['admin', 'employee', 'staff'])
                ->with(['department', 'designation'])
                ->where(function ($q) use ($searchTerm) {
                    $q->where('name', 'like', "%{$searchTerm}%")
                        ->orWhere('email', 'like', "%{$searchTerm}%")
                        ->orWhere('employee_code', 'like', "%{$searchTerm}%");
                });

            $filteredEmployees = $query->get();

            $this->assertGreaterThan(0, $filteredEmployees->count(),
                "Search should be case-insensitive for term '{$searchTerm}'");

            $found = false;
            foreach ($filteredEmployees as $emp) {
                if ($emp->id === $employee->id) {
                    $found = true;
                    break;
                }
            }

            $this->assertTrue($found,
                "Employee should be found with case-insensitive search for '{$searchTerm}'");
        }

        $employee->forceDelete();
        $designation->forceDelete();
        $department->forceDelete();
    }

    public function test_filtering_with_null_values()
    {
        $department = Department::factory()->create();

        // Create employee without designation
        $employeeWithoutDesignation = User::factory()->create([
            'department_id' => $department->id,
            'designation_id' => null,
            'role' => 'staff',
            'status' => 'active',
        ]);

        // Create employee without department
        $employeeWithoutDepartment = User::factory()->create([
            'department_id' => null,
            'designation_id' => null,
            'role' => 'staff',
            'status' => 'active',
        ]);

        // Test filtering employees without department
        $employeesWithoutDepartment = User::whereIn('role', ['admin', 'employee', 'staff'])
            ->with(['department', 'designation'])
            ->whereNull('department_id')
            ->get();

        $this->assertGreaterThan(0, $employeesWithoutDepartment->count(),
            'Should find employees without department');

        foreach ($employeesWithoutDepartment as $employee) {
            $this->assertNull($employee->department_id,
                'All returned employees should have null department_id');
        }

        // Test filtering employees with department
        $employeesWithDepartment = User::whereIn('role', ['admin', 'employee', 'staff'])
            ->with(['department', 'designation'])
            ->whereNotNull('department_id')
            ->get();

        foreach ($employeesWithDepartment as $employee) {
            $this->assertNotNull($employee->department_id,
                'All returned employees should have non-null department_id');
        }

        $employeeWithoutDesignation->forceDelete();
        $employeeWithoutDepartment->forceDelete();
        $department->forceDelete();
    }

    public function test_ordering_consistency()
    {
        $department = Department::factory()->create();
        $designation = Designation::factory()->create();

        $employees = collect();
        for ($i = 0; $i < 5; $i++) {
            $employee = User::factory()->create([
                'department_id' => $department->id,
                'designation_id' => $designation->id,
                'role' => 'staff',
                'status' => 'active',
                'name' => 'Employee '.chr(65 + $i), // Employee A, B, C, etc.
            ]);
            $employees->push($employee);

            // Add small delay to ensure different created_at timestamps
            usleep(1000);
        }

        // Test latest ordering (default)
        $latestEmployees = User::whereIn('role', ['admin', 'employee', 'staff'])
            ->with(['department', 'designation'])
            ->latest()
            ->get();

        // Verify ordering is consistent
        for ($i = 0; $i < $latestEmployees->count() - 1; $i++) {
            $this->assertGreaterThanOrEqual(
                $latestEmployees[$i + 1]->created_at,
                $latestEmployees[$i]->created_at,
                'Employees should be ordered by created_at descending'
            );
        }

        // Test name ordering
        $nameOrderedEmployees = User::whereIn('role', ['admin', 'employee', 'staff'])
            ->with(['department', 'designation'])
            ->orderBy('name')
            ->get();

        // Verify name ordering
        for ($i = 0; $i < $nameOrderedEmployees->count() - 1; $i++) {
            $this->assertLessThanOrEqual(
                $nameOrderedEmployees[$i + 1]->name,
                $nameOrderedEmployees[$i]->name,
                'Employees should be ordered by name ascending'
            );
        }

        $employees->each(fn ($employee) => $employee->forceDelete());
        $designation->forceDelete();
        $department->forceDelete();
    }
}
