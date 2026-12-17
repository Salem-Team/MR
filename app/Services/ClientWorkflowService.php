<?php

namespace App\Services;

use App\Http\Controllers\Finance\PriceQuoteController;
use App\Http\Controllers\Work\ContractController;
use App\Mail\ClientOfferMail;
use App\Models\Finance\FiscalPeriod;
use App\Models\Finance\Payment;
use App\Models\Finance\PriceQuote;
use App\Models\Client;
use App\Models\ClientActivity;
use App\Models\ClientAssignment;
use App\Models\ClientDocument;
use App\Models\LeadStatus;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\ValidationException;

/** كل قواعد انتقال رحلة العميل والتعيين التلقائي؛ المتحكمات تناديها فقط. */
class ClientWorkflowService
{
    public const STAGES = ['data' => 'moderator', 'booking' => 'sales', 'visit' => 'site_engineer', 'design2d' => 'designer_2d', 'meeting' => 'owner_secretary', 'price3d' => 'accountant', 'design3d' => 'designer_3d', 'materials' => 'technical_office', 'offer' => 'accountant'];

    public const LABELS = ['data' => 'بيانات', 'booking' => 'اتفاق على معاينة', 'visit' => 'معاينة', 'design2d' => 'تصميم 2D', 'meeting' => 'اجتماع المالك', 'price3d' => 'عرض سعر 3D', 'design3d' => 'تصميم 3D', 'materials' => 'الخامات', 'offer' => 'العرض والعقد'];

    public const COST_TYPES = ['cost_plus' => 'Cost Plus', 'boq' => 'BOQ'];

    /** المراحل التي يراها المستخدم؛ مرحلة العرض والعقد مالية فتُحجب عن الأدوار العمياء مالياً. */
    public function visibleStages(User $u): array
    {
        $keys = array_keys(self::STAGES);

        return $u->isMoneyBlind() ? array_values(array_diff($keys, ['offer'])) : $keys;
    }

    public function start(Client $c, ?int $holderId = null): ClientAssignment
    {
        return DB::transaction(function () use ($c, $holderId) {
            $this->lockClient($c);
            $open = $this->lockOpen($c);
            if ($open) {
                return $open;
            }

            $holder = $holderId ? User::query()->withoutGlobalScope('tenant')->where('tenant_id', $c->tenant_id)->find($holderId) : null;

            // مسؤول المبيعات المختار يمسك «الاتفاق على معاينة»؛ البيانات للمودريتور إن وُجد
            if ($holder && $holder->hasRole('sales') && ! $holder->isSuperAdmin()) {
                $by = auth()->user();
                $holder = ($by && $by->hasRole('moderator') && ! $by->isSuperAdmin() ? $by : $this->assignee('data', $c)) ?? $holder;
            }

            return $this->open($c, 'data', null, $holder);
        });
    }

    /**
     * يُنهي المرحلة المفتوحة ويفتح التالية. $stage اختياري: لو المرحلة المفتوحة غيره (ضغطة مكررة) لا يحدث شيء. $meta تُدمج في الصف المفتوح قبل فحص الشروط.
     */
    public function complete(Client $c, User $by, ?string $stage = null, array $meta = []): ?ClientAssignment
    {
        return DB::transaction(function () use ($c, $by, $stage, $meta) {
            $this->lockClient($c);
            $open = $this->lockOpen($c);
            if (! $open || ($stage !== null && $open->stage !== $stage)) {
                return null;
            }
            $this->authorize($open, $by);
            if ($meta) {
                $open->update(['meta' => [...($open->meta ?? []), ...$meta]]); // تحت القفل؛ يُلغى مع أي رفض لاحق
            }
            $this->assertCanComplete($c, $open);

            $open->update(['completed_at' => now()]);
            $this->log($c, $by, 'أنهى مرحلة «'.self::LABELS[$open->stage].'»');

            $keys = array_keys(self::STAGES);
            $next = $keys[array_search($open->stage, $keys, true) + 1] ?? null;

            if ($next !== null) {
                return $this->open($c, $next, $by);
            }
            $this->followUpAfterOffer($c);

            return null;
        });
    }

