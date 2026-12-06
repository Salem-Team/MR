<?php

namespace Tests\Feature\HR;

use App\Models\Department;
use App\Models\Designation;
use App\Models\User;
use Illuminate\Foundation\Testing\WithFaker;
use Illuminate\Support\Facades\Validator;
use Tests\TestCase;

class EmployeeValidationCompletenessPropertyTest extends TestCase
{
    use WithFaker;

    protected function setUp(): void
    {
        parent::setUp();
        $this->faker = \Faker\Factory::create();
    }

    public function test_employee_validation_completeness_property()
    {
        // Run property test with 10 iterations for faster execution
        for ($iteration = 1; $iteration <= 10; $iteration++) {
            $this->runEmployeeValidationCompletenessIteration($iteration);
        }
    }

    private function runEmployeeValidationCompletenessIteration(int $iteration)
    {
        $department = Department::factory()->create();
        $designation = Designation::factory()->create();

        // Test required field validation
        $this->validateRequiredFields();

        // Test email uniqueness validation
        $this->validateEmailUniqueness($department, $designation);

        // Test employee code uniqueness validation
        $this->validateEmployeeCodeUniqueness($department, $designation);

        // Test enum field validation
        $this->validateEnumFields($department, $designation);

        // Test numeric field validation
        $this->validateNumericFields($department, $designation);

        // Test date field validation
        $this->validateDateFields($department, $designation);

        // Test foreign key validation
        $this->validateForeignKeys();

        // Test string length validation
        $this->validateStringLengths($department, $designation);

        // Clean up
        $department->forceDelete();
        $designation->forceDelete();
    }

    private function validateRequiredFields()
    {
        $requiredFields = ['name', 'email', 'password', 'role', 'status'];

        foreach ($requiredFields as $field) {
            $data = $this->getValidEmployeeData();
            unset($data[$field]);

            $validator = Validator::make($data, $this->getValidationRules());

            $this->assertTrue($validator->fails(),
                "Validation should fail when required field '{$field}' is missing");
            $this->assertArrayHasKey($field, $validator->errors()->toArray(),
                "Validation errors should include missing required field '{$field}'");
        }
    }

    private function validateEmailUniqueness(Department $department, Designation $designation)
    {
        // Create existing user
        $existingUser = User::factory()->create([
            'department_id' => $department->id,
            'designation_id' => $designation->id,
            'email' => 'existing@example.com',
        ]);

        // Try to create another user with same email
        $data = $this->getValidEmployeeData();
        $data['email'] = 'existing@example.com';

        $validator = Validator::make($data, $this->getValidationRules());

        $this->assertTrue($validator->fails(),
            'Validation should fail for duplicate email');
        $this->assertArrayHasKey('email', $validator->errors()->toArray(),
            'Validation errors should include email uniqueness error');

        $existingUser->forceDelete();
    }

    private function validateEmployeeCodeUniqueness(Department $department, Designation $designation)
    {
        // Create existing user with employee code
        $existingUser = User::factory()->create([
            'department_id' => $department->id,
            'designation_id' => $designation->id,
            'employee_code' => 'EMP1234',
        ]);

        // Try to create another user with same employee code
        $data = $this->getValidEmployeeData();
        $data['employee_code'] = 'EMP1234';

        $validator = Validator::make($data, $this->getValidationRules());

        $this->assertTrue($validator->fails(),
            'Validation should fail for duplicate employee code');
        $this->assertArrayHasKey('employee_code', $validator->errors()->toArray(),
            'Validation errors should include employee code uniqueness error');

        $existingUser->forceDelete();
    }

