<?php

namespace Tests\Feature;

use App\Models\Leave;
use App\Models\LeaveType;
use Inertia\Testing\AssertableInertia;
use Tests\Feature\Finance\FinanceAuditTestCase;

class HrLeaveShowTest extends FinanceAuditTestCase
{
    public function test_show_page_receives_the_requested_leave(): void
    {
        $type = LeaveType::create(['name' => 'Annual', 'name_ar' => 'سنوية', 'code' => 'ANN-T', 'max_days_per_year' => 21]);
        $leave = Leave::create([
            'user_id' => $this->admin->id,
            'leave_type_id' => $type->id,
            'start_date' => now()->addDays(3)->toDateString(),
            'end_date' => now()->addDays(4)->toDateString(),
            'total_days' => 2,
            'reason' => 'test',
            'status' => 'pending',
        ]);

        $this->get("/hr/leaves/{$leave->id}")
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->component('HR/Leaves/Show')
                ->where('leave.id', $leave->id)
                ->where('leave.user.name', $this->admin->name)
                ->where('leave.leaveType.id', $type->id));
    }
}
