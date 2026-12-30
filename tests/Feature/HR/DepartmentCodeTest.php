<?php

namespace Tests\Feature\HR;

use App\Models\Department;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DepartmentCodeTest extends TestCase
{
    use RefreshDatabase;

    public function test_blank_code_is_generated_and_given_code_is_kept(): void
    {
        $first = Department::create(['name' => 'المبيعات']);
        $second = Department::create(['name' => 'التسويق', 'code' => '']);

        $this->assertStringStartsWith('DEP-', $first->code);
        $this->assertNotSame($first->code, $second->code);
        $this->assertSame('HR', Department::create(['name' => 'موارد', 'code' => 'HR'])->code);
    }
}
