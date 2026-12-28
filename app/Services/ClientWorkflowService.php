<?php

namespace App\Services;

use App\Http\Controllers\Finance\PriceQuoteController;
use App\Http\Controllers\Work\BoqContractController;
use App\Mail\ClientContractMail;
use App\Mail\ClientOfferMail;
use App\Models\Contract;
use App\Models\Finance\FiscalPeriod;
use App\Models\Finance\Payment;
use App\Models\Finance\PriceQuote;
use App\Models\Client;
use App\Models\ClientActivity;
use App\Models\ClientAssignment;
use App\Models\ClientDocument;
use App\Models\LeadStatus;
use App\Models\User;
use App\Models\WorkflowStage;
use App\Support\ClientForm;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\ValidationException;

/** كل قواعد انتقال رحلة العميل والتعيين التلقائي؛ المتحكمات تناديها فقط. */
class ClientWorkflowService
{
    public const STAGES = ['data' => 'moderator', 'booking' => 'sales', 'visit' => 'site_engineer', 'design2d' => 'designer_2d', 'meeting' => 'owner_secretary', 'price3d' => 'accountant', 'design3d' => 'designer_3d', 'materials' => 'technical_office', 'offer' => 'accountant'];

    public const LABELS = ['data' => 'بيانات', 'booking' => 'اتفاق على معاينة', 'visit' => 'معاينة', 'design2d' => 'تصميم 2D', 'meeting' => 'اجتماع المالك', 'price3d' => 'عرض سعر 3D', 'design3d' => 'تصميم 3D', 'materials' => 'المقايسة', 'offer' => 'العرض'];

    public const COST_TYPES = ['cost_plus' => 'Cost Plus', 'boq' => 'BOQ'];

    /** المراحل التي يراها المستخدم؛ مرحلة العرض مالية فتُحجب عن الأدوار العمياء مالياً. */
    public function visibleStages(User $u, ?int $tenantId = null): array
    {
        $keys = array_values(array_filter(array_keys(WorkflowStage::flow($tenantId ?? $u->tenant_id)), fn (string $k) => $u->canStage($k, 'view')));

        return $u->seesOffer() ? $keys : array_values(array_diff($keys, ['offer']));
    }

    /** اسم المرحلة داخل السجل والإشعارات: الأساسية تبقى باسمها الأصلي (الحجب المالي يعتمد عليه) حتى لو تغير اسمها المعروض. */
    public static function logLabel(?int $tenantId, string $stage): string
    {
        return self::LABELS[$stage] ?? WorkflowStage::label($tenantId, $stage) ?? $stage;
    }

    /** المرحلة المفتوحة التي يمسكها المستخدم وما دُمج فيها (العرض المالي محجوب عمّن لا يرى الأرقام). */
    public function heldStages(Client $c, User $u): array
    {
        $stage = $c->assignments()->whereNull('completed_at')->heldBy($u)->latest('id')->value('stage');

        return $stage ? array_values(array_diff([$stage, ...WorkflowStage::mergedKeys($c->tenant_id, $stage)], $u->seesOffer() ? [] : ['offer'])) : [];
    }

