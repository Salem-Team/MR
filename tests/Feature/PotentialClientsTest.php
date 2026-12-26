<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\ClientAssignment;
use App\Models\Role;
use App\Models\User;
use App\Services\ClientService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PotentialClientsTest extends TestCase
{
    use RefreshDatabase;

    public function test_client_is_potential_until_the_visit_stage(): void
    {
        $this->seed(\Database\Seeders\RolesAndPermissionsSeeder::class);
        $client = Client::create(['tenant_id' => \App\Models\Tenant::query()->value('id'), 'name' => 'Lead', 'status' => 'prospect']);
        $list = fn (mixed $bucket) => tap(Client::query(), fn ($q) => ClientService::applyBucket($q, $bucket))->whereKey($client->id)->exists();

        $this->assertTrue($list('1'));
        $this->assertFalse($list(null), 'المحتمل لا يظهر في صفحة العملاء');
        $this->assertTrue($list('all'));

        ClientAssignment::query()->where('client_id', $client->id)->update(['completed_at' => now()]);
        $this->assertTrue($list('1'), 'خسارة قبل المعاينة تبقى في المحتملين');

        ClientAssignment::query()->where('client_id', $client->id)->first()->replicate()->fill(['stage' => 'visit', 'completed_at' => null])->save();
        $this->assertFalse($list('1'));
        $this->assertTrue($list(null));

        ClientAssignment::query()->where('client_id', $client->id)->delete();
        $this->assertTrue($list(null), 'عميل بلا رحلة (استيراد) عميل عادي');
    }

    public function test_admin_chooses_the_stage_that_turns_a_lead_into_a_client(): void
    {
        $this->seed(\Database\Seeders\RolesAndPermissionsSeeder::class);
        $tenant = \App\Models\Tenant::query()->value('id');
        $user = function (string $slug) use ($tenant) {
            $u = User::factory()->create(['role' => $slug, 'status' => 'active', 'tenant_id' => $tenant]);
            $u->syncRoles([Role::where('slug', $slug)->value('id')]);
            $u->clearPermissionSlugsCache();

            return $u;
        };
        $admin = $user('admin');
        $designer = $user('designer_2d');
        $form = ['default_currency' => 'EGP', 'unique_phone' => false, 'require_loss_reason' => false, 'allow_reopen_lost' => true, 'allow_leave_done' => false];
        $this->actingAs($admin)->put('/system/settings/modules/crm', $form + ['client_stage' => 'nope'])->assertSessionHasErrors('client_stage');
        $this->actingAs($admin)->put('/system/settings/modules/crm', $form + ['client_stage' => 'offer'])->assertSessionHasNoErrors();

        $client = Client::create(['tenant_id' => $tenant, 'name' => 'Lead', 'status' => 'prospect']);
        $client->assignments()->update(['completed_at' => now()]);
        $row = fn (string $stage, array $attrs = []) => ClientAssignment::create($attrs + ['tenant_id' => $tenant, 'client_id' => $client->id, 'stage' => $stage, 'assigned_at' => now()]);
        $in = function (User $u, string $url) use ($client) {
            return collect($this->actingAs($u)->get($url)->assertOk()->viewData('page')['props']['clients']['data'])->contains('id', $client->id);
        };
        $lead = function (bool $expected) use ($in, $admin) {
            $this->assertSame([$expected, ! $expected, true], [$in($admin, '/leads?potential=1'), $in($admin, '/leads'), $in($admin, '/leads?potential=all')]);
        };

        $row('design2d', ['user_id' => $designer->id, 'completed_at' => now()]);
        $row('meeting');
        $lead(true);
        // فريق التنفيذ بلا صلاحية المحتملين يبقى يرى عميله ويفتحه
        $this->assertTrue($in($designer, '/leads'));
        $this->assertTrue($designer->can('view', $client));

        $offer = $row('offer');
        $lead(true);
        $offer->update(['completed_at' => now()]);
        $lead(true); // أُغلق بالخسارة
        $offer->update(['meta' => ['returned' => true]]);
        $lead(true);
        $offer->update(['meta' => ['returned' => false]]);
        $lead(false);

        $offer->delete();
        $lead(true);
        $contract = \App\Models\Contract::create(['tenant_id' => $tenant, 'client_id' => $client->id, 'subject' => 'عقد', 'title' => 'عقد', 'status' => 'active', 'start_date' => now(), 'value' => 1]);
        $lead(false);
        $contract->delete();

        $this->actingAs($admin)->delete("/leads/{$client->id}/workflow/stages/offer")->assertSessionHasErrors('stage');
    }
}
