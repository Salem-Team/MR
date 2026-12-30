<?php

namespace App\Http\Controllers\HR;

use App\Http\Controllers\Controller;
use App\Models\JobApplicant;
use App\Models\JobOpening;
use App\Models\User;
use App\Services\HR\CvParserService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** المتقدمون للوظائف — السيرة الذاتية على القرص الخاص ولا تُقدَّم إلا من مسار مصرّح به. */
class JobApplicantController extends Controller
{
    private const CV_DISK = 'local';

    private const CV_DIR = 'recruitment/cv';

    private const CV_MAX_KB = 5120;

    public function index(Request $request): InertiaResponse
    {
        $this->authorize('hr.recruitment.view');
        $filters = $request->only(['search', 'job_opening_id', 'status']);
        $query = JobApplicant::query()->with('opening:id,title');

        if ($search = $filters['search'] ?? null) {
            $query->where(fn ($q) => $q->where('name', 'like', "%{$search}%")->orWhere('phone', 'like', "%{$search}%"));
        }
        if ($openingId = $filters['job_opening_id'] ?? null) {
            $query->where('job_opening_id', (int) $openingId);
        }
        if ($status = $filters['status'] ?? null) {
            $query->where('status', $status);
        }

        return Inertia::render('HR/Recruitment/Applicants', [
            'applicants' => $query->latest('id')->paginate($this->perPage($request, 15))->withQueryString(),
            'openings' => JobOpening::query()->latest('id')->get(['id', 'title', 'status']),
            'filters' => $filters,
            'can' => ['manage' => $request->user()->can('hr.recruitment.manage')],
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $this->authorize('hr.recruitment.manage');
        $validated = $request->validateForm(User::profileRules() + [
            'job_opening_id' => [
                'required', 'integer',
                Rule::exists('job_openings', 'id')->where('tenant_id', $request->user()->tenant_id)->where('status', 'open'),
            ],
            'name' => ['required', 'string', 'max:255'],
            'email' => ['nullable', 'email', 'max:255'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'cv' => ['nullable', 'file', 'mimes:pdf,doc,docx', 'extensions:pdf,doc,docx', 'max:'.self::CV_MAX_KB],
        ]);

        unset($validated['cv']);
        if ($request->hasFile('cv')) {
            // اسم عشوائي من النظام، لا نستخدم اسم الملف المرفوع
            $validated['cv_path'] = $request->file('cv')->store(self::CV_DIR, self::CV_DISK);
        }

        JobApplicant::create($validated);

        return back()->with('success', 'تم إضافة المتقدم');
    }

    /** يقرأ السيرة لتعبئة النموذج فقط: لا تُحفظ ولا يُسجَّل محتواها. */
    public function parseCv(Request $request, CvParserService $parser): JsonResponse
    {
        $this->authorize('hr.recruitment.manage');
        $request->validate([
            'cv' => ['required', 'file', 'mimes:pdf,docx', 'extensions:pdf,docx', 'max:'.self::CV_MAX_KB],
        ]);
        $file = $request->file('cv');

        try {
            $fields = $parser->parse($parser->extractText($file->getRealPath(), $file->getClientOriginalExtension()));
        } catch (\RuntimeException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return response()->json(['fields' => (object) $fields]);
    }

    public function show(Request $request, JobApplicant $applicant): InertiaResponse
    {
        $this->authorize('hr.recruitment.view');
        $applicant->load(['opening:id,title', 'statusLogs' => fn ($q) => $q->with('user:id,name')->latest('id')]);

        return Inertia::render('HR/Recruitment/ApplicantShow', [
            'applicant' => $applicant,
            'can' => [
                'manage' => $request->user()->can('hr.recruitment.manage'),
                'hire' => $request->user()->can('hr.employees.create'),
            ],
        ]);
    }

    public function updateStatus(Request $request, JobApplicant $applicant): RedirectResponse
    {
        $this->authorize('hr.recruitment.manage');
        $validated = $request->validateForm([
            'status' => ['required', Rule::in(JobApplicant::STATUSES)],
            'note' => ['nullable', 'string', 'max:2000'],
        ]);

        if ($validated['status'] !== $applicant->status) {
            DB::transaction(function () use ($request, $applicant, $validated) {
                $applicant->statusLogs()->create([
                    'from' => $applicant->status,
                    'to' => $validated['status'],
                    'note' => $validated['note'] ?? null,
                    'user_id' => $request->user()->id,
                ]);
                $applicant->update(['status' => $validated['status']]);
            });
        }

        return back()->with('success', 'تم تحديث حالة المتقدم');
    }

    public function downloadCv(JobApplicant $applicant): StreamedResponse
    {
        $this->authorize('hr.recruitment.view');
        abort_unless($applicant->cv_path && Storage::disk(self::CV_DISK)->exists($applicant->cv_path), 404, 'الملف غير موجود.');

        return Storage::disk(self::CV_DISK)->download(
            $applicant->cv_path,
            'cv-'.$applicant->id.'.'.pathinfo($applicant->cv_path, PATHINFO_EXTENSION),
        );
    }
}
