<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\CrmOption;
use App\Models\Permission;
use App\Models\Role;
use App\Models\Tenant;
use App\Models\User;
use App\Services\ClientWorkflowService;
use App\Support\ClientForm;
use App\Support\LeadForm;
use Illuminate\Support\Facades\Cache;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class CrmClientFormTest extends TestCase
{
    private const URL = '/system/settings/crm-client-form';

    private const CLIENT = ['name' => 'أ', 'status' => 'prospect', 'phone' => '+201000000040', 'unit_type' => 'شقة', 'unit_location' => 'التجمع', 'unit_finishing' => 'محارة', 'unit_area' => '150'];

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(\Database\Seeders\RolesAndPermissionsSeeder::class);
        Cache::forget('app_permission_slugs');
        $this->actingWith(['clients.view', 'clients.create', 'clients.edit', 'settings.system.view', 'settings.system.edit']);
    }

    private function actingWith(array $slugs): void
    {
        $role = Role::create(['name' => 'r'.uniqid(), 'slug' => 'r'.uniqid(), 'is_system' => false, 'is_active' => true]);
        $role->permissions()->attach(Permission::whereIn('slug', [...$slugs, 'leads.view'])->pluck('id'));
        $user = User::factory()->create(['role' => 'manager', 'status' => 'active', 'tenant_id' => Tenant::query()->value('id')]);
        $user->syncRoles([$role->id]);
        $user->clearPermissionSlugsCache();
        $this->actingAs($user, 'web');
    }

    /** الفورم الافتراضي مع تعديل حقول بعينها وإضافة حقول جديدة. */
    private function form(array $changes = [], array $custom = []): array
    {
        $form = ClientForm::normalize([]);
        foreach ($form['fields'] as &$f) {
            $f = [...$f, ...($changes[$f['key']] ?? [])];
        }
        unset($f);
        foreach ($custom as $key => $f) {
            $form['fields'][] = $f + ['key' => $key, 'label' => $key, 'type' => 'text', 'step' => 'details', 'required' => false, 'visible' => true, 'half' => false, 'options' => []];
        }

        return $form;
    }

    private function saveForm(array $changes = [], array $custom = []): void
    {
        $this->put(self::URL, $this->form($changes, $custom))->assertSessionHasNoErrors();
    }

    #[Test]
    public function page_needs_permission_and_default_form_keeps_current_requirements(): void
    {
        $this->get(self::URL)->assertOk()->assertInertia(fn ($p) => $p->component('SystemSettings/CrmClientForm')->has('form.steps', 3)->where('canEdit', true));
        $this->post('/leads', [])->assertSessionHasErrors(['name', 'phone', 'unit_type', 'unit_location', 'unit_finishing', 'unit_area', 'status'])
            ->assertSessionDoesntHaveErrors(['email', 'source', 'priority', 'notes', 'follow_up_at']);

        $this->actingWith(['settings.system.view']);
        $this->putJson(self::URL, $this->form())->assertForbidden();
        $this->actingWith([]);
        $this->getJson(self::URL)->assertForbidden();
    }

    #[Test]
    public function required_optional_hidden_and_label_changes_apply_to_create_and_edit(): void
    {
        $this->saveForm([
            'phone' => ['required' => false], 'unit_type' => ['required' => false], 'unit_location' => ['visible' => false],
            'email' => ['required' => true, 'label' => 'الإيميل'],
        ]);
        $data = ['name' => 'أ', 'status' => 'prospect', 'unit_finishing' => 'محارة', 'unit_area' => '1'];

        $this->post('/leads', $data)->assertSessionHasErrors(['email' => 'حقل الإيميل مطلوب'])->assertSessionDoesntHaveErrors(['phone', 'unit_type', 'unit_location']);
        $this->post('/leads', $data + ['email' => 'a@example.com'])->assertSessionHasNoErrors();
        $client = Client::query()->sole();
        $this->put("/leads/{$client->id}", $data)->assertSessionHasErrors('email')->assertSessionDoesntHaveErrors(['phone', 'unit_type']);
        // الرحلة لا تتوقف على ما أصبح اختيارياً
        $this->assertFalse(ClientWorkflowService::missingData($client));

        $this->saveForm();
        $this->assertTrue(ClientWorkflowService::missingData($client));
    }

    #[Test]
    public function locked_fields_and_missing_fields_cannot_break_the_form(): void
    {
        $form = $this->form(['name' => ['required' => false, 'visible' => false], 'portal' => ['visible' => false, 'required' => true], 'follow_up_at' => ['required' => true]]);
        $form['fields'] = array_values(array_filter($form['fields'], fn ($f) => $f['key'] !== 'phone'));
        $this->put(self::URL, $form)->assertSessionHasNoErrors();

        $saved = collect(ClientForm::get(auth()->user()->tenant_id)['fields'])->keyBy('key');
        $this->assertTrue($saved['name']['required'] && $saved['name']['visible'] && $saved['portal']['visible'] && $saved['phone']['required']);
        $this->assertFalse($saved['portal']['required'] || $saved['follow_up_at']['required']);
        $this->post('/leads', self::CLIENT)->assertSessionHasNoErrors();
    }

    #[Test]
    public function steps_can_be_changed_and_bad_settings_are_rejected(): void
    {
        $form = $this->form();
        $form['steps'] = [['key' => 's_one', 'title' => 'كل البيانات']];
        $this->put(self::URL, $form)->assertSessionHasErrors('fields.0.step');
        $form['fields'] = array_map(fn ($f) => ['step' => 's_one'] + $f, $form['fields']);
        $this->put(self::URL, ['review' => false] + $form)->assertSessionHasNoErrors();
        $this->get('/leads')->assertInertia(fn ($p) => $p->has('client_form.steps', 1)->where('client_form.review', false));

        $this->put(self::URL, ['steps' => []] + $form)->assertSessionHasErrors('steps');
        $this->put(self::URL, $this->form(['email' => ['type' => 'number']]))->assertSessionHasErrors();
        $this->put(self::URL, $this->form([], ['c_a' => ['type' => 'select']]))->assertSessionHasErrors();
        $this->put(self::URL, $this->form([], ['tenant_id' => []]))->assertSessionHasErrors();
    }

    #[Test]
    public function custom_fields_are_validated_saved_and_never_wiped(): void
    {
        $custom = [
            'c_budget' => ['label' => 'الميزانية', 'type' => 'number', 'required' => true],
            'c_view' => ['label' => 'الإطلالة', 'type' => 'select', 'options' => ['بحري', 'قبلي']],
            'c_date' => ['type' => 'date'],
            'c_lift' => ['label' => 'أسانسير', 'type' => 'switch'],
        ];
        $this->saveForm([], $custom);
        $post = fn (array $values) => $this->post('/leads', self::CLIENT + ['custom_fields' => $values]);

        $post([])->assertSessionHasErrors(['custom_fields.c_budget' => 'حقل الميزانية مطلوب']);
        $post(['c_budget' => 'كتير', 'c_view' => 'شرقي', 'c_date' => 'x'])->assertSessionHasErrors(['custom_fields.c_budget', 'custom_fields.c_view', 'custom_fields.c_date']);
        $post(['c_budget' => '5000', 'c_view' => 'بحري', 'c_lift' => true, 'c_unknown' => 'x'])->assertSessionHasNoErrors();
        $client = Client::query()->sole();
        $this->assertEquals(['c_budget' => '5000', 'c_view' => 'بحري', 'c_lift' => true], $client->custom_fields);
        $this->get("/leads/{$client->id}")->assertInertia(fn ($p) => $p->where('client.unit_labels.unit_type', 'نوع الوحدة')->where('client.custom_values', [
            ['label' => 'الميزانية', 'value' => '5000'], ['label' => 'الإطلالة', 'value' => 'بحري'], ['label' => 'أسانسير', 'value' => 'نعم'],
        ]));

        // حذف حقل وتغيير اختيارات القائمة لا يمسح القيم ولا يمنع التعديل
        unset($custom['c_budget']);
        $custom['c_view']['options'] = ['قبلي'];
        $this->saveForm([], $custom);
        $this->put("/leads/{$client->id}", self::CLIENT + ['custom_fields' => ['c_view' => 'بحري', 'c_lift' => false]])->assertSessionHasNoErrors();
        $this->assertEquals(['c_budget' => '5000', 'c_view' => 'بحري', 'c_lift' => false], $client->fresh()->custom_fields);
    }

    #[Test]
    public function built_in_list_options_are_edited_from_the_form_page(): void
    {
        $this->post('/leads', ['source' => 'واتساب'] + self::CLIENT)->assertSessionHasNoErrors();
        $priorities = CrmOption::names('priority');
        $this->put(self::URL, $this->form() + ['lists' => ['unit_location' => ['زايد', 'أكتوبر'], 'source' => ['معرض', 'فيسبوك']]])->assertSessionHasNoErrors();

        $this->assertSame(['زايد', 'أكتوبر'], CrmOption::names('area'));
        $this->assertSame(['معرض', 'فيسبوك'], CrmOption::names('lead_source'));
        $this->assertSame($priorities, CrmOption::names('priority'));
        // المحذوف يُعطَّل ولا يمس العملاء، ويعود بإضافته دون تكرار
        $this->assertSame('واتساب', Client::query()->sole()->source);
        $this->put(self::URL, $this->form() + ['lists' => ['source' => ['واتساب']]])->assertSessionHasNoErrors();
        $this->assertSame(1, CrmOption::query()->where('type', 'lead_source')->where('name', 'واتساب')->count());

        $this->put(self::URL, $this->form() + ['lists' => ['source' => []]])->assertSessionHasErrors('lists.source');
        // قوائم الوحدات تحتاج صلاحيتها
        $this->put(self::URL, $this->form() + ['lists' => ['unit_type' => ['x']]])->assertSessionHasErrors('lists');
        $this->actingWith(['settings.system.view', 'settings.system.edit', 'clients.manage_unit_options']);
        $this->put(self::URL, $this->form() + ['lists' => ['unit_type' => ['بنتهاوس']]])->assertSessionHasNoErrors();
        $this->assertSame(['بنتهاوس'], CrmOption::names('unit_type'));

        // نفس الاختيار مقبول في قائمتين، ومرفوض مرتين في نفس القائمة
        $this->put(self::URL, $this->form() + ['lists' => ['unit_type' => ['مول', 'أخرى'], 'unit_finishing' => ['أخرى']]])->assertSessionHasNoErrors();
        $this->assertSame(['أخرى'], CrmOption::names('unit_finishing'));
        $this->put(self::URL, $this->form() + ['lists' => ['unit_type' => ['مول', 'مول']]])->assertSessionHasErrors('lists.unit_type');
    }

    #[Test]
    public function built_in_types_are_enforced_but_old_values_survive(): void
    {
        $this->post('/leads', ['unit_area' => '173+100', 'unit_type' => 'كوخ'] + self::CLIENT)->assertSessionHasNoErrors();
        $client = Client::query()->sole();
        $this->saveForm(['unit_area' => ['type' => 'number'], 'unit_type' => ['type' => 'select']]);

        $this->put("/leads/{$client->id}", ['unit_area' => '173+100', 'unit_type' => 'كوخ'] + self::CLIENT)->assertSessionHasNoErrors();
        $this->post('/leads', ['unit_area' => '1+1', 'unit_type' => 'كوخ'] + self::CLIENT)->assertSessionHasErrors(['unit_area', 'unit_type']);
        $this->post('/leads', self::CLIENT)->assertSessionHasNoErrors();
    }

    #[Test]
    public function lead_form_follows_the_client_form_until_saved_then_is_independent(): void
    {
        $lead = '/system/settings/crm-lead-form';
        $this->saveForm(['email' => ['required' => true]], ['c_a' => ['label' => 'أ']]);
        $this->assertTrue(LeadForm::isRequired(auth()->user()->tenant_id, 'email'));

        $this->get($lead)->assertOk()->assertInertia(fn ($p) => $p->where('slug', 'crm-lead')->where('title', 'فورم العميل المحتمل'));
        $this->put($lead, $this->form(['unit_area' => ['required' => false, 'label' => 'المساحة']], ['c_lead' => ['label' => 'الحملة', 'required' => true]]))->assertSessionHasNoErrors();

        // كل صفحة بفورمها، والحفظ بقواعده
        $this->get('/leads?potential=1')->assertInertia(fn ($p) => $p->where('client_form.fields.6.label', 'المساحة'));
        $this->get('/leads')->assertInertia(fn ($p) => $p->where('client_form.fields.6.label', 'مساحة الوحدة'));
        $data = ['unit_area' => ''] + self::CLIENT;
        $this->post('/leads', $data)->assertSessionHasErrors(['email', 'unit_area'])->assertSessionDoesntHaveErrors('custom_fields.c_lead');
        $this->post('/leads', $data + ['form' => 'lead'])->assertSessionHasErrors('custom_fields.c_lead')->assertSessionDoesntHaveErrors(['email', 'unit_area']);
        $this->post('/leads', $data + ['form' => 'lead', 'custom_fields' => ['c_lead' => 'صيف']])->assertSessionHasNoErrors();

        // محتمل: يُعدّل بفورم الليد. بعد المعاينة: بفورم العميل، وقيم الليد تبقى ظاهرة
        $client = Client::query()->sole();
        $this->assertSame(LeadForm::class, ClientForm::for($client));
        $this->put("/leads/{$client->id}", $data)->assertSessionHasErrors('custom_fields.c_lead')->assertSessionDoesntHaveErrors(['email', 'unit_area']);
        $client->assignments()->create(['stage' => 'visit', 'user_id' => auth()->id(), 'tenant_id' => $client->tenant_id, 'assigned_at' => now()]);
        $this->assertSame(ClientForm::class, ClientForm::for($client));
        $this->put("/leads/{$client->id}", $data)->assertSessionHasErrors(['email', 'unit_area'])->assertSessionDoesntHaveErrors('custom_fields.c_lead');
        $this->get("/leads/{$client->id}")->assertInertia(fn ($p) => $p->where('client.custom_values', [['label' => 'الحملة', 'value' => 'صيف']]));
    }
}
