<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\ClientActivity;
use App\Models\LeadStatus;
use App\Models\Permission;
use App\Models\Role;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Support\Facades\Cache;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class ClientSegmentFilterTest extends TestCase
{
    #[Test]
    public function segments_filter_the_list_and_are_counted(): void
    {
        $this->seed(\Database\Seeders\RolesAndPermissionsSeeder::class);
        Cache::forget('app_permission_slugs');
        $tenantId = Tenant::query()->value('id');
        LeadStatus::withoutGlobalScopes()->update(['tenant_id' => $tenantId]);

        $role = Role::create(['name' => 'seg', 'slug' => 'seg', 'is_system' => false, 'is_active' => true]);
        $role->permissions()->attach(Permission::whereIn('slug', ['clients.view', 'clients.potential.view'])->pluck('id'));
        $user = User::factory()->create(['role' => 'manager', 'status' => 'active', 'tenant_id' => $tenantId]);
        $user->syncRoles([$role->id]);
        $user->clearPermissionSlugsCache();
        $this->actingAs($user, 'web');

        $make = function (string $name, array $attrs = []) use ($tenantId, $user): Client {
            $client = Client::create(['tenant_id' => $tenantId, 'name' => $name, 'email' => $name.'@example.com', 'status' => 'prospect']);
            $client->forceFill($attrs + ['assigned_to' => $user->id, 'follow_up_at' => now()->addDay()])->saveQuietly();

            return $client;
        };

        $old = now()->subDays(30);
        $make('unassigned', ['assigned_to' => null]);
        $make('overdue', ['follow_up_at' => now()->subDay()]);
        $make('noaction', ['follow_up_at' => null]);
        $make('closed', ['follow_up_at' => null, 'created_at' => $old,
            'lead_status_id' => LeadStatus::withoutGlobalScopes()->where('key', 'lost')->value('id')]);
        $make('silent', ['created_at' => $old]);
        $contacted = $make('contacted', ['created_at' => $old]);
        ClientActivity::log($contacted->id, $user->id, 'مكالمة', 'x');
        // سجل نظام لا يُعد تواصلاً
        ClientActivity::log(Client::where('name', 'silent')->value('id'), $user->id, 'client_updated', 'x');
        $make('dup1', ['phone' => '0100']);
        $make('dup2', ['phone' => '0100']);
        $make('single', ['phone' => '0111']);
        $make('deletedtwin', ['phone' => '0111'])->delete();

        $expected = [
            'unassigned' => ['unassigned'],
            'overdue' => ['overdue'],
            'no_action' => ['noaction'],
            'no_contact' => ['silent'],
            'duplicates' => ['dup1', 'dup2'],
        ];

        foreach ($expected as $segment => $names) {
            $props = $this->get('/leads?potential=all&segment='.$segment, [
                'X-Inertia' => 'true', 'X-Inertia-Version' => 'test', 'X-Requested-With' => 'XMLHttpRequest',
            ])->assertOk()->json('props');

            $this->assertEqualsCanonicalizing($names, array_column($props['clients']['data'], 'name'), $segment);
            $this->assertSame(count($names), $props['overview']['segments'][$segment]['count'], $segment);
        }

        $this->assertSame(9, $props['overview']['total']);
        $this->assertSame(9, array_sum($props['overview']['stages']));

        $make('panel', ['source' => 'إحالة', 'priority' => 'عالية', 'created_at' => now()->subMonthNoOverflow()->startOfMonth()]);
        $names = fn (array $query) => array_column($this->get('/leads?potential=all&per_page=50&'.http_build_query($query), [
            'X-Inertia' => 'true', 'X-Inertia-Version' => 'test', 'X-Requested-With' => 'XMLHttpRequest',
        ])->assertOk()->json('props.clients.data'), 'name');

        \App\Models\CrmOption::restoreDefaults('lead_source', $tenantId);
        \App\Models\CrmOption::restoreDefaults('priority', $tenantId);
        foreach ([['source' => 'إحالة'], ['priority' => 'عالية'], ['created' => 'last_month', 'assigned_to' => $user->id, 'source' => 'إحالة']] as $query) {
            $this->assertSame(['panel'], $names($query));
        }
        $this->assertNotContains('unassigned', $names(['assigned_to' => $user->id]));
        $this->assertNotContains('panel', $names(['created' => 'today']));
        $this->assertCount(10, $names(['source' => 'x', 'priority' => ['x'], 'created' => 'x', 'assigned_to' => 'x']));
    }
}