    /** اكتملت الرحلة: العرض عند العميل، فيخرج من المرحلة الافتراضية «جديد» إلى «متابعة»؛ «تمت» قرار المبيعات. */
    private function followUpAfterOffer(Client $c): void
    {
        $default = LeadStatus::withoutGlobalScopes()->where('tenant_id', $c->tenant_id)->where('is_default', true)->value('id');
        $next = LeadStatus::withoutGlobalScopes()->where('tenant_id', $c->tenant_id)->where('key', 'follow_up')->where('is_active', true)->value('id');
        $fresh = Client::query()->withoutGlobalScopes()->findOrFail($c->id);
        if ($next && (! $fresh->lead_status_id || (int) $fresh->lead_status_id === (int) $default)) {
            $fresh->update(['lead_status_id' => $next]);
        }
    }

    /** تأكيد إرسال العرض والعقد للعميل: مسؤول مرحلة العرض المفتوحة أو الأدمن فقط. */
    public function markOfferSent(Client $c, User $by): ClientAssignment
    {
        return DB::transaction(function () use ($c, $by) {
            $this->lockClient($c);
            $open = $this->lockOpen($c);
            if (! $open || $open->stage !== 'offer') {
                throw ValidationException::withMessages(['stage' => 'العميل ليس في مرحلة العرض والعقد']);
            }
            $this->authorize($open, $by);
            if (! empty($open->meta['sent_to_client'])) {
                return $open;
            }
            $quote = $this->offerQuote($c);
            $contract = $c->contracts()->latest('id')->first();
            if (! $quote || ! $contract) {
                throw ValidationException::withMessages(['stage' => 'أضف عرض سعر بإجمالي أكبر من صفر وعقداً أولاً']);
            }
            if (blank($c->email)) {
                throw ValidationException::withMessages(['stage' => 'لا يوجد بريد إلكتروني للعميل. اطلب من المشرف أو الأدمن إضافته ثم أعد الإرسال']);
            }
            // shortcut: يولّد الـ PDF ويرسل داخل المعاملة (قفل العميل ثوانٍ)؛ انقله لطابور عند ضغط الاستخدام.
            try {
                Mail::to($c->email)->send(new ClientOfferMail(
                    $quote,
                    $contract,
                    app(PriceQuoteController::class)->pdfBytes($quote),
                    app(ContractController::class)->contractPdfBytes($contract),
                ));
            } catch (\Throwable $e) {
                report($e);
                throw ValidationException::withMessages(['stage' => 'تعذّر إرسال البريد للعميل، لم يتم تأكيد الإرسال. حاول مرة أخرى']);
            }
            if ($quote->status === 'draft') {
                $quote->update(['status' => 'sent']);
            }
            $open->update(['meta' => [...($open->meta ?? []), 'sent_to_client' => true, 'quote_sent_at' => now()->toIso8601String(), 'sent_by' => $by->id]]);
            $this->log($c, $by, 'أرسل عرض السعر والعقد بالبريد إلى '.$c->email);

            return $open;
        });
    }

    /** المسؤول الأقل صفوفاً مفتوحة (الأصغر id عند التعادل)؛ للمعاينة لازم المنطقة ضمن areas. */
    public function assignee(string $stage, Client $c): ?User
    {
        $q = User::query()->withoutGlobalScope('tenant')
            ->where('tenant_id', $c->tenant_id)->where('status', 'active')->holdingRole(self::STAGES[$stage])
            ->orderBy(ClientAssignment::query()->withoutGlobalScopes()->selectRaw('count(*)')
                ->whereColumn('client_assignments.user_id', 'users.id')->whereNull('completed_at'))
            ->orderBy('id');

        if ($stage === 'booking' && $c->assigned_to && ($own = (clone $q)->whereKey($c->assigned_to)->first())) {
            return $own;
        }
        // نفس محاسب رسوم الـ3D يكمل العرض المالي
        $paid = $stage === 'offer' ? ClientAssignment::query()->withoutGlobalScopes()->where('client_id', $c->id)->where('stage', 'price3d')->latest('id')->value('user_id') : null;
        if ($paid && ($same = (clone $q)->whereKey($paid)->first())) {
            return $same;
        }
        // لا يوجد مصمم 2D مسجل: مهندس المعاينة يكمل التصميم
        if ($stage === 'design2d' && ! (clone $q)->exists()) {
            $engineer = ClientAssignment::query()->withoutGlobalScopes()->where('client_id', $c->id)->where('stage', 'visit')->latest('id')->value('user_id');

            return User::query()->withoutGlobalScope('tenant')->where('tenant_id', $c->tenant_id)->where('status', 'active')->find($engineer);
        }
        if ($stage !== 'visit') {
            return $q->first();
        }
        $area = trim((string) $c->unit_location);

        return $area === '' ? null : $q->get()->first(fn (User $u) => in_array($area, array_map('trim', $u->areas), true));
    }