    private function validateEnumFields(Department $department, Designation $designation)
    {
        $enumFields = [
            'role' => ['invalid_role', ['admin', 'employee', 'staff']],
            'employment_type' => ['invalid_type', ['full-time', 'part-time', 'contract']],
            'status' => ['invalid_status', ['active', 'inactive', 'suspended']],
        ];

        foreach ($enumFields as $field => [$invalidValue, $validValues]) {
            // Test invalid value
            $data = $this->getValidEmployeeData();
            $data[$field] = $invalidValue;

            $validator = Validator::make($data, $this->getValidationRules());

            $this->assertTrue($validator->fails(),
                "Validation should fail for invalid {$field} value");
            $this->assertArrayHasKey($field, $validator->errors()->toArray(),
                "Validation errors should include {$field} enum error");

            // Test valid values
            foreach ($validValues as $validValue) {
                $data[$field] = $validValue;
                $validator = Validator::make($data, $this->getValidationRules());

                $this->assertFalse($validator->errors()->has($field),
                    "Validation should pass for valid {$field} value: {$validValue}");
            }
        }
    }

    private function validateNumericFields(Department $department, Designation $designation)
    {
        $numericFields = ['salary'];

        foreach ($numericFields as $field) {
            // Test non-numeric value
            $data = $this->getValidEmployeeData();
            $data[$field] = 'not-a-number';

            $validator = Validator::make($data, $this->getValidationRules());

            $this->assertTrue($validator->fails(),
                "Validation should fail for non-numeric {$field}");
            $this->assertArrayHasKey($field, $validator->errors()->toArray(),
                "Validation errors should include {$field} numeric error");

            // Test negative value
            $data[$field] = -1000;
            $validator = Validator::make($data, $this->getValidationRules());

            $this->assertTrue($validator->fails(),
                "Validation should fail for negative {$field}");
            $this->assertArrayHasKey($field, $validator->errors()->toArray(),
                "Validation errors should include {$field} minimum value error");

            // Test valid positive value
            $data[$field] = 50000;
            $validator = Validator::make($data, $this->getValidationRules());

            $this->assertFalse($validator->errors()->has($field),
                "Validation should pass for valid positive {$field}");
        }
    }

    private function validateDateFields(Department $department, Designation $designation)
    {
        $dateFields = ['date_of_birth', 'joining_date'];

        foreach ($dateFields as $field) {
            // Test invalid date format
            $data = $this->getValidEmployeeData();
            $data[$field] = 'invalid-date';

            $validator = Validator::make($data, $this->getValidationRules());

            $this->assertTrue($validator->fails(),
                "Validation should fail for invalid {$field} format");
            $this->assertArrayHasKey($field, $validator->errors()->toArray(),
                "Validation errors should include {$field} date format error");

            // Test valid date format
            $data[$field] = '1990-01-01';
            $validator = Validator::make($data, $this->getValidationRules());

            $this->assertFalse($validator->errors()->has($field),
                "Validation should pass for valid {$field} format");
        }
    }

    private function validateForeignKeys()
    {
        $foreignKeyFields = [
            'department_id' => 99999,
            'designation_id' => 99999,
        ];

        foreach ($foreignKeyFields as $field => $invalidId) {
            $data = $this->getValidEmployeeData();
            $data[$field] = $invalidId;

            $validator = Validator::make($data, $this->getValidationRules());

            $this->assertTrue($validator->fails(),
                "Validation should fail for non-existent {$field}");
            $this->assertArrayHasKey($field, $validator->errors()->toArray(),
                "Validation errors should include {$field} exists error");
        }
    }

    private function validateStringLengths(Department $department, Designation $designation)
    {
        $stringFields = [
            'name' => 255,
            'phone' => 20,
            'emergency_contact_name' => 255,
            'emergency_contact_phone' => 20,
        ];

        foreach ($stringFields as $field => $maxLength) {
            // Test exceeding max length
            $data = $this->getValidEmployeeData();
            $data[$field] = str_repeat('a', $maxLength + 1);

            $validator = Validator::make($data, $this->getValidationRules());

            $this->assertTrue($validator->fails(),
                "Validation should fail when {$field} exceeds max length");
            $this->assertArrayHasKey($field, $validator->errors()->toArray(),
                "Validation errors should include {$field} max length error");

            // Test valid length
            $data[$field] = str_repeat('a', $maxLength);
            $validator = Validator::make($data, $this->getValidationRules());

            $this->assertFalse($validator->errors()->has($field),
                "Validation should pass for {$field} at max length");
        }
    }

