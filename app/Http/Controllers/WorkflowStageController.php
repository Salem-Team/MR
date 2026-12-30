<?php

namespace App\Http\Controllers;

use App\Models\Client;
use App\Models\ClientAssignment;
use App\Models\ClientJourneyStage;
use App\Models\ModuleSetting;
use App\Models\Role;
use App\Models\User;
use App\Models\WorkflowStage;
use App\Services\ClientService;
use App\Services\ClientWorkflowService;
use App\Services\StageFieldsService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/** إدارة مراحل الرحلة بصلاحيات clients.stages.*، على مستوى مستأجر العميل المفتوح. */
class WorkflowStageController extends Controller
{
    /** @return array{add: bool, edit: bool, delete: bool, merge: bool} */
    public static function abilities(User $user): array
    {
        return collect(['add', 'edit', 'delete', 'merge'])
            ->mapWithKeys(fn (string $a) => [$a => $user->isSuperAdminOrAdmin() || $user->hasPermission("clients.stages.{$a}")])
            ->all();
    }

    /** مرحلة جديدة بحقولها لهذا العميل وحده، أو استعادة مرحلة محذوفة عنده. */
    public function store(Request $request, Client $client): RedirectResponse
    {
        return $this->change($request, $client, ['add'], function (int $tenant, Client $client) use ($request) {
            $name = $request->input('name');
            // اسم مرحلة أساسية محذوفة = استعادتها (اسمها محجوز)؛ المضافة المحذوفة لا تعود، والاسم يبدأ مرحلة جديدة
            $key = $request->input('key') ?: $this->removedBaseKey(WorkflowStage::forClient($client), $name);
            if ($key) {
                abort_unless(isset(WorkflowStage::forClient($client)[$key]), 404);
                $this->state($client, (string) $key, true);

                return;
            }
            $data = $request->validate($this->rules($tenant, null, $client) + $this->fieldRules('sometimes'), $this->messages());
            $row = $this->createStage($tenant, $client->id, $data);
            // آخر رحلة العميل، لا بعد سابقتها في الترتيب الافتراضي
            if ($order = $client->stage_overrides['order'] ?? []) {
                $this->override($client, 'order', [...$order, $row->key]);
            }
        });
    }

    /** مرحلة مشتركة لكل العملاء في آخر الرحلة، أو استعادة مرحلة أساسية محذوفة من الجميع. */
    public function storeDefault(Request $request): RedirectResponse
    {
        abort_unless(self::abilities($request->user())['add'], 403);

        return $this->changeDefault($request, function (int $tenant) use ($request) {
            if ($key = $this->removedBaseKey(WorkflowStage::allFor($tenant), $request->input('name'))) {
                $this->row($tenant, $key)->update(['active' => true, 'merged_into' => null]);

                return;
            }
            $data = $request->validate($this->rules($tenant) + $this->fieldRules('sometimes'), $this->messages());
            $this->createStage($tenant, null, $data);
        });
    }

    /** الاسم والأيقونة يخصان هذا العميل وحده؛ الدور والقسم لمرحلته الخاصة فقط (المشتركة من الإعدادات). */
    public function update(Request $request, Client $client, string $key): RedirectResponse
    {
        return $this->change($request, $client, ['edit'], function (int $tenant, Client $client) use ($request, $key) {
            $row = $this->row($tenant, $key, $client);
            $rules = $this->rules($tenant, $key, $client);
            if ($row->client_id) {
                $row->update($request->validate($rules, $this->messages()));

                return;
            }
            $data = $request->validate(['name' => $rules['name'], 'icon' => $rules['icon']], $this->messages());
            foreach (['name' => 'names', 'icon' => 'icons'] as $attribute => $part) {
                if (! array_key_exists($attribute, $data)) {
                    continue;
                }
                $values = $client->stage_overrides[$part] ?? [];
                unset($values[$key]);
                if ($data[$attribute] !== null && $data[$attribute] !== $row->$attribute) {
                    $values[$key] = $data[$attribute];
                }
                $this->override($client, $part, $values);
            }
        });
    }

