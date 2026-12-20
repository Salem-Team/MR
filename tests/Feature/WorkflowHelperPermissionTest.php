<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\ClientAssignment;
use App\Models\Permission;
use App\Models\Role;
use App\Models\Tenant;
use App\Models\User;
use App\Services\ClientWorkflowService;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class WorkflowHelperPermissionTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function a_helper_works_on_the_open_stage_only_with_the_permission(): void
    {
        Client::$skipJourneyStart = true;
        $this->beforeApplicationDestroyed(fn () => Client::$skipJourneyStart = false);
        $this->seed(RolesAndPermissionsSeeder::class);
        Cache::forget('app_permission_slugs');
        $tenant = (int) Tenant::query()->value('id');
        $user = function (string $slug) use ($tenant) {
            $u = User::factory()->create(['role' => $slug, 'status' => 'active', 'tenant_id' => $tenant]);
            $u->syncRoles([Role::where('slug', $slug)->value('id')]);

            return $u;
        };
        $owner = $user('sales');
        $helper = $user('site_engineer');
        $client = Client::create(['tenant_id' => $tenant, 'name' => 'عميل', 'email' => 'h@example.com', 'status' => 'prospect']);
        $client->helpers()->attach($helper->id);
        $open = ClientAssignment::create(['tenant_id' => $tenant, 'client_id' => $client->id, 'stage' => 'booking', 'user_id' => $owner->id, 'assigned_at' => now()]);
        $workflow = app(ClientWorkflowService::class);

        $this->assertTrue($workflow->holds($open, $owner));
        $this->assertFalse($workflow->holds($open, $helper));
        $this->assertSame([], $workflow->heldStages($client, $helper));

        Role::where('slug', 'site_engineer')->firstOrFail()->permissions()->syncWithoutDetaching(
            [Permission::withoutGlobalScopes()->where('slug', 'workflow.helpers.act')->value('id')]
        );
        $helper->clearPermissionSlugsCache();

        $this->assertTrue($workflow->holds($open, $helper->fresh()));
        $this->assertSame(['booking'], $workflow->heldStages($client, $helper->fresh()));
        $this->assertFalse($workflow->holds($open, $user('site_engineer'))); // الصلاحية وحدها لا تكفي: لازم يكون مساعد العميل

        $open->update(['stage' => 'offer']); // المهندس لا يرى الأرقام
        $this->assertFalse($workflow->holds($open->fresh(), $helper->fresh()));
    }
}
