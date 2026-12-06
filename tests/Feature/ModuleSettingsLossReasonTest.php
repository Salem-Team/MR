<?php

namespace Tests\Feature;

use App\Http\Requests\StoreClientRequest;
use App\Models\LeadStatus;
use App\Models\ModuleSetting;
use App\Models\Tenant;
use Illuminate\Support\Facades\Validator;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class ModuleSettingsLossReasonTest extends TestCase
{
    private function fails(string $stageKey, ?string $reason): bool
    {
        LeadStatus::withoutGlobalScopes()->update(['tenant_id' => Tenant::query()->value('id')]);
        $data = ['lead_status_id' => LeadStatus::withoutGlobalScopes()->where('key', $stageKey)->value('id'), 'loss_reason' => $reason];
        $rules = StoreClientRequest::create('/', 'POST', $data)->rules();

        return Validator::make($data, ['loss_reason' => $rules['loss_reason']], (new StoreClientRequest)->messages())->fails();
    }

    #[Test]
    public function loss_reason_required_only_when_setting_on_and_stage_lost(): void
    {
        $this->assertFalse($this->fails('lost', null));

        ModuleSetting::set('crm.require_loss_reason', true);
        $this->assertTrue($this->fails('lost', null));
        $this->assertFalse($this->fails('lost', 'السعر مرتفع'));
        $this->assertFalse($this->fails('follow_up', null));

        ModuleSetting::set('crm.require_loss_reason', false);
        $this->assertFalse($this->fails('lost', null));
    }

    #[Test]
    public function estimation_tax_mode_defaults_to_document(): void
    {
        $this->assertSame('document', ModuleSetting::get('estimation.tax_mode'));
    }
}
