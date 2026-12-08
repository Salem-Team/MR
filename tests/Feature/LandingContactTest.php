<?php

namespace Tests\Feature;

use App\Models\LandingContact;
use App\Models\User;
use Tests\TestCase;

class LandingContactTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(\Database\Seeders\UserSeeder::class);
        $this->seed(\Database\Seeders\RolesAndPermissionsSeeder::class);
        \Illuminate\Support\Facades\Cache::forget('app_permission_slugs');
    }

    private function actingAsAdmin(): self
    {
        $user = User::where('email', 'admin@demo.com')->first();
        $role = \App\Models\Role::where('slug', 'admin')->first();
        $user->syncRoles([$role->id]);
        $user->clearPermissionSlugsCache();

        return $this->actingAs($user, 'web');
    }

    private function validPayload(array $overrides = []): array
    {
        return array_merge([
            'name' => 'أحمد محمد',
            'phone' => '01234567890',
            'message' => 'رسالة تجريبية من نموذج التواصُل.',
            '_token' => $this->getCsrfToken(),
        ], $overrides);
    }

    private function getCsrfToken(): string
    {
        $this->get('/');
        $token = session()->token();
        $this->assertNotEmpty($token);

        return $token;
    }

    public function test_landing_contact_store_creates_record_and_redirects_back(): void
    {
        $this->assertDatabaseCount('landing_contacts', 0);

        $response = $this->post(route('landing.contact'), $this->validPayload());

        $response->assertRedirect();
        $response->assertSessionHas('success');
        $this->assertDatabaseCount('landing_contacts', 1);
        $this->assertDatabaseHas('landing_contacts', [
            'name' => 'أحمد محمد',
            'phone' => '01234567890',
            'message' => 'رسالة تجريبية من نموذج التواصُل.',
        ]);
        $row = LandingContact::where('name', 'أحمد محمد')->first();
        $this->assertNotNull($row);
        $this->assertNull($row->email);
    }

    public function test_website_form_creates_one_crm_client_per_phone(): void
    {
        $this->post(route('landing.contact'), $this->validPayload())->assertRedirect();

        $client = \App\Models\Client::sole();
        $this->assertSame(['أحمد محمد', '01234567890', 'الموقع الإلكتروني'], [$client->name, $client->phone, $client->source]);

        $this->post(route('landing.contact'), $this->validPayload([
            'name' => 'اسم آخر',
            'phone' => '+201234567890',
            'message' => 'طلب ثان',
        ]))->assertRedirect();

        $client = \App\Models\Client::sole();
        $this->assertSame('أحمد محمد', $client->name);
        $this->assertSame('طلب ثان (الاسم في الفورم: اسم آخر)', $client->notes);
        $this->assertSame(2, $client->activities()->where('action', 'note')->count());
    }

    public function test_landing_contact_store_validates_required_fields(): void
    {
        $response = $this->post(route('landing.contact'), [
            'name' => '',
            'phone' => '',
            'message' => '',
            '_token' => $this->getCsrfToken(),
        ]);

        $response->assertSessionHasErrors(['name', 'phone', 'message']);
        $this->assertDatabaseCount('landing_contacts', 0);
    }

    public function test_landing_contact_store_ignores_email_field(): void
    {
        $response = $this->post(route('landing.contact'), $this->validPayload([
            'email' => 'ignored@example.com',
        ]));

        $response->assertRedirect();
        $response->assertSessionHas('success');
        $row = LandingContact::first();
        $this->assertNotNull($row);
        $this->assertNull($row->email);
    }

    public function test_landing_contact_store_requires_phone(): void
    {
        $payload = $this->validPayload();
        unset($payload['phone']);

        $response = $this->post(route('landing.contact'), $payload);

        $response->assertSessionHasErrors(['phone']);
        $this->assertDatabaseCount('landing_contacts', 0);
    }

    public function test_landing_contacts_index_redirects_guest_to_login(): void
    {
        $response = $this->get(route('landing.contacts.index'));

        $response->assertRedirect(route('login'));
    }

    public function test_landing_contacts_index_returns_200_for_authenticated_user(): void
    {
        $this->actingAsAdmin();

        $response = $this->get(route('landing.contacts.index'));

        $response->assertOk();
        $this->assertInertiaLike($response, 'LandingContacts/Index', ['contacts', 'contacts.data']);
    }

    public function test_landing_contacts_index_shows_contacts(): void
    {
        LandingContact::create([
            'name' => 'تست واحد',
            'email' => 'one@test.com',
            'phone' => null,
            'message' => 'رسالة 1',
        ]);
        LandingContact::create([
            'name' => 'تست اثنان',
            'email' => 'two@test.com',
            'phone' => '01111111111',
            'message' => 'رسالة 2',
        ]);
        $this->actingAsAdmin();

        $response = $this->get(route('landing.contacts.index'));

        $response->assertOk();
        $this->assertInertiaLike($response, 'LandingContacts/Index', ['contacts', 'contacts.data']);
        $this->assertInertiaPropPathEquals($response, 'contacts.total', 2);
    }

    public function test_landing_contacts_show_returns_200_and_contact(): void
    {
        $contact = LandingContact::create([
            'name' => 'عرض واحد',
            'email' => 'show@test.com',
            'phone' => null,
            'message' => 'رسالة للعرض',
        ]);
        $this->actingAsAdmin();

        $response = $this->get(route('landing.contacts.show', $contact));

        $response->assertOk();
        $this->assertInertiaLike($response, 'LandingContacts/Show', ['contact']);
        $this->assertInertiaPropPathEquals($response, 'contact.id', $contact->id);
        $this->assertInertiaPropPathEquals($response, 'contact.name', 'عرض واحد');
    }

    public function test_landing_contacts_edit_returns_200_and_contact(): void
    {
        $contact = LandingContact::create([
            'name' => 'تعديل واحد',
            'email' => 'edit@test.com',
            'phone' => null,
            'message' => 'رسالة للتعديل',
        ]);
        $this->actingAsAdmin();

        $response = $this->get(route('landing.contacts.edit', $contact));

        $response->assertOk();
        $this->assertInertiaLike($response, 'LandingContacts/Edit', ['contact']);
        $this->assertInertiaPropPathEquals($response, 'contact.id', $contact->id);
    }

    public function test_landing_contacts_update_validates_and_redirects(): void
    {
        $contact = LandingContact::create([
            'name' => 'قديم',
            'email' => 'old@test.com',
            'phone' => null,
            'message' => 'رسالة قديمة',
        ]);
        $this->actingAsAdmin();

        $response = $this->put(route('landing.contacts.update', $contact), [
            'name' => 'محدّث',
            'email' => 'updated@test.com',
            'phone' => '01234567890',
            'message' => 'رسالة محدّثة',
            '_token' => $this->getCsrfToken(),
        ]);

        $response->assertRedirect(route('landing.contacts.index'));
        $response->assertSessionHas('success');
        $contact->refresh();
        $this->assertSame('محدّث', $contact->name);
        $this->assertSame('updated@test.com', $contact->email);
        $this->assertSame('رسالة محدّثة', $contact->message);
    }

    public function test_landing_contacts_destroy_deletes_and_redirects(): void
    {
        $contact = LandingContact::create([
            'name' => 'للحذف',
            'email' => 'delete@test.com',
            'phone' => null,
            'message' => 'رسالة للحذف',
        ]);
        $this->assertDatabaseCount('landing_contacts', 1);
        $this->actingAsAdmin();

        $response = $this->delete(route('landing.contacts.destroy', $contact));

        $response->assertRedirect(route('landing.contacts.index'));
        $response->assertSessionHas('success');
        $this->assertDatabaseCount('landing_contacts', 0);
    }

    public function test_landing_contacts_show_redirects_guest_to_login(): void
    {
        $contact = LandingContact::create([
            'name' => 'تست',
            'email' => 't@t.com',
            'message' => 'msg',
        ]);
        $response = $this->get(route('landing.contacts.show', $contact));
        $response->assertRedirect(route('login'));
    }

    public function test_landing_contacts_destroy_redirects_guest_to_login(): void
    {
        $contact = LandingContact::create([
            'name' => 'تست',
            'email' => 't@t.com',
            'message' => 'msg',
        ]);
        $response = $this->delete(route('landing.contacts.destroy', $contact));
        $response->assertRedirect(route('login'));
    }
}
