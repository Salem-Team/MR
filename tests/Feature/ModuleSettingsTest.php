<?php

namespace Tests\Feature;

use App\Models\ModuleSetting;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Database\Seeders\UserSeeder;
use Illuminate\Support\Facades\Cache;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class ModuleSettingsTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(UserSeeder::class);
        $this->seed(RolesAndPermissionsSeeder::class);
        Cache::forget('app_permission_slugs');
        ModuleSetting::forgetCache();
    }

    private function as(string $email, string $slug): self
    {
        $user = User::where('email', $email)->firstOrFail();
        $user->syncRoles([Role::where('slug', $slug)->firstOrFail()->id]);
        $user->clearPermissionSlugsCache();

        return $this->actingAs($user, 'web');
    }

    private function admin(): self
    {
        return $this->as('admin@demo.com', 'admin');
    }

    #[Test]
    public function hub_and_every_module_page_open(): void
    {
        $this->admin()->get('/system/settings')->assertOk()
            ->assertInertia(fn ($p) => $p->component('SystemSettings/Index')->has('modules', collect(config('module_settings'))->whereNull('parent')->count()));

        $this->admin()->get('/system/settings/modules/crm')->assertOk()
            ->assertInertia(fn ($p) => $p->where('links', fn ($links) => collect($links)->pluck('href')->contains('/system/settings/modules/quote3d')));

        foreach (array_keys(config('module_settings')) as $slug) {
            $this->admin()->get("/system/settings/modules/$slug")->assertOk()
                ->assertInertia(fn ($p) => $p->component('SystemSettings/Module')->has('fields'));
        }
    }

    #[Test]
    public function defaults_then_valid_values_persist(): void
    {
        $this->assertSame('EGP', ModuleSetting::get('crm.default_currency'));
        $this->assertSame(['fri', 'sat'], ModuleSetting::get('hr.weekend_days'));

        $this->admin()->put('/system/settings/modules/crm', [
            'default_currency' => 'SAR', 'client_stage' => 'booking', 'unique_phone' => true, 'require_loss_reason' => false,
        ])->assertRedirect()->assertSessionHas('success', 'تم حفظ الإعدادات بنجاح.');

        $this->assertSame('SAR', ModuleSetting::get('crm.default_currency'));
        $this->assertTrue(ModuleSetting::get('crm.unique_phone'));

        $this->admin()->put('/system/settings/modules/accounting', [
            'default_currency' => 'USD', 'default_tax_rate' => '14.5', 'invoice_prefix' => ' INV2- ',
            'expense_prefix' => 'EXP-', 'payment_prefix' => 'PAY-', 'decimal_places' => 3, 'fiscal_year_start_month' => 7,
        ])->assertSessionHasNoErrors();

        $this->assertSame(14.5, ModuleSetting::get('accounting.default_tax_rate'));
        $this->assertSame('INV2-', ModuleSetting::get('accounting.invoice_prefix'));
        $this->assertSame(7, ModuleSetting::get('accounting.fiscal_year_start_month'));

        $this->admin()->put('/system/settings/modules/inventory', [
            'allow_negative_stock' => false, 'low_stock_threshold' => '',
        ])->assertSessionHasNoErrors();
        $this->assertNull(ModuleSetting::get('inventory.low_stock_threshold'));
    }

    #[Test]
    public function invalid_select_value_is_rejected(): void
    {
        $this->admin()->put('/system/settings/modules/crm', [
            'default_currency' => 'XXX', 'unique_phone' => false, 'require_loss_reason' => false,
        ])->assertSessionHasErrors('default_currency');

        $this->assertSame('EGP', ModuleSetting::get('crm.default_currency'));
    }

    #[Test]
    public function user_without_edit_permission_is_denied(): void
    {
        $this->as('employee@demo.com', 'employee')
            ->put('/system/settings/modules/crm', ['default_currency' => 'SAR'])
            ->assertRedirectContains('/unauthorized'); // app maps 403 to /unauthorized
    }

    #[Test]
    public function unknown_module_is_404(): void
    {
        $this->admin()->get('/system/settings/modules/nope')->assertNotFound();
        $this->admin()->put('/system/settings/modules/nope', [])->assertNotFound();
    }
}