    /** ترتيب هذا العميل وحده؛ ما وصل إليه لا يتحرك ولا تتقدم قبله مرحلة. */
    public function reorder(Request $request, Client $client): RedirectResponse
    {
        return $this->change($request, $client, ['edit'], function (int $tenant, Client $client) use ($request) {
            $all = WorkflowStage::forClient($client);
            $active = array_keys(array_filter($all, fn (array $s) => $s['active']));
            $keys = $this->orderedKeys($request, $active);

            $frozen = $this->frozenCount($client, $all);
            if (array_slice($keys, 0, $frozen) !== array_slice($active, 0, $frozen)) {
                throw ValidationException::withMessages(['stage' => 'لا يمكن تغيير ترتيب المراحل التي وصل لها العميل أو تقديم مرحلة قبلها']);
            }
            $order = array_map(function (string $k) use ($all, &$keys) {
                return $all[$k]['active'] ? array_shift($keys) : $k;
            }, array_keys($all));
            // مطابقة الافتراضي = العودة لمتابعته
            $this->override($client, 'order', $order === array_keys(WorkflowStage::defaultFor($client)) ? [] : $order);

            // مرحلة العميل الخاصة تلازم المشتركة التي قبلها: «محتمل» يُحسب من موضعها (ClientService::stagesUpTo)
            $positions = WorkflowStage::query()->where('tenant_id', $tenant)->whereNull('client_id')->pluck('position', 'key');
            $at = 0;
            foreach ($order as $key) {
                $at = $positions[$key] ?? $at;
                if ($all[$key]['client_id'] !== null) {
                    WorkflowStage::query()->where('tenant_id', $tenant)->where('key', $key)->update(['position' => $at]);
                }
            }
        });
    }

    /** اسم المرحلة الافتراضي (من الإعدادات). */
    public function renameDefault(Request $request, string $key): RedirectResponse
    {
        return $this->changeDefault($request, function (int $tenant) use ($request, $key) {
            $row = $this->row($tenant, $key);
            $row->update($request->validate(['name' => $this->rules($tenant, $key, $this->owner($row))['name']], $this->messages()));
        });
    }

    /** حذف أو دمج عند هذا العميل وحده. */
    public function destroy(Request $request, Client $client, string $key): RedirectResponse
    {
        $merge = $request->filled('merge_into');

        return $this->change($request, $client, $merge ? ['delete', 'merge'] : ['delete'], function (int $tenant, Client $client) use ($request, $key, $merge) {
            $this->row($tenant, $key, $client);
            $this->assertDeletable($key);
            $all = WorkflowStage::forClient($client);
            if ($merge) {
                $targets = array_diff(array_keys(array_filter($all, fn (array $s) => $s['active'])), [$key]);
                $into = $request->validate(['merge_into' => ['required', 'string', Rule::in($targets)]], ['merge_into.in' => 'اختر مرحلة عاملة أخرى للدمج فيها'])['merge_into'];
                if (! $all[$key]['active']) {
                    throw ValidationException::withMessages(['stage' => 'المرحلة محذوفة بالفعل']);
                }
                app(ClientWorkflowService::class)->moveStage($client, $key, $into, $request->user());
                $this->state($client, $key, false, $into);

                return;
            }
            if ($client->assignments()->where('stage', $key)->whereNull('completed_at')->exists()) {
                throw ValidationException::withMessages(['stage' => 'لا يمكن حذف المرحلة: العميل واقف فيها الآن. أنهِها أولاً']);
            }
            $this->state($client, $key, false);
        });
    }

