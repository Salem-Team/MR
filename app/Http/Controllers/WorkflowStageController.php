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

    /** مرحلة جديدة، أو استعادة محذوفة بمفتاحها. */
    public function store(Request $request, Client $client): RedirectResponse
    {
        return $this->change($request, $client, ['add'], function (int $tenant) use ($request) {
            if ($key = $request->input('key')) {
                $this->row($tenant, (string) $key)->update(['active' => true, 'merged_into' => null]);

                return;
            }
            // إضافة باسم مرحلة محذوفة = استعادتها (وإلا يُرفض الاسم كمحجوز أو مكرر)
            $name = $request->input('name');
            $removed = WorkflowStage::query()->where('tenant_id', $tenant)->where('active', false)->get()
                ->first(fn (WorkflowStage $s) => $name === $s->name || $name === (ClientWorkflowService::LABELS[$s->key] ?? null));
            if ($removed) {
                if (! isset(ClientWorkflowService::STAGES[$removed->key])) {
                    $removed->fill($request->validate(\Illuminate\Support\Arr::only($this->rules($tenant), ['role', 'department']), $this->messages()));
                }
                $removed->fill(['active' => true, 'merged_into' => null])->save();

                return;
            }
            $data = $request->validate($this->rules($tenant), $this->messages());
            WorkflowStage::create($data + [
                'tenant_id' => $tenant,
                'key' => 'c_'.Str::lower(Str::random(10)),
                'position' => (int) WorkflowStage::query()->where('tenant_id', $tenant)->max('position') + 1,
            ]);
        });
    }

    /** الاسم يخص هذا العميل وحده؛ الأيقونة والدور والقسم لكل العملاء. */
    public function update(Request $request, Client $client, string $key): RedirectResponse
    {
        return $this->change($request, $client, ['edit'], function (int $tenant) use ($request, $client, $key) {
            $row = $this->row($tenant, $key);
            $rules = $this->rules($tenant, $key);
            $others = collect(WorkflowStage::forClient($client))->except($key)->pluck('name')->all();
            $nameRules = [...array_slice($rules['name'], 0, -1), function (string $attribute, mixed $value, \Closure $fail) use ($others) {
                if (in_array($value, $others, true)) {
                    $fail('الاسم مستخدم لمرحلة أخرى');
                }
            }];
            $name = $request->validate(['name' => $nameRules], $this->messages())['name'];
            unset($rules['name']);
            // دور المرحلة الأساسية وقسمها مرتبطان بها فلا يتغيران
            if (isset(ClientWorkflowService::STAGES[$key])) {
                unset($rules['role'], $rules['department']);
            }
            $row->update($request->validate($rules, $this->messages()));

            $names = $client->stage_overrides['names'] ?? [];
            unset($names[$key]);
            if ($name !== $row->name) {
                $names[$key] = $name;
            }
            $this->override($client, 'names', $names);
        });
    }

    /** ترتيب هذا العميل وحده؛ ما وصل إليه لا يتحرك ولا تتقدم قبله مرحلة. */
    public function reorder(Request $request, Client $client): RedirectResponse
    {
        return $this->change($request, $client, ['edit'], function (int $tenant) use ($request, $client) {
            $client = Client::query()->withoutGlobalScopes()->lockForUpdate()->findOrFail($client->id);
            $all = WorkflowStage::forClient($client);
            $active = array_keys(array_filter($all, fn (array $s) => $s['active']));
            $keys = $this->orderedKeys($request, $active);

            $touched = $client->assignments()->get()->filter(fn (ClientAssignment $a) => ! $a->completed_at || empty($a->meta['returned']))->pluck('stage')->all();
            $reached = array_keys(array_intersect(array_keys($all), $touched));
            $frozen = $reached ? count(array_intersect(array_slice(array_keys($all), 0, max($reached) + 1), $active)) : 0;
            if (array_slice($keys, 0, $frozen) !== array_slice($active, 0, $frozen)) {
                throw ValidationException::withMessages(['stage' => 'لا يمكن تغيير ترتيب المراحل التي وصل لها العميل أو تقديم مرحلة قبلها']);
            }
            $order = array_map(function (string $k) use ($all, &$keys) {
                return $all[$k]['active'] ? array_shift($keys) : $k;
            }, array_keys($all));
            // مطابقة الافتراضي = العودة لمتابعته
            $this->override($client, 'order', $order === array_keys(WorkflowStage::allFor($tenant)) ? [] : $order);
        });
    }

    /** اسم المرحلة الافتراضي (من الإعدادات). */
    public function renameDefault(Request $request, string $key): RedirectResponse
    {
        return $this->changeDefault($request, function (int $tenant) use ($request, $key) {
            $this->row($tenant, $key)->update($request->validate(['name' => $this->rules($tenant, $key)['name']], $this->messages()));
        });
    }

    public function destroy(Request $request, Client $client, string $key): RedirectResponse
    {
        $merge = $request->filled('merge_into');

        return $this->change($request, $client, $merge ? ['delete', 'merge'] : ['delete'], function (int $tenant) use ($request, $key, $merge) {
            $row = $this->row($tenant, $key);
            if ($key === 'data') {
                throw ValidationException::withMessages(['stage' => 'مرحلة البيانات هي بداية الرحلة ولا يمكن حذفها']);
            }
            if ($key !== 'booking' && $key === ModuleSetting::get('crm.client_stage')) {
                throw ValidationException::withMessages(['stage' => 'هذه المرحلة تحوّل المحتمل إلى عميل. اختر مرحلة أخرى من إعدادات إدارة العملاء أولاً']);
            }
            if ($merge) {
                $targets = array_diff(array_keys(WorkflowStage::flow($tenant)), [$key]);
                $into = $request->validate(['merge_into' => ['required', 'string', Rule::in($targets)]], ['merge_into.in' => 'اختر مرحلة عاملة أخرى للدمج فيها'])['merge_into'];
                if (! $row->active) {
                    throw ValidationException::withMessages(['stage' => 'المرحلة محذوفة بالفعل']);
                }
                app(ClientWorkflowService::class)->moveStage($tenant, $key, $into, $request->user());
                $row->update(['active' => false, 'merged_into' => $into]);

                return;
            }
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
            $rows = WorkflowStage::query()->where('tenant_id', $tenant)->orderBy('position')->get();
            $keys = $this->orderedKeys($request, $rows->where('active', true)->pluck('key')->all());
            // المحذوفة تحتفظ بمكانها لتعود إليه عند الاستعادة
            $byKey = $rows->keyBy('key');
            foreach ($rows->values() as $i => $row) {
                $target = $row->active ? $byKey[array_shift($keys)] : $row;
                $target->update(['position' => $i]);
            }
        });
    }

    /** صفحة الإعدادات: حقول كل مرحلة وشروطها لمستأجر المستخدم. */
    public function fields(Request $request): Response
    {
        $tenant = $this->settingsTenant($request);

        return Inertia::render('SystemSettings/StageFields', [
            'stages' => collect(WorkflowStage::flow($tenant))->map(fn (array $s, string $k) => [
                'key' => $k, 'label' => $s['name'], 'fields' => $s['fields'],
                'conditions' => collect(StageFieldsService::CONDITIONS[$k] ?? [])->map(fn (string $label, string $c) => [
                    'key' => $c, 'default' => $label, 'label' => $s['conditions'][$c]['label'] ?? $label,
                    'on' => empty($s['conditions'][$c]['off']), 'sensitive' => in_array($c, StageFieldsService::SENSITIVE, true),
                ])->values()->all(),
            ])->values()->all(),
            'types' => collect(StageFieldsService::TYPES)->map(fn (string $t, string $v) => ['value' => $v, 'title' => $t])->values()->all(),
            'states' => collect(StageFieldsService::STATES)->map(fn (string $t, string $v) => ['value' => $v, 'title' => $t])->values()->all(),
        ]);
    }

    public function saveFields(Request $request, string $key): RedirectResponse
    {
        $tenant = $this->settingsTenant($request);
        abort_unless(isset(WorkflowStage::allFor($tenant)[$key]), 404);
        $data = $request->validate([
            'fields' => ['present', 'array', 'max:30'],
            'fields.*.id' => ['nullable', 'string', 'regex:/^f_[a-z0-9]{8}$/', 'distinct'],
            'fields.*.label' => ['required', 'string', 'max:100'],
            'fields.*.type' => ['required', Rule::in(array_keys(StageFieldsService::TYPES))],
            'fields.*.state' => ['required', Rule::in(array_keys(StageFieldsService::STATES))],
            'fields.*.options' => ['nullable', 'array', 'max:50', 'required_if:fields.*.type,choice'],
            'fields.*.options.*' => ['required', 'string', 'max:100'],
            'conditions' => ['present', 'array'],
            'conditions.*.key' => ['required', Rule::in(array_keys(StageFieldsService::CONDITIONS[$key] ?? []))],
            'conditions.*.label' => ['nullable', 'string', 'max:100'],
            'conditions.*.on' => ['required', 'boolean'],
        ], [
            'fields.*.label.required' => 'اسم الحقل مطلوب',
            'fields.*.options.required_if' => 'أضف اختياراً واحداً على الأقل لحقل القائمة',
        ]);

        DB::transaction(function () use ($tenant, $key, $data) {
            WorkflowStage::materialize($tenant);
            $row = $this->row($tenant, $key);
            // نوع الحقل القائم لا يتغير حتى لا تفسد قيمه المحفوظة
            $old = collect($row->config['fields'] ?? [])->keyBy('id');
            $fields = array_map(fn (array $f) => [
                'id' => $id = isset($old[$f['id'] ?? '']) ? $f['id'] : 'f_'.Str::lower(Str::random(8)),
                'label' => $f['label'],
                'type' => $type = $old[$id]['type'] ?? $f['type'],
                'state' => $f['state'],
                'options' => $type === 'choice' ? array_values(array_unique($f['options'] ?? [])) : [],
            ], array_values($data['fields']));
            $conditions = [];
            foreach ($data['conditions'] as $c) {
                $label = $c['label'] ?? null;
                $changed = array_filter(['off' => ! $c['on'], 'label' => $label === StageFieldsService::CONDITIONS[$key][$c['key']] ? null : $label]);
                if ($changed) {
                    $conditions[$c['key']] = $changed;
                }
            }
            $row->update(['config' => ['fields' => $fields, 'conditions' => $conditions]]);
        });
        WorkflowStage::forgetCache($tenant);

        return back()->with('success', 'تم حفظ حقول المرحلة');
    }

    /** @return list<string> */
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

        DB::transaction(function () use ($tenant, $apply) {
            WorkflowStage::materialize($tenant);
            WorkflowStage::forgetCache($tenant);
            $apply($tenant);
        });
        WorkflowStage::forgetCache($tenant);
        ClientService::forgetIndexStatsCache();

        return back()->with('success', 'تم تحديث مراحل الرحلة');
    }

    private function row(int $tenant, string $key): WorkflowStage
    {
        return WorkflowStage::query()->where('tenant_id', $tenant)->where('key', $key)->firstOrFail();
    }

    /** الأسماء الأساسية محجوزة: تُستخدم كنوع ملف وفي حجب السجل المالي. */
    private function rules(int $tenant, ?string $key = null): array
    {
        $reserved = array_diff(
            [...array_values(ClientWorkflowService::LABELS), ...array_values(ClientJourneyStage::STAGES), '2d', '3d'],
            [ClientWorkflowService::LABELS[$key] ?? null],
        );

        return [
            'name' => ['required', 'string', 'max:60', 'not_regex:/[«»]/u', Rule::notIn($reserved),
                Rule::unique('workflow_stages', 'name')->where('tenant_id', $tenant)->whereNot('key', (string) $key)],
            'role' => ['required', 'string', Rule::in(Role::query()->where('is_active', true)->where('slug', '!=', 'client')->pluck('slug'))],
            'icon' => ['nullable', 'string', 'max:60', 'regex:/^tabler-[a-z0-9-]+$/'],
            'department' => ['nullable', 'string', Rule::in(array_keys(ClientWorkflowService::DEPARTMENTS))],
        ];
    }

    private function messages(): array
    {
        return [
            'name.required' => 'اسم المرحلة مطلوب',
            'name.unique' => 'الاسم مستخدم لمرحلة أخرى',
            'name.not_in' => 'الاسم محجوز، اختر اسماً آخر',
            'name.not_regex' => 'الاسم لا يقبل العلامتين « »',
            'role.required' => 'الدور المسؤول مطلوب',
            'role.in' => 'دور غير صالح',
            'department.in' => 'قسم غير صالح',
        ];
    }
}