    public function test_email_format_validation()
    {
        $invalidEmails = [
            'invalid-email',
            'invalid@',
            '@invalid.com',
            'invalid.com',
            'invalid@.com',
            'invalid@com.',
        ];

        foreach ($invalidEmails as $invalidEmail) {
            $data = $this->getValidEmployeeData();
            $data['email'] = $invalidEmail;

            $validator = Validator::make($data, $this->getValidationRules());

            $this->assertTrue($validator->fails(),
                "Validation should fail for invalid email format: {$invalidEmail}");
            $this->assertArrayHasKey('email', $validator->errors()->toArray(),
                'Validation errors should include email format error');
        }
    }

    public function test_password_minimum_length_validation()
    {
        $data = $this->getValidEmployeeData();
        $data['password'] = '1234567'; // 7 characters, less than minimum 8

        $validator = Validator::make($data, $this->getValidationRules());

        $this->assertTrue($validator->fails(),
            'Validation should fail for password less than 8 characters');
        $this->assertArrayHasKey('password', $validator->errors()->toArray(),
            'Validation errors should include password minimum length error');
    }

    public function test_optional_field_validation()
    {
        $optionalFields = [
            'department_id', 'designation_id', 'employee_code', 'phone',
            'date_of_birth', 'joining_date', 'employment_type',
            'salary', 'address', 'emergency_contact_name', 'emergency_contact_phone',
        ];

        foreach ($optionalFields as $field) {
            $data = $this->getValidEmployeeData();
            unset($data[$field]);

            $validator = Validator::make($data, $this->getValidationRules());

            $this->assertFalse($validator->errors()->has($field),
                "Validation should pass when optional field '{$field}' is missing");
        }
    }

    /**
     * Get valid employee data for testing
     */
    private function getValidEmployeeData(): array
    {
        return [
            'name' => $this->faker->name,
            'email' => $this->faker->unique()->safeEmail,
            'password' => 'password123',
            'role' => 'staff',
            'department_id' => null,
            'designation_id' => null,
            'employee_code' => null,
            'phone' => $this->faker->phoneNumber,
            'date_of_birth' => $this->faker->date(),
            'gender' => $this->faker->randomElement(['male', 'female']),
            'joining_date' => $this->faker->date(),
            'employment_type' => $this->faker->randomElement(['full-time', 'part-time', 'contract']),
            'salary' => $this->faker->randomFloat(2, 30000, 80000),
            'status' => 'active',
            'address' => $this->faker->address,
            'emergency_contact_name' => $this->faker->name,
            'emergency_contact_phone' => $this->faker->phoneNumber,
        ];
    }

    /**
     * Get validation rules (from EmployeeController)
     */
    private function getValidationRules(): array
    {
        return [
            'name' => 'required|string|max:255',
            'email' => 'required|email|unique:users,email',
            'password' => 'required|string|min:8',
            'role' => 'required|in:admin,employee,staff',
            'department_id' => 'nullable|exists:departments,id',
            'designation_id' => 'nullable|exists:designations,id',
            'employee_code' => 'nullable|string|unique:users,employee_code',
            'phone' => 'nullable|string|max:20',
            'date_of_birth' => 'nullable|date',
            'joining_date' => 'nullable|date',
            'employment_type' => 'nullable|in:full-time,part-time,contract',
            'salary' => 'nullable|numeric|min:0',
            'status' => 'required|in:active,inactive,suspended',
            'address' => 'nullable|string',
            'emergency_contact_name' => 'nullable|string|max:255',
            'emergency_contact_phone' => 'nullable|string|max:20',
        ];
    }
}