    /** حذف مرحلة مشتركة (أساسية أو مضافة) من كل العملاء؛ تبقى بـ active=false. */
    public function destroyDefault(Request $request, string $key): RedirectResponse
    {
        abort_unless(self::abilities($request->user())['delete'], 403);

        return $this->changeDefault($request, function (int $tenant) use ($key) {
            $row = $this->row($tenant, $key);
            abort_if((bool) $row->client_id, 404);
            // من كل العملاء لا استثناء لـ booking: حذفها وهي مرحلة التحويل يجعل المحتمل عميلاً بعد «البيانات»
            $this->assertDeletable($key, everyone: true);
            if (ClientAssignment::query()->withoutGlobalScopes()->where('tenant_id', $tenant)->where('stage', $key)->whereNull('completed_at')->exists()) {
                throw ValidationException::withMessages(['stage' => 'لا يمكن حذف المرحلة: يوجد عملاء فيها الآن. أنهِ مرحلتهم أولاً']);
            }
            $row->update(['active' => false]);
        });
    }

    /** الترتيب الافتراضي (من الإعدادات). */
    public function reorderDefault(Request $request): RedirectResponse
    {
        return $this->changeDefault($request, function (int $tenant) use ($request) {
            $every = WorkflowStage::query()->where('tenant_id', $tenant)->orderBy('position')->orderBy('id')->get();
            $rows = $every->whereNull('client_id');
            $keys = $this->orderedKeys($request, $rows->where('active', true)->pluck('key')->all());
            // المحذوفة تحتفظ بمكانها لتعود إليه عند الاستعادة
            $byKey = $rows->keyBy('key');
            foreach ($rows->values() as $i => $row) {
                $target = $row->active ? $byKey[array_shift($keys)] : $row;
                $target->update(['position' => $i]);
            }
            // مراحل العملاء الخاصة تلازم المشتركة التي قبلها
            $before = null;
            foreach ($every as $row) {
                $row->client_id ? $row->update(['position' => $before->position]) : $before = $row;
            }
        });
    }

    /** صفحة الإعدادات: المراحل المشتركة، أو مراحل عميل مختار (?client=) الخاصة به. */
    public function fields(Request $request): Response
    {
        $tenant = $this->settingsTenant($request);
        $clients = Client::query()->where('tenant_id', $tenant)->visibleTo($request->user());
        $client = $request->filled('client') ? (clone $clients)->findOrFail($request->integer('client')) : null;
        $stages = $client
            ? array_filter(WorkflowStage::forClient($client), fn (array $s) => $s['active'])
            : WorkflowStage::flow($tenant);

        return Inertia::render('SystemSettings/StageFields', [
            'client' => $client?->only(['id', 'name']),
            'clients' => $clients->orderBy('name')->get(['id', 'name'])->map->only(['id', 'name'])->all(),
            'can' => self::abilities($request->user()),
            // «البيانات» ثابتة أولاً دائماً
            'frozen' => $client ? max(1, $this->frozenCount($client, WorkflowStage::forClient($client))) : 1,
            'roles' => ClientWorkflowService::roleChoices(),
            'stages' => collect($stages)->map(fn (array $s, string $k) => [
                // shared: مشتركة تُعرض في رحلة العميل للقراءة؛ حقولها وإعداداتها لكل العملاء
                'key' => $k, 'label' => $s['name'], 'shared' => $client && $s['client_id'] === null, 'custom' => ! isset(ClientWorkflowService::STAGES[$k]), 'role' => $s['role'], 'department' => $s['department'], 'fields' => $s['fields'],
                'conditions' => collect(StageFieldsService::CONDITIONS[$k] ?? [])->map(fn (string $label, string $c) => [
                    'key' => $c, 'default' => $label, 'label' => $s['conditions'][$c]['label'] ?? $label,
                    'on' => empty($s['conditions'][$c]['off']), 'sensitive' => in_array($c, StageFieldsService::SENSITIVE, true),
                ])->values()->all(),
            ])->values()->all(),
            'departments' => collect(ClientWorkflowService::DEPARTMENTS)->map(fn (array $d, string $v) => ['value' => $v, 'title' => $d['label']])->values()->all(),
            'types' => StageFieldsService::choices(StageFieldsService::TYPES),
            'states' => StageFieldsService::choices(StageFieldsService::STATES),
        ]);
    }

