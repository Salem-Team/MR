<?php

namespace App\Http\Controllers;

use App\Models\Branch;
use App\Models\ClientFile;
use App\Models\ModuleSetting;
use App\Models\Project;
use App\Models\SystemSetting;
use App\Models\WorkflowStage;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class SystemSettingController extends Controller
{
    public function hub(): Response
    {
        $this->authorize('settings.system.view');

        return Inertia::render('SystemSettings/Index', [
            'modules' => collect(config('module_settings'))
                ->reject(fn ($m) => isset($m['parent']))
                ->map(fn ($m, $slug) => ['slug' => $slug, 'title' => $m['title'], 'subtitle' => $m['subtitle'], 'icon' => $m['icon'], 'group' => $m['group']])
                ->values(),
        ]);
    }

    public function module(string $module): Response
    {
        $this->authorize('settings.system.view');
        $def = $this->moduleDef($module);

        $parent = $def['parent'] ?? null;

        return Inertia::render('SystemSettings/Module', [
            'module' => ['slug' => $module, 'title' => $def['title'], 'subtitle' => $def['subtitle']],
            'parent' => $parent ? ['slug' => $parent, 'title' => config("module_settings.$parent.title")] : null,
            'fields' => $this->moduleFields($module),
            'canEdit' => request()->user()?->can('settings.system.edit') ?? false,
            'links' => $this->moduleLinks($module),
        ]);
    }

    /** روابط القسم المسموحة للمستخدم، ثم شاشات الأقسام التابعة له */
    public function moduleLinks(string $module): \Illuminate\Support\Collection
    {
        $children = collect(config('module_settings'))
            ->where('parent', $module)
            ->map(fn ($m, $slug) => ['group' => $module === 'crm' ? 'عروض الأسعار والمقايسة' : $m['group'], 'title' => $m['title'], 'description' => $m['subtitle'], 'icon' => $m['icon'], 'href' => "/system/settings/modules/$slug"])
            ->values();

        return collect($this->moduleDef($module)['links'] ?? [])
            ->filter(fn ($l) => collect($l['can'])->every(fn ($p) => request()->user()?->can($p)))
            ->map(fn ($l) => collect($l)->except('can'))
            ->concat($children)
            ->values();
    }

    public function moduleFields(string $module): \Illuminate\Support\Collection
    {
        return collect($this->moduleDef($module)['fields'])->map(fn ($f) => [
            'name' => $this->shortName($f['key']),
            'label' => $f['label'],
            'section' => $f['section'] ?? null,
            'help' => $f['help'],
            'type' => $f['type'],
            'options' => collect($f['options'] ?? [])->map(fn ($label, $value) => ['value' => $value, 'title' => $label])->values(),
            'min' => $f['min'] ?? null,
            'max' => $f['max'] ?? null,
            'value' => $f['type'] === 'image'
                ? (ModuleSetting::get($f['key']) ? Storage::disk('public')->url(ModuleSetting::get($f['key'])) : null)
                : ModuleSetting::get($f['key']),
        ])->values();
    }

    public function updateModule(Request $request, string $module): RedirectResponse
    {
        $this->authorize('settings.system.edit');
        $def = $this->moduleDef($module);
        // تبويب يرسل حقوله فقط (_partial): غير المرسل يبقى كما هو
        if ($request->boolean('_partial')) {
            $def['fields'] = array_filter($def['fields'], fn ($f) => $request->has($this->shortName($f['key'])));
        }

        $rules = [];
        $normalized = [];
        foreach ($def['fields'] as $f) {
            $name = $this->shortName($f['key']);
            $raw = $f['type'] === 'image' ? $request->file($name) : $request->input($name);
            $nullable = ! empty($f['nullable']);
            $range = array_filter(['min:'.($f['min'] ?? ''), 'max:'.($f['max'] ?? '')], fn ($r) => ! str_ends_with($r, ':'));

            if ($f['type'] === 'bool') {
                $normalized[$name] = $request->boolean($name);
            } elseif (in_array($f['type'], ['string', 'text', 'textarea'], true)) {
                $normalized[$name] = is_string($raw) ? trim($raw) : $raw;
            } else {
                $normalized[$name] = ($nullable && $raw === '') ? null : $raw;
            }

            $rules[$name] = match ($f['type']) {
                'bool' => ['boolean'],
                'int' => [$nullable ? 'nullable' : 'required', 'integer', ...$range],
                'decimal' => [$nullable ? 'nullable' : 'required', 'numeric', ...$range],
                'string' => ['required', 'string', 'max:20'],
                'text' => [$nullable ? 'nullable' : 'required', 'string', 'max:255', ...(isset($f['pattern']) ? ['regex:'.$f['pattern']] : [])],
                'image' => ['nullable', 'image', 'mimes:png,jpg,jpeg,webp', 'max:2048'],
                'textarea' => [$nullable ? 'nullable' : 'required', 'string', 'max:20000'],
                'select' => ['required', Rule::in(array_keys($f['options']))],
                'multiselect' => ['present', 'array'],
            };
            array_push($rules[$name], ...($f['rules'] ?? []));
            if ($f['type'] === 'multiselect') {
                $rules[$name.'.*'] = [Rule::in(array_keys($f['options']))];
            }
        }

        $validated = validator($normalized, $rules, [], collect($def['fields'])->mapWithKeys(fn ($f) => [$this->shortName($f['key']) => $f['label']])->all())->validate();

        foreach ($def['fields'] as $f) {
            $name = $this->shortName($f['key']);
            $v = $validated[$name] ?? null;
            if ($f['type'] === 'image') {
                // لا نحذف القديم: الفواتير الصادرة تشير إليه
                if ($v) {
                    ModuleSetting::set($f['key'], $v->store('settings', 'public'));
                }

                continue;
            }
            if ($v !== null) {
                $v = match ($f['type']) {
                    'int' => (int) $v,
                    'decimal' => (float) $v,
                    'select' => array_key_first(array_filter($f['options'], fn ($l, $k) => (string) $k === (string) $v, ARRAY_FILTER_USE_BOTH)),
                    'multiselect' => array_values(array_unique(array_map('strval', $v))),
                    default => $v,
                };
            }
            ModuleSetting::set($f['key'], $v);
        }

        return back()->with('success', 'تم حفظ الإعدادات بنجاح.');
    }

    private function moduleDef(string $module): array
    {
        $def = config("module_settings.$module") ?? abort(404);
        foreach ($def['fields'] as &$field) {
            if (($field['options'] ?? null) === 'workflow_stages') {
                $field['options'] = array_map(fn (array $s) => $s['name'], array_filter(
                    WorkflowStage::allFor(auth()->user()?->tenant_id),
                    fn (array $s, string $key) => ($s['active'] && $s['client_id'] === null) || $key === $field['default'], // الافتراضية تبقى اختياراً حتى لو حُذفت: من تجاوز مكانها عميل
                    ARRAY_FILTER_USE_BOTH,
                ));
            }
        }

        return $def;
    }

    private function shortName(string $key): string
    {
        return substr(strrchr($key, '.'), 1);
    }

    public function edit(): Response
    {
        $this->authorize('settings.system.view');

        $tablesReady = Schema::hasTable('system_settings');
        $setting = SystemSetting::instance();
        $perBranch = (bool) $setting->reset_file_numbering_per_branch;
        $year = (int) date('Y');

        $numberingPreview = [];
        if ($tablesReady && Schema::hasTable('branches')) {
            if ($perBranch) {
                $branches = Branch::query()
                    ->where('is_active', true)
                    ->orderBy('name')
                    ->get(['id', 'name', 'code']);

                foreach ($branches as $branch) {
                    $branchId = (int) $branch->id;
                    $numberingPreview[] = [
                        'branch_id' => $branchId,
                        'branch_name' => $branch->name,
                        'branch_code' => $branch->code,
                        'next_settlement' => ClientFile::allocateNextFileNumber($branchId, $year),
                        'next_project' => Project::allocateNextCode($year, $branchId),
                    ];
                }
            } else {
                $numberingPreview[] = [
                    'branch_id' => null,
                    'branch_name' => 'كل الفروع (تسلسل موحّد)',
                    'branch_code' => null,
                    'next_settlement' => ClientFile::allocateNextFileNumber(null, $year),
                    'next_project' => Project::allocateNextCode($year, null),
                ];
            }
        }

        return Inertia::render('SystemSettings/General', [
            'setting' => [
                'reset_file_numbering_per_branch' => $perBranch,
                'auto_create_project_from_contract' => (bool) $setting->auto_create_project_from_contract,
            ],
            'canEdit' => request()->user()?->can('settings.system.edit') ?? false,
            'tablesReady' => $tablesReady,
            'numberingPreview' => $numberingPreview,
            'numberingYear' => $year,
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $this->authorize('settings.system.edit');

        if (! Schema::hasTable('system_settings')) {
            return back()->with('error', 'جدول إعدادات النظام غير موجود. نفّذ php artisan migrate ثم أعد المحاولة.');
        }

        // Normalize switch payloads (true/false, 1/0, "true"/"false", "") so Inertia/form posts stay reliable.
        $request->merge([
            'reset_file_numbering_per_branch' => $request->boolean('reset_file_numbering_per_branch'),
        ]);

        $validated = $request->validate([
            'reset_file_numbering_per_branch' => ['required', 'boolean'],
        ], [
            'reset_file_numbering_per_branch.required' => 'قيمة إعداد الترقيم مطلوبة.',
        ]);

        $values = ['reset_file_numbering_per_branch' => (bool) $validated['reset_file_numbering_per_branch']];
        // طلب لا يحمل المفتاح لا يمسحه
        if ($request->has('auto_create_project_from_contract')) {
            $values['auto_create_project_from_contract'] = $request->boolean('auto_create_project_from_contract');
        }

        $setting = SystemSetting::instance();
        $setting->update($values);
        SystemSetting::forgetCache();

        return back()->with('success', 'تم حفظ إعدادات النظام بنجاح.');
    }
}
