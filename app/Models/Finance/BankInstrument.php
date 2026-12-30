<?php

namespace App\Models\Finance;

use App\Models\Concerns\BelongsToTenant;
use App\Models\Project;
use App\Models\Supplier;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/** تسهيل بنكي أو خطاب ضمان أو اعتماد مستندي؛ أرقامه المستخدمة والمحجوزة تُحسب من حركاته. */
class BankInstrument extends Model
{
    use BelongsToTenant, SoftDeletes;

    /** نوع المستند => الاسم، الأنواع، الحالات، والحركات المسموحة. */
    public const KINDS = [
        'facility' => [
            'title' => 'التسهيلات البنكية',
            'types' => ['overdraft' => 'حساب جاري مدين', 'loan' => 'قرض', 'revolving' => 'تسهيل متجدد', 'discount' => 'خصم أوراق تجارية', 'other' => 'أخرى'],
            'statuses' => ['active' => 'ساري', 'closed' => 'مغلق'],
            'movements' => ['drawdown' => 'سحب', 'repayment' => 'قسط / سداد', 'fee' => 'عمولة / فائدة / مصروف', 'amendment' => 'تعديل أو تجديد'],
        ],
        'guarantee' => [
            'title' => 'خطابات الضمان',
            'types' => ['bid' => 'ابتدائي', 'performance' => 'نهائي (حسن تنفيذ)', 'advance' => 'دفعة مقدمة', 'maintenance' => 'صيانة', 'other' => 'أخرى'],
            'statuses' => ['active' => 'ساري', 'released' => 'مسترد', 'called' => 'مُسيَّل', 'cancelled' => 'ملغى'],
            'movements' => ['cover_hold' => 'حجز غطاء', 'cover_release' => 'تحرير غطاء', 'payment' => 'تسييل لصالح المستفيد', 'forfeit' => 'مصادرة الغطاء', 'fee' => 'عمولة / مصروف', 'amendment' => 'تعديل أو تجديد'],
        ],
        'lc' => [
            'title' => 'الاعتمادات المستندية',
            'types' => ['local' => 'داخلي', 'foreign' => 'خارجي'],
            'statuses' => ['requested' => 'طلب فتح', 'opened' => 'مفتوح', 'documents' => 'مستندات واردة', 'settled' => 'مسوّى', 'cancelled' => 'ملغى'],
            'movements' => ['cover_hold' => 'حجز غطاء', 'cover_release' => 'تحرير غطاء', 'payment' => 'سداد للمستفيد', 'fee' => 'عمولة / مصروف', 'amendment' => 'تعديل'],
        ],
    ];

    /** حالات لا يصح دخولها وعليها رصيد مستخدم أو غطاء محجوز. */
    public const FINAL = ['closed', 'released', 'called', 'settled', 'cancelled'];

    protected $fillable = [
        'tenant_id', 'kind', 'type', 'number', 'bank_name', 'bank_contact', 'bank_account_id', 'beneficiary', 'supplier_id', 'project_id', 'amount', 'currency',
        'exchange_rate', 'start_date', 'end_date', 'due_date', 'status', 'documents', 'notes', 'created_by',
    ];

    protected $casts = [
        'amount' => 'float', 'exchange_rate' => 'float', 'documents' => 'array',
        'start_date' => 'date:Y-m-d', 'end_date' => 'date:Y-m-d', 'due_date' => 'date:Y-m-d',
    ];

    public function movements(): HasMany
    {
        return $this->hasMany(BankInstrumentMovement::class);
    }

    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class)->withTrashed();
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class)->withTrashed();
    }

    /** @return array{used: float, available: float, cover: float, fees: float} بعملة المستند */
    public function position(): array
    {
        $sum = fn (string $type) => (float) $this->movements->whereNotNull('posted_on')->where('type', $type)->sum('amount');
        $used = round($this->kind === 'facility' ? $sum('drawdown') - $sum('repayment') : $sum('payment') + $sum('forfeit'), 2);

        return [
            'used' => $used, 'available' => round($this->amount - $used, 2),
            'cover' => round($sum('cover_hold') - $sum('cover_release') - $sum('forfeit'), 2), 'fees' => round($sum('fee'), 2),
        ];
    }
}