    public function saveFields(Request $request, string $key): RedirectResponse
    {
        $tenant = $this->settingsTenant($request);
        abort_unless(isset(WorkflowStage::allFor($tenant)[$key]), 404);
        $data = $request->validate([
            ...$this->fieldRules('present'),
            'conditions' => ['present', 'array'],
            'conditions.*.key' => ['required', Rule::in(array_keys(StageFieldsService::CONDITIONS[$key] ?? []))],
            'conditions.*.label' => ['nullable', 'string', 'max:100'],
            'conditions.*.on' => ['required', 'boolean'],
            'department' => ['sometimes', ...$this->rules($tenant, $key)['department']],
            // دور المرحلة الأساسية ثابت من الكود
            ...(isset(ClientWorkflowService::STAGES[$key]) ? [] : ['role' => ['sometimes', ...$this->rules($tenant, $key)['role']]]),
        ], $this->messages());

        DB::transaction(function () use ($tenant, $key, $data) {
            WorkflowStage::materialize($tenant);
            $row = $this->row($tenant, $key);
            $this->owner($row);
            $fields = $this->buildFields($data['fields'], $row->config['fields'] ?? []);
            $conditions = [];
            foreach ($data['conditions'] as $c) {
                $label = $c['label'] ?? null;
                $changed = array_filter(['off' => ! $c['on'], 'label' => $label === StageFieldsService::CONDITIONS[$key][$c['key']] ? null : $label]);
                if ($changed) {
                    $conditions[$c['key']] = $changed;
                }
            }
            $row->update(['config' => ['fields' => $fields, 'conditions' => $conditions]]
                + (array_key_exists('department', $data) ? ['department' => $data['department'] ?? WorkflowStage::NO_DEPARTMENT] : [])
                + Arr::only($data, 'role'));
        });
        WorkflowStage::forgetCache($tenant);

        return back()->with('success', 'تم حفظ حقول المرحلة');
    }

    private function fieldRules(string $presence): array
    {
        return [
            'fields' => [$presence, 'array', 'max:30'],
            'fields.*.id' => ['nullable', 'string', 'regex:/^f_[a-z0-9]{8}$/', 'distinct'],
            'fields.*.label' => ['required', 'string', 'max:100'],
            'fields.*.type' => ['required', Rule::in(array_keys(StageFieldsService::TYPES))],
            'fields.*.state' => ['required', Rule::in(array_keys(StageFieldsService::STATES))],
            'fields.*.options' => ['nullable', 'array', 'max:50', 'required_if:fields.*.type,choice'],
            'fields.*.options.*' => ['required', 'string', 'max:100'],
        ];
    }

    /** اسم مرحلة أساسية محذوفة = استعادتها (اسمها محجوز)؛ المضافة المحذوفة لا تعود، والاسم يبدأ مرحلة جديدة. */
    private function removedBaseKey(array $stages, mixed $name): ?string
    {
        return collect($stages)
            ->filter(fn (array $s, string $k) => ! $s['active'] && isset(ClientWorkflowService::STAGES[$k]) && in_array($name, [$s['name'], ClientWorkflowService::LABELS[$k]], true))
            ->keys()->first();
    }

    private function createStage(int $tenant, ?int $clientId, array $data): WorkflowStage
    {
        return WorkflowStage::create(Arr::except($data, 'fields') + [
            'tenant_id' => $tenant,
            'client_id' => $clientId,
            'key' => 'c_'.Str::lower(Str::random(10)),
            'position' => (int) WorkflowStage::query()->where('tenant_id', $tenant)->max('position') + 1,
            'config' => ['fields' => $this->buildFields($data['fields'] ?? []), 'conditions' => []],
        ]);
    }

