<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\ClientBoq;
use App\Models\ClientDocument;
use App\Models\Contract;
use App\Models\ModuleSetting;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class BoqContractDocumentTest extends TestCase
{
    use RefreshDatabase;

    public function test_boq_contract_document_flow(): void
    {
        config(['export.chromium_pdf_enabled' => false]);
        Storage::fake('public');
        $admin = User::factory()->create(['role' => 'admin']);
        $client = Client::create(['tenant_id' => $admin->tenant_id, 'name' => 'أحمد تجربة']);
        $boq = ClientBoq::create(['tenant_id' => $admin->tenant_id, 'client_id' => $client->id, 'number' => 'B-1', 'status' => 'draft', 'admin_pct' => 0, 'vat_pct' => 0, 'discount' => 0]);
        $boq->items()->create(['group_no' => 1, 'group_name' => 'تأسيس', 'description' => 'بند', 'unit' => 'م', 'qty' => 1, 'unit_price' => 100000]);
        $contract = Contract::create(['tenant_id' => $admin->tenant_id, 'contract_number' => 'CNT-T1', 'subject' => 'عقد', 'client_id' => $client->id, 'party_type' => 'client', 'party_id' => $client->id, 'type' => 'service', 'status' => 'draft', 'execution_type' => 'boq', 'value' => 0, 'currency' => 'EGP']);
        $url = "/work/contracts/{$contract->id}/boq-document";

        // تعبئة تلقائية من المقايسة، والدفعات 65/30/5
        $this->actingAs($admin)->get("{$url}/preview")->assertOk()
            ->assertSee('أحمد تجربة')->assertSee('100,000')->assertSee('65,000')->assertSee('30,000')->assertSee('5,000')
            ->assertSee('مائة ألف')->assertSee('....................')
            ->assertSee('<table class="row">', false)->assertSee('<span class="n">1</span>', false)->assertSee('<h3>', false);

        $document = $this->actingAs($admin)->get($url)->assertOk()->viewData('page')['props']['document'];
        $document['fields']['company_register'] = 'REG-TEST';
        $document['sections'] = [['heading' => 'بند معدل', 'body' => 'سجل {company_register} <script>x</script>']];
        $this->actingAs($admin)->put($url, $document)->assertSessionHasNoErrors();
        $this->actingAs($admin)->get("{$url}/preview")->assertSee('بند معدل')->assertSee('REG-TEST')->assertDontSee('<script>x', false);

        // وضع التعديل: الفراغات داخل المستند، وكل نص المستخدم مهرَّب
        $this->actingAs($admin)->get("{$url}/preview?edit=1")->assertOk()
            ->assertSee('data-key="company_register"', false)->assertSee('data-t contenteditable', false)->assertDontSee('<script>x', false);
        $draft = $document;
        $draft['fields']['total'] = '200000';
        $draft['sections'] = [['heading' => '<img x>', 'body' => "- {total} {amount1}\n- "]];
        $render = $this->actingAs($admin)->postJson("{$url}/render", $draft + ['html' => true])->assertOk()
            ->assertJsonPath('values.amount1', '130,000');
        $this->assertStringContainsString('data-v="amount1">130,000', $render->json('html'));
        $this->assertStringContainsString('data-i="1"', $render->json('html'));
        $this->assertStringNotContainsString('<img x>', $render->json('html'));
        $this->assertSame('بند معدل', $contract->fresh()->boq_document['sections'][0]['heading']);

        // طباعة العقد (ومنها بوابة العميل) بنفس تصميم المستند
        $this->mock(\App\Http\Controllers\Work\BoqContractController::class)->shouldReceive('pdfBytes')->once()->andReturn('%PDF-boq');
        $this->assertSame('%PDF-boq', (new \App\Http\Controllers\Work\ContractController)->contractPdfBytes($contract->fresh()));
        $this->app->forgetInstance(\App\Http\Controllers\Work\BoqContractController::class);

        // القالب الافتراضي يحفظ النص وبيانات الشركة دون بيانات العميل
        $this->actingAs($admin)->put("{$url}/template", $document)->assertSessionHasNoErrors();
        $template = ModuleSetting::get('boq_document.template');
        $this->assertSame('REG-TEST', $template['fields']['company_register']);
        $this->assertArrayNotHasKey('client_name', $template['fields']);

        $this->actingAs($admin)->post("{$url}/client-document")->assertSessionHasNoErrors();
        $file = ClientDocument::where('client_id', $client->id)->sole();
        $this->assertSame(ClientDocument::CONTRACT_TYPE, $file->file_type);
        Storage::disk('public')->assertExists($file->file_path);

        $this->actingAs($admin)->get(route('clients.boq.show', $client))->assertOk()
            ->assertInertia(fn ($page) => $page->where('contractDocumentUrl', route('work.contracts.boq-document.show', $contract->id)));

        $portal = User::factory()->create(['role' => 'client', 'tenant_id' => $admin->tenant_id]);
        $this->actingAs($portal)->get($url)->assertForbidden();

        $contract->update(['execution_type' => 'lump_sum']);
        $this->actingAs($admin)->get($url)->assertNotFound();
    }
}
