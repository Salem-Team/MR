<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class LeadAssignmentNotificationTest extends TestCase
{
    use RefreshDatabase;

    public function test_every_role_is_notified_once_when_a_lead_is_reassigned_to_them(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'status' => 'active']);
        $this->actingAs($admin, 'web');
        $client = Client::create(['name' => 'Lead', 'status' => 'active', 'tenant_id' => $admin->tenant_id]);

        foreach (['moderator', 'sales', 'staff', 'technical_office', 'accountant'] as $role) {
            $user = User::factory()->create(['role' => $role, 'status' => 'active', 'tenant_id' => $admin->tenant_id]);

            $client->update(['assigned_to' => $user->id]);
            $client->update(['name' => 'Lead '.$role]);

            $this->assertSame(1, $user->notifications()->where('data->action_url', "/clients/{$client->id}")->count(), $role);
        }

        $client->update(['assigned_to' => $admin->id]);
        $this->assertSame(0, $admin->notifications()->where('data->action_url', "/clients/{$client->id}")->count(), 'self');
    }
}
