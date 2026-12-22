<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\CrmOption;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Database\Seeders\UserSeeder;
use Illuminate\Support\Facades\Cache;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class CrmOptionsTest extends TestCase
{
    private const BASE = '/system/settings/crm-options/lead_source';

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(UserSeeder::class);
        $this->seed(RolesAndPermissionsSeeder::class);
        Cache::forget('app_permission_slugs');
    }

    private function admin(): self
    {
        $user = User::where('email', 'admin@demo.com')->firstOrFail();
        $user->syncRoles([Role::where('slug', 'admin')->firstOrFail()->id]);
        $user->clearPermissionSlugsCache();

        return $this->actingAs($user, 'web');
    }

    private function client(string $source): Client
    {
        $tenantId = User::where('email', 'admin@demo.com')->value('tenant_id');

        return Client::create(['tenant_id' => $tenantId, 'name' => 'عميل', 'email' => uniqid().'@example.com', 'status' => 'active', 'source' => $source]);
    }

    #[Test]
    public function crud_with_type_allowlist(): void
    {
        $this->admin()->get(self::BASE)->assertOk()
            ->assertInertia(fn ($p) => $p->component('SystemSettings/CrmOptions')->has('options', 12));
        $this->admin()->get('/system/settings/crm-options/nope')->assertNotFound();

        $this->admin()->post(self::BASE, ['name' => 'معرض', 'sort_order' => 9, 'is_active' => true])->assertSessionHasNoErrors();
        $this->admin()->post(self::BASE, ['name' => 'معرض', 'sort_order' => 9, 'is_active' => true])->assertSessionHasErrors('name');
        $option = CrmOption::where('name', 'معرض')->firstOrFail();

        $this->admin()->put("/system/settings/crm-options/priority/{$option->id}", ['name' => 'x', 'sort_order' => 1, 'is_active' => true])->assertNotFound();
        $this->admin()->put(self::BASE."/{$option->id}", ['name' => 'معارض', 'sort_order' => 1, 'is_active' => false])->assertSessionHasNoErrors();
        $this->admin()->delete(self::BASE."/{$option->id}")->assertSessionHasNoErrors();
        $this->assertModelMissing($option);
    }

    #[Test]
    public function user_without_settings_permission_is_denied(): void
    {
        $user = User::where('email', 'admin@demo.com')->firstOrFail();
        $user->syncRoles([]);
        $user->forceFill(['role' => 'employee'])->save();
        $user->clearPermissionSlugsCache();

        $this->actingAs($user, 'web')->post(self::BASE, ['name' => 'ممنوع', 'sort_order' => 1, 'is_active' => true]);

        $this->assertDatabaseMissing('crm_options', ['name' => 'ممنوع']);
    }

    #[Test]
    public function client_source_survives_rename_disable_and_edit(): void
    {
        $client = $this->client('علاقات');
        $legacy = $this->client('قيمة قديمة');
        $option = CrmOption::where('type', 'lead_source')->where('name', 'علاقات')->firstOrFail();
        $payload = fn (Client $c, array $extra) => $extra + ['name' => $c->name, 'email' => $c->email, 'status' => 'active', 'phone' => '+201000000060', 'unit_type' => 'شقة', 'unit_location' => 'التجمع', 'unit_finishing' => 'محارة', 'unit_area' => '150'];

        $this->admin()->delete(self::BASE."/{$option->id}")->assertSessionHasErrors('name');
        $this->admin()->put(self::BASE."/{$option->id}", ['name' => 'معارف', 'sort_order' => 1, 'is_active' => false])->assertSessionHasNoErrors();
        $this->assertSame('معارف', $client->fresh()->source);

        // القيمة الحالية تُقبل حتى لو معطلة أو خارج القائمة
        $this->admin()->put("/leads/{$client->id}", $payload($client, ['source' => 'معارف', 'priority' => 'عالية']))->assertSessionHasNoErrors();
        $this->admin()->put("/leads/{$legacy->id}", $payload($legacy, ['source' => 'قيمة قديمة']))->assertSessionHasNoErrors();
        $this->admin()->put("/leads/{$legacy->id}", $payload($legacy, ['source' => 'معارف']))->assertSessionHasErrors('source');

        $this->assertSame('معارف', $client->fresh()->source);
        $this->assertSame('عالية', $client->fresh()->priority);
        $this->assertSame('قيمة قديمة', $legacy->fresh()->source);
    }
}
