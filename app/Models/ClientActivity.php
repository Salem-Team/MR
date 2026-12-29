<?php

namespace App\Models;

use App\Services\ClientWorkflowService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ClientActivity extends Model
{
    /** أسماء الأنشطة للتصدير؛ مطابقة لقائمة صفحة العميل */
    public const LABELS = [
        'client_created' => 'إنشاء عميل',
        'client_portal_created' => 'حساب دخول للعميل',
        'client_updated' => 'تحديث بيانات',
        'client_deleted' => 'حذف عميل',
        'document_uploaded' => 'رفع مستند',
        'document_reviewed' => 'رد العميل على التصميم',
        'document_deleted' => 'حذف مستند',
        'contract_created' => 'إنشاء عقد',
        'contract_updated' => 'تحديث عقد',
        'contract_deleted' => 'حذف عقد',
        'task_created' => 'إنشاء مهمة',
        'task_updated' => 'تحديث مهمة',
        'task_deleted' => 'حذف مهمة',
        'project_created' => 'إنشاء مشروع',
        'project_updated' => 'تحديث مشروع',
        'project_deleted' => 'حذف مشروع',
        'invoice_created' => 'إنشاء فاتورة',
        'invoice_updated' => 'تحديث فاتورة',
        'invoice_deleted' => 'حذف فاتورة',
        'ticket_created' => 'إنشاء تذكرة',
        'custody_created' => 'إنشاء عهدة',
        'custody_updated' => 'تحديث عهدة',
        'client_file_created' => 'ملف عميل',
        'client_file_updated' => 'تحديث ملف عميل',
        'call' => 'مكالمة',
        'follow_up' => 'متابعة',
        'meeting' => 'اجتماع',
        'follow_up_changed' => 'موعد المتابعة',
        'journey_updated' => 'رحلة العميل',
        'workflow_updated' => 'رحلة العميل',
        'workflow_closed' => 'رحلة العميل',
        'stage_note' => 'ملاحظة على الرحلة',
        'transferred_to_sales' => 'تحويل للمبيعات',
        'note' => 'ملاحظة',
        'supply_order_created' => 'طلب أمر توريد',
        'supply_order_ordered' => 'بدء شراء أمر التوريد',
        'supply_order_received' => 'استلام أمر التوريد',
        'supply_order_cancelled' => 'إلغاء أمر التوريد',
        'contract_emailed' => 'إرسال العقد بالبريد',
        'contract_signed' => 'توقيع العقد',
        'price_quote_sent' => 'إرسال عرض السعر',
        'payment_received' => 'استلام دفعة',
    ];

    /** أنواع أنشطة مالية تُخفى عن الأدوار العمياء مالياً (User::isMoneyBlind). */
    public const FINANCE_ACTIONS = [
        'contract_created', 'contract_updated', 'contract_deleted', 'contract_emailed', 'contract_signed',
        'invoice_created', 'invoice_updated', 'invoice_deleted',
        'client_file_created', 'client_file_updated',
        'price_quote_sent', 'payment_received',
    ];

    public $timestamps = false;

    const UPDATED_AT = null;

    protected $fillable = [
        'client_id',
        'user_id',
        'action',
        'subject_type',
        'subject_id',
        'description',
        'old_value',
        'new_value',
        'created_at',
    ];

    protected $casts = [
        'created_at' => 'datetime',
    ];

    public function client(): BelongsTo
    {
        return $this->belongsTo(Client::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public static function log(
        int $clientId,
        ?int $userId,
        string $action,
        string $description,
        ?string $subjectType = null,
        ?int $subjectId = null,
        ?string $oldValue = null,
        ?string $newValue = null
    ): self {
        return static::create([
            'client_id' => $clientId,
            'user_id' => $userId ?? auth()->id(),
            'action' => $action,
            'subject_type' => $subjectType,
            'subject_id' => $subjectId,
            'description' => $description,
            'old_value' => $oldValue,
            'new_value' => $newValue,
            'created_at' => now(),
        ]);
    }

    /**
     * يحذف الأنشطة المالية، وصفوف مرحلة «العرض والعقد»، وملاحظات تسعير/مقايسة
     * (تُكتب «تسعير: …» / «مقايسة: …» لأن journey_updated لا يحمل مفتاح المرحلة).
     */
    public function scopeWithoutFinance(Builder $query): Builder
    {
        $pricing = ClientJourneyStage::STAGES['pricing'].':%';
        $boq = ClientJourneyStage::STAGES['boq'].':%';

        return $query->whereNotIn('action', self::FINANCE_ACTIONS)
            ->where('description', 'not like', '%«'.ClientWorkflowService::LABELS['offer'].'»%')
            ->where('description', 'not like', '%«'.ClientWorkflowService::LABELS['boq_pricing'].'»%')
            ->where(function (Builder $q) use ($pricing, $boq) {
                $q->where('action', '!=', 'journey_updated')
                    ->orWhere(function (Builder $q) use ($pricing, $boq) {
                        $q->where('description', 'not like', $pricing)
                            ->where('description', 'not like', $boq);
                    });
            });
    }

    public function scopeReverseChronological($query)
    {
        return $query->orderBy('created_at', 'desc');
    }
}
