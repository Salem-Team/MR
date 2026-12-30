<?php

namespace App\Models\Finance;

use App\Models\Concerns\BelongsToTenant;
use App\Models\Project;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/** التزام على الشركة بموعد استحقاق (غير الموردين). بلا حساب مقابل لا يُرحَّل إلا سداده. */
class Liability extends Model
{
    use BelongsToTenant, SoftDeletes;

    public const TYPES = ['rent' => 'إيجار', 'tax' => 'ضرائب', 'insurance' => 'تأمينات', 'loan' => 'قرض', 'utilities' => 'مرافق', 'other' => 'أخرى'];

    protected $fillable = ['tenant_id', 'type', 'party', 'description', 'amount', 'account_id', 'offset_account_id', 'issue_date', 'due_date', 'project_id', 'cost_center_id', 'notes', 'created_by'];

    protected $casts = ['amount' => 'float', 'issue_date' => 'date:Y-m-d', 'due_date' => 'date:Y-m-d'];

    public function payments(): HasMany
    {
        return $this->hasMany(LiabilityPayment::class);
    }

    public function account(): BelongsTo
    {
        return $this->belongsTo(ChartOfAccount::class);
    }

    public function costCenter(): BelongsTo
    {
        return $this->belongsTo(CostCenter::class);
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class)->withTrashed();
    }
}