    public function reassign(Client $c, User $to, User $by): void
    {
        DB::transaction(function () use ($c, $to, $by) {
            $this->assertAdmin($by);
            $this->lockClient($c);
            $open = $this->lockOpen($c);
            if (! $open) {
                return;
            }
            // أي دور يمسك أي مرحلة؛ عدا العرض المالي فلا يمسكه من لا يرى الأرقام
            if ((int) $to->tenant_id !== (int) $c->tenant_id || $to->status !== 'active' || $to->role === 'client' || (in_array($open->stage, ['price3d', 'offer'], true) && $to->isMoneyBlind())) {
                throw ValidationException::withMessages(['to' => 'المستخدم غير مناسب لهذه المرحلة']);
            }
            $open->update(['user_id' => $to->id, 'assigned_at' => now()]);
            $this->sync($c, $open, $by, 'أعاد تعيين مرحلة «'.self::LABELS[$open->stage].'» إلى '.$to->name);
        });
    }

    /** يرجّع العميل لمرحلة سابقة (أدمن فقط) ويفضّل آخر مسؤول عنها. */
    public function rewind(Client $c, string $stage, User $by): ClientAssignment
    {
        return DB::transaction(function () use ($c, $stage, $by) {
            $this->assertAdmin($by);
            $this->lockClient($c);
            $open = $this->lockOpen($c);
            $keys = array_keys(self::STAGES);
            if (! in_array($stage, $keys, true) || ($open && array_search($stage, $keys, true) >= array_search($open->stage, $keys, true))) {
                throw ValidationException::withMessages(['stage' => 'مرحلة غير صالحة للإرجاع']);
            }
            $open?->update(['completed_at' => now()]);
            $prev = ClientAssignment::query()->where('client_id', $c->id)->where('stage', $stage)->whereNotNull('user_id')->latest('id')->first()?->user;
            $holder = $prev && $prev->status === 'active' ? $prev : null;

            return $this->open($c, $stage, $by, $holder, 'أرجع العميل إلى مرحلة «'.self::LABELS[$stage].'»');
        });
    }

    public function closeOpen(Client $c, ?User $by = null, ?string $reason = null): void
    {
        DB::transaction(function () use ($c, $by, $reason) {
            $this->lockClient($c);
            if ($open = $this->lockOpen($c)) {
                $open->update(['completed_at' => now()]);
                $this->log($c, $by, 'أغلق مرحلة «'.self::LABELS[$open->stage].'»'.($reason ? ': '.$reason : ''), 'workflow_closed');
            }
        });
    }

    /** أحدث عرض سعر للعميل بشرط أن يكون إجماليه أكبر من صفر. */
    public function offerQuote(Client $c): ?PriceQuote
    {
        $quote = $c->priceQuotes()->latest('id')->first();

        return $quote && (float) $quote->total > 0 ? $quote : null;
    }

    /**
     * مرحلة الرحلة الحالية من صفوف العميل: مفتاح المرحلة، أو done عند اكتمالها، أو null.
     *
     * @param  \Illuminate\Support\Collection<int, ClientAssignment>  $assignments
     */
    public static function currentStage($assignments): ?string
    {
        $last = $assignments->sortBy('id')->last();
        if (! $last) {
            return null;
        }
        if (! $last->completed_at) {
            return $last->stage;
        }

        // صف «العرض» المغلق بلا إرسال يعني إغلاقاً بالخسارة لا اكتمالاً
        return $last->stage === 'offer' && ! empty($last->meta['sent_to_client']) ? 'done' : null;
    }

    /** مسؤول المرحلة المفتوحة ($stage) أو الأدمن: رد العميل على تصميم 2D/3D، وتسجيل رسوم المعاينة. */
    public function mayReviewDesign(Client $c, User $by, string $stage = 'visit'): bool
    {
        return $by->isSuperAdminOrAdmin() || $by->hasPermission('workflow.reassign')
            || $c->assignments()->whereNull('completed_at')->where('stage', $stage)->where('user_id', $by->id)->exists();
    }

