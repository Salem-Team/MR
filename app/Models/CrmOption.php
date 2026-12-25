<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/** قوائم إدارة العملاء القابلة للتخصيص (جدول واحد مميز بالعمود type). */
class CrmOption extends Model
{
    use BelongsToTenant;

    public const TYPES = [
        'lead_source' => 'مصادر العملاء',
        'loss_reason' => 'أسباب الخسارة',
        'activity_type' => 'أنواع الأنشطة',
        'meeting_type' => 'أنواع الاجتماعات',
        'priority' => 'الأولويات',
        'area' => 'المناطق',
        'unit_type' => 'أنواع الوحدات',
        'unit_finishing' => 'حالات الوحدات',
    ];

    /** أنواع إعدادات الوحدات: صلاحيتها clients.manage_unit_options بدل صلاحيات إعدادات النظام. */
    public const UNIT_TYPES = ['unit_type', 'unit_finishing'];

    /** القيم الافتراضية (مصدر واحد للترحيل وزر «استعادة الافتراضي»). */
    public const DEFAULTS = [
        'lead_source' => ['فيسبوك', 'إنستغرام', 'واتساب', 'مكالمة', 'الموقع الإلكتروني', 'إحالة', 'الحملات', 'إدخال يدوي', 'أخرى'],
        'loss_reason' => ['إمكانيات ضعيفة', 'تاريخ التسليم', 'المنطقة', 'طلب غير مناسب', 'لا يوجد رد', 'غير مهتم', 'تأجيل نهائي من العميل',
            'خارج نطاق الخدمة', 'الرقم غلط', 'غير متاح دائمًا', 'تعاقد مع مكتب آخر', 'نظام السداد', 'التوقيت', 'عميل غير صالح', 'مكرر', 'أخرى'],
        'activity_type' => ['مكالمة', 'واتساب', 'رسالة نصية', 'بريد إلكتروني', 'اجتماع', 'معاينة', 'متابعة', 'إرسال خيارات', 'متابعة رأي العميل', 'أخرى'],
        'meeting_type' => ['اجتماع بالمكتب', 'اجتماع أونلاين', 'معاينة موقع', 'أخرى'],
        'priority' => ['منخفضة', 'متوسطة', 'عالية', 'عاجلة'],
        'area' => [],
        'unit_type' => ['شقة', 'فيلا', 'دوبلكس', 'شاليه'],
        'unit_finishing' => ['طوب أحمر', 'محارة', 'نصف تشطيب', 'متشطبة', 'تشطيب شركة', 'رفع كفاءة', 'تصميم', 'تنفيذ'],
    ];

    /** يضيف الناقص من القيم الافتراضية دون حذف أو تعديل. */
    public static function restoreDefaults(string $type, ?int $tenantId): void
    {
        $query = fn () => DB::table('crm_options')->where('tenant_id', $tenantId)->where('type', $type);
        $existing = $query()->pluck('name')->all();
        $order = (int) $query()->max('sort_order');
        foreach (array_diff(self::DEFAULTS[$type], $existing) as $name) {
            DB::table('crm_options')->insert([
                'tenant_id' => $tenantId, 'type' => $type, 'name' => $name, 'sort_order' => ++$order,
                'is_active' => true, 'created_at' => now(), 'updated_at' => now(),
            ]);
        }
    }

    /** النوع => [النموذج، العمود] الذي يخزن اسم الخيار. سبب الخسارة نص حر فلا يُربط. */
    private const USAGE = [
        'lead_source' => [Client::class, 'source'],
        'priority' => [Client::class, 'priority'],
        'unit_type' => [Client::class, 'unit_type'],
        'unit_finishing' => [Client::class, 'unit_finishing'],
        'meeting_type' => [CalendarEvent::class, 'meeting_type'],
    ];

    protected $fillable = ['tenant_id', 'type', 'name', 'sort_order', 'is_active'];

    protected $casts = ['is_active' => 'boolean', 'sort_order' => 'integer'];

    /** السجلات (بما فيها المحذوفة مؤقتًا، وكل الفروع) التي تستخدم هذا الخيار. */
    public function usageQuery(): ?Builder
    {
        [$model, $column] = self::USAGE[$this->type] ?? [null, null];

        return $model ? $model::query()->withoutGlobalScopes()->where('tenant_id', $this->tenant_id)->where($column, $this->name) : null;
    }

    public function usageColumn(): ?string
    {
        return self::USAGE[$this->type][1] ?? null;
    }

    /** @return array<int, string> أسماء الخيارات المفعلة لنوع معين */
    public static function names(string $type): array
    {
        return static::query()->where('type', $type)->where('is_active', true)->orderBy('sort_order')->orderBy('id')->pluck('name')->all();
    }

    /** يجعل القائمة المفعلة مطابقة لـ $names بترتيبها؛ المحذوف يُعطَّل فقط لأن عملاء قد يستخدمونه. */
    public static function syncNames(string $type, array $names): void
    {
        DB::transaction(function () use ($type, $names) {
            static::query()->where('type', $type)->whereNotIn('name', $names)->update(['is_active' => false]);
            foreach (array_values($names) as $i => $name) {
                static::query()->updateOrCreate(['type' => $type, 'name' => $name], ['sort_order' => $i + 1, 'is_active' => true]);
            }
        });
    }

    /** قاعدة تحقق: خيار مفعل (أو القيمة الحالية للسجل دون تغيير). */
    public static function activeRule(string $type, ?string $current = null): \Closure
    {
        return function (string $attribute, mixed $value, \Closure $fail) use ($type, $current) {
            if ($value === null || $value === $current) {
                return;
            }
            if (! in_array($value, static::names($type), true)) {
                $fail('القيمة المختارة غير موجودة في القائمة أو غير مفعلة');
            }
        };
    }
}
