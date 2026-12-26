<?php

namespace Tests\Feature\Finance;

use App\Models\Salary;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;

class SalaryApprovalNotificationTest extends FinanceAuditTestCase
{
    private function salary(User $user): Salary
    {
        return Salary::create([
            'tenant_id' => $this->tenant, 'user_id' => $user->id, 'year' => now()->year, 'month' => now()->month,
            'base_salary' => 1000, 'status' => 'pending', 'processed_by' => $this->admin->id,
        ]);
    }

    public function test_approval_notifies_payers_at_once_and_once_per_bulk_action(): void
    {
        config(['queue.default' => 'database']);
        Queue::fake();
        $payer = User::factory()->create(['role' => 'superadmin', 'status' => 'active', 'tenant_id' => $this->tenant]);
        $payer->syncRoles($this->admin->roles->pluck('id')->all());
        $sent = fn () => DB::table('notifications')->where('notifiable_id', $payer->id)->count();

        $this->post(route('hr.salaries.approve', $this->salary($this->admin)))->assertSessionHasNoErrors();
        $this->assertSame(1, $sent());

        $ids = [$this->salary($payer)->id, $this->salary(User::factory()->create(['tenant_id' => $this->tenant]))->id];
        $this->post(route('hr.salaries.bulk-approve'), ['salary_ids' => $ids])->assertSessionHasNoErrors();
        $this->assertSame(2, $sent());
        $this->assertSame(0, DB::table('notifications')->where('notifiable_id', $this->admin->id)->count());
        Queue::assertNotPushed(\Illuminate\Notifications\SendQueuedNotifications::class);
    }
}