    /**
     * تغيير النوع يعطي الحقل معرّفاً جديداً: قيمه القديمة تبقى محفوظة ولا تُقرأ بالنوع الجديد.
     * «المبلغ» لا يتغير نوعه: طابور المحاسب والقيود مربوطة بمعرّفه.
     */
    private function buildFields(array $fields, array $old = []): array
    {
        $old = collect($old)->keyBy('id');

        return array_map(function (array $f) use ($old) {
            $prev = $old[$f['id'] ?? ''] ?? null;
            $type = ($prev['type'] ?? null) === 'money' ? 'money' : $f['type'];

            return [
                'id' => ($prev['type'] ?? null) === $type ? $f['id'] : 'f_'.Str::lower(Str::random(8)),
                'label' => $f['label'],
                'type' => $type,
                'state' => $f['state'],
                'options' => $type === 'choice' ? array_values(array_unique($f['options'] ?? [])) : [],
            ];
        }, array_values($fields));
    }

    /** عميل المرحلة الخاصة (بعد التأكد أن المستخدم يراه)؛ null للمشتركة. */
    private function owner(WorkflowStage $row): ?Client
    {
        if (! $row->client_id) {
            return null;
        }
        $client = Client::query()->findOrFail($row->client_id);
        $this->authorize('view', $client);

        return $client;
    }

    private function assertDeletable(string $key, bool $everyone = false): void
    {
        if ($key === 'data') {
            throw ValidationException::withMessages(['stage' => 'مرحلة البيانات هي بداية الرحلة ولا يمكن حذفها']);
        }
        if (($everyone || $key !== 'booking') && $key === ModuleSetting::get('crm.client_stage')) {
            throw ValidationException::withMessages(['stage' => 'هذه المرحلة تحوّل المحتمل إلى عميل. اختر مرحلة أخرى من إعدادات إدارة العملاء أولاً']);
        }
    }

    /** تفعيل مرحلة أو حذفها أو دمجها عند هذا العميل وحده؛ مطابقة الافتراضي لا تُخزَّن. */
    private function state(Client $client, string $key, bool $active, ?string $into = null): void
    {
        $states = $client->stage_overrides['state'] ?? [];
        unset($states[$key]);
        if (! $active || ! WorkflowStage::allFor($client->tenant_id)[$key]['active']) {
            $states[$key] = ['active' => $active, 'merged_into' => $into];
        }
        $this->override($client, 'state', $states);
    }

    /** @return list<string> */
    /** عدد المراحل العاملة من أول الرحلة حتى آخر ما وصل له العميل؛ لا تتحرك. */
    private function frozenCount(Client $client, array $all): int
    {
        $touched = $client->assignments()->get()->filter(fn (ClientAssignment $a) => ! $a->completed_at || empty($a->meta['returned']))->pluck('stage')->all();
        $reached = array_keys(array_intersect(array_keys($all), $touched));

        return $reached ? count(array_intersect(array_slice(array_keys($all), 0, max($reached) + 1), array_keys(array_filter($all, fn (array $s) => $s['active'])))) : 0;
    }

    private function orderedKeys(Request $request, array $active): array
    {
        $keys = $request->validate(['keys' => ['required', 'array'], 'keys.*' => ['required', 'string', 'distinct']])['keys'];
        if (count($keys) !== count($active) || array_diff($keys, $active) || reset($keys) !== 'data') {
            throw ValidationException::withMessages(['stage' => 'ترتيب غير صالح: البيانات أولاً وكل المراحل مرة واحدة. حدّث الصفحة']);
        }

        return array_values($keys);
    }

    private function override(Client $client, string $part, array $value): void
    {
        $all = array_filter([...($client->stage_overrides ?? []), $part => $value]);
        $client->forceFill(['stage_overrides' => $all ?: null])->saveQuietly();
    }

    private function changeDefault(Request $request, \Closure $apply): RedirectResponse
    {
        $tenant = $this->settingsTenant($request);
        DB::transaction(function () use ($tenant, $apply) {
            WorkflowStage::materialize($tenant);
            WorkflowStage::forgetCache($tenant);
            $apply($tenant);
        });
        WorkflowStage::forgetCache($tenant);
        ClientService::forgetIndexStatsCache();

        return back()->with('success', 'تم تحديث مراحل الرحلة');
    }

