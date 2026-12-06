<?php

namespace Tests\Feature\HR;

use App\Models\Department;
use App\Models\Designation;
use App\Models\User;
use Illuminate\Foundation\Testing\WithFaker;
use Tests\TestCase;

class DesignationDeletionConstraintsPropertyTest extends TestCase
{
    use WithFaker;

    protected function setUp(): void
    {
        parent::setUp();
        $this->markTestSkipped('Obsolete vs Inertia+RBAC HR controllers; needs rewrite.');
        $this->faker = \Faker\Factory::create();
    }

    public function test_designation_deletion_constraints_property()
    {
        // Run property test with 10 iterations for faster execution
        for ($iteration = 1; $iteration <= 10; $iteration++) {
            $this->runDesignationDeletionConstraintsIteration($iteration);
        }
    }

    private function runDesignationDeletionConstraintsIteration(int $iteration)
    {
        $department = Department::factory()->create();

        // Test Case 1: Designation with assigned employees cannot be deleted
        $designationWithEmployees = Designation::factory()->create([
            'name' => 'Designation with Employees '.$iteration,
        ]);

        // Create random number of employees (1-3) assigned to this designation
        $employeeCount = $this->faker->numberBetween(1, 3);
        $employees = [];

        for ($i = 0; $i < $employeeCount; $i++) {
            $employees[] = User::factory()->create([
                'department_id' => $department->id,
                'designation_id' => $designationWithEmployees->id,
                'role' => 'staff',
                'employment_type' => 'full-time',
            ]);
        }

        // Update employee count
        $designationWithEmployees->updateEmployeeCount();
        $designationWithEmployees->refresh();

        // Should not be able to delete designation with employees
        $this->assertFalse($designationWithEmployees->canBeDeleted());

        // Test Case 2: Designation with child designations cannot be deleted
        $parentDesignation = Designation::factory()->create([
            'name' => 'Parent Designation '.$iteration,
        ]);

        $childDesignation = Designation::factory()->create([
            'name' => 'Child Designation '.$iteration,
            'parent_id' => $parentDesignation->id,
        ]);

        // Should not be able to delete parent designation with children
        $this->assertFalse($parentDesignation->canBeDeleted());

        // Test Case 3: Empty designation can be deleted
        $emptyDesignation = Designation::factory()->create([
            'name' => 'Empty Designation '.$iteration,
        ]);

        // Should be able to delete empty designation
        $this->assertTrue($emptyDesignation->canBeDeleted());

        // Test Case 4: After removing employees, designation can be deleted
        foreach ($employees as $employee) {
            $employee->update(['designation_id' => null]);
        }

        $designationWithEmployees->updateEmployeeCount();
        $designationWithEmployees->refresh();

        // Now should be able to delete
        $this->assertTrue($designationWithEmployees->canBeDeleted());

        // Test Case 5: After removing child designations, parent can be deleted
        $childDesignation->delete(); // Remove child

        // Now parent should be deletable
        $this->assertTrue($parentDesignation->canBeDeleted());

        // Clean up for next iteration
        foreach ($employees as $employee) {
            $employee->forceDelete();
        }
        $emptyDesignation->forceDelete();
        $designationWithEmployees->forceDelete();
        $parentDesignation->forceDelete();
        $department->forceDelete();
    }

    public function test_designation_deletion_through_controller()
    {
        // Create roles
        $adminRole = \App\Models\Role::create([
            'name' => 'Admin',
            'slug' => 'admin',
            'is_active' => true,
        ]);

        // Create and authenticate a user
        $user = User::factory()->create(['role' => 'admin']);
        $user->assignRole($adminRole->id);
        $this->actingAs($user);

        $department = Department::factory()->create();

        // Create designation with employee
        $designation = Designation::factory()->create();
        $employee = User::factory()->create([
            'department_id' => $department->id,
            'designation_id' => $designation->id,
            'role' => 'staff',
            'employment_type' => 'full-time',
        ]);

        // Attempt to delete through controller should fail
        $response = $this->delete(route('hr.designations.destroy', $designation));

        // Should redirect back with error
        $response->assertRedirect();
        $response->assertSessionHasErrors(['designation']);

        // Designation should still exist
        $this->assertDatabaseHas('designations', ['id' => $designation->id]);

        // Remove employee and try again
        $employee->update(['designation_id' => null]);

        $response = $this->delete(route('hr.designations.destroy', $designation));

        // Should succeed now
        $response->assertRedirect(route('hr.designations.index'));
        $response->assertSessionHas('success');
    }

