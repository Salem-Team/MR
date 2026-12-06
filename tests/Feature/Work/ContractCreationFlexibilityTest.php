<?php

declare(strict_types=1);

namespace Tests\Feature\Work;

use App\Models\Contract;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Database\Seeders\UserSeeder;
use Illuminate\Support\Facades\Cache;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * مرونة إنشاء العقد: بلا مرفقات إلزامية، ونصوص حرة بلا حد أحرف، وتصدير PDF.
 */
final class ContractCreationFlexibilityTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(UserSeeder::class);
        $this->seed(RolesAndPermissionsSeeder::class);
        Cache::forget('app_permission_slugs');
    }

    private function actingAsSuperAdmin(): self
    {
        $user = User::where('email', 'superadmin@admin.com')->firstOrFail();
        $role = Role::where('slug', 'superadmin')->firstOrFail();
        $user->syncRoles([$role->id]);
        $user->clearPermissionSlugsCache();

        return $this->actingAs($user, 'web');
    }

    #[Test]
    public function quick_mode_stores_contract_without_any_attachment(): void
    {
        $this->actingAsSuperAdmin()
            ->post('/work/contracts', [
                'create_mode' => 'upload_only',
                'subject' => 'عقد بلا مرفقات',
            ])
            ->assertRedirect();

        $contract = Contract::query()->where('subject', 'عقد بلا مرفقات')->first();

        $this->assertNotNull($contract);
        $this->assertCount(0, $contract->attachments);
    }

    #[Test]
    public function full_mode_stores_contract_without_any_attachment(): void
    {
        $this->actingAsSuperAdmin()
            ->post('/work/contracts', [
                'create_mode' => 'full',
                'subject' => 'عقد كامل بلا مرفقات',
                'party_type' => 'template',
                'type' => 'service',
                'currency' => 'EGP',
                'status' => 'draft',
            ])
            ->assertRedirect();

        $this->assertNotNull(Contract::query()->where('subject', 'عقد كامل بلا مرفقات')->first());
    }

    #[Test]
    public function long_free_text_is_stored_without_truncation(): void
    {
        $description = str_repeat('وصف نطاق العمل التفصيلي للمشروع. ', 3000);
        $terms = str_repeat('بند تعاقدي مطوّل يشرح الالتزامات والضمانات. ', 3000);

        $this->actingAsSuperAdmin()
            ->post('/work/contracts', [
                'create_mode' => 'full',
                'subject' => 'عقد بنصوص مطوّلة',
                'party_type' => 'template',
                'type' => 'service',
                'currency' => 'EGP',
                'status' => 'draft',
                'description' => $description,
                'terms' => $terms,
            ])
            ->assertRedirect();

        $contract = Contract::query()->where('subject', 'عقد بنصوص مطوّلة')->firstOrFail();

        // TrimStrings يقصّ المسافة الأخيرة فقط؛ المهم ألّا يُقتطع النص لطوله
        $this->assertSame(mb_strlen(rtrim($description)), mb_strlen((string) $contract->description));
        $this->assertSame(mb_strlen(rtrim($terms)), mb_strlen((string) $contract->terms));
    }

    #[Test]
    public function contract_pdf_export_returns_a_pdf_document(): void
    {
        $this->actingAsSuperAdmin()
            ->post('/work/contracts', [
                'create_mode' => 'full',
                'subject' => 'عقد للتصدير',
                'party_type' => 'template',
                'type' => 'consulting',
                'currency' => 'EGP',
                'status' => 'active',
                'value' => 25000.5,
                'start_date' => now()->toDateString(),
                'end_date' => now()->addMonths(6)->toDateString(),
                'description' => "نطاق العمل:\nمراجعة المخططات وإصدار التقارير.",
                'terms' => "أولاً: التعريفات\nيشار للمكتب بالطرف الأول.\n• التزام أول\n1. التزام مرقّم",
            ])
            ->assertRedirect();

        $contract = Contract::query()->where('subject', 'عقد للتصدير')->firstOrFail();

        $response = $this->actingAsSuperAdmin()->get("/work/contracts/{$contract->id}/print");

        $response->assertOk();
        $response->assertHeader('Content-Type', 'application/pdf');
        $this->assertStringStartsWith('%PDF', (string) $response->getContent());
    }
}