    private function settingsTenant(Request $request): int
    {
        abort_unless(self::abilities($request->user())['edit'] && $request->user()->tenant_id, 403);

        return (int) $request->user()->tenant_id;
    }

    private function change(Request $request, Client $client, array $needs, \Closure $apply): RedirectResponse
    {
        $this->authorize('view', $client);
        $can = self::abilities($request->user());
        abort_unless(collect($needs)->every(fn (string $a) => $can[$a]), 403);
        $tenant = (int) $client->tenant_id;

        DB::transaction(function () use ($tenant, $client, $apply) {
            WorkflowStage::materialize($tenant);
            WorkflowStage::forgetCache($tenant);
            // stage_overrides عمود واحد: القراءة تحت القفل حتى لا يمسح تعديل تعديلاً متزامناً
            $apply($tenant, Client::query()->withoutGlobalScopes()->lockForUpdate()->findOrFail($client->id));
        });
        WorkflowStage::forgetCache($tenant);
        ClientService::forgetIndexStatsCache();

        return back()->with('success', 'تم تحديث مراحل الرحلة');
    }

    /** مرحلة المستأجر؛ ومع عميل: المشتركة أو الخاصة به، لا مرحلة عميل آخر. */
    private function row(int $tenant, string $key, ?Client $client = null): WorkflowStage
    {
        return WorkflowStage::query()->where('tenant_id', $tenant)->where('key', $key)
            ->when($client, fn ($q) => $q->where(fn ($w) => $w->whereNull('client_id')->orWhere('client_id', $client->id)))->firstOrFail();
    }

    /** الأسماء الأساسية محجوزة: تُستخدم كنوع ملف وفي حجب السجل المالي. */
    private function rules(int $tenant, ?string $key = null, ?Client $client = null): array
    {
        $names = collect($client ? array_filter(WorkflowStage::forClient($client), fn (array $s) => $s['active']) : WorkflowStage::flow($tenant))->except((string) $key)->pluck('name')->all();
        $reserved = array_diff(
            [...array_values(ClientWorkflowService::LABELS), ...array_values(ClientJourneyStage::STAGES), '2d', '3d'],
            [ClientWorkflowService::LABELS[$key] ?? null],
        );

        return [
            'name' => ['required', 'string', 'max:60', 'not_regex:/[«»]/u', Rule::notIn($reserved),
                function (string $attribute, mixed $value, \Closure $fail) use ($names) {
                    if (in_array($value, $names, true)) {
                        $fail('الاسم مستخدم لمرحلة أخرى');
                    }
                }],
            'role' => ['required', 'string', Rule::in(Role::query()->where('is_active', true)->where('slug', '!=', 'client')->pluck('slug')),
                // الدور من أدوار القسم المختار، أو دور المرحلة المحفوظ من قبل
                function (string $attribute, mixed $value, \Closure $fail) use ($tenant, $key) {
                    $roles = ClientWorkflowService::DEPARTMENTS[(string) request()->input('department')]['roles'] ?? null;
                    if ($roles && ! in_array($value, $roles, true) && $value !== (WorkflowStage::allFor($tenant)[$key]['role'] ?? null)) {
                        $fail('الدور لا يتبع القسم المختار');
                    }
                }],
            'icon' => ['nullable', 'string', 'max:60', 'regex:/^tabler-[a-z0-9-]+$/'],
            'department' => ['nullable', 'string', Rule::in(array_keys(ClientWorkflowService::DEPARTMENTS))],
        ];
    }

    private function messages(): array
    {
        return [
            'name.required' => 'اسم المرحلة مطلوب',
            'name.not_in' => 'الاسم محجوز، اختر اسماً آخر',
            'name.not_regex' => 'الاسم لا يقبل العلامتين « »',
            'role.required' => 'الدور المسؤول مطلوب',
            'role.in' => 'دور غير صالح',
            'department.in' => 'قسم غير صالح',
            'fields.*.label.required' => 'اسم الحقل مطلوب',
            'fields.*.options.required_if' => 'أضف اختياراً واحداً على الأقل لحقل القائمة',
        ];
    }
}
