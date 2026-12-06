<?php

namespace Tests\Unit;

use App\Models\AuditLog;
use App\Models\User;
use App\Services\AuditService;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class AuditServiceTest extends TestCase
{
    #[Test]
    public function log_persists_row_with_meta(): void
    {
        $user = User::factory()->create(['status' => 'active']);
        $this->actingAs($user);

        $log = AuditService::log('role', 5, 'updated', ['name' => 'old'], ['name' => 'new'], 'تحديث', $user->id);

        $this->assertNotNull($log);
        $this->assertDatabaseHas('audit_logs', [
            'id' => $log->id,
            'model_type' => 'role',
            'model_id' => 5,
            'action' => 'updated',
            'user_id' => $user->id,
        ]);
    }

    #[Test]
    public function log_failed_login_attempt_persists_auth_row_without_user_id(): void
    {
        AuditService::logFailedLoginAttempt('nobody@example.com');

        $this->assertDatabaseHas('audit_logs', [
            'model_type' => 'auth',
            'action' => 'login_failed',
        ]);

        $row = AuditLog::query()
            ->where('model_type', 'auth')
            ->where('action', 'login_failed')
            ->orderByDesc('id')
            ->first();

        $this->assertNotNull($row);
        $this->assertNull($row->user_id);
        $this->assertSame('nobody@example.com', $row->new_values['email'] ?? null);
    }
}
