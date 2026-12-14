<?php

namespace App\Services;

use App\Http\Controllers\Finance\PriceQuoteController;
use App\Http\Controllers\Work\ContractController;
use App\Mail\ClientOfferMail;
use App\Models\Finance\PriceQuote;
use App\Models\Client;
use App\Models\ClientActivity;
use App\Models\ClientAssignment;
use App\Models\ClientDocument;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\ValidationException;

/** كل قواعد انتقال رحلة العميل والتعيين التلقائي؛ المتحكمات تناديها فقط. */
class ClientWorkflowService
{
    public const STAGES = ['data' => 'moderator', 'booking' => 'sales', 'visit' => 'site_engineer', 'materials' => 'technical_office', 'offer' => 'accountant'];

    public const LABELS = ['data' => 'بيانات', 'booking' => 'اتفاق على معاينة', 'visit' => 'معاينة وتصميم', 'materials' => 'الخامات', 'offer' => 'العرض والعقد'];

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

            return $next === null ? null : $this->open($c, $next, $by);
        });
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
            ->where('tenant_id', $c->tenant_id)->where('status', 'active')->where('role', self::STAGES[$stage])
            ->orderBy(ClientAssignment::query()->withoutGlobalScopes()->selectRaw('count(*)')
                ->whereColumn('client_assignments.user_id', 'users.id')->whereNull('completed_at'))
            ->orderBy('id');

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
            if ((int) $to->tenant_id !== (int) $c->tenant_id || $to->status !== 'active' || $to->role === 'client' || ($open->stage === 'offer' && $to->isMoneyBlind())) {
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

    public function assertCanComplete(Client $c, ClientAssignment $open): void
    {
        $fail = fn (string $m) => throw ValidationException::withMessages(['stage' => $m]);

        match ($open->stage) {
            'data' => (blank($c->name) || blank($c->phone) || blank($c->unit_type) || blank($c->unit_location) || ! $c->is_qualified)
                && $fail('أكمل الاسم والموبايل ونوع الوحدة والمنطقة وتأهيل العميل أولاً'),
            'booking' => blank($open->meta['visit_at'] ?? null) && $fail('حدد تاريخ المعاينة أولاً'),
            'visit' => ! ClientDocument::query()->where('client_id', $c->id)->whereIn('file_type', ['2d', '3d'])->exists()
                && $fail('ارفع ملف تصميم 2D أو 3D واحد على الأقل'),
            'materials' => $this->assertMaterials($c, $fail),
            'offer' => (! $this->offerQuote($c) || ! $c->contracts()->exists() || empty($open->meta['sent_to_client']))
                && $fail('أضف عرض سعر بإجمالي أكبر من صفر وعقداً وأكد إرسالهما للعميل'),
        };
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
        $c->forceFill(['assigned_to' => $row->user_id ?? $c->assigned_to])->saveQuietly();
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
