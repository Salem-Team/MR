<?php

namespace App\Services;

use App\Models\Client;
use App\Models\ClientAssignment;
use App\Models\ClientDocument;
use App\Models\User;
use App\Models\WorkflowStage;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** حقول المرحلة المعرّفة من الإعدادات (على مستوى المستأجر بمفتاح المرحلة) وقيمها على صف المرحلة (meta.fields). */
class StageFieldsService
{
    public const TYPES = [
        'files' => 'ملفات (صور / PDF / تصميم)', 'video' => 'فيديو', 'datetime' => 'تاريخ ووقت', 'location' => 'موقع',
        'text' => 'نص', 'link' => 'لينك', 'number' => 'رقم (للتسجيل فقط)', 'money' => 'مبلغ (يسمع في الحسابات)', 'choice' => 'اختيار من قائمة', 'checkbox' => 'مربع تأكيد',
    ];

    public const STATES = ['required' => 'إلزامي', 'optional' => 'اختياري', 'hidden' => 'مخفي'];

    /** شروط الإنهاء المبنية في الكود: يمكن تغيير اسمها أو إيقافها. */
    public const CONDITIONS = [
        'visit' => ['visit_fee' => 'تسجيل رسوم المعاينة', 'inspection_card' => 'بطاقة المعاينة'],
        'design2d' => ['approval_2d' => 'موافقة العميل على تصميم 2D'],
        'meeting' => ['meeting' => 'موعد الاجتماع وتأكيد انعقاده وطريقة التسعير'],
        'price3d' => ['payment_3d' => 'دفع العميل لعرض سعر 3D'],
        'design3d' => ['approval_3d' => 'موافقة العميل على تصميم 3D'],
        'materials' => ['materials' => 'حصر الخامات وربط الناقص بأوامر توريد'],
        'boq_pricing' => ['boq_priced' => 'تسعير بنود المقايسة'],
        'offer' => ['offer_sent' => 'عرض سعر وإرساله للعميل'],
    ];

    /** إيقافها يحتاج تأكيداً في الواجهة. */
    public const SENSITIVE = ['visit_fee', 'payment_3d', 'approval_2d', 'approval_3d'];

    public const FILE_TYPE = 'مرفق مرحلة';

    /** @return list<array{value: string, title: string}> */
    public static function choices(array $map): array
    {
        return array_map(fn (string $value, string $title) => ['value' => $value, 'title' => $title], array_keys($map), $map);
    }

    /** الحقول الظاهرة للمرحلة (المخفي لا يظهر ولا يُطلب). */
    public static function fields(?int $tenantId, string $stage): array
    {
        return array_values(array_filter(WorkflowStage::allFor($tenantId)[$stage]['fields'] ?? [], fn (array $f) => $f['state'] !== 'hidden'));
    }

    /** القيم المحفوظة للعرض: الملفات تصل بأسمائها وروابطها. $docs مفهرسة بالرقم */
    public static function values(?int $tenantId, ClientAssignment $a, \Illuminate\Support\Collection $docs, User $viewer): array
    {
        // المبلغ لا يصل لمن لا يرى الأرقام إلا مسؤول المرحلة الذي سجّله
        $seesMoney = ! $viewer->isMoneyBlind() || (int) $a->user_id === (int) $viewer->id;

        return collect(self::fields($tenantId, $a->stage))->reject(fn (array $f) => $f['type'] === 'money' && ! $seesMoney)->mapWithKeys(fn (array $f) => [$f['id'] => in_array($f['type'], ['files', 'video'], true)
            ? collect($a->meta['fields'][$f['id']] ?? [])->map(fn ($id) => $docs->get($id))->filter()->map(fn (ClientDocument $d) => ['id' => $d->id, 'name' => $d->name, 'url' => $d->download_url])->values()->all()
            : $a->meta['fields'][$f['id']] ?? null])->all();
    }

    /** @return list<string> */
    public static function off(?int $tenantId, string $stage): array
    {
        return array_keys(array_filter(WorkflowStage::allFor($tenantId)[$stage]['conditions'] ?? [], fn (array $c) => ! empty($c['off'])));
    }

    public function assertFilled(Client $c, ClientAssignment $open): void
    {
        foreach (self::fields($c->tenant_id, $open->stage) as $field) {
            $value = $open->meta['fields'][$field['id']] ?? null;
            // ملف حُذف من مستندات العميل لا يُحسب
            $filled = match ($field['type']) {
                'files', 'video' => $value && ClientDocument::query()->where('client_id', $c->id)->whereKey($value)->exists(),
                'checkbox' => (bool) $value,
                default => filled($value),
            };
            if ($field['state'] === 'required' && ! $filled) {
                throw ValidationException::withMessages(['stage' => 'أكمل الحقل المطلوب «'.$field['label'].'» أولاً']);
            }
        }
    }