    public function assertCanComplete(Client $c, ClientAssignment $open): void
    {
        $fail = fn (string $m) => throw ValidationException::withMessages(['stage' => $m]);

        match ($open->stage) {
            'data' => (blank($c->name) || blank($c->phone) || blank($c->unit_type) || blank($c->unit_location) || ! $c->is_qualified)
                && $fail('أكمل الاسم والموبايل ونوع الوحدة والمنطقة وتأهيل العميل أولاً'),
            'booking' => blank($open->meta['visit_at'] ?? null) && $fail('حدد تاريخ المعاينة أولاً'),
            'visit' => $this->assertVisit($c, $fail),
            'design2d' => ! $this->latestApproved($c, '2d') && $fail('لا يمكن إنهاء تصميم 2D قبل موافقة العميل على آخر نسخة منه'),
            'meeting' => (blank($open->meta['meeting_at'] ?? null) || blank($open->meta['cost_type'] ?? null))
                && $fail('سجّل موعد الاجتماع وطريقة التسعير أولاً'),
            'price3d' => empty($this->price3dRow($c)?->meta['paid_at']) && $fail('لازم يدفع الأول: سجّل مبلغ عرض سعر 3D واستلامه من العميل'),
            'design3d' => ! $this->latestApproved($c, self::LABELS['design3d']) && $fail('لا يمكن إنهاء التصميم قبل موافقة العميل على آخر نسخة من تصميم 3D'),
            'materials' => $this->assertMaterials($c, $fail),
            'offer' => (! $this->offerQuote($c) || ! $c->contracts()->exists() || empty($open->meta['sent_to_client']))
                && $fail('أضف عرض سعر بإجمالي أكبر من صفر وعقداً وأكد إرسالهما للعميل'),
        };
    }

    /** المسؤول (أو الأدمن) يسجل موعد الاجتماع ثم طريقة التسعير؛ المفاتيح المرسلة فقط تتغير. */
    public function recordMeeting(Client $c, array $data, User $by): void
    {
        DB::transaction(function () use ($c, $data, $by) {
            $this->lockClient($c);
            $open = $this->lockOpen($c);
            if (! $open || $open->stage !== 'meeting') {
                throw ValidationException::withMessages(['meeting_at' => 'العميل ليس في مرحلة اجتماع المالك']);
            }
            if (! $by->isSuperAdminOrAdmin() && ! $by->hasPermission('workflow.reassign') && (int) $open->user_id !== (int) $by->id) {
                throw new AuthorizationException('هذه المرحلة ليست مسؤوليتك');
            }
            $open->update(['meta' => [...($open->meta ?? []), ...$data]]);
            $this->log($c, $by, 'سجّل بيانات اجتماع المالك');
        });
    }

    /** بيانات آخر صف اجتماع؛ فارغة للعملاء الذين تخطوا المرحلة قبل إضافتها. */
    public function meetingMeta(Client $c): array
    {
        return ClientAssignment::query()->where('client_id', $c->id)->where('stage', 'meeting')->latest('id')->first()?->meta ?? [];
    }

    private function assertVisit(Client $c, \Closure $fail): void
    {
        $fee = $this->visitFeeRow($c)?->meta;
        // تأكيد المحاسب اختياري ولا يوقف العميل
        if (empty($fee['fee_free']) && empty($fee['fee_amount'])) {
            $fail('سجّل رسوم المعاينة المحصّلة من العميل أولاً');
        }
    }

    private function latestApproved(Client $c, string $fileType): bool
    {
        return ClientDocument::query()->where('client_id', $c->id)->where('file_type', $fileType)->latest('id')->first()?->review_status === 'approved';
    }

    /** صف مرحلة سعر 3D الحامل للمبلغ؛ مبلغ واحد للعميل يبقى بعد الإرجاع. */
    public function price3dRow(Client $c): ?ClientAssignment
    {
        return ClientAssignment::query()->where('client_id', $c->id)->where('stage', 'price3d')->orderByDesc('id')->get()
            ->first(fn (ClientAssignment $a) => isset($a->meta['price_amount']));
    }

