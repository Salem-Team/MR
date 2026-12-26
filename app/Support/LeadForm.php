<?php

namespace App\Support;

/** فورم العميل المحتمل: نفس حقول العميل بإعدادات مستقلة، ويتبع فورم العميل حتى يُحفظ لأول مرة. */
class LeadForm extends ClientForm
{
    protected static function settingKey(?int $tenantId): string
    {
        return 'crm.lead_form.'.($tenantId ?? 0);
    }

    protected static function stored(?int $tenantId): ?array
    {
        return parent::stored($tenantId) ?? ClientForm::stored($tenantId);
    }
}