    /** يحفظ المرسل فقط: values[id]، وfiles[id][] تُضاف، وremove[] تفصل ملفات عن الحقل (تبقى في المستندات). */
    public function save(Client $c, string $stage, array $input, User $by): void
    {
        $fields = self::fields($c->tenant_id, $stage);
        $rules = $names = [];
        foreach ($fields as $f) {
            $isFile = in_array($f['type'], ['files', 'video'], true);
            $key = ($isFile ? 'files.' : 'values.').$f['id'];
            $names[$key] = $names[$key.'.*'] = $f['label'];
            if ($isFile) {
                $rules[$key] = ['sometimes', 'array', 'max:10'];
                $rules[$key.'.*'] = $f['type'] === 'video'
                    ? ['file', 'extensions:mp4,mov,webm,m4v', 'max:'.config('uploads.max_file_kb')]
                    : ['file', 'extensions:'.ClientDocument::STAGE_EXTENSIONS.',gif', 'max:51200'];

                continue;
            }
            $rules[$key] = ['sometimes', 'nullable', ...match ($f['type']) {
                'datetime' => ['date_format:Y-m-d H:i'],
                'number' => ['numeric', 'between:-999999999999,999999999999'],
                'money' => ['numeric', 'decimal:0,2', 'gt:0', 'max:999999999'],
                'checkbox' => ['boolean'],
                'choice' => ['string', Rule::in($f['options'])],
                'location' => ['string', 'max:2048'],
                'link' => ['url:http,https', 'max:2048'],
                default => ['string', 'max:5000'],
            }];
        }
        $data = Validator::make($input, $rules + ['remove' => ['sometimes', 'array'], 'remove.*' => ['integer']], [
            'in' => 'اختر قيمة من القائمة في «:attribute»',
            'extensions' => 'نوع ملف غير مسموح في «:attribute»',
            'max' => '«:attribute» أكبر من المسموح',
            'numeric' => '«:attribute» لازم يكون رقماً',
            'url' => '«:attribute» لازم يكون لينك كامل يبدأ بـ https://',
            'gt' => '«:attribute» لازم يكون أكبر من صفر',
            'decimal' => '«:attribute» يقبل قرشين فقط بعد العلامة',
            'date_format' => 'تاريخ غير صالح في «:attribute»',
        ], $names)->validate();

        DB::transaction(function () use ($c, $stage, $data, $by, $fields) {
            Client::query()->withoutGlobalScopes()->whereKey($c->id)->lockForUpdate()->first();
            $open = ClientAssignment::query()->where('client_id', $c->id)->whereNull('completed_at')->orderByDesc('id')->lockForUpdate()->first();
            if (! $open || $open->stage !== $stage) {
                throw ValidationException::withMessages(['stage' => 'هذه المرحلة ليست مفتوحة الآن، حدّث الصفحة']);
            }
            if (! $by->isSuperAdminOrAdmin() && ! app(ClientWorkflowService::class)->holds($open, $by)) {
                throw new AuthorizationException('هذه المرحلة ليست مسؤوليتك');
            }
            $values = $open->meta['fields'] ?? [];
            $workflow = app(ClientWorkflowService::class);
            $recorded = [];
            foreach ($fields as $f) {
                $id = $f['id'];
                if (! in_array($f['type'], ['files', 'video'], true)) {
                    if (array_key_exists($id, $data['values'] ?? [])) {
                        if ($f['type'] === 'money' && (float) ($values[$id] ?? 0) !== (float) $data['values'][$id]) {
                            if ($workflow->stageAmountPaid($c, $id)) {
                                throw ValidationException::withMessages(['values.'.$id => 'أكد المحاسب استلام «'.$f['label'].'» ولا يمكن تعديله']);
                            }
                            $data['values'][$id] && $recorded[] = $f['label'];
                        }
                        $values[$id] = $data['values'][$id];
                    }

                    continue;
                }
                $docs = array_values(array_diff($values[$id] ?? [], array_map('intval', $data['remove'] ?? [])));
                foreach ($data['files'][$id] ?? [] as $file) {
                    $filename = time().'_'.Str::random(10).'.'.$file->getClientOriginalExtension();
                    $docs[] = ClientDocument::create([
                        'client_id' => $c->id, 'name' => $file->getClientOriginalName(), 'filename' => $filename,
                        'original_filename' => $file->getClientOriginalName(),
                        'file_path' => $file->storeAs('clients/documents', $filename, 'public'),
                        'file_size' => $file->getSize(), 'mime_type' => $file->getMimeType(), 'uploaded_by' => $by->id,
                        // المرحلتان الماليتان بتسميتهما لتبقى محجوبة؛ غيرهما بنوع محايد حتى لا يُعد نسخة تصميم
                        'file_type' => in_array($stage, ClientWorkflowService::HIDDEN_FROM_BLIND, true) ? ClientWorkflowService::LABELS[$stage] : self::FILE_TYPE,
                    ])->id;
                }
                $values[$id] = $docs;
            }
            $open->update(['meta' => [...($open->meta ?? []), 'fields' => $values]]);
            $recorded && $workflow->notifyStageAmounts($c, $recorded, $by);
        });
    }
}