    /** أنواع ملفات تلك المراحل؛ المرحلة المضافة ملفاتها باسمها. */
    public function heldFileTypes(Client $c, User $u): array
    {
        return array_map(fn (string $k) => self::logLabel($c->tenant_id, $k), $this->heldStages($c, $u));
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
     * يُنهي المرحلة المفتوحة ويفتح التالية. $stage اختياري: لو سبق إنهاؤها (ضغطة مكررة) لا يحدث شيء، ولو لم يصلها الدور تُرفض. $meta تُدمج في الصف المفتوح قبل فحص الشروط.
     */
    public function complete(Client $c, User $by, ?string $stage = null, array $meta = [], ?int $nextUserId = null): ?ClientAssignment
    {
        return DB::transaction(function () use ($c, $by, $stage, $meta, $nextUserId) {
            $this->lockClient($c);
            $open = $this->lockOpen($c);
            if (! $open || ($stage !== null && $open->stage !== $stage)) {
                $order = array_keys(WorkflowStage::allFor($c->tenant_id));
                $passed = $open && array_search($stage, $order, true) < array_search($open->stage, $order, true);
                if ($stage !== null && ! $passed && ! $c->assignments()->where('stage', $stage)->whereNotNull('completed_at')->exists()) {
                    throw ValidationException::withMessages(['stage' => 'هذه المرحلة ليست مفتوحة الآن، حدّث الصفحة']);
                }

                return null;
            }
            $this->authorize($open, $by);
            if ($meta) {
                $open->update(['meta' => [...($open->meta ?? []), ...$meta]]); // تحت القفل؛ يُلغى مع أي رفض لاحق
            }
            $this->assertCanComplete($c, $open);

            $open->update(['completed_at' => now(), 'meta' => [...($open->meta ?? []), 'returned' => false]]);
            $this->log($c, $by, 'أنهى مرحلة «'.self::logLabel($c->tenant_id, $open->stage).'»');

            if ($open->stage === 'offer') {
                $this->followUpAfterOffer($c); // قد تليه مراحل تعاقد وتنفيذ
            }
            if ($next = $this->nextStageKey($c->tenant_id, $open->stage)) {
                $holder = $nextUserId ? $this->assignable($c->tenant_id, $next)->firstWhere('id', $nextUserId) : null;
                if ($nextUserId && ! $holder) {
                    throw ValidationException::withMessages(['next_user_id' => 'المستخدم غير مناسب للمرحلة التالية']);
                }

                return $this->open($c, $next, $by, $holder);
            }
            $open->update(['meta' => [...($open->meta ?? []), 'finished' => true]]);
            $this->followUpAfterOffer($c);

            return null;
        });
    }

    private function nextStageKey(int $tenantId, string $stage): ?string
    {
        $all = WorkflowStage::allFor($tenantId);
        foreach (array_slice($all, array_search($stage, array_keys($all), true) + 1) as $key => $info) {
            if ($info['active']) {
                return $key;
            }
        }

        return null;
    }

    /** المرحلة التالية ومن يصلح لاستلامها؛ null لو لا توجد مرحلة تالية. */
    public function nextStage(int $tenantId, string $stage): ?array
    {
        $key = $this->nextStageKey($tenantId, $stage);

        return $key === null ? null : [
            'label' => WorkflowStage::allFor($tenantId)[$key]['name'],
            'users' => $this->assignable($tenantId, $key)->map->only(['id', 'name'])->values()->all(),
        ];
    }

    /** العرض عند العميل (أو اكتملت الرحلة)، فيخرج من المرحلة الافتراضية «جديد» إلى «متابعة»؛ «تمت» قرار المبيعات. */
    private function followUpAfterOffer(Client $c): void
    {
        $default = LeadStatus::withoutGlobalScopes()->where('tenant_id', $c->tenant_id)->where('is_default', true)->value('id');
        $next = LeadStatus::withoutGlobalScopes()->where('tenant_id', $c->tenant_id)->where('key', 'follow_up')->where('is_active', true)->value('id');
        $fresh = Client::query()->withoutGlobalScopes()->findOrFail($c->id);
        if ($next && (! $fresh->lead_status_id || (int) $fresh->lead_status_id === (int) $default)) {
            $fresh->update(['lead_status_id' => $next]);
        }
    }

    /** تأكيد إرسال العرض للعميل: مسؤول مرحلة العرض المفتوحة أو الأدمن فقط. */
    public function markOfferSent(Client $c, User $by, string $channel = 'email'): ClientAssignment
    {
        return DB::transaction(function () use ($c, $by, $channel) {
            $this->lockClient($c);
            $open = $this->lockOpen($c);
            if (! $open || $open->stage !== 'offer') {
                throw ValidationException::withMessages(['stage' => 'العميل ليس في مرحلة العرض']);
            }
            $this->authorize($open, $by);
            if (! empty($open->meta['sent_to_client'])) {
                return $open;
            }
            $document = $this->offerDocument($c);
            if (! $document) {
                throw ValidationException::withMessages(['stage' => $this->isBoq($c) ? 'أنشئ عقد المقايسة أولاً' : 'أضف عرض سعر بإجمالي أكبر من صفر أولاً']);
            }
            // واتساب يرسله الموظف بنفسه من جهازه (رابط wa.me)؛ هنا نسجّل التأكيد فقط.
            $to = $channel === 'whatsapp' ? $c->phone : $c->email;
            if (blank($to)) {
                throw ValidationException::withMessages(['stage' => ($channel === 'whatsapp' ? 'لا يوجد رقم هاتف للعميل' : 'لا يوجد بريد إلكتروني للعميل').'. اطلب من المشرف أو الأدمن إضافته ثم أعد الإرسال']);
            }
            if ($channel === 'email') {
                // shortcut: يولّد الـ PDF ويرسل داخل المعاملة (قفل العميل ثوانٍ)؛ انقله لطابور عند ضغط الاستخدام.
                try {
                    Mail::to($to)->send($document instanceof Contract
                        ? new ClientContractMail($document, app(BoqContractController::class)->pdfBytes($document))
                        : new ClientOfferMail($document, app(PriceQuoteController::class)->pdfBytes($document)));
                } catch (\Throwable $e) {
                    report($e);
                    throw ValidationException::withMessages(['stage' => 'تعذّر إرسال البريد للعميل، لم يتم تأكيد الإرسال. حاول مرة أخرى']);
                }
            }
            if ($document instanceof PriceQuote && $document->status === 'draft') {
                $document->update(['status' => 'sent']);
            }
            $open->update(['meta' => [...($open->meta ?? []), 'sent_to_client' => true, 'quote_sent_at' => now()->toIso8601String(), 'sent_by' => $by->id, 'sent_via' => $channel]]);
            $this->log($c, $by, ($document instanceof Contract ? 'أرسل عقد المقايسة' : 'أرسل عرض السعر').($channel === 'whatsapp' ? ' على واتساب إلى ' : ' بالبريد إلى ').$to);

            return $open;
        });
    }

    /** من يختاره منهي المرحلة يدوياً: أي موظف نشط يفتح صفحة العميل؛ مرحلتا الأرقام لمن يراها. */
    private function assignable(int $tenantId, string $stage): \Illuminate\Support\Collection
    {
        return User::query()->withoutGlobalScope('tenant')->where('tenant_id', $tenantId)->where('status', 'active')
            ->whereNotIn('role', ['client', 'partner'])->orderBy('name')->get()
            ->filter(fn (User $u) => ($u->hasPermission('clients.view') || $u->hasPermission('leads.view'))
                && (! in_array($stage, ['price3d', 'offer'], true) || $u->seesOffer()));
    }

    /** مستخدمو المرحلة النشطون: الأساسية بصلاحية تنفيذها؛ shortcut: المضافة (يدوياً) ما زالت بعمود role، تُنقل للصلاحيات إن احتاجت. */
    private function holders(int $tenantId, string $stage): \Illuminate\Database\Eloquent\Builder
    {
        $q = User::query()->withoutGlobalScope('tenant')->where('tenant_id', $tenantId)->where('status', 'active');

        return isset(self::STAGES[$stage]) ? $q->holdingStagePermission($stage) : $q->holdingRole(WorkflowStage::allFor($tenantId)[$stage]['role']);
    }

    /** المسؤول الأقل صفوفاً مفتوحة (الأصغر id عند التعادل)؛ للمعاينة لازم المنطقة ضمن areas. */
    public function assignee(string $stage, Client $c): ?User
    {
        $q = $this->holders($c->tenant_id, $stage)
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
            $this->lockClient($c);
            $open = $this->lockOpen($c);
            if (! ($open && $by->canStage($open->stage, 'reassign') && isset(self::STAGES[$open->stage]))) {
                $this->assertAdmin($by);
            }
            if (! $open) {
                return;
            }
            // أي دور يمسك أي مرحلة؛ عدا العرض المالي فلا يمسكه من لا يرى الأرقام
            if ((int) $to->tenant_id !== (int) $c->tenant_id || $to->status !== 'active' || $to->role === 'client' || (in_array($open->stage, ['price3d', 'offer'], true) && ! $to->seesOffer())) {
                throw ValidationException::withMessages(['to' => 'المستخدم غير مناسب لهذه المرحلة']);
            }
            $open->update(['user_id' => $to->id, 'assigned_at' => now()]);
            $this->sync($c, $open, $by, 'أعاد تعيين مرحلة «'.self::logLabel($c->tenant_id, $open->stage).'» إلى '.$to->name);
        });
    }

    /** يرجّع العميل لمرحلة سابقة (الأدمن لأي مرحلة، ومسؤول المرحلة المفتوحة للسابقة فقط) ويفضّل آخر مسؤول عنها. */
    public function rewind(Client $c, string $stage, User $by): ClientAssignment
    {
        return DB::transaction(function () use ($c, $stage, $by) {
            $this->lockClient($c);
            $open = $this->lockOpen($c);
            if (! $by->isSuperAdminOrAdmin() && ! $by->hasPermission('workflow.reassign') && ! (isset(self::STAGES[$stage]) && $by->canStage($stage, 'rewind'))
                && ! ($open && $this->holds($open, $by) && $by->canStage($open->stage, 'rewind') && $stage === $this->previousStage($c, $open->stage))) {
                throw new AuthorizationException('يمكنك الرجوع من مرحلتك الحالية للمرحلة السابقة فقط');
            }
            $keys = array_keys(WorkflowStage::allFor($c->tenant_id));
            if (! isset(WorkflowStage::flow($c->tenant_id)[$stage]) || ($open && array_search($stage, $keys, true) >= array_search($open->stage, $keys, true))) {
                throw ValidationException::withMessages(['stage' => 'مرحلة غير صالحة للإرجاع']);
            }
            $open?->update(['completed_at' => now(), 'meta' => [...($open->meta ?? []), 'returned' => true]]);
            $prev = ClientAssignment::query()->where('client_id', $c->id)->where('stage', $stage)->whereNotNull('user_id')->latest('id')->first()?->user;
            $holder = $prev && $prev->status === 'active' ? $prev : null;

            return $this->open($c, $stage, $by, $holder, 'أرجع العميل إلى مرحلة «'.self::logLabel($c->tenant_id, $stage).'»');
        });
    }

    /** آخر مرحلة عاملة قبل $stage مر بها العميل (نفس ما يعرضه زر «المرحلة السابقة»). */
    private function previousStage(Client $c, string $stage): ?string
    {
        $flow = array_keys(WorkflowStage::flow($c->tenant_id));
        $before = array_slice($flow, 0, (int) array_search($stage, $flow, true));
        $visited = ClientAssignment::query()->where('client_id', $c->id)->pluck('stage')->all();

        return collect($before)->intersect($visited)->last();
    }

    /** دمج مرحلة: ينقل كل عميل مفتوح عليها إلى $to. المسؤول يبقى إن كان يحمل دور $to. */
    public function moveStage(int $tenantId, string $from, string $to, User $by): void
    {
        DB::transaction(function () use ($tenantId, $from, $to, $by) {
            $rows = fn () => ClientAssignment::query()->withoutGlobalScopes()->where('tenant_id', $tenantId)->whereNull('completed_at');

            foreach ($rows()->where('stage', $from)->orderBy('client_id')->pluck('client_id')->unique() as $clientId) {
                $c = Client::query()->withoutGlobalScopes()->findOrFail($clientId);
                $this->lockClient($c);
                $open = $rows()->where('client_id', $clientId)->lockForUpdate()->orderByDesc('id')->get();
                if ($open->first()?->stage !== $from) {
                    continue;
                }
                $holder = $this->holders($tenantId, $to)->find($open->first()->user_id);
                if ($holder && in_array($to, ['price3d', 'offer'], true) && ! $holder->seesOffer()) {
                    $holder = null;
                }
                // لا تبقى مرحلة مفتوحة بلا مسؤول بعد الدمج (مثلاً معاينة بلا مهندس لمنطقة العميل)
                $admins = fn (string $slug) => User::query()->withoutGlobalScope('tenant')->where('tenant_id', $tenantId)->where('status', 'active')->holdingRole($slug)->orderBy('id')->first();
                $holder ??= $this->assignee($to, $c) ?? $admins('admin') ?? $admins('superadmin');
                $open->each(fn (ClientAssignment $a) => $a->update(['completed_at' => now(), 'meta' => [...($a->meta ?? []), 'returned' => false]]));
                // الأسماء بلا «العرض» لغير الأساسية؛ logLabel يبقي الحجب المالي على السجل
                $this->open($c, $to, $by, $holder, 'دمج مرحلة «'.self::logLabel($tenantId, $from).'»: انتقل العميل إلى «'.self::logLabel($tenantId, $to).'»');
            }
        });
    }

    /** عقد سارٍ = العرض قُبل: نتخطى مراحل العرض إلى الخامات (المكتب الفني) ويبقى رسم 3D غير المستلم في طابور المحاسب. */
    public function advanceToContract(Client $c, ?User $by = null): void
    {
        DB::transaction(function () use ($c, $by) {
            $this->lockClient($c);
            $fresh = Client::query()->withoutGlobalScopes()->findOrFail($c->id);
            if ($fresh->status === Client::STATUS_PROSPECT) {
                $fresh->update(['status' => Client::STATUS_ACTIVE]);
            }
            $open = $this->lockOpen($c);
            $all = WorkflowStage::allFor($c->tenant_id);
            $order = array_keys($all);
            $from = $open ? array_search($open->stage, $order, true) : false;
            $materials = array_search('materials', $order, true);
            if ($from === false || $materials === false || ($from >= $materials && $open->stage !== 'offer')) {
                return;
            }
            $open->update(['completed_at' => now()]);
            $this->log($c, $by, 'تخطى مرحلة «'.self::logLabel($c->tenant_id, $open->stage).'» لأن العقد أصبح سارياً');

            $fee = $this->price3dRow($c)?->refresh();
            if ($fee && empty($fee->meta['paid_at'])) {
                $fee->update(['meta' => [...$fee->meta, 'reopened_at' => now()->toIso8601String()]]);
            }

            foreach (array_slice($all, $open->stage === 'offer' ? $from + 1 : $materials) as $key => $info) {
                if ($info['active']) {
                    $this->open($c, $key, $by);

                    return;
                }
            }
            $open->update(['meta' => [...($open->meta ?? []), 'finished' => true]]);
        });
    }

    public function closeOpen(Client $c, ?User $by = null, ?string $reason = null): void
    {
        DB::transaction(function () use ($c, $by, $reason) {
            $this->lockClient($c);
            if ($open = $this->lockOpen($c)) {
                $open->update(['completed_at' => now()]);
                $this->log($c, $by, 'أغلق مرحلة «'.self::logLabel($c->tenant_id, $open->stage).'»'.($reason ? ': '.$reason : ''), 'workflow_closed');
            }
        });
    }

    public function isBoq(Client $c): bool
    {
        return ($this->meetingMeta($c)['cost_type'] ?? null) === 'boq';
    }

    /** ما يُرسل للعميل في آخر مرحلة: عقد المقايسة لعميل BOQ، ولغيره عرض السعر. */
    public function offerDocument(Client $c): Contract|PriceQuote|null
    {
        return $this->isBoq($c)
            ? Contract::where('client_id', $c->id)->where('execution_type', 'boq')->latest('id')->first()
            : $this->offerQuote($c);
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
        return ! empty($last->meta['finished']) || ($last->stage === 'offer' && ! empty($last->meta['sent_to_client'])) ? 'done' : null;
    }

    /** مسؤول المرحلة المفتوحة ($stage) أو الأدمن: رد العميل على تصميم 2D/3D، وتسجيل رسوم المعاينة. */
    public function mayReviewDesign(Client $c, User $by, string $stage = 'visit'): bool
    {
        return $by->isSuperAdminOrAdmin() || $by->hasPermission('workflow.reassign')
            || $c->assignments()->whereNull('completed_at')->where('stage', $stage)->heldBy($by)->exists();
    }

    /** بيانات مرحلة «البيانات» الناقصة؛ ما جعله الفورم اختيارياً أو مخفياً لا يوقف الرحلة. */
    public static function missingData(Client $c): bool
    {
        $form = ClientForm::for($c);

        return collect(['name', 'phone', 'unit_type', 'unit_location'])
            ->contains(fn ($key) => blank($c->{$key}) && $form::isRequired($c->tenant_id, $key));
    }

    public function assertCanComplete(Client $c, ClientAssignment $open): void
    {
        $fail = fn (string $m) => throw ValidationException::withMessages(['stage' => $m]);

        match ($open->stage) {
            'data' => (self::missingData($c) || ! $c->is_qualified)
                && $fail('أكمل الاسم والموبايل و'.implode(' و', Arr::only(ClientForm::for($c)::unitLabels($c->tenant_id), ['unit_type', 'unit_location'])).' وتأهيل العميل أولاً'),
            'booking' => blank($open->meta['visit_at'] ?? null) && $fail('حدد تاريخ المعاينة أولاً'),
            'visit' => $this->assertVisit($c, $fail),
            'design2d' => ! $this->latestApproved($c, '2d') && $fail('لا يمكن إنهاء تصميم 2D قبل موافقة العميل على آخر نسخة منه'),
            'meeting' => (blank($open->meta['meeting_at'] ?? null) || blank($open->meta['held_at'] ?? null) || blank($open->meta['cost_type'] ?? null))
                && $fail('سجّل موعد الاجتماع وأكد أنه تم وحدد طريقة التسعير أولاً'),
            'price3d' => empty($this->price3dRow($c)?->meta['paid_at']) && $fail('لازم يدفع الأول: سجّل مبلغ عرض سعر 3D واستلامه من العميل'),
            'design3d' => ! $this->latestApproved($c, self::LABELS['design3d']) && $fail('لا يمكن إنهاء التصميم قبل موافقة العميل على آخر نسخة من تصميم 3D'),
            'materials' => $this->assertMaterials($c, $fail),
            'offer' => (! $this->offerDocument($c) || empty($open->meta['sent_to_client']))
                && $fail('أضف عرض سعر بإجمالي أكبر من صفر وأكد إرساله للعميل'),
            default => null, // المراحل المضافة بلا شروط
        };
    }

    /** من يمكن أن يقعد مع العميل: كل الموظفين النشطين، والمالك (الأدمن) أولاً. */
    public function meetingAttendees(int $tenantId): \Illuminate\Support\Collection
    {
        return User::query()->withoutGlobalScope('tenant')->where('tenant_id', $tenantId)->where('status', 'active')
            ->orderBy('name')->get()
            ->reject(fn (User $u) => in_array($u->role, ['client', 'partner'], true))
            ->map(fn (User $u) => ['id' => $u->id, 'name' => $u->name, 'owner' => $u->isSuperAdminOrAdmin()])
            ->sortByDesc('owner')->values();
    }

    /** المسؤول (أو الأدمن) يحدد الميعاد، ثم يؤكد أن الاجتماع تم ويسجل نتيجته والتسعير؛ المفاتيح المرسلة فقط تتغير. */
    public function recordMeeting(Client $c, array $data, User $by): void
    {
        DB::transaction(function () use ($c, $data, $by) {
            $this->lockClient($c);
            $open = $this->lockOpen($c);
            if (! $open || $open->stage !== 'meeting') {
                throw ValidationException::withMessages(['meeting_at' => 'العميل ليس في مرحلة اجتماع المالك']);
            }
            if (! $by->isSuperAdminOrAdmin() && ! $by->hasPermission('workflow.reassign') && ! $this->holds($open, $by)) {
                throw new AuthorizationException('هذه المرحلة ليست مسؤوليتك');
            }
            $old = $open->meta ?? [];
            $held = ! empty($data['held']);
            $meta = [...$old, ...Arr::except($data, 'held')];
            if ($held) {
                if (blank($meta['meeting_at'] ?? null)) {
                    throw ValidationException::withMessages(['meeting_at' => 'حدد موعد الاجتماع أولاً']);
                }
                $meta['held_at'] ??= now()->toIso8601String();
            }
            $open->update(['meta' => $meta]);
            $this->log($c, $by, $held ? 'أكد أن اجتماع المالك تم' : 'سجّل بيانات اجتماع المالك');

            $changed = collect(['meeting_at', 'attendee_id'])->contains(fn ($k) => ($meta[$k] ?? null) != ($old[$k] ?? null));
            if ($changed && ! empty($meta['meeting_at']) && ! empty($meta['attendee_id'])) {
                $this->notifyAttendee($c, $meta);
            }
        });
    }

    private function notifyAttendee(Client $c, array $meta): void
    {
        $user = User::query()->withoutGlobalScope('tenant')->find($meta['attendee_id']);
        if (! $user) {
            return;
        }
        $mode = ['online' => ' (أونلاين)', 'offline' => ' (أوفلاين)'][$meta['meeting_mode'] ?? ''] ?? '';
        $note = blank($meta['notes'] ?? null) ? '' : ' — '.$meta['notes'];

        NotificationService::activity(
            $user,
            'ميعاد ميتنج مع عميل',
            'تم تحديد ميعاد ميتنج هتقعد فيه مع العميل '.$c->name.' يوم '.$meta['meeting_at'].$mode.$note,
            $user->can('view', $c) ? "/clients/{$c->id}" : null,
        );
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
        if ($blocker = app(InspectionCardService::class)->blocker($c)) {
            $fail($blocker);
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
            $row->update(['meta' => [...($row->meta ?? []), 'price_amount' => $amount, 'price_by' => $by->id, 'price_at' => $row->meta['price_at'] ?? now()->toDateString()]]);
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
            unset($meta['reopened_at']);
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
            $holder = $this->holds($open, $by) ? $by->id : ($meta['fee_holder'] ?? $open->user_id ?? $by->id);
            $row->update(['meta' => [...$meta, 'fee_amount' => $amount, 'fee_holder' => $holder, 'fee_by' => $by->id, 'fee_at' => $meta['fee_at'] ?? now()->toDateString()]]);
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
            $meta = array_diff_key($row->meta ?? [], array_flip(['fee_amount', 'fee_holder', 'fee_by', 'fee_at']));
            $row->update(['meta' => [...$meta, 'fee_free' => true]]);
            $this->log($c, $by, 'سجّل المعاينة مجانية');
        });
    }

    public function mayConfirmVisitFee(User $u): bool
    {
        return ! $u->isMoneyBlind() && ($u->hasRole('accountant') || $u->isSuperAdminOrAdmin() || $u->can('finance.payments.create'));
    }

    /**
     * دفعة رسوم أُلغيت أو حُذفت: تُفتح مرحلة التأكيد من جديد (تظهر في طابور المحاسب)
     * ويتحرر مفتاح منع التكرار لدفعة بديلة.
     */
    public function reopenFee(Payment $payment): void
    {
        if (! preg_match('/^(visit-fee|price-3d)-(\d+)$/', (string) $payment->idempotency_key, $m)) {
            return;
        }
        [$idKey, $done] = $m[1] === 'visit-fee'
            ? ['fee_payment_id', ['fee_confirmed_at', 'fee_confirmed_by', 'fee_payment_id']]
            : ['payment_id', ['paid_at', 'paid_by', 'payment_id']];
        $row = ClientAssignment::query()->withoutGlobalScopes()->whereKey($m[2])->lockForUpdate()->first();
        if ($row && (int) ($row->meta[$idKey] ?? 0) === (int) $payment->id) {
            $row->update(['meta' => [...array_diff_key($row->meta, array_flip($done)), 'reopened_at' => now()->toIso8601String()]]);
        }
        // تحديث بالاستعلام: saveQuietly هنا يزامن الأصل فيضيع عكس القيد
        $payment->idempotency_key .= ':void:'.$payment->id;
        Payment::withTrashed()->withoutGlobalScope('tenant')->whereKey($payment->id)->update(['idempotency_key' => $payment->idempotency_key]);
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
            // عرض 3D الذي أُلغيت دفعته بعد تجاوز المرحلة يُستلم من نفس الطابور
            $is3d = $row->stage === 'price3d';
            if (! empty($meta[$is3d ? 'paid_at' : 'fee_confirmed_at'])) {
                return;
            }
            // بعد إلغاء دفعة يصحح المحاسب المبلغ وهو يستلمه
            if (! empty($meta['reopened_at']) && $amount > 0) {
                $meta[$is3d ? 'price_amount' : 'fee_amount'] = $amount;
            }
            if ($is3d && ! empty($meta['reopened_at']) && $amount > 0) {
                unset($meta['reopened_at']);
                $payment = $this->receiveCash($c, $amount, 'عرض سعر 3D', 'price-3d-'.$row->id, $by);
                $row->update(['meta' => [...$meta, 'paid_at' => now()->toIso8601String(), 'paid_by' => $by->id, 'payment_id' => $payment->id]]);
                $this->log($c, $by, 'أكد استلام مبلغ عرض سعر 3D');

                return;
            }
            if ($row->stage !== 'visit' || ! isset($meta['fee_amount']) || round((float) $meta['fee_amount'], 2) !== round($amount, 2)) {
                throw ValidationException::withMessages(['amount' => 'تغيّر المبلغ المسجل، حدّث الصفحة وراجعه']);
            }
            $payment = $this->receiveCash($c, $meta['fee_amount'], 'رسوم معاينة', 'visit-fee-'.$row->id, $by);
            unset($meta['reopened_at']);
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

    /** مسؤول المرحلة المفتوحة، أو مساعد العميل ومعه صلاحية «المساعد ينهي المرحلة». */
    public function holds(?ClientAssignment $open, User $u): bool
    {
        return $open && ((int) $open->user_id === (int) $u->id
            || ClientAssignment::query()->withoutGlobalScopes()->whereKey($open->id)->heldBy($u)->exists());
    }

    /** الأدمن أو من يمسك المرحلة المفتوحة فقط. */
    private function authorize(ClientAssignment $open, User $by): void
    {
        if (! $by->isSuperAdminOrAdmin() && ! $this->holds($open, $by)) {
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
        $this->sync($c, $row, $by, $log ?? 'فتح مرحلة «'.self::logLabel($c->tenant_id, $stage).'»'.($holder ? ' للمسؤول '.$holder->name : ' بلا مسؤول'));

        if (! $holder) {
            NotificationService::notifyAuditorsImportantActivity('عميل بلا مسؤول', 'لا يوجد موظف مناسب لمرحلة «'.self::logLabel($c->tenant_id, $stage).'» للعميل '.$c->name, "/clients/{$c->id}");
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
            $msg = $row->stage === 'offer' ? 'وصلك عميل من المكتب الفني: '.$c->name : 'مرحلة «'.self::logLabel($c->tenant_id, $row->stage).'» للعميل '.$c->name;
            NotificationService::activity(User::query()->withoutGlobalScope('tenant')->find($row->user_id), 'عميل في مرحلتك', $msg, $row->stage === 'offer' ? '/finance/workflow-queue' : "/clients/{$c->id}");
        }
    }

    private function log(Client $c, ?User $by, string $description, string $action = 'workflow_updated'): void
    {
        ClientActivity::log($c->id, $by?->id, $action, $description);
    }
}
