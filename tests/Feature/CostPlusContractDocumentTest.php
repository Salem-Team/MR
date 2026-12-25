<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\ClientAssignment;
use App\Models\ClientDocument;
use App\Models\Contract;
use App\Models\ModuleSetting;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class CostPlusContractDocumentTest extends TestCase
{
    use RefreshDatabase;

    public function test_cost_plus_contract_document_flow(): void
    {
        config(['export.chromium_pdf_enabled' => false]);
        Storage::fake('public');
        $admin = User::factory()->create(['role' => 'admin']);
        $client = Client::create(['tenant_id' => $admin->tenant_id, 'name' => 'أحمد تجربة', 'unit_type' => 'شقة']);

        // من «عقد Cost Plus»: ينشئ المسودة مرة واحدة ويفتح شكل العقد
        $start = fn () => $this->actingAs($admin)->post("/work/boq-contract/{$client->id}", ['type' => 'cost_plus']);
        $first = $start();
        $contract = Contract::where('client_id', $client->id)->sole();
        $this->assertSame('cost_plus', $contract->execution_type);
        $url = "/work/contracts/{$contract->id}/boq-document";
        $first->assertRedirect($url);
        $start()->assertRedirect($url);
        $this->assertSame(1, Contract::where('client_id', $client->id)->count());

        $this->actingAs($admin)->get("{$url}/preview")->assertOk()
            ->assertSee('عقد مقاولة اشراف هندسي')->assertSee('أحمد تجربة')->assertSee('<b>شقة</b>', false)
            ->assertSee('<b>25</b>%', false)->assertSee('<b>18</b>%', false)->assertSee('<b>500</b>', false)
            ->assertDontSee('01114482046')->assertSee('البند الثالث عشر')->assertDontSee('عقد مقاولات وتنفيذ');

        // نسبة العقد تغلب الافتراضي
        $contract->update(['fee_percent' => 17]);
        $props = $this->actingAs($admin)->get($url)->assertOk()->viewData('page')['props'];
        $this->assertSame('عقد Cost Plus', $props['title']);
        $this->assertSame('17', $props['document']['fields']['fee_pct']);
        $this->assertSame('17', $props['document']['fields']['finishing_pct']);

        $document = $props['document'];
        $document['fields']['installments'] = '6';
        $this->actingAs($admin)->put($url, $document)->assertSessionHasNoErrors();
        $this->actingAs($admin)->get("{$url}/preview")->assertSee('<b>6</b>', false);
        $this->actingAs($admin)->get("{$url}/preview?edit=1")->assertSee('data-key="installments"', false);

        // قالب Cost Plus مستقل عن قالب المقايسة ولا يحمل بيانات العميل
        $this->actingAs($admin)->put("{$url}/template", $document)->assertSessionHasNoErrors();
        $this->assertNull(ModuleSetting::get('boq_document.template'));
        $this->assertArrayNotHasKey('client_name', ModuleSetting::get('cost_plus_document.template')['fields']);

        $this->actingAs($admin)->post("{$url}/client-document")->assertSessionHasNoErrors();
        $this->assertStringStartsWith('عقد Cost Plus', ClientDocument::where('client_id', $client->id)->sole()->name);

        // طباعة/إرسال العقد بنفس تصميم المستند
        $this->mock(\App\Http\Controllers\Work\BoqContractController::class)->shouldReceive('pdfBytes')->once()->andReturn('%PDF-cp');
        $this->assertSame('%PDF-cp', (new \App\Http\Controllers\Work\ContractController)->contractPdfBytes($contract->fresh()));
        $this->app->forgetInstance(\App\Http\Controllers\Work\BoqContractController::class);

        // مستند محفوظ لنوع آخر لا يظهر بعد تغيير النوع
        $contract->update(['execution_type' => 'boq']);
        $this->actingAs($admin)->get("{$url}/preview")->assertSee('عقد مقاولات وتنفيذ')->assertDontSee('عقد مقاولة اشراف هندسي');
    }

    public function test_cost_plus_client_entry_points(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $client = Client::create(['tenant_id' => $admin->tenant_id, 'name' => 'عميل']);
        ClientAssignment::create(['tenant_id' => $admin->tenant_id, 'client_id' => $client->id, 'stage' => 'meeting', 'user_id' => $admin->id, 'assigned_at' => now(), 'meta' => ['cost_type' => 'cost_plus']]);

        $this->assertSame(route('work.boq-contract.start', $client), \App\Http\Controllers\Work\BoqContractController::entryUrl($admin, $client));
        $this->actingAs($admin)->post(route('work.boq-contract.start', $client));
        $this->assertSame('cost_plus', Contract::where('client_id', $client->id)->sole()->execution_type);

        // نموذج إنشاء العقد العام يفتح على المستند أيضاً
        $this->actingAs($admin)->post('/work/contracts', ['subject' => 'عقد', 'party_type' => 'client', 'party_id' => $client->id, 'execution_type' => 'cost_plus'])
            ->assertRedirect(route('work.contracts.boq-document.show', Contract::latest('id')->first()));
    }
}
