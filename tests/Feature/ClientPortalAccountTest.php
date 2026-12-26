<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Database\Seeders\UserSeeder;
use Illuminate\Support\Facades\Cache;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class ClientPortalAccountTest extends TestCase
{
    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(UserSeeder::class);
        $this->seed(RolesAndPermissionsSeeder::class);
        Cache::forget('app_permission_slugs');
        $this->admin = User::where('email', 'superadmin@admin.com')->firstOrFail();
        $this->admin->forceFill(['tenant_id' => 1])->save();
    }

    private function client(?string $email, string $name = 'عميل بوابة'): Client
    {
        return Client::create(['tenant_id' => 1, 'name' => $name, 'email' => $email, 'status' => 'active']);
    }

    private function payload(array $extra = []): array
    {
        return ['portal_password' => 'SecureP1ss', 'portal_password_confirmation' => 'SecureP1ss', 'portal_force_password_change' => false, ...$extra];
    }

    private function edit(Client $client, array $extra = []): array
    {
        return ['name' => $client->name, 'email' => $client->email, 'status' => 'active', 'phone' => '0100'.str_pad((string) $client->id, 7, '0', STR_PAD_LEFT), 'unit_type' => 'شقة', 'unit_location' => 'التجمع', 'unit_finishing' => 'محارة', 'unit_area' => '150', ...$this->payload($extra)];
    }

    #[Test]
    public function endpoint_creates_account_then_changes_its_password(): void
    {
        $client = $this->client('card@example.com');
        $this->actingAs($this->admin)->put(route('clients.update', $client), $this->edit($client))
            ->assertSessionHasNoErrors()->assertRedirect();

        $user = User::where('email', 'card@example.com')->firstOrFail();
        $this->assertTrue($user->roles()->where('slug', 'client')->exists());
        $this->assertDatabaseHas('client_activities', ['client_id' => $client->id, 'action' => 'client_portal_created']);

        $this->put(route('clients.update', $client), $this->edit($client, ['portal_password' => 'OtherP2ss', 'portal_password_confirmation' => 'OtherP2ss']))
            ->assertSessionHasNoErrors();
        $this->assertTrue(\Illuminate\Support\Facades\Hash::check('OtherP2ss', $user->fresh()->password));
    }

    #[Test]
    public function endpoint_rejects_weak_password_and_duplicate_email(): void
    {
        $this->actingAs($this->admin);

        $this->put(route('clients.update', $c = $this->client('weak@example.com')), $this->edit($c, ['portal_password' => 'password', 'portal_password_confirmation' => 'password']))
            ->assertSessionHasErrors('portal_password');

        User::factory()->create(['email' => 'taken@example.com', 'role' => 'staff']);
        $this->put(route('clients.update', $c = $this->client('taken@example.com')), $this->edit($c))
            ->assertSessionHasErrors('email');
    }

    #[Test]
    public function client_without_email_logs_in_with_phone_and_sees_only_itself(): void
    {
        $this->actingAs($this->admin);
        // نفس الهاتف لعميل آخر: الربط بالعميل نفسه لا بالرقم
        $other = $this->client(null, 'ZZLEAKOTHER');
        $other->update(['phone' => '+201000000777']);

        $this->post(route('clients.store'), [
            'name' => 'بلا بريد', 'email' => '', 'phone' => '+201000000777', 'status' => 'active',
            'unit_type' => 'شقة', 'unit_location' => 'التجمع', 'unit_finishing' => 'محارة', 'unit_area' => '150',
            'create_portal_account' => true, ...$this->payload(),
        ])->assertSessionHasNoErrors()->assertSessionHas('portal_credentials.email', '01000000777');
        $own = Client::where('name', 'بلا بريد')->firstOrFail();
        $this->assertNull($own->email);

        // رقم مستخدم في حساب آخر يُرفض برسالة على الهاتف
        $this->put(route('clients.update', $other), $this->edit($other, ['phone' => '01000000777']))->assertSessionHasErrors('phone');
        $this->assertNull($other->portalUser());

        foreach (['01000000777', '+20 100 000 0777', '٠١٠٠٠٠٠٠٧٧٧'] as $login) {
            $this->app['auth']->forgetGuards();
            $this->flushSession();
            $this->post('/login', ['email' => $login, 'password' => 'SecureP1ss'])->assertSessionHasNoErrors();
            $this->assertSame($own->portalUser()->id, auth()->id(), $login);
        }

        $this->app['auth']->forgetGuards();
        $this->get('/dashboard')->assertRedirect(route('clients.show', $own));
        $this->get(route('clients.show', $own))->assertOk();
        $this->get(route('clients.show', $other))->assertNotFound();

        $user = User::findOrFail(auth()->id());
        app(\App\Actions\Fortify\UpdateUserProfileInformation::class)->update($user, ['name' => 'اسم جديد', 'email' => $user->email]);
        $this->assertSame('اسم جديد', $user->fresh()->name);
        $this->assertNull($own->fresh()->email);
    }

    #[Test]
    public function portal_login_follows_the_clients_email_then_phone(): void
    {
        $this->actingAs($this->admin);
        $client = $this->client('first@example.com');
        // حساب قديم مربوط بالبريد فقط
        $user = app(\App\Services\ClientPortalAccountService::class)->provision($client, 'SecureP1ss');
        $user->forceFill(['portal_client_id' => null])->save();
        $noPassword = ['portal_password' => '', 'portal_password_confirmation' => ''];

        $this->put(route('clients.update', $client), $this->edit($client, ['email' => '', 'phone' => '01000000888', ...$noPassword]))->assertSessionHasNoErrors();
        $this->assertSame('01000000888', $user->fresh()->email);
        $this->assertSame($client->id, $user->fresh()->portal_client_id);

        $this->put(route('clients.update', $client), $this->edit($client->fresh(), ['phone' => '01000000999', ...$noPassword]))->assertSessionHasNoErrors();
        $this->assertSame('01000000999', $user->fresh()->email);

        $this->put(route('clients.update', $client), $this->edit($client->fresh(), ['email' => 'back@example.com', ...$noPassword]))->assertSessionHasNoErrors();
        $this->assertSame('back@example.com', $user->fresh()->email);
    }

    #[Test]
    public function endpoint_is_forbidden_without_the_credentials_permission(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'tenant_id' => 1]);
        $admin->syncRoles([\App\Models\Role::where('slug', 'admin')->value('id')]);

        $this->actingAs($admin)->putJson(route('clients.update', $c = $this->client('no@example.com')), $this->edit($c))
            ->assertForbidden();
        $this->assertDatabaseMissing('users', ['email' => 'no@example.com']);
    }

    #[Test]
    public function created_client_can_log_in_and_cannot_reach_other_clients(): void
    {
        $own = $this->client('own@example.com');
        $other = $this->client('other@example.com', 'ZZLEAKOTHER');
        $this->actingAs($this->admin)->put(route('clients.update', $c = $own), $this->edit($c))->assertSessionHasNoErrors();
        auth()->logout();

        $this->post('/login', ['email' => 'own@example.com', 'password' => 'SecureP1ss']);
        $this->assertAuthenticated();
        $this->assertSame('own@example.com', auth()->user()->email);

        // الدخول يبني المستخدم بأعمدة محدودة؛ الإنتاج يعيد تحميله من الجلسة في الطلب التالي.
        $this->app['auth']->forgetGuards();
        $this->get(route('clients.show', $own))->assertOk();
        $this->get(route('clients.index'))->assertDontSee('ZZLEAKOTHER', false)->assertDontSee('other@example.com');
        $this->assertContains($this->get(route('clients.show', $other))->status(), [403, 404]);
        $this->assertContains($this->get("/leads/{$other->id}/boq")->status(), [403, 404]);
        $this->assertContains($this->get("/leads/{$other->id}/export")->status(), [403, 404]);
        $this->assertContains($this->getJson("/leads/{$own->id}/portal-password")->status(), [403, 404]);
        $this->putJson(route('clients.update', $c = $own), $this->edit($c))->assertForbidden();
    }

    /** المالك اشترط ألا تُزال واجهة حساب دخول العميل أبداً — لا تعدّل هذا الاختبار لتمرير حذفها. */
    #[Test]
    public function portal_account_ui_must_never_be_removed(): void
    {
        $this->assertStringContainsString('create_portal_account', file_get_contents(resource_path('js/components/ClientCreateDialog.vue')));
        $this->assertStringContainsString('<ClientPortalCredentialsCard', file_get_contents(resource_path('js/Pages/Clients/Show.vue')));
        $this->assertStringContainsString('portal_password', file_get_contents(resource_path('js/components/ClientCreateDialog.vue')));
        $this->assertFileExists(resource_path('js/components/ClientPortalCredentialsCard.vue'));
    }

    #[Test]
    public function portal_client_is_confined_to_its_own_page_without_internal_notes(): void
    {
        $client = $this->client('confined@example.test');
        $client->forceFill(['notes' => 'internal only'])->save();
        $other = $this->client('other@example.test', 'عميل آخر');
        $user = app(\App\Services\ClientPortalAccountService::class)->provision($client, 'Secret-Pass-123', null, false);
        $this->actingAs($user);

        foreach (['/dashboard', '/work/tasks', '/work/roadmap', '/reports/finance/financial-summary'] as $url) {
            $this->get($url)->assertRedirect(route('clients.show', $client->id));
        }
        $this->getJson('/api/v1/tasks')->assertForbidden();
        $this->getJson('/api/v1/contracts')->assertForbidden();
        $this->get(route('clients.show', $other->id))->assertNotFound();
        $this->get(route('clients.show', $client->id))->assertOk()
            ->assertInertia(fn ($page) => $page->component('Clients/Show')->where('client.notes', null)->where('note_history', [])->where('activities', []));
    }

    #[Test]
    public function portal_menu_pages_never_show_another_clients_data(): void
    {
        $mine = $this->client('mine@example.test', 'MINE-CLIENT');
        $theirs = $this->client('theirs@example.test', 'LEAK-CLIENT');
        // الفاتورة المُصدَرة تترحّل، فتحتاج فترة محاسبية مفتوحة تغطي اليوم
        \App\Models\Finance\FiscalPeriod::create(['tenant_id' => 1, 'period_name' => 'now', 'start_date' => now()->startOfMonth(), 'end_date' => now()->endOfMonth(), 'fiscal_year' => now()->year, 'period_number' => now()->month, 'status' => 'Open']);
        $rows = [];
        foreach (['mine' => [$mine, 'MINE'], 'theirs' => [$theirs, 'LEAK']] as $key => [$c, $tag]) {
            $rows[$key] = [
                'project' => \App\Models\Project::create(['tenant_id' => 1, 'name' => "$tag-PROJECT", 'code' => "$tag-P1", 'client_id' => $c->id, 'status' => 'planning', 'start_date' => now()]),
                'contract' => \App\Models\Contract::create(['tenant_id' => 1, 'contract_number' => "$tag-CN1", 'subject' => "$tag-CONTRACT", 'title' => "$tag-CONTRACT", 'client_id' => $c->id, 'type' => 'service', 'status' => 'draft', 'start_date' => now(), 'end_date' => now()->addYear(), 'created_by' => $this->admin->id]),
                'invoice' => \App\Models\Finance\Invoice::create(['tenant_id' => 1, 'client_id' => $c->id, 'client_name' => $c->name, 'total' => 100, 'invoice_date' => now(), 'created_by' => $this->admin->id, 'items' => [], 'currency' => 'EGP', 'status' => 'sent']),
                'ticket' => \App\Models\Ticket::create(['tenant_id' => 1, 'ticket_number' => "$tag-T1", 'subject' => "$tag-TICKET", 'description' => 'x', 'requester_id' => $this->admin->id, 'client_id' => $c->id, 'status' => 'open', 'priority' => 'medium', 'type' => 'support']),
            ];
        }
        $mine->update(['notes' => 'MINE-INTERNAL-NOTE']);
        $this->actingAs(app(\App\Services\ClientPortalAccountService::class)->provision($mine, 'Secret-Pass-123', null, false));

        // حتى لو مُنح دور «عميل» صلاحيات المالية والشكاوى من صفحة الأدوار، لا يرى غير بياناته
        \App\Models\Role::where('slug', 'client')->firstOrFail()->permissions()->syncWithoutDetaching(
            \App\Models\Permission::whereIn('slug', ['finance.dashboard.view', 'finance.invoices.view', 'finance.reports.view', 'tickets.view', 'tickets.create', 'work.contracts.view', 'work.projects.view'])->pluck('id')
        );
        Cache::flush();

        $this->actingAs(User::findOrFail(auth()->id()));

        $own = $rows['mine'];
        $other = $rows['theirs'];
        $pages = [
            '/projects', '/work/contracts', '/finance/invoices', '/tickets', '/tickets/create',
            '/finance/reports/client-statement', "/finance/reports/client-statement?client_id={$theirs->id}",
            "/projects?client_id={$theirs->id}", "/work/contracts?client_id={$theirs->id}", "/finance/invoices?client_id={$theirs->id}",
            "/projects/{$own['project']->id}", "/work/contracts/{$own['contract']->id}", "/finance/invoices/{$own['invoice']->id}", "/tickets/{$own['ticket']->id}",
        ];
        $report = [];
        foreach ($pages as $url) {
            $res = $this->get($url);
            $body = json_encode($res->original?->getData()['page']['props'] ?? $res->getContent(), JSON_UNESCAPED_UNICODE);
            $report[] = $res->getStatusCode().(str_contains($body, 'LEAK') || str_contains($body, 'INTERNAL-NOTE') ? ' LEAK ' : ' ok ').$url;
        }
        foreach (["/projects/{$other['project']->id}", "/work/contracts/{$other['contract']->id}", "/work/contracts/{$other['contract']->id}/print", "/finance/invoices/{$other['invoice']->id}", "/tickets/{$other['ticket']->id}"] as $url) {
            $res = $this->get($url);
            $report[] = $res->getStatusCode().(in_array($res->getStatusCode(), [403, 404], true) ? ' ok ' : ' LEAK ').$url;
        }
        $text = implode("\n", $report);
        $this->assertStringNotContainsString('LEAK ', $text, $text);
        $this->assertStringNotContainsString('302 ', $text, $text);
        $this->assertStringNotContainsString('500 ', $text, $text);
    }
}