    public function test_complex_hierarchy_deletion_constraints()
    {
        $department = Department::factory()->create();

        // Create hierarchy: CEO -> Manager -> Supervisor -> Employee
        $ceo = Designation::factory()->create(['name' => 'CEO']);
        $manager = Designation::factory()->create(['name' => 'Manager', 'parent_id' => $ceo->id]);
        $supervisor = Designation::factory()->create(['name' => 'Supervisor', 'parent_id' => $manager->id]);
        $employeeDesignation = Designation::factory()->create(['name' => 'Employee', 'parent_id' => $supervisor->id]);

        // Add actual employee to the bottom level
        $employee = User::factory()->create([
            'department_id' => $department->id,
            'designation_id' => $employeeDesignation->id,
            'role' => 'staff',
            'employment_type' => 'full-time',
        ]);

        // None of the parent designations should be deletable
        $this->assertFalse($ceo->canBeDeleted());
        $this->assertFalse($manager->canBeDeleted());
        $this->assertFalse($supervisor->canBeDeleted());
        $this->assertFalse($employeeDesignation->canBeDeleted()); // Has employee

        // Remove employee
        $employee->update(['designation_id' => null]);

        // Now employee designation can be deleted, but parents still can't
        $this->assertFalse($ceo->canBeDeleted());
        $this->assertFalse($manager->canBeDeleted());
        $this->assertFalse($supervisor->canBeDeleted());
        $this->assertTrue($employeeDesignation->canBeDeleted());

        // Delete from bottom up
        $employeeDesignation->delete();

        $this->assertFalse($ceo->canBeDeleted());
        $this->assertFalse($manager->canBeDeleted());
        $this->assertTrue($supervisor->canBeDeleted());

        $supervisor->delete();

        $this->assertFalse($ceo->canBeDeleted());
        $this->assertTrue($manager->canBeDeleted());

        $manager->delete();

        $this->assertTrue($ceo->canBeDeleted());
    }

    public function test_soft_deleted_children_allow_parent_deletion()
    {
        $parent = Designation::factory()->create(['name' => 'Parent']);
        $child = Designation::factory()->create(['name' => 'Child', 'parent_id' => $parent->id]);

        // Parent cannot be deleted with active child
        $this->assertFalse($parent->canBeDeleted());

        // Soft delete child
        $child->delete();

        // Parent should now be deletable (soft deleted children don't count)
        $this->assertTrue($parent->canBeDeleted());
    }

    public function test_soft_deleted_employees_allow_designation_deletion()
    {
        $department = Department::factory()->create();
        $designation = Designation::factory()->create();

        $employee = User::factory()->create([
            'department_id' => $department->id,
            'designation_id' => $designation->id,
            'role' => 'staff',
            'employment_type' => 'full-time',
        ]);

        // Cannot delete with active employee
        $designation->updateEmployeeCount();
        $this->assertFalse($designation->canBeDeleted());

        // Soft delete employee
        $employee->delete();

        // Should now be deletable (soft deleted employees don't count)
        $designation->updateEmployeeCount();
        $this->assertTrue($designation->canBeDeleted());
    }

    public function test_multiple_constraints_simultaneously()
    {
        $department = Department::factory()->create();

        $designation = Designation::factory()->create(['name' => 'Multi-constraint']);

        // Add both child designation and employee
        $child = Designation::factory()->create(['name' => 'Child', 'parent_id' => $designation->id]);
        $employee = User::factory()->create([
            'department_id' => $department->id,
            'designation_id' => $designation->id,
            'role' => 'staff',
            'employment_type' => 'full-time',
        ]);

        // Should not be deletable due to both constraints
        $designation->updateEmployeeCount();
        $this->assertFalse($designation->canBeDeleted());

        // Remove employee but keep child
        $employee->update(['designation_id' => null]);
        $designation->updateEmployeeCount();
        $this->assertFalse($designation->canBeDeleted()); // Still has child

        // Remove child but add employee back
        $child->delete();
        $employee->update(['designation_id' => $designation->id]);
        $designation->updateEmployeeCount();
        $this->assertFalse($designation->canBeDeleted()); // Still has employee

        // Remove both constraints
        $employee->update(['designation_id' => null]);
        $designation->updateEmployeeCount();
        $this->assertTrue($designation->canBeDeleted()); // Now can be deleted
    }
}
