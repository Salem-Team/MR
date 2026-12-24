<?php

declare(strict_types=1);

namespace App\Http\Controllers\Platform;

use App\Http\Controllers\Controller;
use App\Models\Platform\PlatformTenant;
use App\Services\Platform\TenantProvisioner;
use App\Support\Platform\PlatformSettings;
use App\Support\Platform\Tenancy;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class TenantController extends Controller
{
    public function __construct(private readonly TenantProvisioner $provisioner) {}

    public function index(): Response
    {
        return Inertia::render('Platform/Tenants/Index', [
            'tenants' => PlatformTenant::query()->latest('id')->get()->map(fn (PlatformTenant $t) => $this->present($t)),
            'moduleCount' => count(config('platform.modules')),
            'warnDays' => app(PlatformSettings::class)->get('warn_days'),
            'graceDays' => app(PlatformSettings::class)->get('grace_days'),
        ]);
    }

    public function create(): Response
    {
        return Inertia::render('Platform/Tenants/Form', ['tenant' => null, 'defaults' => app(PlatformSettings::class)->all(), ...$this->formOptions()]);
    }

    public function edit(PlatformTenant $tenant): Response
    {
        return Inertia::render('Platform/Tenants/Form', ['tenant' => $this->present($tenant), ...$this->formOptions()]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validated($request) + $request->validate([
            'slug' => ['required', 'string', 'max:30', 'regex:/^[a-z0-9]([a-z0-9-]*[a-z0-9])?$/', Rule::notIn([...config('platform.reserved_slugs'), strtok(config('platform.admin_domain'), '.')]), Rule::unique('platform.platform_tenants', 'slug')],
            'owner_name' => ['required', 'string', 'max:120'],
            'owner_email' => ['required', 'email', 'max:190'],
            'owner_password' => ['required', 'string', 'min:8', 'max:72'],
            'starts_at' => ['required', 'date'],
            ...$this->planRules(),
        ], $this->messages());

        $months = PlatformTenant::monthsFor($data['plan'], isset($data['months']) ? (int) $data['months'] : null);
        $tenant = PlatformTenant::query()->create([
            ...$data,
            'months' => $months,
            'ends_at' => PlatformTenant::endDate(CarbonImmutable::parse($data['starts_at']), $months),
            'owner_password' => Hash::make($data['owner_password']),
            'database' => $this->provisioner->databaseName($data['slug']),
            'logo_path' => $this->storeLogo($request->file('logo'), $data['slug']),
        ]);
        $this->provisioner->startAfterResponse($tenant);

        return redirect('/tenants')->with('success', "جارٍ تجهيز «{$tenant->name}». يكتمل خلال دقيقتين تقريباً.");
    }

    public function update(Request $request, PlatformTenant $tenant): RedirectResponse
    {
        $data = $this->validated($request, $tenant);
        if ($request->hasFile('logo')) {
            $old = $tenant->logo_path;
            $data['logo_path'] = $this->storeLogo($request->file('logo'), $tenant->slug);
        }
        $tenant->update($data);
        if (! empty($old)) {
            Storage::disk('public')->delete($old);
        }

        return redirect('/tenants')->with('success', "تم حفظ «{$tenant->name}».");
    }

    public function renew(Request $request, PlatformTenant $tenant): RedirectResponse
    {
        $data = $request->validate($this->planRules(), $this->messages());
        $tenant->renew($data['plan'], isset($data['months']) ? (int) $data['months'] : null);

        return back()->with('success', "تم تجديد اشتراك «{$tenant->name}».");
    }

    public function status(Request $request, PlatformTenant $tenant): RedirectResponse
    {
        $status = $request->validate(['status' => ['required', Rule::in(['active', 'suspended'])]])['status'];
        abort_unless(in_array($tenant->status, ['active', 'suspended'], true), 422);
        $tenant->update(['status' => $status]);

        return back()->with('success', $status === 'active' ? "تم تفعيل «{$tenant->name}»." : "تم إيقاف «{$tenant->name}».");
    }

    public function retry(PlatformTenant $tenant): RedirectResponse
    {
        abort_unless($tenant->status === 'failed', 422);
        $tenant->update(['status' => 'provisioning', 'error' => null]);
        $this->provisioner->startAfterResponse($tenant);

        return back()->with('success', "إعادة تجهيز «{$tenant->name}» بدأت.");
    }

    /** @return array<string, mixed> fields that can change after creation */
    private function validated(Request $request, ?PlatformTenant $tenant = null): array
    {
        $request->merge(['domain' => $request->filled('domain')
            ? preg_replace('~^(https?://)?(www\.)?|/.*$~', '', strtolower(trim((string) $request->input('domain'))))
            : null]);

        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'domain' => [
                'nullable', 'string', 'max:190', 'regex:/^([a-z0-9]([a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z]{2,}$/',
                Rule::unique('platform.platform_tenants', 'domain')->ignore($tenant?->id),
                function (string $attribute, mixed $value, \Closure $fail): void {
                    $apex = config('platform.apex');
                    if ($value === $apex || str_ends_with((string) $value, '.'.$apex)) {
                        $fail("اترك الدومين فارغاً لاستخدام عنوان فرعي على $apex.");
                    }
                },
            ],
            // no SVG: it can carry scripts and is served from the tenant's own origin
            'logo' => ['nullable', 'image', 'mimes:png,jpg,jpeg,webp', 'max:2048'],
            'primary_color' => ['required', 'regex:/^#[0-9a-fA-F]{6}$/D'],
            'secondary_color' => ['required', 'regex:/^#[0-9a-fA-F]{6}$/D'],
            'accent_color' => ['required', 'regex:/^#[0-9a-fA-F]{6}$/D'],
            'modules' => ['required', 'array', 'min:1'],
            'modules.*' => ['string', Rule::in(array_keys(config('platform.modules')))],
        ], $this->messages());
        unset($data['logo']);
        $data['modules'] = Tenancy::withRequired($data['modules']);

        return $data;
    }

    /** @return array<string, list<mixed>> */
    private function planRules(): array
    {
        return [
            'plan' => ['required', Rule::in(PlatformTenant::PLANS)],
            'months' => ['nullable', 'required_if:plan,custom', 'integer', 'between:1,120'],
        ];
    }

    /** @return array<string, string> */
    private function messages(): array
    {
        return [
            'slug.regex' => 'حروف إنجليزية صغيرة وأرقام وشرطة فقط.',
            'slug.not_in' => 'هذا العنوان محجوز. اختر غيره.',
            'slug.unique' => 'هذا العنوان مستخدم لمستأجر آخر.',
            'domain.regex' => 'اكتب الدومين فقط، مثل company.com.',
            'domain.unique' => 'هذا الدومين مستخدم لمستأجر آخر.',
            '*_color.regex' => 'اكتب اللون مثل ‎#1D6FF2.',
            'modules.required' => 'اختر موديولاً واحداً على الأقل.',
            'months.required_if' => 'حدد عدد الشهور.',
            'logo.max' => 'حجم اللوجو الأقصى 2 ميجابايت.',
        ];
    }

    private function storeLogo(?UploadedFile $logo, string $slug): ?string
    {
        return $logo?->store("tenant-brands/$slug", 'public') ?: null;
    }

    /** @return Collection<int, array<string, mixed>> */
    public static function moduleOptions(): Collection
    {
        return collect(config('platform.modules'))->map(fn (array $m, string $key) => [
            'key' => $key, 'label' => $m['label'], 'icon' => $m['icon'], 'requires' => $m['requires'] ?? [],
            'paths' => $m['paths'], 'core_paths' => config('platform.core_paths'),
        ])->values();
    }

    /** @return array<string, mixed> */
    private function formOptions(): array
    {
        return [
            'modules' => self::moduleOptions(),
            'apex' => config('platform.apex'),
            'serverIp' => config('platform.server_ip'),
        ];
    }

    /** @return array<string, mixed> */
    private function present(PlatformTenant $t): array
    {
        return [
            ...$t->only('id', 'name', 'slug', 'domain', 'primary_color', 'secondary_color', 'accent_color', 'modules', 'plan', 'months', 'error', 'owner_name', 'owner_email'),
            'state' => match (true) {
                $t->status !== 'active' => $t->status,
                $t->expired() => 'expired',
                $t->daysLeft() !== null && $t->daysLeft() <= 0 => 'grace',
                default => 'active',
            },
            'logo_url' => $t->logo_path ? '/storage/'.$t->logo_path : null,
            'host' => $t->host(),
            'url' => $t->url(),
            'starts_at' => $t->starts_at->toDateString(),
            'ends_at' => $t->ends_at?->toDateString(),
            'days_left' => $t->daysLeft(),
        ];
    }
}