    /** المحاسب يحدد المبلغ ويصححه حتى يستلمه. */
    public function recordPrice3d(Client $c, float $amount, User $by): void
    {
        DB::transaction(function () use ($c, $amount, $by) {
            $row = $this->price3dForMoney($c, $by);
            if (! empty($row->meta['paid_at'])) {
                throw ValidationException::withMessages(['amount' => 'تم استلام المبلغ ولا يمكن تعديله']);
            }
            $row->update(['meta' => [...($row->meta ?? []), 'price_amount' => $amount, 'price_by' => $by->id]]);
            $this->log($c, $by, 'سجّل عرض سعر 3D'); // بلا مبلغ: السجل يراه من لا يرى الأرقام
        });
    }

    /** العميل دفع المبلغ كاملاً: دفعة مكتملة مرة واحدة فقط. $amount هو ما رآه المحاسب على الشاشة. */
    public function payPrice3d(Client $c, float $amount, User $by): void
    {
        DB::transaction(function () use ($c, $amount, $by) {
            $row = $this->price3dForMoney($c, $by);
            $meta = $row->meta ?? [];
            if (! empty($meta['paid_at'])) {
                return;
            }
            if (! isset($meta['price_amount']) || round((float) $meta['price_amount'], 2) !== round($amount, 2)) {
                throw ValidationException::withMessages(['amount' => 'تغيّر المبلغ المسجل، حدّث الصفحة وراجعه']);
            }
            $payment = $this->receiveCash($c, $meta['price_amount'], 'عرض سعر 3D', 'price-3d-'.$row->id, $by);
            // المحاسب الذي استلم المبلغ هو الذي ينهي المرحلة
            $holder = $by->hasRole('accountant') && ! $by->isSuperAdmin() ? $by->id : $row->user_id;
            $row->update(['user_id' => $holder, 'meta' => [...$meta, 'paid_at' => now()->toIso8601String(), 'paid_by' => $by->id, 'payment_id' => $payment->id]]);
            $this->log($c, $by, 'أكد استلام مبلغ عرض سعر 3D');
        });
    }

    /** يُستدعى داخل معاملة: يقفل العميل ويتحقق من الصلاحية والمرحلة ويرجع صف المبلغ. */
    private function price3dForMoney(Client $c, User $by): ClientAssignment
    {
        if (! $this->mayConfirmVisitFee($by)) {
            throw new AuthorizationException('للمحاسب فقط');
        }
        $this->lockClient($c);
        $open = $this->lockOpen($c);
        if (! $open || $open->stage !== 'price3d') {
            throw ValidationException::withMessages(['amount' => 'العميل ليس في مرحلة عرض سعر 3D']);
        }

        return $this->price3dRow($c) ?? $open;
    }

    /** دفعة نقدية مكتملة في المالية. */
    private function receiveCash(Client $c, float|string $amount, string $description, string $key, User $by): Payment
    {
        // ترحيل القيد ينهار بدون فترة مالية، فنرفض قبل تسجيل أي شيء
        $period = FiscalPeriod::getPeriodForDate(now());
        if (! $period) {
            throw ValidationException::withMessages(['amount' => 'لا توجد فترة مالية لتاريخ اليوم، أنشئها من «الفترات المالية» أولاً']);
        }

        return Payment::create([
            'tenant_id' => $c->tenant_id, 'client_id' => $c->id, 'client_name' => $c->name,
            'amount' => $amount, 'currency' => 'EGP', 'payment_method' => 'cash', 'status' => 'completed',
            'payment_date' => now(), 'processed_at' => now(), 'description' => $description,
            'fiscal_period_id' => $period->id,
            'idempotency_key' => $key, 'created_by' => $by->id,
        ]);
    }

    /** صف المعاينة الحامل للرسوم؛ رسم واحد للعميل يبقى بعد الإرجاع للمعاينة. */
    public function visitFeeRow(Client $c): ?ClientAssignment
    {
        return ClientAssignment::query()->where('client_id', $c->id)->where('stage', 'visit')->orderByDesc('id')->get()
            ->first(fn (ClientAssignment $a) => isset($a->meta['fee_amount']) || ! empty($a->meta['fee_free']));
    }

