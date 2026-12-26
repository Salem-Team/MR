<?php

namespace App\Http\Controllers;

use App\Models\CrmOption;
use App\Models\User;
use App\Support\ClientForm;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** إعدادات فورم العميل: الخطوات والحقول. */
class CrmClientFormController extends Controller
{
    public function edit(Request $request): Response
    {
        return Inertia::render('SystemSettings/CrmClientForm', [
            'form' => ClientForm::get($request->user()->tenant_id),
            'lists' => array_map(fn ($type) => CrmOption::names($type), $this->editableLists($request->user())),
            'defaults' => ClientForm::normalize([]),
            'canEdit' => $request->user()->can('settings.system.edit'),
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $builtin = array_keys(ClientForm::FIELDS);
        $data = $request->validate([
            'steps' => ['required', 'array', 'min:1', 'max:10'],
            'steps.*.key' => ['required', 'string', 'distinct', 'regex:/^[a-z0-9_]{1,40}$/'],
            'steps.*.title' => ['required', 'string', 'max:50'],
            'review' => ['required', 'boolean'],
            'fields' => ['required', 'array', 'max:100'],
            'fields.*.key' => ['required', 'string', 'distinct', function ($attribute, $value, $fail) use ($builtin) {
                if (! in_array($value, $builtin, true) && ! preg_match('/^c_[a-z0-9]{1,30}$/', (string) $value)) {
                    $fail('مفتاح الحقل غير صحيح');
                }
            }],
            'fields.*.label' => ['required', 'string', 'max:100'],
            'fields.*.type' => ['required', 'string', function ($attribute, $value, $fail) use ($request) {
                $key = $request->input(str_replace('.type', '.key', $attribute));
                if (! in_array($value, ClientForm::FIELDS[$key]['types'] ?? ClientForm::CUSTOM_TYPES, true)) {
                    $fail('نوع الحقل غير مسموح');
                }
            }],
            'fields.*.step' => ['required', 'string', Rule::in(array_column((array) $request->input('steps'), 'key'))],
            'fields.*.required' => ['required', 'boolean'],
            'fields.*.visible' => ['required', 'boolean'],
            'fields.*.half' => ['required', 'boolean'],
            'fields.*.options' => ['present', 'array', 'max:100', function ($attribute, $value, $fail) use ($request) {
                $field = $request->input(str_replace('.options', '', $attribute));
                if (! isset(ClientForm::FIELDS[$field['key'] ?? '']) && ($field['type'] ?? '') === 'select' && ! $value) {
                    $fail('أضف اختياراً واحداً على الأقل للقائمة');
                }
            }],
            'fields.*.options.*' => ['required', 'string', 'max:255'],
            // القوائم التي تغيّرت فقط
            'lists' => ['sometimes', 'array:'.implode(',', array_keys($this->editableLists($request->user())))],
            // distinct يقارن كل القوائم ببعضها، و«أخرى» مقبولة في أكثر من قائمة
            'lists.*' => ['array', 'min:1', 'max:200', function ($attribute, $value, $fail) {
                if (count($value) !== count(array_unique($value, SORT_REGULAR))) {
                    $fail('يوجد اختيار مكرر في القائمة');
                }
            }],
            'lists.*.*' => ['required', 'string', 'max:50'],
        ], [
            'steps.required' => 'يجب أن يحتوي الفورم على خطوة واحدة على الأقل',
            'steps.*.title.required' => 'اسم الخطوة مطلوب',
            'fields.*.label.required' => 'اسم الحقل مطلوب',
            'lists.*.min' => 'أضف اختياراً واحداً على الأقل للقائمة',
            'lists.*.*.max' => 'الاختيار يجب ألا يزيد عن 50 حرفاً',
            'fields.*.step.in' => 'خطوة الحقل غير موجودة',
        ]);
        DB::transaction(function () use ($request, $data) {
            ClientForm::save($request->user()->tenant_id, $data);
            foreach ($data['lists'] ?? [] as $field => $names) {
                CrmOption::syncNames(ClientForm::LISTS[$field], $names);
            }
        });

        return back()->with('success', 'تم حفظ فورم العميل');
    }

    /** قوائم الوحدات لها صلاحيتها المستقلة (كما في CrmOptionController). @return array<string, string> */
    private function editableLists(User $user): array
    {
        return array_filter(ClientForm::LISTS, fn ($type) => ! in_array($type, CrmOption::UNIT_TYPES, true) || $user->can('clients.manage_unit_options'));
    }
}
