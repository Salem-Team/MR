<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\ClientAssignment;
use App\Models\ClientDocument;
use App\Models\LeadStatus;
use App\Models\Permission;
use App\Models\Role;
use App\Models\Tenant;
use App\Models\User;
use App\Services\InspectionCardService;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class InspectionCardTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Client::$skipJourneyStart = true;
        $this->beforeApplicationDestroyed(fn () => Client::$skipJourneyStart = false);
        $this->seed(\Database\Seeders\RolesAndPermissionsSeeder::class);
        Cache::forget('app_permission_slugs');
        Cache::forget('chromium_pdf_unavailable');
        LeadStatus::withoutGlobalScopes()->update(['tenant_id' => Tenant::query()->value('id')]);
        Storage::fake('public');
    }

    private function user(string $slug): User
    {
        $user = User::factory()->create(['role' => $slug, 'status' => 'active', 'tenant_id' => Tenant::query()->value('id')]);
        $user->syncRoles([Role::where('slug', $slug)->value('id')]);
        $user->clearPermissionSlugsCache();

        return $user;
    }

    #[Test]
    public function card_is_filled_saved_generated_and_guarded(): void
    {
        $engineer = $this->user('site_engineer');
        $other = $this->user('site_engineer');
        $c = Client::create(['tenant_id' => Tenant::query()->value('id'), 'name' => 'أحمد محمود', 'phone' => '01000000000', 'address' => 'التجمع الخامس، القاهرة', 'email' => 'card@example.com', 'status' => 'prospect']);
        $c->forceFill(['assigned_to' => $engineer->id, 'visit_location' => 'https://maps.app.goo.gl/abc', 'unit_area' => '180'])->saveQuietly();
        ClientAssignment::create(['tenant_id' => $c->tenant_id, 'client_id' => $c->id, 'stage' => 'booking', 'user_id' => $engineer->id, 'assigned_at' => now(), 'completed_at' => now(), 'meta' => ['visit_at' => '2027-01-02 11:00']]);
        ClientAssignment::create(['tenant_id' => $c->tenant_id, 'client_id' => $c->id, 'stage' => 'visit', 'user_id' => $engineer->id, 'assigned_at' => now()]);
        $url = "/leads/{$c->id}/inspection-card";

        $this->actingAs($engineer)->getJson($url)->assertOk()
            ->assertJsonPath('values.client_name', 'أحمد محمود')->assertJsonPath('values.area', '180 م²')
            ->assertJsonPath('values.visit_at', '2027/1/2 11:00 ص')->assertJsonPath('can_edit', true);
        $this->actingAs($other)->postJson($url, ['client_name' => 'x'])->assertForbidden();

        $this->actingAs($engineer)->postJson($url, ['client_name' => 'أحمد محمود', 'visit_to' => '13:00'])->assertOk();
        $this->assertSame(['visit_to' => '13:00'], app(InspectionCardService::class)->row($c)->meta['card']);

        // بنود «مقابل المعاينة» تتغير لهذا العميل فقط، والفارغ يرجع للبنود الأساسية
        $default = $this->getJson($url)->json('default_bullets');
        $this->assertNotSame('', $default);
        $this->postJson($url, ['bullets' => $default])->assertOk();
        $this->assertSame([], app(InspectionCardService::class)->row($c)->meta['card']);
        $this->postJson($url, ['bullets' => "رفع مقاسات\r\n\n بند خاص "])->assertOk()->assertJsonPath('values.bullets', "رفع مقاسات\nبند خاص");
        $html = app(InspectionCardService::class)->html($c);
        $this->assertStringContainsString('<li>بند خاص</li>', $html);
        $this->assertSame(2, substr_count($html, '<li>'));
        $this->postJson($url, ['bullets' => ''])->assertOk()->assertJsonPath('values.bullets', $default);

        // إنهاء المرحلة لا يتوقف على الملف
        $this->post("/leads/{$c->id}/workflow/visit-fee", ['amount' => 500])->assertSessionHasNoErrors();
        config(['export.chromium_pdf_enabled' => false]);
        // ناقصة موبايل المهندس: لا تنتهي المعاينة
        $this->post("/leads/{$c->id}/workflow/complete", ['stage' => 'visit'])->assertSessionHasErrors('stage');
        $this->postJson($url, ['engineer_phone' => '01000000001'])->assertOk();
        $this->post("/leads/{$c->id}/workflow/complete", ['stage' => 'visit'])->assertSessionHasNoErrors();
        $this->assertNotNull(ClientAssignment::where('client_id', $c->id)->where('stage', 'visit')->value('completed_at'));
        $this->assertSame(0, ClientDocument::where('client_id', $c->id)->count());

        // مبلغ مسجل: من لا يرى الأرقام ولم يحصّله لا يرى البطاقة
        $this->assertContains(ClientDocument::INSPECTION_CARD, ClientDocument::hiddenTypesFor($this->blind($other), $c));
        $this->assertNotContains(ClientDocument::INSPECTION_CARD, ClientDocument::hiddenTypesFor($this->blind($engineer), $c));
        $this->actingAs($other)->getJson($url)->assertForbidden();

        config(['export.chromium_pdf_enabled' => true]);
        $cards = app(InspectionCardService::class);
        $this->assertStringContainsString('500 ج.م', $cards->html($c));
        if (! \App\Support\Pdf\ChromiumPdfRenderer::isEnabled()) {
            $this->markTestSkipped('Chromium غير متاح');
        }
        // Chrome على أجهزة التطوير البطيئة يتجاوز المهلة الافتراضية (60 ثانية)
        config(['export.chromium_timeout' => 180]);
        $cards->generate($c, $engineer);
        $doc = $cards->generate($c, $engineer);
        $this->assertSame(1, ClientDocument::where('client_id', $c->id)->count());
        $pdf = Storage::disk('public')->get($doc->file_path);
        $this->assertSame(1, preg_match_all('/\/Type\s*\/Page\b/', $pdf));
        if ($out = getenv('CARD_SAMPLE')) {
            file_put_contents($out, $pdf);
        }
    }

    private function blind(User $u): User
    {
        $u->syncPermissionOverrides([['permission_id' => Permission::withoutGlobalScopes()->where('slug', 'finance.figures.hidden')->value('id')]]);

        return $u;
    }
}