    /** المهندس المسؤول (أو الأدمن) يسجل المبلغ المحصّل، ويصححه حتى يؤكده المحاسب. */
    public function recordVisitFee(Client $c, float $amount, User $by): void
    {
        DB::transaction(function () use ($c, $amount, $by) {
            $this->lockClient($c);
            $open = $this->lockOpen($c);
            if (! $this->mayReviewDesign($c, $by)) {
                throw new AuthorizationException('هذه المرحلة ليست مسؤوليتك');
            }
            if (! $open || $open->stage !== 'visit') {
                throw ValidationException::withMessages(['amount' => 'العميل ليس في مرحلة المعاينة']);
            }
            $row = $this->visitFeeRow($c) ?? $open;
            $meta = $row->meta ?? [];
            if (! empty($meta['fee_confirmed_at'])) {
                throw ValidationException::withMessages(['amount' => 'أكد المحاسب استلام المبلغ ولا يمكن تعديله']);
            }
            if (! empty($meta['fee_free']) && ! $by->isSuperAdminOrAdmin()) {
                throw ValidationException::withMessages(['amount' => 'المعاينة مسجلة مجانية']);
            }
            unset($meta['fee_free']);
            $holder = (int) $open->user_id === (int) $by->id ? $by->id : ($meta['fee_holder'] ?? $open->user_id ?? $by->id);
            $row->update(['meta' => [...$meta, 'fee_amount' => $amount, 'fee_holder' => $holder, 'fee_by' => $by->id]]);
            $this->log($c, $by, 'سجّل تحصيل رسوم المعاينة'); // بلا مبلغ: السجل يراه من لا يرى الأرقام

            User::query()->withoutGlobalScope('tenant')->where('tenant_id', $c->tenant_id)->where('status', 'active')->holdingRole('accountant')->get()
                ->each(fn (User $u) => NotificationService::activity($u, 'رسوم معاينة بانتظار الاستلام', 'رسوم معاينة العميل '.$c->name.' بانتظار تأكيد استلامك', '/finance/workflow-queue'));
        });
    }

    /** معاينة مجانية: أدمن فقط، ويلغي أي مبلغ لم يؤكد. */
    public function waiveVisitFee(Client $c, User $by): void
    {
        DB::transaction(function () use ($c, $by) {
            if (! $by->isSuperAdminOrAdmin()) {
                throw new AuthorizationException('للأدمن فقط');
            }
            $this->lockClient($c);
            $open = $this->lockOpen($c);
            if (! $open || $open->stage !== 'visit') {
                throw ValidationException::withMessages(['stage' => 'العميل ليس في مرحلة المعاينة']);
            }
            $row = $this->visitFeeRow($c) ?? $open;
            if (! empty($row->meta['fee_confirmed_at'])) {
                throw ValidationException::withMessages(['stage' => 'تم استلام رسوم المعاينة بالفعل']);
            }
            $meta = array_diff_key($row->meta ?? [], array_flip(['fee_amount', 'fee_holder', 'fee_by']));
            $row->update(['meta' => [...$meta, 'fee_free' => true]]);
            $this->log($c, $by, 'سجّل المعاينة مجانية');
        });
    }

    public function mayConfirmVisitFee(User $u): bool
    {
        return ! $u->isMoneyBlind() && ($u->hasRole('accountant') || $u->isSuperAdminOrAdmin() || $u->can('finance.payments.create'));
    }

    /** المحاسب استلم المبلغ: دفعة مكتملة مرة واحدة فقط. $amount هو ما رآه على الشاشة. */
    public function confirmVisitFee(ClientAssignment $assignment, float $amount, User $by): void
    {
        DB::transaction(function () use ($assignment, $amount, $by) {
            if (! $this->mayConfirmVisitFee($by)) {
                throw new AuthorizationException('للمحاسب فقط');
            }
            $c = Client::query()->withoutGlobalScopes()->findOrFail($assignment->client_id);
            $this->lockClient($c);
            $row = ClientAssignment::query()->whereKey($assignment->id)->lockForUpdate()->firstOrFail();
            $meta = $row->meta ?? [];
            if (! empty($meta['fee_confirmed_at'])) {
                return;
            }
            if ($row->stage !== 'visit' || ! isset($meta['fee_amount']) || round((float) $meta['fee_amount'], 2) !== round($amount, 2)) {
                throw ValidationException::withMessages(['amount' => 'تغيّر المبلغ المسجل، حدّث الصفحة وراجعه']);
            }
            $payment = $this->receiveCash($c, $meta['fee_amount'], 'رسوم معاينة', 'visit-fee-'.$row->id, $by);
            $row->update(['meta' => [...$meta, 'fee_confirmed_at' => now()->toIso8601String(), 'fee_confirmed_by' => $by->id, 'fee_payment_id' => $payment->id]]);
            $this->log($c, $by, 'أكد استلام رسوم المعاينة');
        });
    }

