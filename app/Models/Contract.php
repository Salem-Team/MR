<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Contract extends Model
{
    /** عقد موقّع من العميل. */
    public const SIGNED_STATUSES = ['active', 'completed'];

    use BelongsToTenant, SoftDeletes;

    protected $fillable = [
        'tenant_id',
        'contract_number',
        'subject',
        'title',
        'client_id',
        'price_quote_id',
        'party_type',
        'party_id',
        'party_name',
        'type',
        'value',
        'currency',
        'start_date',
        'end_date',
        'status',
        'description',
        'terms',
        'location_link',
        'location_type',
        'location_id',
        'created_by',
        'execution_type',
        'fee_percent',
        'project_id',
        'boq_document',
    ];

    protected $casts = [
        'start_date' => 'date:Y-m-d',
        'end_date' => 'date:Y-m-d',
        'value' => 'decimal:2',
        'fee_percent' => 'decimal:2',
        'boq_document' => 'array',
    ];

    // يحمل بيانات ممثل الشركة: لا يُرسل ضمن قوائم العقود
    protected $hidden = ['boq_document'];

    protected $appends = ['party_display_name', 'party_context_label'];

    protected static function booted(): void
    {
        // نسبة الأتعاب لـ Cost Plus فقط
        static::saving(function (Contract $contract): void {
            if ($contract->isDirty(['execution_type', 'fee_percent']) && $contract->execution_type !== 'cost_plus') {
                $contract->fee_percent = null;
            }
        });

        // قيمة عقد المقايسة هي إجمالي مقايسة العميل لو لم تُكتب
        static::saving(function (Contract $contract): void {
            if ((float) $contract->value <= 0 && $contract->client_id && in_array($contract->execution_type, ['boq', 'cost_plus'], true)
                && in_array($contract->status, ['draft', 'active'], true)) {
                $total = Client::query()->withoutGlobalScopes()->find($contract->client_id)?->boq?->totals()['total'] ?? 0;
                if ($total > 0) {
                    $contract->value = $total;
                }
            }
        });

        // لا يُفعَّل عقد بلا قيمة؛ Cost Plus قيمته غير محددة سلفاً (أتعاب على التكلفة)
        static::saving(function (Contract $contract): void {
            if ($contract->status === 'active' && $contract->isDirty('status') && $contract->execution_type !== 'cost_plus' && (float) $contract->value <= 0) {
                $msg = 'لا يمكن تفعيل العقد بدون قيمة أكبر من صفر.';
                throw \Illuminate\Validation\ValidationException::withMessages(['value' => $msg, 'status' => $msg, 'error' => $msg]);
            }
        });

        // عقد عليه فلوس لا يُحذف (من الويب أو API)
        static::deleting(function (Contract $contract): void {
            if (\App\Models\Finance\Invoice::withoutGlobalScope('tenant')->where('contract_id', $contract->id)->exists()
                || $contract->paymentSchedules()->withoutGlobalScope('tenant')->where('status', 'paid')->exists()) {
                throw \Illuminate\Validation\ValidationException::withMessages(['error' => 'لا يمكن حذف العقد لأن عليه فواتير أو تحصيلات أو دفعة مدفوعة.']);
            }
        });

        static::saved(function (Contract $contract): void {
            if (in_array($contract->status, ['draft', 'active'], true) && ($contract->wasRecentlyCreated || $contract->wasChanged('status'))) {
                rescue(fn () => Deal::linkOpen($contract));
            }
        });

        // عقد العميل صار سارياً: رحلته تتجاوز العروض — فشله لا يُسقط حفظ العقد
        static::saved(function (Contract $contract): void {
            if ($contract->status !== 'active' || ! $contract->execution_type || ! $contract->client_id
                || ! ($contract->wasRecentlyCreated || $contract->wasChanged(['status', 'execution_type']))) {
                return;
            }
            try {
                if ($client = Client::query()->withoutGlobalScopes()->find($contract->client_id)) {
                    app(\App\Services\ClientWorkflowService::class)->advanceToContract($client, auth()->user());
                }
            } catch (\Throwable $e) {
                report($e);
            }
        });

        // الفتح الأوتوماتيك (إعداد) — فشله لا يُسقط حفظ العقد
        static::saved(function (Contract $contract): void {
            $service = app(\App\Services\Work\ProjectFromContractService::class);
            try {
                if ($service->isEligible($contract) && SystemSetting::autoCreateProjectFromContract()) {
                    $service->create($contract, auth()->id());
                }
            } catch (\Throwable $e) {
                report($e);
            }
        });

        // تحرير الربط عند الحذف (بما فيه soft delete) لإعادة تحويل العرض
        static::deleting(function (Contract $contract): void {
            if ($contract->price_quote_id === null) {
                return;
            }

            $contract->price_quote_id = null;
            $contract->saveQuietly();
        });
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    public function client(): BelongsTo
    {
        return $this->belongsTo(Client::class);
    }

    public function priceQuote(): BelongsTo
    {
        return $this->belongsTo(\App\Models\Finance\PriceQuote::class, 'price_quote_id');
    }

    /** الطرف الثاني إذا كان موظفاً (user) */
    public function partyUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'party_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * Get invoices for this contract
     */
    public function invoices(): HasMany
    {
        return $this->hasMany(\App\Models\Finance\Invoice::class);
    }

    public function attachments(): HasMany
    {
        return $this->hasMany(ContractAttachment::class);
    }

    public function paymentSchedules(): HasMany
    {
        return $this->hasMany(ContractPaymentSchedule::class)->orderBy('sort_order')->orderBy('id');
    }

    /** موقع التعاقد إذا كان أحد فروعنا */
    public function locationBranch(): BelongsTo
    {
        return $this->belongsTo(Branch::class, 'location_id');
    }

    /** موقع التعاقد إذا كان أحد مواقعنا المعلنة على الموقع العام */
    public function locationSite(): BelongsTo
    {
        return $this->belongsTo(SiteContactInfo::class, 'location_id');
    }

    public function scopeActive($query)
    {
        return $query->where('status', 'active');
    }

    public function getStatusLabelAttribute(): string
    {
        return match ($this->status) {
            'draft' => 'مسودة',
            'active' => 'نشط',
            'completed' => 'مكتمل',
            'cancelled' => 'ملغي',
            'expired' => 'منتهي',
            default => $this->status,
        };
    }

    /** اسم الطرف الثاني (عميل / موظف / طرف آخر / قالب) */
    public function getPartyDisplayNameAttribute(): ?string
    {
        if ($this->party_type === 'template') {
            return null;
        }
        if ($this->party_type === 'client' && $this->client_id) {
            return $this->client?->company ?: $this->client?->name;
        }
        if ($this->party_type === 'employee' && $this->party_id) {
            return $this->partyUser?->name;
        }
        if ($this->party_type === 'other' && $this->party_name) {
            return $this->party_name;
        }

        return $this->client?->company ?: $this->client?->name;
    }

    /** وسم عربي لمصدر موقع التعاقد */
    public function getLocationSourceLabelAttribute(): ?string
    {
        return app(\App\Services\Work\ContractLocationService::class)->sourceLabel($this->location_type);
    }

    /** وسم عربي لسياق العقد في الواجهة والطباعة */
    public function getPartyContextLabelAttribute(): string
    {
        return match ($this->party_type) {
            'template' => 'قالب عقد (بدون طرف محدد)',
            'employee' => 'عقد مع موظف',
            'other' => 'عقد مع طرف خارجي',
            'client' => 'عقد مع عميل',
            default => $this->client_id ? 'عقد مع عميل' : 'عقد',
        };
    }
}
