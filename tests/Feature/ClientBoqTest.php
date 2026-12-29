<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\LeadStatus;
use App\Models\Role;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Support\Facades\Cache;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class ClientBoqTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Client::$skipJourneyStart = true;
        $this->beforeApplicationDestroyed(fn () => Client::$skipJourneyStart = false);
        $this->seed(\Database\Seeders\RolesAndPermissionsSeeder::class);
        Cache::forget('app_permission_slugs');
        LeadStatus::withoutGlobalScopes()->update(['tenant_id' => Tenant::query()->value('id')]);
    }

    private function user(string $role): User
    {
        $u = User::factory()->create(['role' => $role, 'status' => 'active', 'tenant_id' => Tenant::query()->value('id')]);
        $u->syncRoles([Role::where('slug', $role)->value('id')]);
        $u->clearPermissionSlugsCache();

        return $u;
    }

    private function client(): Client
    {
        return Client::create(['tenant_id' => Tenant::query()->value('id'), 'name' => 'عميل', 'email' => uniqid().'@example.com', 'status' => 'prospect']);
    }

    private function save(User $u, Client $c)
    {
        return $this->actingAs($u, 'web')->put(route('clients.boq.update', $c), [
            'status' => 'draft', 'admin_pct' => 10, 'vat_pct' => 14, 'discount' => 0,
            'items' => [['group_no' => 1, 'group_name' => 'اعمال تكسير وإزالة', 'description' => 'بند', 'unit' => 'م2', 'qty' => 1000, 'unit_price' => 2436.5]],
        ]);
    }

    #[Test]
    public function validation_messages_name_fields_in_arabic(): void
    {
        $this->actingAs($this->user('admin'), 'web')->put(route('clients.boq.update', $this->client()), [
            'status' => 'draft', 'admin_pct' => -1, 'vat_pct' => 14,
            'items' => [['group_no' => 1, 'group_name' => 'أ', 'description' => 'بند', 'unit' => 'م2', 'qty' => -1, 'unit_price' => 1]],
        ])->assertSessionHasErrors([
            'admin_pct' => 'يجب ألا تقل قيمة نسبة المصاريف الإدارية عن 0.',
            'items.0.qty' => 'يجب ألا تقل قيمة كمية البند عن 0.',
        ]);
    }

    #[Test]
    public function save_totals_exports_and_blind_403(): void
    {
        $admin = $this->user('admin');
        $c = $this->client();
        $this->save($admin, $c)->assertSessionHasNoErrors();

        $boq = $c->fresh()->boq;
        $this->assertStringStartsWith('Q-', $boq->number);
        $t = $boq->load('items')->totals();
        $this->assertSame(2436500.0, $t['subtotal']);
        $this->assertSame(243650.0, $t['admin']);
        $this->assertSame(375221.0, $t['vat']);
        $this->assertSame(3055371.0, $t['total']);

        $this->actingAs($admin, 'web')->get(route('clients.boq.export', ['client' => $c, 'format' => 'excel']))->assertOk();
        $this->actingAs($admin, 'web')->get(route('clients.boq.guide', ['client' => $c, 'format' => 'excel']))->assertOk();
        $this->actingAs($admin, 'web')->get(route('clients.boq.export', ['client' => $c, 'format' => 'pdf']))->assertOk();
        $this->actingAs($admin, 'web')->get(route('clients.boq.guide', ['client' => $c, 'format' => 'pdf']))->assertOk();
        foreach (['pdf', 'excel'] as $f) {
            $this->actingAs($admin, 'web')->get(route('clients.boq.export', ['client' => $c, 'format' => $f, 'sections' => ['items', 'taxes']]))->assertOk();
        }
        $this->actingAs($admin, 'web')->get(route('clients.boq.show', $c))->assertOk();

        $blind = $this->user('owner_secretary');
        $this->actingAs($blind, 'web')->get(route('clients.boq.export', ['client' => $c, 'format' => 'excel']))->assertForbidden();
        $this->actingAs($blind, 'web')->get(route('clients.boq.show', $c))->assertForbidden();

        // بالصلاحية لا بالدور: المكتب الفني يدخل بعد منحها فقط
        $tech = $this->user('technical_office');
        $this->actingAs($tech, 'web')->get(route('clients.boq.show', $c))->assertForbidden();
        $role = Role::where('slug', 'technical_office')->first();
        $role->permissions()->syncWithoutDetaching(\App\Models\Permission::where('slug', 'clients.boq.view')->pluck('id'));
        Cache::flush();
        $tech = User::find($tech->id);
        $this->assertTrue($tech->canBoq());
        $this->assertFalse($tech->canBoq('edit'));
        $this->assertTrue($this->user('accountant')->canBoq('edit')); // يسعّر في مرحلة «التسعير»
        $this->save($tech, $c)->assertForbidden();

        // عرض السعر كذلك
        $this->actingAs($tech, 'web')->get(route('finance.price-quotes.index'))->assertRedirect();
        $role->permissions()->syncWithoutDetaching(\App\Models\Permission::where('slug', 'finance.price_quotes.view')->pluck('id'));
        Cache::flush();
        $tech = User::find($tech->id);
        $this->assertTrue($tech->seesOffer());
        $this->actingAs($tech, 'web')->get(route('finance.price-quotes.index'))->assertOk();

        // لا شيء مثبت على الدور: الأرقام وصفحة العميل بقيود تُرفع من صفحة الأدوار
        $this->assertTrue($tech->isMoneyBlind());
        $role->permissions()->detach(\App\Models\Permission::whereIn('slug', ['finance.figures.hidden', 'clients.profile.hidden'])->pluck('id'));
        Cache::flush();
        $tech = User::find($tech->id);
        $this->assertFalse($tech->isMoneyBlind());
        // لم يعد يُحوَّل لصفحة المكتب الفني (قد يُحوَّل لصفحة العملاء المحتملين لأن هذا العميل محتمل)
        $this->assertStringNotContainsString('technical-office', (string) $this->actingAs($tech, 'web')->get(route('clients.show', $c))->headers->get('Location'));
    }

    #[Test]
    public function guide_and_offer3d_are_permission_gated(): void
    {
        $c = $this->client();
        $this->save($this->user('admin'), $c);
        $acc = $this->user('accountant');
        $role = Role::where('slug', 'accountant')->first();
        $grant = function (string $slug) use ($role, $acc) {
            $role->permissions()->syncWithoutDetaching(\App\Models\Permission::where('slug', $slug)->pluck('id'));
            Cache::flush();

            return User::find($acc->id);
        };
        $role->permissions()->syncWithoutDetaching(\App\Models\Permission::where('slug', 'clients.boq.view')->pluck('id'));
        $role->permissions()->syncWithoutDetaching(\App\Models\Permission::where('slug', 'clients.view')->pluck('id'));
        Cache::flush();
        $this->actingAs(User::find($acc->id), 'web')->get(route('clients.boq.guide', ['client' => $c, 'format' => 'excel']))->assertForbidden();
        $acc = $grant('clients.boq.guide');
        $this->actingAs($acc, 'web')->get(route('clients.boq.guide', ['client' => $c, 'format' => 'excel']))->assertOk();

        $payload = fn () => [
            'client_id' => $c->id, 'currency' => 'EGP', 'quote_date' => now()->toDateString(), 'status' => 'draft',
            'tax_enabled' => false, 'tax_mode' => 'none',
            'columns' => \App\Services\Finance\PriceQuoteCalculationService::defaultColumns(),
            'items' => [['description' => 'بند', 'unit' => 'م', 'quantity' => 1, 'rate' => 100]],
            'offer' => ['subtitle' => 'سري'],
        ];
        $this->actingAs($acc, 'web')->post(route('finance.price-quotes.store'), $payload())->assertSessionHasNoErrors();
        $this->assertNull(\App\Models\Finance\PriceQuote::latest('id')->first()->offer);
        $acc = $grant('finance.price_quotes.offer3d');
        $this->actingAs($acc, 'web')->post(route('finance.price-quotes.store'), $payload())->assertSessionHasNoErrors();
        $this->assertSame('سري', \App\Models\Finance\PriceQuote::latest('id')->first()->offer['subtitle']);
    }

    private function grantTo(string $role, array $slugs): void
    {
        Role::where('slug', $role)->first()->permissions()->syncWithoutDetaching(\App\Models\Permission::whereIn('slug', $slugs)->pluck('id'));
        Cache::flush();
    }

    #[Test]
    public function boq_new_columns_saved_and_custom_column_management_is_permissioned(): void
    {
        $admin = $this->user('admin');
        $c = $this->client();
        $this->actingAs($admin, 'web')->put(route('clients.boq.update', $c), [
            'status' => 'draft', 'admin_pct' => 10, 'vat_pct' => 14,
            'items' => [['group_no' => 1, 'group_name' => 'اعمال', 'description' => 'بيان', 'unit' => 'م2', 'qty' => 2, 'unit_price' => 50, 'sub_statement' => 'فرعي', 'notes' => 'ملاحظة', 'extra' => ['c_x1' => 'قيمة', 'bad' => 'x']]],
        ])->assertSessionHasNoErrors();
        $it = $c->fresh()->boq->items->first();
        $this->assertSame('فرعي', $it->sub_statement);
        $this->assertNull($it->extra); // مفتاح غير معرّف لا يُحفظ

        $cols = collect(\App\Support\Boq\BoqColumns::all('boq'))->map(fn ($x) => collect($x)->only(['key', 'label', 'type', 'visible', 'default'])->all())->all();
        $this->assertSame(['seq', 'account', 'sub_statement', 'description', 'unit', 'qty', 'rate', 'notes', 'total'], array_column($cols, 'key'));
        $put = fn (User $u, array $cs, string $scope = 'boq') => $this->actingAs($u, 'web')->putJson(route('clients.boq.columns', $c), ['scope' => $scope, 'columns' => $cs]);

        // مدير بدون صلاحيات الأعمدة: مرفوض ولو كان يرى المقايسة
        $m = $this->user('manager');
        $this->grantTo('manager', ['clients.boq.view', 'clients.view']);
        $put(User::find($m->id), [...$cols, ['key' => 'c_x1', 'label' => 'عمود', 'type' => 'text', 'visible' => true]])->assertForbidden();
        $this->grantTo('manager', ['clients.boq.columns.add']);
        $m = User::find($m->id);
        $with = [...$cols, ['key' => 'c_x1', 'label' => 'عمود', 'type' => 'text', 'visible' => true]];
        $put($m, $with)->assertOk();
        $this->assertTrue(collect(\App\Support\Boq\BoqColumns::all('boq'))->contains('key', 'c_x1'));
        // إعادة تسمية تحتاج edit، الحذف يحتاج delete
        $renamed = array_map(fn ($x) => $x['key'] === 'c_x1' ? [...$x, 'label' => 'جديد'] : $x, $with);
        $put($m, $renamed)->assertForbidden();
        $put($m, $cols)->assertForbidden();
        $this->grantTo('manager', ['clients.boq.columns.edit', 'clients.boq.columns.delete']);
        $m = User::find($m->id);
        $put($m, $renamed)->assertOk();
        // عمود أساسي لا يُحذف
        $put($m, array_values(array_filter($renamed, fn ($x) => $x['key'] !== 'qty')))->assertStatus(422);

        // العمود المخصص يُحفظ في البند ويظهر في التصدير
        $this->actingAs($admin, 'web')->put(route('clients.boq.update', $c), [
            'status' => 'draft', 'admin_pct' => 10, 'vat_pct' => 14,
            'items' => [['group_no' => 1, 'group_name' => 'اعمال', 'description' => 'بيان', 'unit' => 'م2', 'qty' => 2, 'unit_price' => 50, 'extra' => ['c_x1' => 'قيمة']]],
        ]);
        $this->assertSame(['c_x1' => 'قيمة'], $c->fresh()->boq->items->first()->extra);
        $this->actingAs($admin, 'web')->get(route('clients.boq.export', ['client' => $c, 'format' => 'pdf']))->assertOk();
        $this->actingAs($admin, 'web')->get(route('clients.boq.export', ['client' => $c, 'format' => 'excel']))->assertOk();
        $put($m, array_values(array_filter($renamed, fn ($x) => $x['key'] !== 'c_x1')))->assertOk();
    }

    #[Test]
    public function guide_columns_are_honored_in_view(): void
    {
        $admin = $this->user('admin');
        $c = $this->client();
        $this->save($admin, $c);
        $cols = collect(\App\Support\Boq\BoqColumns::all('boq_guide'))->map(fn ($x) => collect($x)->only(['key', 'label', 'type', 'visible'])->all())->all();
        $this->assertCount(10, $cols);
        $cols = array_map(fn ($x) => $x['key'] === 'source' ? [...$x, 'visible' => false] : $x, $cols);
        $cols[] = ['key' => 'c_gz', 'label' => 'عمود مخصص', 'type' => 'text', 'visible' => true, 'default' => 'افتراضي'];
        $this->grantTo('manager', ['clients.boq.view', 'clients.view', 'clients.boq.guide']);
        $m = $this->user('manager');
        $this->actingAs($m, 'web')->putJson(route('clients.boq.columns', $c), ['scope' => 'boq_guide', 'columns' => $cols])->assertForbidden();
        $this->grantTo('manager', ['clients.boq.guide.columns.add', 'clients.boq.guide.columns.edit']);
        $this->actingAs(User::find($m->id), 'web')->putJson(route('clients.boq.columns', $c), ['scope' => 'boq_guide', 'columns' => $cols])->assertOk();
        $html = $this->actingAs($admin, 'web')->get(route('clients.boq.guide', ['client' => $c, 'format' => 'view']))->assertOk()->getContent();
        $this->assertStringContainsString('عمود مخصص', $html);
        $this->assertStringContainsString('افتراضي', $html);
        $this->assertStringNotContainsString('جهة الصرف', $html);
        $this->actingAs($admin, 'web')->get(route('clients.boq.guide', ['client' => $c, 'format' => 'excel']))->assertOk();
    }

    #[Test]
    public function offer3d_custom_sections_are_permissioned(): void
    {
        $this->grantTo('accountant', ['finance.price_quotes.view', 'finance.price_quotes.offer3d']);
        $u = $this->user('accountant');
        $sec = [['key' => 's_abc', 'title' => 'قسم جديد', 'default_lines' => "سطر 1\nسطر 2"]];
        $put = fn (array $s) => $this->actingAs(User::find($u->id), 'web')->putJson(route('finance.price-quote-sections'), ['sections' => $s]);
        $put($sec)->assertForbidden();
        $this->grantTo('accountant', ['finance.price_quotes.offer3d.sections.add']);
        $put($sec)->assertOk();
        $this->assertSame('قسم جديد', \App\Models\ModuleSetting::get('quote3d.custom_sections')[0]['title']);
        $put([])->assertForbidden(); // الحذف يحتاج صلاحيته
        $put([['key' => 's_abc', 'title' => 'اسم آخر', 'default_lines' => '']])->assertForbidden();
        $this->grantTo('accountant', ['finance.price_quotes.offer3d.sections.delete']);
        $put([])->assertOk();
        // من بلا offer3d مرفوض
        $this->grantTo('manager', ['finance.price_quotes.view']);
        $this->actingAs($this->user('manager'), 'web')->putJson(route('finance.price-quote-sections'), ['sections' => []])->assertForbidden();
    }

    #[Test]
    public function offer3d_form_is_the_print_document_in_edit_mode(): void
    {
        $admin = $this->user('admin');
        $c = $this->client();
        $doc = fn (string $url) => $this->actingAs($admin, 'web')->get($url)->assertOk()->viewData('page')['props']['offerDocument'];
        $html = $doc(route('finance.price-quotes.create'));
        foreach (['offer.subtitle', 'offer.city', 'offer.owner', 'offer.project', 'offer.area', 'description', 'offer.works_3d', 'offer.works_interior', 'offer.scope', 'offer.duration', 'offer.payment', 'notes', 'offer.closing'] as $field) {
            $this->assertStringContainsString('data-f="'.$field.'"', $html);
        }
        foreach (['date', 'client', 'items', 'sections'] as $slot) {
            $this->assertStringContainsString('data-slot="'.$slot.'"', $html);
        }

        $this->actingAs($admin, 'web')->post(route('finance.price-quotes.store'), [
            'client_id' => $c->id, 'currency' => 'EGP', 'quote_date' => now()->toDateString(), 'tax_mode' => 'none',
            'columns' => \App\Services\Finance\PriceQuoteCalculationService::defaultColumns(),
            'items' => [['description' => 'تصميم', 'quantity' => 1, 'rate' => 100]],
            'offer' => ['project' => '<img src=x onerror=alert(1)>'],
        ])->assertSessionHasNoErrors();
        $quote = \App\Models\Finance\PriceQuote::latest('id')->first();
        $print = $this->actingAs($admin, 'web')->get(route('finance.price-quotes.export', [$quote, 'format' => 'print']))->assertOk()->getContent();
        $this->assertStringContainsString('&lt;img src=x', $print);
        $this->assertStringNotContainsString('<img src=x', $print);
        $this->assertStringNotContainsString('contenteditable', $print);
        $this->assertStringContainsString($quote->quote_number, $doc(route('finance.price-quotes.edit', $quote).'?return=contracts'));
    }
}