    private function assertMaterials(Client $c, \Closure $fail): void
    {
        $materials = $c->materials()->get();
        if ($materials->isEmpty()) {
            $fail('أضف خامة واحدة على الأقل');
        }
        if ($materials->contains(fn ($m) => $m->availability !== 'available' && ! $m->supply_order_id)) {
            $fail('اربط كل خامة ناقصة بأمر توريد');
        }
    }

    /** قفل صف العميل (موجود دائماً) يسلسل العمليات حتى لو لا يوجد صف مفتوح. */
    private function lockClient(Client $c): void
    {
        Client::query()->withoutGlobalScopes()->whereKey($c->id)->lockForUpdate()->first();
    }

    private function assertAdmin(User $by): void
    {
        if (! $by->isSuperAdminOrAdmin() && ! $by->hasPermission('workflow.reassign')) {
            throw new AuthorizationException('للأدمن فقط');
        }
    }

    private function lockOpen(Client $c): ?ClientAssignment
    {
        return ClientAssignment::query()->where('client_id', $c->id)->whereNull('completed_at')->orderByDesc('id')->lockForUpdate()->first();
    }

    /** الأدمن أو مسؤول المرحلة المفتوحة فقط. */
    private function authorize(ClientAssignment $open, User $by): void
    {
        if (! $by->isSuperAdminOrAdmin() && (int) $open->user_id !== (int) $by->id) {
            throw new AuthorizationException('هذه المرحلة ليست مسؤوليتك');
        }
    }

    private function open(Client $c, string $stage, ?User $by, ?User $holder = null, ?string $log = null): ClientAssignment
    {
        $holder ??= $this->assignee($stage, $c);
        $row = ClientAssignment::create([
            'tenant_id' => $c->tenant_id, 'client_id' => $c->id, 'stage' => $stage,
            'user_id' => $holder?->id, 'assigned_at' => now(),
        ]);
        $this->sync($c, $row, $by, $log ?? 'فتح مرحلة «'.self::LABELS[$stage].'»'.($holder ? ' للمسؤول '.$holder->name : ' بلا مسؤول'));

        if (! $holder) {
            NotificationService::notifyAuditorsImportantActivity('عميل بلا مسؤول', 'لا يوجد موظف مناسب لمرحلة «'.self::LABELS[$stage].'» للعميل '.$c->name, "/clients/{$c->id}");
        }

        return $row;
    }

    /** يحدّث assigned_to ويسجل النشاط ويُشعر المسؤول. */
    private function sync(Client $c, ClientAssignment $row, ?User $by, string $log): void
    {
        // «مسؤول المبيعات» يثبت على المبيعات ولا يأخذه مسؤولو المراحل التالية
        $keep = $row->stage !== 'booking' && $c->assigned_to
            && User::query()->withoutGlobalScope('tenant')->whereKey($c->assigned_to)->where('status', 'active')->holdingRole('sales')->exists();
        if (! $keep && $row->user_id) {
            $c->forceFill(['assigned_to' => $row->user_id])->saveQuietly();
        }
        $this->log($c, $by, $log);
        if ($row->user_id && (int) $row->user_id !== (int) $by?->id) {
            $msg = $row->stage === 'offer' ? 'وصلك عميل من المكتب الفني: '.$c->name : 'مرحلة «'.self::LABELS[$row->stage].'» للعميل '.$c->name;
            NotificationService::activity(User::query()->withoutGlobalScope('tenant')->find($row->user_id), 'عميل في مرحلتك', $msg, $row->stage === 'offer' ? '/finance/workflow-queue' : "/clients/{$c->id}");
        }
    }

    private function log(Client $c, ?User $by, string $description, string $action = 'workflow_updated'): void
    {
        ClientActivity::log($c->id, $by?->id, $action, $description);
    }
}
